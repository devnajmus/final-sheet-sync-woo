/* global sheetsync, jQuery, ssOrderWorkflowI18n */
( function( $ ) {
	'use strict';

	// ── Order Workflow Assistant — preset creation ─────────────────────────────
	var i18n = window.ssOrderWorkflowI18n || {};

	function esc( str ) {
		return $( '<div>' ).text( str || '' ).html();
	}

	function showResult( html, isError ) {
		var $box = $( '#ss_ow_preset_result' );
		$box.removeClass( 'is-error is-success' ).addClass( isError ? 'is-error' : 'is-success' ).html( html ).prop( 'hidden', false );
	}

	$( document ).on( 'click', '.ss-ow-apply-preset', function() {
		var $btn = $( this );
		var preset = $btn.data( 'preset' );
		var spreadsheetId = $.trim( $( '#ss_ow_spreadsheet_id' ).val() );

		if ( ! spreadsheetId ) {
			showResult( '&#10060; ' + esc( i18n.spreadsheetRequired || 'Spreadsheet ID is required.' ), true );
			$( '#ss_ow_spreadsheet_id' ).focus();
			return;
		}

		$btn.prop( 'disabled', true );
		showResult( '<span class="dashicons dashicons-update ss-spin"></span> ' + esc( i18n.creating || 'Creating connections…' ), false );

		$.post( sheetsync.ajax_url, {
			action: 'sheetsync_create_order_workflow_preset',
			nonce: sheetsync.nonce,
			preset_id: preset,
			spreadsheet_id: spreadsheetId,
		} )
			.done( function( r ) {
				$btn.prop( 'disabled', false );
				if ( ! r.success ) {
					showResult( '&#10060; ' + esc( ( r.data && r.data.message ) || i18n.failed || 'Could not create connections.' ), true );
					return;
				}

				var html = '&#9989; ' + esc( r.data.message || i18n.done || 'Done.' );
				if ( r.data.connections && r.data.connections.length ) {
					html += '<ul class="ss-ow-created-list">';
					r.data.connections.forEach( function( row ) {
						var statusLabel = row.status === 'created'
							? ( i18n.created || 'Created' )
							: ( i18n.existing || 'Already exists' );
						html += '<li><a href="' + esc( row.edit_url ) + '">' + esc( row.name || ( '#' + row.id ) ) + '</a> — ' + esc( statusLabel ) + '</li>';
					} );
					html += '</ul>';
				}
				showResult( html, false );

				if ( r.data.created && r.data.created.length && r.data.connections && r.data.connections[0].edit_url ) {
					setTimeout( function() {
						window.location.reload();
					}, 1800 );
				}
			} )
			.fail( function() {
				$btn.prop( 'disabled', false );
				showResult( '&#10060; ' + esc( i18n.requestFailed || 'Request failed.' ), true );
			} );
	} );

}( jQuery ) );
