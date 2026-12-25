<?php
/**
 * Everything the plugin asks the SmartBot service from the admin area.
 *
 * One place for all outgoing admin requests: creating an account (with email
 * confirmation), checking a Tenant ID, and reading the plan status.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SMBOT_Service {

	/** Registration that waits for the click in the confirmation email. */
	const PENDING_OPTION = 'smbot_pending_registration';

	const TENANT_PATTERN = '/\A[a-z0-9]{20,30}\z/';

	const VALID       = 'valid';
	const INVALID     = 'invalid';
	const UNREACHABLE = 'unreachable';

	/** @var array<string, string> Results of this request, so one page load asks once. */
	private static array $checked = [];

	// ─── Tenant ID ──────────────────────────────────────────

	public static function is_tenant_format( string $tenant_id ): bool {
		return 1 === preg_match( self::TENANT_PATTERN, $tenant_id );
	}

	/**
	 * The Tenant ID in what somebody typed or stored.
	 *
	 * Up to 1.0.12 the setup wizard stored the input as it was, and only the
	 * website cleaned it. Sites that work today can therefore have quotes, a
	 * no-break space or a full stop around their ID. Only what surrounds the ID
	 * is removed: closing gaps inside it could make up an ID nobody entered.
	 * Everything else is returned as it is, so the settings page can show it.
	 */
	public static function clean_tenant_id( string $input ): string {
		$input = strtolower( trim( $input ) );
		$id    = (string) preg_replace( '/\A[^a-z0-9]+|[^a-z0-9]+\z/', '', $input );
		return self::is_tenant_format( $id ) ? $id : $input;
	}

	/**
	 * Ask the service whether a Tenant ID exists and is active.
	 *
	 * Only clear answers are cached. A timeout or a server error says nothing
	 * about the ID, so it must not brand a correct one as wrong for an hour.
	 *
	 * @return string One of VALID, INVALID, UNREACHABLE.
	 */
	public static function check_tenant( string $tenant_id ): string {
		if ( ! self::is_tenant_format( $tenant_id ) ) {
			return self::INVALID;
		}
		if ( isset( self::$checked[ $tenant_id ] ) ) {
			return self::$checked[ $tenant_id ];
		}

		$cached = get_transient( self::cache_key( $tenant_id ) );
		if ( self::VALID === $cached || self::INVALID === $cached ) {
			return $cached;
		}

		$response = wp_remote_get( SMBOT_API_BASE . '/api/smartbot/widget/' . $tenant_id . '.js', [
			'timeout' => 5,
			'headers' => [ 'Accept' => 'application/javascript' ],
		] );
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		if ( 200 === $code ) {
			$state = self::VALID;
			set_transient( self::cache_key( $tenant_id ), $state, HOUR_IN_SECONDS );
		} elseif ( 404 === $code ) {
			$state = self::INVALID;
			set_transient( self::cache_key( $tenant_id ), $state, 5 * MINUTE_IN_SECONDS );
		} else {
			$state = self::UNREACHABLE;
		}

		self::$checked[ $tenant_id ] = $state;
		return $state;
	}

	/** Forget what is known about a Tenant ID, so the next check asks again. */
	public static function forget_tenant( string $tenant_id ): void {
		unset( self::$checked[ $tenant_id ] );
		delete_transient( self::cache_key( $tenant_id ) );
		delete_transient( 'smbot_plan_' . $tenant_id );
	}

	private static function cache_key( string $tenant_id ): string {
		return 'smbot_tenant_state_' . $tenant_id;
	}

	/**
	 * Plan status for the settings page, or null if the service has no answer.
	 *
	 * @return array{plan: string, limit: int, limit_reached: bool, resets_on: string}|null
	 */
	public static function plan_status( string $tenant_id ): ?array {
		if ( ! self::is_tenant_format( $tenant_id ) ) {
			return null;
		}
		$key    = 'smbot_plan_' . $tenant_id;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = wp_remote_get( SMBOT_API_BASE . '/api/smartbot/status/' . $tenant_id, [ 'timeout' => 5 ] );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || ! isset( $body['plan'] ) || ! is_string( $body['plan'] ) ) {
			return null;
		}

		$resets_on = isset( $body['resets_on'] ) && is_string( $body['resets_on'] ) ? $body['resets_on'] : '';
		$status    = [
			'plan'          => 'free' === $body['plan'] ? 'free' : 'paid',
			'limit'         => isset( $body['limit'] ) ? absint( $body['limit'] ) : 0,
			'limit_reached' => ! empty( $body['limit_reached'] ),
			'resets_on'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $resets_on ) ? $resets_on : '',
		];
		set_transient( $key, $status, 10 * MINUTE_IN_SECONDS );
		return $status;
	}

	// ─── Account ────────────────────────────────────────────

	/**
	 * Request a free account. The service sends a confirmation email first and
	 * creates the account only after the link in it was opened and confirmed.
	 *
	 * @return array{status: string, tenant_id?: string, code?: string, message?: string, http?: int}
	 *         status: connected, pending or error.
	 */
	public static function register( string $email ): array {
		$response = wp_remote_post( SMBOT_API_BASE . '/api/smartbot/register', [
			'timeout' => 15,
			'headers' => [ 'Content-Type' => 'application/json' ],
			'body'    => wp_json_encode( [
				'email'          => $email,
				'domain'         => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
				'company_name'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'locale'         => substr( get_locale(), 0, 2 ),
				'ui_locale'      => get_user_locale(),
				'supports_claim' => true,
			] ),
		] );

		if ( is_wp_error( $response ) ) {
			return self::error( 'network', 502 );
		}

		$http = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$body = is_array( $body ) ? $body : [];

		if ( 200 === $http && isset( $body['tenant_id'] ) && self::is_valid_id_value( $body['tenant_id'] ) ) {
			self::connect( $body['tenant_id'] );
			return [ 'status' => 'connected', 'tenant_id' => $body['tenant_id'] ];
		}

		if ( 200 === $http && isset( $body['claim_token'] ) && is_string( $body['claim_token'] )
			&& preg_match( '/\A[a-f0-9]{64}\z/', $body['claim_token'] ) ) {
			$ttl = isset( $body['expires_in'] ) ? absint( $body['expires_in'] ) : DAY_IN_SECONDS;
			update_option( self::PENDING_OPTION, [
				'email'   => $email,
				'claim'   => $body['claim_token'],
				'expires' => time() + min( $ttl, DAY_IN_SECONDS ),
			], false );
			return [ 'status' => 'pending' ];
		}

		if ( 429 === $http ) {
			$code = 'limit';
		} elseif ( isset( $body['error'] ) && 'invalid_email' === $body['error'] ) {
			$code = 'email';
		} elseif ( isset( $body['error'] ) && 'mail_failed' === $body['error'] ) {
			$code = 'mail';
		} else {
			$code = 'register';
		}
		$message = isset( $body['message'] ) && is_string( $body['message'] ) ? sanitize_text_field( $body['message'] ) : '';
		return self::error( $code, $http >= 400 ? $http : 500, $message );
	}

	/**
	 * Registration still waiting for its confirmation, or null.
	 *
	 * @return array{email: string, claim: string, expires: int}|null
	 */
	public static function pending(): ?array {
		$pending = get_option( self::PENDING_OPTION );
		if ( ! is_array( $pending ) || empty( $pending['claim'] ) || empty( $pending['email'] ) ) {
			return null;
		}
		if ( (int) ( $pending['expires'] ?? 0 ) <= time() ) {
			delete_option( self::PENDING_OPTION );
			return null;
		}
		return [
			'email'   => (string) $pending['email'],
			'claim'   => (string) $pending['claim'],
			'expires' => (int) $pending['expires'],
		];
	}

	public static function cancel_pending(): void {
		delete_option( self::PENDING_OPTION );
	}

	/**
	 * Has the email been confirmed yet? Connects the site as soon as it has.
	 *
	 * @return string connected, pending, expired or unreachable.
	 */
	public static function poll_pending(): string {
		$pending = self::pending();
		if ( null === $pending ) {
			return '' !== SmartBot_WP::get_settings()['tenant_id'] ? 'connected' : 'expired';
		}

		$response = wp_remote_post( SMBOT_API_BASE . '/api/smartbot/register/status', [
			'timeout' => 10,
			'headers' => [ 'Content-Type' => 'application/json' ],
			'body'    => wp_json_encode( [ 'claim_token' => $pending['claim'] ] ),
		] );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return 'unreachable';
		}
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		$status = is_array( $body ) && isset( $body['status'] ) ? $body['status'] : '';

		if ( 'confirmed' === $status && isset( $body['tenant_id'] ) && self::is_valid_id_value( $body['tenant_id'] ) ) {
			self::connect( $body['tenant_id'] );
			return 'connected';
		}
		if ( 'expired' === $status ) {
			self::cancel_pending();
			return 'expired';
		}
		return 'pending';
	}

	/** Store a Tenant ID the service has just handed out or confirmed. */
	public static function connect( string $tenant_id ): void {
		self::forget_tenant( $tenant_id );
		$settings              = SmartBot_WP::get_settings();
		$settings['tenant_id'] = $tenant_id;
		update_option( SMBOT_OPTION_KEY, $settings );
		self::cancel_pending();
	}

	/** @param mixed $value */
	private static function is_valid_id_value( $value ): bool {
		return is_string( $value ) && self::is_tenant_format( $value );
	}

	/** @return array{status: string, code: string, message: string, http: int} */
	private static function error( string $code, int $http, string $message = '' ): array {
		return [
			'status'  => 'error',
			'code'    => $code,
			'message' => '' !== $message ? $message : self::error_text( $code ),
			'http'    => $http,
		];
	}

	public static function error_text( string $code ): string {
		$messages = [
			'email'       => __( 'Please enter a valid email address.', 'smartbot-ai-chatbot' ),
			'tenant'      => __( 'This Tenant ID is not known. Please check it in your SmartBot portal.', 'smartbot-ai-chatbot' ),
			'network'     => __( 'The SmartBot service cannot be reached right now. Please try again in a few minutes.', 'smartbot-ai-chatbot' ),
			'limit'       => __( 'Too many requests. Please check your inbox and spam folder, or try again in an hour.', 'smartbot-ai-chatbot' ),
			'mail'        => __( 'The confirmation email could not be sent. Please try again later.', 'smartbot-ai-chatbot' ),
			'expired'     => __( 'The confirmation link has expired. Please request a new one.', 'smartbot-ai-chatbot' ),
			'unconfirmed' => __( 'Your email address is not confirmed yet. Please click the link in our email first.', 'smartbot-ai-chatbot' ),
		];
		return $messages[ $code ] ?? __( 'The account could not be created. Please try again or paste an existing Tenant ID.', 'smartbot-ai-chatbot' );
	}
}
