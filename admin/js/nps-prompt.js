/* global sheetsync, jQuery */
( function( $ ) {
	'use strict';

	// ── Phase 5: In-app NPS (after 7-day successful sync) ───────────────────
	function showNpsModal() {
		const i18n = sheetsync.i18n || {};
		let $modal = $( '#ss-nps-modal' );
		if ( ! $modal.length ) {
			let scoreBtns = '';
			for ( let s = 0; s <= 10; s++ ) {
				scoreBtns += '<button type="button" class="button ss-nps-score" data-score="' + s + '">' + s + '</button>';
			}
			$modal = $(
				'<div id="ss-nps-modal" class="ss-nps-modal" role="dialog" aria-modal="true" aria-labelledby="ss-nps-title" hidden>' +
				'<div class="ss-nps-backdrop"></div>' +
				'<div class="ss-nps-dialog sheetsync-card">' +
				'<button type="button" class="ss-nps-close" aria-label="' + ( i18n.sync_summary_close || 'Close' ) + '">&times;</button>' +
				'<h2 id="ss-nps-title">' + ( i18n.nps_title || 'How likely are you to recommend SheetSync?' ) + '</h2>' +
				'<p class="description">' + ( i18n.nps_subtitle || '' ) + '</p>' +
				'<div class="ss-nps-scores" role="group" aria-label="' + ( i18n.nps_title || '' ) + '">' + scoreBtns + '</div>' +
				'<textarea class="ss-nps-comment large-text" rows="3" placeholder="' + ( i18n.nps_comment_placeholder || '' ) + '"></textarea>' +
				'<p class="ss-nps-actions">' +
				'<button type="button" class="button button-primary ss-nps-submit" disabled>' + ( i18n.nps_submit || 'Send feedback' ) + '</button> ' +
				'<button type="button" class="button ss-nps-dismiss">' + ( i18n.nps_dismiss || 'Not now' ) + '</button>' +
				'</p></div></div>'
			);
			$( 'body' ).append( $modal );
			$modal.on( 'click', '.ss-nps-backdrop, .ss-nps-close, .ss-nps-dismiss', dismissNps );
			$modal.on( 'click', '.ss-nps-score', function() {
				$modal.find( '.ss-nps-score' ).removeClass( 'is-selected' );
				$( this ).addClass( 'is-selected' );
				$modal.data( 'score', parseInt( $( this ).data( 'score' ), 10 ) );
				$modal.find( '.ss-nps-submit' ).prop( 'disabled', false );
			} );
			$modal.on( 'click', '.ss-nps-submit', submitNps );
		}
		$modal.removeAttr( 'hidden' );
	}

	function dismissNps() {
		$( '#ss-nps-modal' ).attr( 'hidden', 'hidden' );
		$.post( sheetsync.ajax_url, { action: 'sheetsync_dismiss_nps', nonce: sheetsync.nonce } );
	}

	function submitNps() {
		const $modal = $( '#ss-nps-modal' );
		const score = parseInt( $modal.data( 'score' ), 10 );
		if ( isNaN( score ) || score < 0 || score > 10 ) {
			return;
		}
		const comment = $modal.find( '.ss-nps-comment' ).val() || '';
		$.post( sheetsync.ajax_url, {
			action  : 'sheetsync_submit_nps',
			nonce   : sheetsync.nonce,
			score   : score,
			comment : comment,
		} ).done( function() {
			$modal.find( 'h2' ).text( sheetsync.i18n.nps_thanks || 'Thank you!' );
			$modal.find( '.ss-nps-scores, .ss-nps-comment, .ss-nps-actions' ).remove();
			setTimeout( function() {
				$modal.attr( 'hidden', 'hidden' );
			}, 1800 );
		} );
	}

	if ( sheetsync.nps && sheetsync.nps.show ) {
		setTimeout( showNpsModal, 2500 );
	}
}( jQuery ) );
