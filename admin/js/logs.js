/* global sheetsync, jQuery */
( function( $ ) {
	'use strict';

// ── Sync Logs — client-side filter & search ───────────────────────────────
	function applyLogsClientFilter() {
	    const $wrap = $( '.sheetsync-logs-wrap' );
	    if ( ! $wrap.length ) {
	        return;
	    }
	    const statusFilter = $wrap.find( '.ss-logs-chip.is-active' ).data( 'log-filter' ) || 'all';
	    const query        = String( $( '#ss-logs-search' ).val() || '' ).toLowerCase().trim();
	    let visible        = 0;

	    $wrap.find( '#ss-logs-tbody tr.ss-log-row' ).each( function() {
	        const $row   = $( this );
	        const status = String( $row.data( 'log-status' ) || '' );
	        const search = String( $row.data( 'log-search' ) || '' );
	        let show     = true;

	        if ( statusFilter !== 'all' && status !== statusFilter ) {
	            show = false;
	        }
	        if ( show && query && search.indexOf( query ) < 0 ) {
	            show = false;
	        }

	        $row.toggle( show );
	        const $detail = $row.next( '.ss-log-detail-row' );
	        if ( $detail.length ) {
	            if ( ! show ) {
	                $detail.hide();
	            } else {
	                $detail.toggle( ! $detail.prop( 'hidden' ) );
	            }
	        }
	        if ( show ) {
	            ++visible;
	        }
	    } );

	    $( '#ss-logs-filter-empty' ).prop( 'hidden', visible > 0 );
	}

	$( document ).on( 'click', '.ss-logs-chip', function() {
	    $( '.ss-logs-chip' ).removeClass( 'is-active' );
	    $( this ).addClass( 'is-active' );
	    applyLogsClientFilter();
	} );

	$( document ).on( 'input', '#ss-logs-search', function() {
	    applyLogsClientFilter();
	} );

	$( document ).on( 'click', '.ss-log-expand-btn', function() {
	    const $btn   = $( this );
	    const target = $btn.attr( 'aria-controls' );
	    const $detail = target ? $( '#' + target ) : $();
	    if ( ! $detail.length ) {
	        return;
	    }
	    const expanded = $btn.attr( 'aria-expanded' ) === 'true';
	    $btn.attr( 'aria-expanded', expanded ? 'false' : 'true' );
	    $detail.prop( 'hidden', expanded );
	} );

}( jQuery ) );
