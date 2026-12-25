<?php
/**
 * SmartBot Setup Wizard + Review Notice.
 *
 * A first-run onboarding flow: after activation the admin lands on a guided
 * wizard that gets a working chatbot live in a couple of steps (create/connect
 * account -> choose where it appears -> done). A single, dismissible
 * review request appears a week after setup (WordPress.org guideline-friendly:
 * one ask, no nagging, easy to dismiss forever).
 *
 * Server-side steps only (no build step): each step posts back with a nonce,
 * saves, and redirects to the next. Creating an account waits for the click in
 * the confirmation email; admin/js/register.js watches for it, and the "I have
 * confirmed" button does the same without JavaScript.
 *
 * The wizard page is hidden from the menu by
 * registering it under a non-menu parent ('options.php'); it stays reachable by
 * URL because add_submenu_page still records it in $_registered_pages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SMBOT_Setup {

	const PAGE          = 'smartbot-setup';
	const DONE_OPTION   = 'smbot_setup_completed_at';
	const REVIEW_OPTION = 'smbot_review_dismissed';
	const REDIRECT_KEY  = 'smbot_activation_redirect';
	const REVIEW_DELAY  = 604800; // 7 days in seconds.

	public static function init(): void {
		$self = new self();
		add_action( 'admin_menu', [ $self, 'register_page' ] );
		add_action( 'admin_init', [ $self, 'maybe_redirect_after_activation' ] );
		add_action( 'admin_init', [ $self, 'handle_step' ] );
		add_action( 'admin_notices', [ $self, 'review_notice' ] );
		add_action( 'admin_init', [ $self, 'handle_review_dismiss' ] );
		add_action( 'admin_head', [ $self, 'silence_notices_on_wizard' ] );
	}

	/**
	 * Give the wizard a clean, full-screen feel by stripping third-party admin
	 * notices (and our own activation notice) while it is on screen, the same
	 * thing WooCommerce and Yoast do for their onboarding screens.
	 */
	public function silence_notices_on_wizard(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page check, no state change.
		if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] ) {
			return;
		}
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
	}

	/**
	 * Flag a fresh activation so the next admin page load can redirect into the
	 * wizard. Called from the plugin's activation hook. Never redirects during a
	 * bulk activation (the flag is only consumed on a normal single load).
	 */
	public static function flag_activation(): void {
		set_transient( self::REDIRECT_KEY, 1, 60 );
	}

	// ─── Hidden wizard page ─────────────────────────────────

	public function register_page(): void {
		add_submenu_page(
			'options.php', // non-displayed parent
			__( 'SmartBot Setup', 'smartbot-ai-chatbot' ),
			__( 'SmartBot Setup', 'smartbot-ai-chatbot' ),
			'manage_options',
			self::PAGE,
			[ $this, 'render' ]
		);
	}

	public static function wizard_url( int $step = 1 ): string {
		return add_query_arg(
			[ 'page' => self::PAGE, 'step' => $step ],
			admin_url( 'admin.php' )
		);
	}

	// ─── Activation redirect (bulk-safe) ────────────────────

	public function maybe_redirect_after_activation(): void {
		if ( ! get_transient( self::REDIRECT_KEY ) ) {
			return;
		}
		delete_transient( self::REDIRECT_KEY );

		// Never hijack a bulk or network activation, or an AJAX request.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only guard against bulk activation, no state change.
		if ( isset( $_GET['activate-multi'] ) || is_network_admin() || wp_doing_ajax() ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_safe_redirect( self::wizard_url( 1 ) );
		exit;
	}

	// ─── Step handling (POST) ───────────────────────────────

	public function handle_step(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is verified below before any state change.
		if ( empty( $_POST['smbot_setup_step'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'smbot_setup' );

		$step = sanitize_text_field( wp_unslash( $_POST['smbot_setup_step'] ) );

		switch ( $step ) {
			case 'connect':
				$this->save_connect_step();
				break;
			case 'confirmed':
				$this->check_confirmation();
				break;
			case 'restart':
				SMBOT_Service::cancel_pending();
				wp_safe_redirect( self::wizard_url( 2 ) );
				exit;
			case 'display':
				$this->save_display_step();
				break;
		}
	}

	/**
	 * Step 2: either request a free account or connect an existing Tenant ID.
	 */
	private function save_connect_step(): void {
		// Nonce is verified by the caller handle_step() via check_admin_referer( 'smbot_setup' ).
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$mode   = isset( $_POST['smbot_connect_mode'] ) ? sanitize_key( wp_unslash( $_POST['smbot_connect_mode'] ) ) : '';
		$tenant = isset( $_POST['smbot_tenant_id'] ) ? SMBOT_Service::clean_tenant_id( sanitize_text_field( wp_unslash( $_POST['smbot_tenant_id'] ) ) ) : '';
		$email  = isset( $_POST['smbot_email'] ) ? sanitize_email( wp_unslash( $_POST['smbot_email'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 'existing' === $mode ) {
			SMBOT_Service::forget_tenant( $tenant );
			$state = SMBOT_Service::check_tenant( $tenant );
			if ( SMBOT_Service::VALID !== $state ) {
				$this->back_with_error( SMBOT_Service::INVALID === $state ? 'tenant' : 'network' );
			}
			SMBOT_Service::connect( $tenant );
			wp_safe_redirect( self::wizard_url( 3 ) );
			exit;
		}

		if ( ! is_email( $email ) ) {
			$this->back_with_error( 'email' );
		}
		$result = SMBOT_Service::register( $email );
		if ( 'error' === $result['status'] ) {
			$this->back_with_error( $result['code'] );
		}
		wp_safe_redirect( self::wizard_url( 'connected' === $result['status'] ? 3 : 2 ) );
		exit;
	}

	/** Step 2, waiting state: the admin says the email is confirmed. */
	private function check_confirmation(): void {
		$status = SMBOT_Service::poll_pending();
		if ( 'connected' === $status ) {
			wp_safe_redirect( self::wizard_url( 3 ) );
			exit;
		}
		$codes = [ 'pending' => 'unconfirmed', 'expired' => 'expired' ];
		$this->back_with_error( $codes[ $status ] ?? 'network' );
	}

	/** @return never */
	private function back_with_error( string $code ): void {
		wp_safe_redirect( add_query_arg( 'smbot_error', $code, self::wizard_url( 2 ) ) );
		exit;
	}

	/** Step 3: save where the chatbot appears, and switch it on. */
	private function save_display_step(): void {
		$settings = SmartBot_WP::get_settings();
		// Without a Tenant ID there is nothing to switch on.
		if ( '' === $settings['tenant_id'] ) {
			wp_safe_redirect( self::wizard_url( 2 ) );
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by the caller handle_step() via check_admin_referer( 'smbot_setup' ).
		$mode = isset( $_POST['smbot_display_mode'] ) ? sanitize_key( wp_unslash( $_POST['smbot_display_mode'] ) ) : 'all';

		$settings['display_mode'] = 'shortcode_only' === $mode ? 'shortcode_only' : 'all';
		$settings['enabled']      = true;
		update_option( SMBOT_OPTION_KEY, $settings );

		// The review notice counts from here, so only a site that really shows
		// the chatbot may start the timer.
		if ( 'live' === SmartBot_WP::connection_state() && ! get_option( self::DONE_OPTION ) ) {
			update_option( self::DONE_OPTION, time() );
		}
		wp_safe_redirect( self::wizard_url( 4 ) );
		exit;
	}

	// ─── Render ─────────────────────────────────────────────

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- step is a display selector only, no state change on GET.
		$step = isset( $_GET['step'] ) ? (int) $_GET['step'] : 1;
		$step = max( 1, min( 4, $step ) );

		echo '<div class="wrap smbot-setup">';
		echo '<div class="smbot-setup-card">';
		$this->render_header( $step );

		switch ( $step ) {
			case 1:
				$this->step_welcome();
				break;
			case 2:
				$this->step_connect();
				break;
			case 3:
				$this->step_display();
				break;
			case 4:
				$this->step_done();
				break;
		}

		echo '</div></div>';
	}

	private function render_header( int $step ): void {
		$labels = [
			1 => __( 'Welcome', 'smartbot-ai-chatbot' ),
			2 => __( 'Connect', 'smartbot-ai-chatbot' ),
			3 => __( 'Display', 'smartbot-ai-chatbot' ),
			4 => __( 'Done', 'smartbot-ai-chatbot' ),
		];
		echo '<h1 class="smbot-setup-title">' . esc_html__( 'SmartBot Setup', 'smartbot-ai-chatbot' ) . '</h1>';
		echo '<ol class="smbot-steps">';
		foreach ( $labels as $n => $label ) {
			$class = $n < $step ? 'done' : ( $n === $step ? 'active' : '' );
			echo '<li class="' . esc_attr( $class ) . '"><span>' . (int) $n . '</span>' . esc_html( $label ) . '</li>';
		}
		echo '</ol>';
	}

	private function nonce_field(): void {
		wp_nonce_field( 'smbot_setup' );
	}

	private function step_welcome(): void {
		echo '<p class="smbot-lead">' . esc_html__( 'Add an AI chatbot that answers your visitors around the clock. No code and no API key needed.', 'smartbot-ai-chatbot' ) . '</p>';
		echo '<ul class="smbot-bullets">';
		echo '<li>' . esc_html__( 'Answers questions from your own site content', 'smartbot-ai-chatbot' ) . '</li>';
		echo '<li>' . esc_html__( 'Free plan: 50 messages per month, no credit card', 'smartbot-ai-chatbot' ) . '</li>';
		echo '<li>' . esc_html__( 'GDPR-friendly, no cookies', 'smartbot-ai-chatbot' ) . '</li>';
		echo '</ul>';
		echo '<p><a class="button button-primary button-hero" href="' . esc_url( self::wizard_url( 2 ) ) . '">' . esc_html__( 'Get Started', 'smartbot-ai-chatbot' ) . '</a></p>';
	}

	private function step_connect(): void {
		$this->maybe_show_error();
		$settings = SmartBot_WP::get_settings();
		if ( null !== SMBOT_Service::pending() ) {
			$this->render_waiting();
			return;
		}

		$email = ! empty( $settings['support_email'] ) ? $settings['support_email'] : get_option( 'admin_email', '' );

		echo '<p class="smbot-lead">' . esc_html__( 'Connect your SmartBot account. No account yet? Create a free one right here.', 'smartbot-ai-chatbot' ) . '</p>';

		// Create-account form.
		echo '<form method="post" class="smbot-form">';
		$this->nonce_field();
		echo '<input type="hidden" name="smbot_setup_step" value="connect" />';
		echo '<input type="hidden" name="smbot_connect_mode" value="new" />';
		echo '<label class="smbot-label" for="smbot-setup-email">' . esc_html__( 'Your email', 'smartbot-ai-chatbot' ) . '</label>';
		echo '<input type="email" id="smbot-setup-email" name="smbot_email" class="regular-text" value="' . esc_attr( $email ) . '" placeholder="you@example.com" required />';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Create Free Account', 'smartbot-ai-chatbot' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Free plan, no credit card. We send you an email to confirm the address, then your site is connected.', 'smartbot-ai-chatbot' ) . '</p>';
		echo '</form>';

		// Existing-ID form.
		echo '<details class="smbot-details"><summary>' . esc_html__( 'I already have a Tenant ID', 'smartbot-ai-chatbot' ) . '</summary>';
		echo '<form method="post" class="smbot-form">';
		$this->nonce_field();
		echo '<input type="hidden" name="smbot_setup_step" value="connect" />';
		echo '<input type="hidden" name="smbot_connect_mode" value="existing" />';
		echo '<label class="smbot-label" for="smbot-setup-tenant">' . esc_html__( 'Tenant ID', 'smartbot-ai-chatbot' ) . '</label>';
		echo '<input type="text" id="smbot-setup-tenant" name="smbot_tenant_id" class="regular-text" autocomplete="off" spellcheck="false" placeholder="cm9z5x2a000001abc123defg" required />';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Connect', 'smartbot-ai-chatbot' ) . '</button></p>';
		echo '</form></details>';
	}

	/** Step 2 while the confirmation email is on its way. */
	private function render_waiting(): void {
		self::render_waiting_text( self::wizard_url( 3 ) );

		echo '<form method="post" class="smbot-form smbot-inline-forms">';
		$this->nonce_field();
		echo '<button type="submit" name="smbot_setup_step" value="confirmed" class="button button-primary">' . esc_html__( 'I have confirmed', 'smartbot-ai-chatbot' ) . '</button> ';
		echo '<button type="submit" name="smbot_setup_step" value="restart" class="button">' . esc_html__( 'Use a different email', 'smartbot-ai-chatbot' ) . '</button>';
		echo '</form>';
	}

	/**
	 * "Check your inbox" text, shared by the wizard and the settings page.
	 * admin/js/register.js polls while this element is visible.
	 *
	 * @param string $next Where to go once the address is confirmed.
	 */
	private static function render_waiting_text( string $next ): void {
		$pending = SMBOT_Service::pending();
		echo '<div class="smbot-waiting" id="smbot-waiting" data-next="' . esc_url( $next ) . '">';
		echo '<p class="smbot-lead"><strong>' . esc_html__( 'Check your inbox', 'smartbot-ai-chatbot' ) . '</strong></p>';
		echo '<p>' . esc_html( sprintf(
			/* translators: %s: email address */
			__( 'We sent an email to %s. Open the link in it and confirm your address. This page continues on its own afterwards.', 'smartbot-ai-chatbot' ),
			null === $pending ? '' : $pending['email']
		) ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Nothing there? Please look in your spam folder too. The link is valid for 24 hours.', 'smartbot-ai-chatbot' ) . '</p>';
		echo '<p class="smbot-message" role="status" aria-live="polite"></p>';
		echo '</div>';
	}

	/**
	 * Account box below the Tenant ID field on the settings page. It sits inside
	 * the settings form, so it has buttons handled by register.js and no form.
	 */
	public static function render_account_box(): void {
		echo '<div class="smbot-account-box" id="smbot-account-box">';
		if ( null !== SMBOT_Service::pending() ) {
			self::render_waiting_text( admin_url( 'options-general.php?page=smartbot-settings' ) );
			echo '<p><button type="button" class="button button-primary" id="smbot-check-btn">' . esc_html__( 'I have confirmed', 'smartbot-ai-chatbot' ) . '</button> ';
			echo '<button type="button" class="button" id="smbot-cancel-btn">' . esc_html__( 'Use a different email', 'smartbot-ai-chatbot' ) . '</button></p>';
			echo '</div>';
			return;
		}

		$settings = SmartBot_WP::get_settings();
		$email    = ! empty( $settings['support_email'] ) ? $settings['support_email'] : get_option( 'admin_email', '' );
		echo '<p><strong>' . esc_html__( 'No account yet?', 'smartbot-ai-chatbot' ) . '</strong></p>';
		echo '<p><label for="smbot-register-email">' . esc_html__( 'Your email', 'smartbot-ai-chatbot' ) . '</label></p>';
		echo '<p><input type="email" id="smbot-register-email" class="regular-text" value="' . esc_attr( $email ) . '" placeholder="you@example.com" /> ';
		echo '<button type="button" class="button button-primary" id="smbot-register-btn">' . esc_html__( 'Create Free Account', 'smartbot-ai-chatbot' ) . '</button></p>';
		echo '<p class="smbot-message" role="status" aria-live="polite"></p>';
		echo '<p class="description">' . esc_html__( 'Free plan with 50 messages per month, no credit card. We send you an email to confirm the address, then your site is connected.', 'smartbot-ai-chatbot' ) . '</p>';
		echo '</div>';
	}

	private function step_display(): void {
		$settings = SmartBot_WP::get_settings();
		$current  = $settings['display_mode'] ?? 'all';
		echo '<p class="smbot-lead">' . esc_html__( 'Where should the chatbot appear?', 'smartbot-ai-chatbot' ) . '</p>';
		echo '<form method="post" class="smbot-form">';
		$this->nonce_field();
		echo '<input type="hidden" name="smbot_setup_step" value="display" />';
		echo '<label class="smbot-radio"><input type="radio" name="smbot_display_mode" value="all" ' . checked( $current, 'all', false ) . ' /> ' . esc_html__( 'On every page (recommended)', 'smartbot-ai-chatbot' ) . '</label>';
		echo '<label class="smbot-radio"><input type="radio" name="smbot_display_mode" value="shortcode_only" ' . checked( $current, 'shortcode_only', false ) . ' /> ' . esc_html__( 'Only where I place the [smartbot] shortcode', 'smartbot-ai-chatbot' ) . '</label>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Continue', 'smartbot-ai-chatbot' ) . '</button></p>';
		echo '</form>';
	}

	private function step_done(): void {
		$state     = SmartBot_WP::connection_state();
		$shortcode = 'shortcode_only' === SmartBot_WP::get_settings()['display_mode'];
		$texts     = [
			'live'        => $shortcode
				? __( 'SmartBot is connected. Place the [smartbot] shortcode on the pages where it should appear.', 'smartbot-ai-chatbot' )
				: __( 'SmartBot is live and answers visitors on your site.', 'smartbot-ai-chatbot' ),
			'disabled'    => __( 'SmartBot is connected but switched off. You can switch it on in the settings.', 'smartbot-ai-chatbot' ),
			'invalid'     => __( 'Almost there: the SmartBot service does not know this Tenant ID. Please check it on the settings page.', 'smartbot-ai-chatbot' ),
			'unreachable' => __( 'Your settings are saved, but the SmartBot service cannot be reached right now. Please check your site again in a few minutes.', 'smartbot-ai-chatbot' ),
			'none'        => __( 'Almost there: connect an account to show the chatbot on your site.', 'smartbot-ai-chatbot' ),
		];

		echo '<p class="smbot-lead">' . esc_html( $texts[ $state ] ) . '</p>';
		if ( 'live' === $state ) {
			echo '<p>' . esc_html__( 'It reads your public pages first. That can take a few minutes, and answers get better once it is done.', 'smartbot-ai-chatbot' ) . '</p>';
		}

		echo '<p class="smbot-actions">';
		if ( 'none' === $state ) {
			echo '<a class="button button-primary" href="' . esc_url( self::wizard_url( 2 ) ) . '">' . esc_html__( 'Connect', 'smartbot-ai-chatbot' ) . '</a> ';
		} else {
			echo '<a class="button button-primary" href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View your site', 'smartbot-ai-chatbot' ) . '</a> ';
			echo '<a class="button" href="' . esc_url( SmartBot_WP::portal_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open the SmartBot portal', 'smartbot-ai-chatbot' ) . '</a> ';
		}
		echo '<a class="button" href="' . esc_url( admin_url( 'options-general.php?page=smartbot-settings' ) ) . '">' . esc_html__( 'Open settings', 'smartbot-ai-chatbot' ) . '</a>';
		echo '</p>';
	}

	private function maybe_show_error(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only error hint, no state change.
		$error = isset( $_GET['smbot_error'] ) ? sanitize_key( wp_unslash( $_GET['smbot_error'] ) ) : '';
		if ( ! $error ) {
			return;
		}
		echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html( SMBOT_Service::error_text( $error ) ) . '</p></div>';
	}

	// ─── Review notice ──────────────────────────────────────

	public function review_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( get_option( self::REVIEW_OPTION ) ) {
			return;
		}
		$done = (int) get_option( self::DONE_OPTION, 0 );
		if ( ! $done || ( time() - $done ) < self::REVIEW_DELAY ) {
			return;
		}

		$review_url  = 'https://wordpress.org/support/plugin/smartbot-ai-chatbot/reviews/#new-post';
		$dismiss_url = wp_nonce_url(
			add_query_arg( 'smbot_review_dismiss', '1' ),
			'smbot_review_dismiss'
		);

		echo '<div class="notice notice-info is-dismissible smbot-review-notice"><p>';
		echo esc_html__( 'Enjoying SmartBot? A quick review on WordPress.org would really help us.', 'smartbot-ai-chatbot' );
		echo ' <a href="' . esc_url( $review_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Leave a review', 'smartbot-ai-chatbot' ) . '</a>';
		echo ' &middot; <a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'No thanks', 'smartbot-ai-chatbot' ) . '</a>';
		echo '</p></div>';
	}

	public function handle_review_dismiss(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified on the next line.
		if ( empty( $_GET['smbot_review_dismiss'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'smbot_review_dismiss' );
		update_option( self::REVIEW_OPTION, 1 );
		wp_safe_redirect( remove_query_arg( [ 'smbot_review_dismiss', '_wpnonce' ] ) );
		exit;
	}
}
