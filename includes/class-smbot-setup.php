<?php
/**
 * SmartBot Setup Wizard + Review Notice.
 *
 * A first-run onboarding flow: after activation the admin lands on a guided
 * wizard that gets a working chatbot live in a couple of steps (create/connect
 * account -> choose where it appears -> done). Onboarding, not an upsell — the
 * biggest lever for turning an install into an active site. A single, dismissible
 * review request appears a week after setup (WordPress.org guideline-friendly:
 * one ask, no nagging, easy to dismiss forever).
 *
 * Server-side steps only (no build step): each step posts back with a nonce,
 * saves, and redirects to the next. The wizard page is hidden from the menu by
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
	 * notices (and our own activation notice) while it is on screen — the same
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
		$hook = add_submenu_page(
			'options.php', // non-displayed parent
			__( 'SmartBot Setup', 'smartbot-ai-chatbot' ),
			__( 'SmartBot Setup', 'smartbot-ai-chatbot' ),
			'manage_options',
			self::PAGE,
			[ $this, 'render' ]
		);
		if ( $hook ) {
			add_action( 'admin_print_styles-' . $hook, [ $this, 'print_styles' ] );
		}
	}

	private function wizard_url( int $step = 1 ): string {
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

		wp_safe_redirect( $this->wizard_url( 1 ) );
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
			case 'display':
				$this->save_display_step();
				break;
			case 'finish':
				update_option( self::DONE_OPTION, time() );
				wp_safe_redirect( $this->wizard_url( 4 ) );
				exit;
		}
	}

	/**
	 * Step 2: either create a free account (server-side call to the SaaS) or
	 * accept a pasted Tenant ID, then advance to the display step.
	 */
	private function save_connect_step(): void {
		// Nonce is verified by the caller handle_step() via check_admin_referer( 'smbot_setup' ).
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$settings = SmartBot_WP::get_settings();
		$mode     = isset( $_POST['smbot_connect_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['smbot_connect_mode'] ) ) : '';

		if ( 'existing' === $mode ) {
			$tenant = isset( $_POST['smbot_tenant_id'] ) ? sanitize_text_field( wp_unslash( $_POST['smbot_tenant_id'] ) ) : '';
			if ( $tenant ) {
				$settings['tenant_id'] = $tenant;
				update_option( SMBOT_OPTION_KEY, $settings );
				wp_safe_redirect( $this->wizard_url( 3 ) );
				exit;
			}
			wp_safe_redirect( add_query_arg( 'smbot_error', 'tenant', $this->wizard_url( 2 ) ) );
			exit;
		}

		// Create a free account via the SaaS.
		$email = isset( $_POST['smbot_email'] ) ? sanitize_email( wp_unslash( $_POST['smbot_email'] ) ) : '';
		if ( ! $email || ! is_email( $email ) ) {
			wp_safe_redirect( add_query_arg( 'smbot_error', 'email', $this->wizard_url( 2 ) ) );
			exit;
		}

		$response = wp_remote_post( SMBOT_API_BASE . '/api/smartbot/register', [
			'timeout' => 15,
			'headers' => [ 'Content-Type' => 'application/json' ],
			'body'    => wp_json_encode( [
				'email'        => $email,
				'domain'       => wp_parse_url( home_url(), PHP_URL_HOST ) ?? '',
				'company_name' => get_bloginfo( 'name' ),
				'locale'       => substr( get_locale(), 0, 2 ),
			] ),
		] );

		if ( is_wp_error( $response ) ) {
			wp_safe_redirect( add_query_arg( 'smbot_error', 'network', $this->wizard_url( 2 ) ) );
			exit;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 === $code && ! empty( $body['tenant_id'] ) ) {
			$settings['tenant_id'] = sanitize_text_field( $body['tenant_id'] );
			update_option( SMBOT_OPTION_KEY, $settings );
			wp_safe_redirect( $this->wizard_url( 3 ) );
			exit;
		}

		wp_safe_redirect( add_query_arg( 'smbot_error', 'register', $this->wizard_url( 2 ) ) );
		exit;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/** Step 3: save where the chatbot appears. */
	private function save_display_step(): void {
		// Nonce is verified by the caller handle_step() via check_admin_referer( 'smbot_setup' ).
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$settings = SmartBot_WP::get_settings();
		$mode     = isset( $_POST['smbot_display_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['smbot_display_mode'] ) ) : 'all';
		$settings['display_mode'] = in_array( $mode, [ 'all', 'shortcode_only' ], true ) ? $mode : 'all';
		$settings['enabled']      = true;
		update_option( SMBOT_OPTION_KEY, $settings );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		// Mark setup complete here (nonce-verified) so the review timer starts
		// from a real completion, not from any GET landing on the done screen.
		if ( ! get_option( self::DONE_OPTION ) ) {
			update_option( self::DONE_OPTION, time() );
		}
		wp_safe_redirect( $this->wizard_url( 4 ) );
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
		echo '<p class="smbot-lead">' . esc_html__( 'Add an AI chatbot that answers your visitors 24/7. This takes about a minute — no code, no API keys.', 'smartbot-ai-chatbot' ) . '</p>';
		echo '<ul class="smbot-bullets">';
		echo '<li>' . esc_html__( 'Answers questions from your own site content', 'smartbot-ai-chatbot' ) . '</li>';
		echo '<li>' . esc_html__( 'Free plan: 50 messages per month, no credit card', 'smartbot-ai-chatbot' ) . '</li>';
		echo '<li>' . esc_html__( 'GDPR-friendly, no cookies', 'smartbot-ai-chatbot' ) . '</li>';
		echo '</ul>';
		echo '<p><a class="button button-primary button-hero" href="' . esc_url( $this->wizard_url( 2 ) ) . '">' . esc_html__( 'Get Started', 'smartbot-ai-chatbot' ) . '</a></p>';
	}

	private function step_connect(): void {
		$this->maybe_show_error();
		$settings = SmartBot_WP::get_settings();
		$email    = ! empty( $settings['support_email'] ) ? $settings['support_email'] : get_option( 'admin_email', '' );

		echo '<p class="smbot-lead">' . esc_html__( 'Connect your SmartBot account. No account yet? Create a free one right here.', 'smartbot-ai-chatbot' ) . '</p>';

		// Create-account form.
		echo '<form method="post" class="smbot-form">';
		$this->nonce_field();
		echo '<input type="hidden" name="smbot_setup_step" value="connect" />';
		echo '<input type="hidden" name="smbot_connect_mode" value="new" />';
		echo '<label class="smbot-label">' . esc_html__( 'Your email', 'smartbot-ai-chatbot' ) . '</label>';
		echo '<input type="email" name="smbot_email" class="regular-text" value="' . esc_attr( $email ) . '" placeholder="you@example.com" required />';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Create Free Account', 'smartbot-ai-chatbot' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Free plan, no credit card needed. Your Tenant ID is filled in automatically.', 'smartbot-ai-chatbot' ) . '</p>';
		echo '</form>';

		// Existing-ID form.
		echo '<details class="smbot-details"><summary>' . esc_html__( 'I already have a Tenant ID', 'smartbot-ai-chatbot' ) . '</summary>';
		echo '<form method="post" class="smbot-form">';
		$this->nonce_field();
		echo '<input type="hidden" name="smbot_setup_step" value="connect" />';
		echo '<input type="hidden" name="smbot_connect_mode" value="existing" />';
		echo '<input type="text" name="smbot_tenant_id" class="regular-text" placeholder="cm9z5x2a000001abc123defg" />';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Connect', 'smartbot-ai-chatbot' ) . '</button></p>';
		echo '</form></details>';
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
		// Completion is recorded in the nonce-verified POST handlers
		// (save_display_step / the 'finish' step), not here on GET.
		$settings  = SmartBot_WP::get_settings();
		$connected = ! empty( $settings['tenant_id'] );

		echo '<p class="smbot-lead">';
		echo $connected
			? esc_html__( 'Your SmartBot is live! It now answers visitors on your site.', 'smartbot-ai-chatbot' )
			: esc_html__( 'Almost there — add your Tenant ID on the settings page to go live.', 'smartbot-ai-chatbot' );
		echo '</p>';

		echo '<p class="smbot-actions">';
		echo '<a class="button button-primary" href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View your site', 'smartbot-ai-chatbot' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'options-general.php?page=smartbot-settings' ) ) . '">' . esc_html__( 'Open settings', 'smartbot-ai-chatbot' ) . '</a>';
		echo '</p>';
	}

	private function maybe_show_error(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only error hint, no state change.
		$error = isset( $_GET['smbot_error'] ) ? sanitize_key( wp_unslash( $_GET['smbot_error'] ) ) : '';
		if ( ! $error ) {
			return;
		}
		$messages = [
			'email'    => __( 'Please enter a valid email address.', 'smartbot-ai-chatbot' ),
			'tenant'   => __( 'Please enter your Tenant ID.', 'smartbot-ai-chatbot' ),
			'network'  => __( 'Could not reach the SmartBot server. Please try again.', 'smartbot-ai-chatbot' ),
			'register' => __( 'Account creation failed. Please try again or paste an existing Tenant ID.', 'smartbot-ai-chatbot' ),
		];
		if ( isset( $messages[ $error ] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $messages[ $error ] ) . '</p></div>';
		}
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
		echo esc_html__( 'Enjoying SmartBot? A quick review on WordPress.org would really help us — it takes a minute.', 'smartbot-ai-chatbot' );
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

	// ─── Styles ─────────────────────────────────────────────

	public function print_styles(): void {
		echo '<style>
.smbot-setup{max-width:640px;margin:40px auto}
.smbot-setup-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:32px 40px;box-shadow:0 1px 3px rgba(0,0,0,.04)}
.smbot-setup-title{margin:0 0 20px;font-size:24px}
.smbot-steps{display:flex;gap:8px;list-style:none;margin:0 0 28px;padding:0}
.smbot-steps li{flex:1;font-size:12px;color:#787c82;border-top:3px solid #dcdcde;padding-top:8px}
.smbot-steps li.active{color:#1d2327;border-top-color:#c8a97e;font-weight:600}
.smbot-steps li.done{border-top-color:#c8a97e}
.smbot-steps li span{display:inline-flex;width:20px;height:20px;border-radius:50%;background:#dcdcde;color:#fff;align-items:center;justify-content:center;font-size:11px;margin-right:6px}
.smbot-steps li.active span,.smbot-steps li.done span{background:#c8a97e}
.smbot-lead{font-size:15px;color:#3c434a}
.smbot-bullets{margin:16px 0 24px;padding-left:20px}
.smbot-bullets li{margin:6px 0}
.smbot-form{margin:16px 0}
.smbot-label{display:block;font-weight:600;margin-bottom:6px}
.smbot-radio{display:block;margin:10px 0;padding:12px 14px;border:1px solid #dcdcde;border-radius:6px;cursor:pointer}
.smbot-details{margin-top:20px;border-top:1px solid #f0f0f1;padding-top:12px}
.smbot-details summary{cursor:pointer;color:#2271b1}
.smbot-actions .button{margin-right:8px}
.button-hero{margin-top:8px}
</style>';
	}
}
