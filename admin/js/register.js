/**
 * SmartBot: account creation from the admin area.
 *
 * Settings page: requests the account and shows the "check your inbox" state.
 * Settings page and wizard: while that state is visible, asks every few seconds
 * whether the email address has been confirmed, then moves on.
 *
 * Configuration (ajaxUrl, nonce, i18n strings) comes from wp_localize_script as
 * the global `smbotRegister`. Messages are only ever written with .text(), so a
 * server response can never inject markup.
 */
( function ( $ ) {
	var config = window.smbotRegister || {};
	var i18n = config.i18n || {};

	var POLL_INTERVAL = 5000;
	var MAX_POLLS = 180; // 15 minutes with the page in view.

	function showMessage( text, isError ) {
		$( '.smbot-message' ).toggleClass( 'smbot-message-error', !! isError ).text( text || '' );
	}

	function request( action, data ) {
		return $.post( config.ajaxUrl, $.extend( { action: action, _wpnonce: config.nonce }, data ) );
	}

	/** The server explains what went wrong, also with a 4xx or 5xx status. */
	function messageFrom( xhr ) {
		var body = xhr && xhr.responseJSON;
		return ( body && body.data && body.data.message ) || i18n.connError;
	}

	function goOn() {
		showMessage( i18n.connected );
		window.location.assign( $( '#smbot-waiting' ).data( 'next' ) || window.location.href );
	}

	function handleStatus( response, asked ) {
		var status = response && response.success && response.data ? response.data.status : '';
		if ( 'connected' === status ) {
			goOn();
			return true;
		}
		if ( 'expired' === status ) {
			showMessage( i18n.expired, true );
			return true;
		}
		if ( asked ) {
			showMessage( 'pending' === status ? i18n.unconfirmed : i18n.unreachable, true );
		}
		return false;
	}

	function startPolling() {
		var polls = 0;
		var timer = window.setInterval( function () {
			if ( document.hidden ) {
				return;
			}
			polls++;
			if ( polls > MAX_POLLS ) {
				window.clearInterval( timer );
				return;
			}
			request( 'smbot_poll' ).done( function ( response ) {
				if ( handleStatus( response, false ) ) {
					window.clearInterval( timer );
				}
			} );
		}, POLL_INTERVAL );
	}

	$( function () {
		var registerButton = $( '#smbot-register-btn' );
		var emailField = $( '#smbot-register-email' );

		function register() {
			var email = String( emailField.val() || '' ).trim();
			if ( ! /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test( email ) ) {
				showMessage( i18n.invalidEmail, true );
				return;
			}
			registerButton.prop( 'disabled', true ).text( i18n.registering );
			showMessage( '' );
			request( 'smbot_register', { email: email } )
				.done( function () {
					window.location.reload();
				} )
				.fail( function ( xhr ) {
					showMessage( messageFrom( xhr ), true );
					registerButton.prop( 'disabled', false ).text( i18n.buttonLabel );
				} );
		}

		registerButton.on( 'click', register );
		// The field sits inside the settings form: Enter must not save that form.
		emailField.on( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
				register();
			}
		} );

		$( '#smbot-check-btn' ).on( 'click', function () {
			var button = $( this ).prop( 'disabled', true );
			request( 'smbot_poll' )
				.done( function ( response ) {
					handleStatus( response, true );
				} )
				.fail( function ( xhr ) {
					showMessage( messageFrom( xhr ), true );
				} )
				.always( function () {
					button.prop( 'disabled', false );
				} );
		} );

		$( '#smbot-cancel-btn' ).on( 'click', function () {
			request( 'smbot_cancel' ).always( function () {
				window.location.reload();
			} );
		} );

		if ( $( '#smbot-waiting' ).length ) {
			startPolling();
		}
	} );
}( jQuery ) );
