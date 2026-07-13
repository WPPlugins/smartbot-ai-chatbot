/**
 * SmartBot — one-click registration from the settings page.
 *
 * Configuration (ajaxUrl, nonce, i18n strings) is provided via
 * wp_localize_script as the global `smbotRegister`. No inline/heredoc
 * scripting — WordPress.org compliant.
 *
 * All status messages are rendered with jQuery .text() (never .html() on
 * server-sourced strings) so a server response can never inject markup.
 */
( function ( $ ) {
	var i18n = ( window.smbotRegister && smbotRegister.i18n ) || {};

	function t( key, fallback ) {
		return i18n[ key ] || fallback;
	}

	function showMsg( color, text ) {
		$( '#smbot-register-msg' ).empty().append(
			$( '<span>' ).css( 'color', color ).text( text )
		);
	}

	$( function () {
		$( '#smbot-register-btn' ).on( 'click', function ( e ) {
			e.preventDefault();

			var btn = $( this );
			var email = $( '#smbot-register-email' ).val().trim();

			if ( ! /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test( email ) ) {
				showMsg( '#d63638', t( 'invalidEmail', 'Please enter a valid email address.' ) );
				return;
			}

			btn.prop( 'disabled', true ).text( t( 'registering', 'Registering...' ) );
			$( '#smbot-register-msg' ).empty();

			$.post( smbotRegister.ajaxUrl, {
				action: 'smbot_register',
				_wpnonce: smbotRegister.nonce,
				email: email
			}, function ( res ) {
				if ( res.success && res.data && res.data.tenant_id ) {
					$( 'input[name="smbot_settings[tenant_id]"]' ).val( res.data.tenant_id );
					var msg = res.data.created
						? t( 'created', 'Account created! Tenant ID filled in — click Save Changes.' )
						: t( 'existing', 'Existing account found! Tenant ID filled in — click Save Changes.' );
					showMsg( '#00a32a', msg );
					$( '#smbot-register-form' ).slideUp( 300 );
				} else {
					var errMsg = ( res.data && res.data.message ) ? res.data.message : t( 'failed', 'Registration failed.' );
					showMsg( '#d63638', errMsg );
					btn.prop( 'disabled', false ).text( t( 'buttonLabel', 'Create Free Account' ) );
				}
			} ).fail( function () {
				showMsg( '#d63638', t( 'connError', 'Connection error. Try again.' ) );
				btn.prop( 'disabled', false ).text( t( 'buttonLabel', 'Create Free Account' ) );
			} );
		} );
	} );
}( jQuery ) );
