/* global sheetsync, jQuery */
( function( $ ) {
	'use strict';

	$( document ).on( 'click', '.ss-send-report-email-btn', function() {
		const $btn = $( this );
		const $out = $btn.siblings( '.ss-send-report-result' );
		const i18n = ( sheetsync && sheetsync.i18n ) ? sheetsync.i18n : {};

		$btn.prop( 'disabled', true );
		$out.text( i18n.email_report_sending || 'Sending…' );

		$.post( sheetsync.ajax_url, {
			action : 'sheetsync_send_email_report',
			nonce  : sheetsync.nonce,
			period : $btn.data( 'period' ) || 'daily',
		} )
			.done( function( res ) {
				if ( res.success ) {
					$out.css( 'color', '#065f46' ).text( res.data.message || i18n.email_report_sent );
				} else {
					$out.css( 'color', '#991b1b' ).text(
						( res.data && res.data.message ) ? res.data.message : ( i18n.email_report_error || 'Failed' )
					);
				}
			} )
			.fail( function() {
				$out.css( 'color', '#991b1b' ).text( i18n.email_report_error || 'Failed' );
			} )
			.always( function() {
				$btn.prop( 'disabled', false );
			} );
	} );
}( jQuery ) );
