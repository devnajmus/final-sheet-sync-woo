/* global sheetsync, jQuery */
( function( $ ) {
	'use strict';

	// Unified automatic sync toggle (AJAX)
	$( document ).on( 'change', '.ss-automatic-sync-toggle', function() {
		const $toggle = $( this );
		const connId  = $toggle.data( 'connection-id' );
		const enabled = $toggle.is( ':checked' );
		const $card   = $toggle.closest( '.ss-automatic-sync-unified-card' );
		const $saving = $card.find( '.ss-automatic-sync-saving' );
		const $status = $card.find( '.ss-automatic-sync-status' ).first();
		const $hint   = $card.find( '.ss-automatic-sync-off-hint' );
		const $setup  = $( '.ss-realtime-setup-panel' );

		$toggle.prop( 'disabled', true );
		$saving.removeAttr( 'hidden' );

		$.post( sheetsync.ajax_url, {
			action        : 'sheetsync_toggle_automatic_sync',
			nonce         : sheetsync.nonce,
			connection_id : connId,
			enabled       : enabled ? 1 : 0,
		} )
		.done( function( res ) {
			if ( res.success ) {
				const lines = ( res.data && res.data.status ) ? res.data.status : [];
				$status.empty();
				if ( lines.length ) {
					lines.forEach( function( line ) {
						$status.append( $( '<li>' ).text( line ) );
					} );
					$status.removeAttr( 'hidden' );
					$hint.attr( 'hidden', 'hidden' );
				} else {
					$status.attr( 'hidden', 'hidden' );
					$hint.removeAttr( 'hidden' );
				}
				$setup.toggle( enabled );
			} else {
				$toggle.prop( 'checked', ! enabled );
				window.alert( ( res.data && res.data.message ) ? res.data.message : ( sheetsync.i18n.automatic_sync_error || 'Could not update automatic sync.' ) );
			}
		} )
		.fail( function() {
			$toggle.prop( 'checked', ! enabled );
			window.alert( sheetsync.i18n.automatic_sync_error || 'Could not update automatic sync.' );
		} )
		.always( function() {
			$toggle.prop( 'disabled', false );
			$saving.attr( 'hidden', 'hidden' );
		} );
	} );

}( jQuery ) );
