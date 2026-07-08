/* global sheetsync, jQuery */
( function( $ ) {
	'use strict';

	// FIX Minor: text content here is escaped via $('<span>').text().html(), but the href
	// right next to it wasn't — defense-in-depth consistency fix.
	function escAttr( str ) {
		return String( str === null || str === undefined ? '' : str )
			.replace( /&/g, '&amp;' )
			.replace( /"/g, '&quot;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' );
	}

	function ssRenderMatchFindings( findings ) {
		if ( ! findings || ! findings.length ) {
			return '<p class="description">' + ( sheetsync.i18n.diag_no_issues || 'No issues found.' ) + '</p>';
		}
		let html = '<ul class="ss-match-diag-findings-list">';
		findings.forEach( function( item ) {
			const sev  = item.severity || 'info';
			const icon = sev === 'error' ? '❌' : ( sev === 'warn' ? '⚠️' : ( sev === 'ok' ? '✅' : 'ℹ️' ) );
			const row  = parseInt( item.row, 10 ) > 0
				? ' <em>(' + ( sheetsync.i18n.row_label || 'Row' ) + ' ' + item.row + ')</em>'
				: '';
			let link = '';
			if ( item.action_url && item.action_label ) {
				link = ' <a href="' + escAttr( item.action_url ) + '">' + $( '<span>' ).text( item.action_label ).html() + '</a>';
			}
			const cat = item.category || '';
			const catLabel = cat.charAt( 0 ).toUpperCase() + cat.slice( 1 );
			html += '<li class="ss-match-diag-finding ss-match-diag-' + sev + '">' + icon + ' ' +
				'<span class="ss-match-diag-cat">[' + $( '<span>' ).text( catLabel ).html() + ']</span> ' +
				$( '<span>' ).text( item.message || '' ).html() + row + link + '</li>';
		} );
		html += '</ul>';
		return html;
	}

	function ssUpdateMatchDiagnostics( data ) {
		const score = data.score || 'healthy';
		const links = data.links || {};
		const identity = data.identity || {};
		const $banner = $( '#ss-match-diag-score-banner' );
		$banner.removeClass( 'ss-match-diag-score-healthy ss-match-diag-score-attention ss-match-diag-score-critical' )
			.addClass( 'ss-match-diag-score-' + score );
		if ( score === 'healthy' ) {
			$banner.text( sheetsync.i18n.diag_score_healthy || 'Matching looks healthy for this connection.' );
		} else if ( score === 'attention' ) {
			$banner.text( sheetsync.i18n.diag_score_attention || 'Some matching issues need attention before large syncs.' );
		} else {
			$banner.text( sheetsync.i18n.diag_score_critical || 'Critical matching issues — fix identity mapping before syncing.' );
		}

		$( '#ss-match-diag-stats .ss-match-diag-stat' ).eq( 0 ).find( '.ss-match-diag-stat-value' ).text( links.mapped_rows || 0 );
		$( '#ss-match-diag-stats .ss-match-diag-stat' ).eq( 1 ).find( '.ss-match-diag-stat-value' ).text( links.orphaned_maps || 0 );
		$( '#ss-match-diag-stats .ss-match-diag-stat' ).eq( 2 ).find( '.ss-match-diag-stat-value' ).text( links.open_conflicts || 0 );
		$( '#ss-match-diag-stats .ss-match-diag-stat' ).eq( 3 ).find( '.ss-match-diag-stat-value' ).text( links.unlinked_wc_estimate || 0 );

		$( '.ss-match-diag-identity-table tbody tr' ).eq( 0 ).find( 'td' ).last().text( identity.sku_column || '—' );
		$( '.ss-match-diag-identity-table tbody tr' ).eq( 1 ).find( 'td' ).last().text( identity.product_id_column || '—' );

		$( '#ss-match-diag-findings' ).html( ssRenderMatchFindings( data.findings || [] ) );
	}

	$( document ).on( 'click', '.ss-run-match-diagnostics-btn', function( e ) {
		e.preventDefault();
		const $btn      = $( this );
		const connId    = $btn.data( 'connection-id' );
		const scanSheet = String( $btn.data( 'scan-sheet' ) || '0' );
		const $status   = $( '.ss-match-diag-status' );
		const orig      = $btn.html();

		$btn.prop( 'disabled', true ).html(
			'<span class="dashicons dashicons-update ss-spin"></span> ' + ( sheetsync.i18n.diag_running || 'Running…' )
		);
		$status.text( sheetsync.i18n.diag_running || 'Running diagnostics…' );

		$.post( sheetsync.ajax_url, {
			action        : 'sheetsync_run_match_diagnostics',
			nonce         : sheetsync.nonce,
			connection_id : connId,
			scan_sheet    : scanSheet,
		} )
			.done( function( response ) {
				if ( ! response.success || ! response.data ) {
					$status.text( response.data && response.data.message ? response.data.message : ( sheetsync.i18n.diag_failed || 'Diagnostics failed.' ) );
					return;
				}
				ssUpdateMatchDiagnostics( response.data );
				$status.text( sheetsync.i18n.diag_done || 'Diagnostics updated.' );
			} )
			.fail( function() {
				$status.text( sheetsync.i18n.diag_failed || 'Request failed.' );
			} )
			.always( function() {
				$btn.prop( 'disabled', false ).html( orig );
			} );
	} );
}( jQuery ) );
