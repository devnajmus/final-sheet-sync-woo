/* global sheetsync, jQuery */
( function( $ ) {
    'use strict';

    function syncFeedbackAnchor( $btn ) {
        const $actions = $btn.closest( '.ss-sync-actions' );
        if ( $actions.length ) {
            return $actions;
        }
        const $card = $btn.closest( '.sheetsync-card' );
        return $card.length ? $card : $btn;
    }
const ssConflictDiffState = {
        connectionId: 0,
        mapId: 0,
        rowSelector: '',
    };

    function ssConflictI18n( key, fallback ) {
        return ( sheetsync.i18n && sheetsync.i18n[ key ] ) ? sheetsync.i18n[ key ] : fallback;
    }

    function ssEscHtml( value ) {
        return $( '<span>' ).text( value || '' ).html();
    }

    function closeConflictDiffModal() {
        const $modal = $( '#ss-conflict-diff-modal' );
        $modal.prop( 'hidden', true ).attr( 'aria-hidden', 'true' ).removeClass( 'is-open' );
        $( 'body' ).removeClass( 'ss-conflict-diff-open' );
        ssConflictDiffState.connectionId = 0;
        ssConflictDiffState.mapId = 0;
        ssConflictDiffState.rowSelector = '';
    }

    function renderConflictDiff( data ) {
        const i18n = sheetsync.i18n || {};
        const showMerge = !!data.show_merge;
        let html = '<div class="ss-conflict-diff-meta">';
        if ( data.queued_at ) {
            html += '<span>' + ssEscHtml( data.queued_at ) + '</span>';
        }
        if ( data.edit_product_url ) {
            html += ' · <a href="' + ssEscHtml( data.edit_product_url ) + '" target="_blank" rel="noopener">' + ssEscHtml( i18n.conflict_edit_product || 'Edit product in WooCommerce' ) + '</a>';
        }
        if ( data.sheet_url ) {
            html += ' · <a href="' + ssEscHtml( data.sheet_url ) + '" target="_blank" rel="noopener">' + ssEscHtml( i18n.conflict_open_sheet || 'Open spreadsheet' ) + '</a>';
        }
        html += '</div>';

        html += '<table class="widefat striped ss-conflict-diff-table"><thead><tr>';
        html += '<th>' + ssEscHtml( i18n.conflict_field || 'Field' ) + '</th>';
        html += '<th>' + ssEscHtml( i18n.conflict_sheet || 'Google Sheet' ) + '</th>';
        html += '<th>' + ssEscHtml( i18n.conflict_wc || 'WooCommerce' ) + '</th>';
        if ( showMerge ) {
            html += '<th>' + ssEscHtml( i18n.conflict_merge || 'Auto-merge preview' ) + '</th>';
            html += '<th>' + ssEscHtml( i18n.conflict_policy || 'Policy' ) + '</th>';
        }
        html += '</tr></thead><tbody>';

        ( data.fields || [] ).forEach( function( field ) {
            html += '<tr class="ss-conflict-diff-row">';
            html += '<th scope="row">' + ssEscHtml( field.label || field.key ) + '</th>';
            html += '<td class="ss-conflict-diff-sheet">' + ssEscHtml( field.sheet_value ) + '</td>';
            html += '<td class="ss-conflict-diff-wc">' + ssEscHtml( field.wc_value ) + '</td>';
            if ( showMerge ) {
                html += '<td class="ss-conflict-diff-merge">' + ssEscHtml( field.merge_value ) + '</td>';
                html += '<td class="ss-conflict-diff-policy"><span class="ss-conflict-policy-pill">' + ssEscHtml( field.policy_label || field.policy || '' ) + '</span></td>';
            }
            html += '</tr>';
        } );

        html += '</tbody></table>';

        $( '#ss-conflict-diff-content' ).html( html ).prop( 'hidden', false );
        $( '#ss-conflict-diff-footer-note' ).text(
            showMerge
                ? ( i18n.conflict_merge_note || '' )
                : ( i18n.conflict_queue_note || '' )
        );
        $( '#ss-conflict-diff-footer' ).prop( 'hidden', false );
    }

    function openConflictDiffModal( connectionId, mapId, $sourceRow ) {
        const $modal = $( '#ss-conflict-diff-modal' );
        if ( ! $modal.length || ! connectionId || ! mapId ) {
            return;
        }

        ssConflictDiffState.connectionId = connectionId;
        ssConflictDiffState.mapId = mapId;
        ssConflictDiffState.rowSelector = $sourceRow && $sourceRow.length ? $sourceRow : null;

        $( '#ss-conflict-diff-loading' ).prop( 'hidden', false );
        $( '#ss-conflict-diff-content' ).prop( 'hidden', true ).empty();
        $( '#ss-conflict-diff-error' ).prop( 'hidden', true ).empty();
        $( '#ss-conflict-diff-footer' ).prop( 'hidden', true );
        $( '#ss-conflict-diff-subtitle' ).text( '' );

        $modal.prop( 'hidden', false ).attr( 'aria-hidden', 'false' ).addClass( 'is-open' );
        $( 'body' ).addClass( 'ss-conflict-diff-open' );

        $.post( sheetsync.ajax_url, {
            action: 'sheetsync_get_conflict_diff',
            nonce: sheetsync.nonce,
            connection_id: connectionId,
            map_id: mapId,
        } )
        .done( function( response ) {
            $( '#ss-conflict-diff-loading' ).prop( 'hidden', true );
            if ( ! response.success || ! response.data ) {
                const msg = response.data && response.data.message
                    ? response.data.message
                    : ssConflictI18n( 'conflict_diff_failed', 'Could not load conflict details.' );
                $( '#ss-conflict-diff-error' ).text( msg ).prop( 'hidden', false );
                return;
            }

            const data = response.data;
            const subtitleParts = [];
            if ( data.product_label ) {
                subtitleParts.push( data.product_label );
            }
            if ( data.connection_name ) {
                subtitleParts.push( data.connection_name );
            }
            if ( data.sheet_row ) {
                subtitleParts.push( 'Row ' + data.sheet_row );
            }
            $( '#ss-conflict-diff-subtitle' ).text( subtitleParts.join( ' · ' ) );
            renderConflictDiff( data );
        } )
        .fail( function() {
            $( '#ss-conflict-diff-loading' ).prop( 'hidden', true );
            $( '#ss-conflict-diff-error' ).text(
                ssConflictI18n( 'conflict_diff_failed', 'Could not load conflict details.' )
            ).prop( 'hidden', false );
        } );
    }

    $( document ).on( 'click', '.ss-conflict-review', function( e ) {
        e.preventDefault();
        const $btn = $( this );
        const $row = $btn.closest( 'tr' );
        const connId = parseInt( $btn.data( 'connection-id' ) || $row.data( 'connection-id' ) || $( '#ss-conflicts-panel' ).data( 'connection-id' ), 10 );
        const mapId = parseInt( $btn.data( 'map-id' ) || $row.data( 'map-id' ), 10 );
        openConflictDiffModal( connId, mapId, $row );
    } );

    $( document ).on( 'click', '[data-ss-conflict-diff-close]', function( e ) {
        e.preventDefault();
        closeConflictDiffModal();
    } );

    $( document ).on( 'keydown', function( e ) {
        if ( e.key === 'Escape' && $( '#ss-conflict-diff-modal' ).hasClass( 'is-open' ) ) {
            closeConflictDiffModal();
        }
    } );

    function removeConflictRow( $row ) {
        if ( ! $row || ! $row.length ) {
            return;
        }
        $row.fadeOut( 200, function() {
            $( this ).remove();
            if ( ! $( '#ss-conflicts-panel tbody tr' ).length ) {
                $( '#ss-conflicts-panel' ).remove();
            }
            if ( ! $( '.ss-conflicts-inbox-table tbody tr' ).length ) {
                $( '#ss-conflicts-inbox-table' ).hide();
                $( '#ss-conflicts-inbox-empty' ).prop( 'hidden', false );
            }
        } );
    }

    $( document ).on( 'click', '.ss-resolve-conflict', function( e ) {
        e.preventDefault();
        const $btn   = $( this );
        const $modal = $( '#ss-conflict-diff-modal' );
        const inModal = $modal.hasClass( 'is-open' ) && $btn.closest( '#ss-conflict-diff-modal' ).length;
        const $row   = inModal && ssConflictDiffState.rowSelector
            ? ssConflictDiffState.rowSelector
            : $btn.closest( 'tr' );
        const $panel = $btn.closest( '#ss-conflicts-panel' );
        const connId = inModal && ssConflictDiffState.connectionId
            ? ssConflictDiffState.connectionId
            : parseInt( $btn.data( 'connection-id' ) || $row.data( 'connection-id' ) || $panel.data( 'connection-id' ), 10 );
        const mapId  = inModal && ssConflictDiffState.mapId
            ? ssConflictDiffState.mapId
            : parseInt( $btn.data( 'map-id' ) || $row.data( 'map-id' ), 10 );
        const resolution = $btn.data( 'resolution' );

        if ( ! connId || ! mapId || ! resolution ) {
            return;
        }

        $btn.prop( 'disabled', true );

        $.post( sheetsync.ajax_url, {
            action        : 'sheetsync_resolve_conflict',
            nonce         : sheetsync.nonce,
            connection_id : connId,
            map_id        : mapId,
            resolution    : resolution,
        } )
        .done( function( response ) {
            if ( response.success ) {
                const msg = response.data && response.data.message ? response.data.message : 'OK';
                if ( inModal ) {
                    closeConflictDiffModal();
                }
                removeConflictRow( $row );
                if ( msg ) {
                    const $anchor = inModal ? $( '.sheetsync-wrap .sheetsync-card' ).first() : syncFeedbackAnchor( $btn );
                    $anchor.after(
                        '<div class="ss-sync-toast ss-toast-success">' + $( '<span>' ).text( msg ).html() + '</div>'
                    );
                }
            } else {
                window.alert( response.data && response.data.message ? response.data.message : 'Error' );
                $btn.prop( 'disabled', false );
            }
        } )
        .fail( function() {
            window.alert( 'Request failed.' );
            $btn.prop( 'disabled', false );
        } );
    } );

    function ssConflictTables() {
        return $( '.ss-conflicts-inbox-table, #ss-conflicts-panel .ss-conflicts-table' );
    }

    function ssUpdateConflictSelectionUi() {
        const $tables = ssConflictTables();
        const $rows = $tables.find( 'tbody tr' );
        const $checked = $rows.find( '.ss-conflict-select:checked' );
        const totalOnPage = $rows.length;
        const selected = $checked.length;

        $( '#ss-conflicts-selected-count' ).text(
            selected > 0
                ? ssConflictI18n( 'conflict_bulk_selected', selected + ' selected' ).replace( '%d', String( selected ) )
                : ''
        );

        const $selectAll = $( '#ss-conflicts-select-all, .ss-conflicts-select-all' );
        $selectAll.prop( 'checked', totalOnPage > 0 && selected === totalOnPage );
        $selectAll.prop( 'indeterminate', selected > 0 && selected < totalOnPage );
    }

    function ssCollectSelectedConflicts() {
        const items = [];
        ssConflictTables().find( 'tbody tr' ).each( function() {
            const $row = $( this );
            const $cb = $row.find( '.ss-conflict-select' );
            if ( ! $cb.is( ':checked' ) ) {
                return;
            }
            items.push( {
                mapId: parseInt( $row.data( 'map-id' ) || $cb.val(), 10 ),
                connectionId: parseInt( $row.data( 'connection-id' ) || $( '#ss-conflicts-bulk-bar' ).data( 'connection-id' ) || 0, 10 ),
                $row: $row,
            } );
        } );
        return items.filter( function( item ) {
            return item.mapId > 0;
        } );
    }

    function ssSetBulkProgress( text, show ) {
        const $bar = $( '#ss-conflicts-bulk-progress' );
        if ( ! $bar.length ) {
            return;
        }
        $( '#ss-conflicts-bulk-progress-text' ).text( text || '' );
        $bar.prop( 'hidden', ! show );
    }

    function ssToggleBulkControls( disabled ) {
        $( '#ss-conflicts-bulk-bar' ).find( 'button, select, input' ).prop( 'disabled', !! disabled );
        ssConflictTables().find( '.ss-conflict-select, .ss-conflict-review, .ss-resolve-conflict' ).prop( 'disabled', !! disabled );
    }

    function ssRemoveConflictRows( $rows ) {
        if ( ! $rows || ! $rows.length ) {
            return;
        }
        $rows.fadeOut( 200, function() {
            $( this ).remove();
            ssUpdateConflictSelectionUi();
            if ( ! $( '#ss-conflicts-panel tbody tr' ).length ) {
                $( '#ss-conflicts-panel' ).remove();
            }
            if ( ! $( '.ss-conflicts-inbox-table tbody tr' ).length ) {
                $( '#ss-conflicts-inbox-table' ).hide();
                $( '#ss-conflicts-inbox-empty' ).prop( 'hidden', false );
                $( '#ss-conflicts-bulk-bar' ).hide();
            }
        } );
    }

    function ssRunBulkConflictBatch( options ) {
        const resolution = options.resolution;
        const connectionId = parseInt( options.connectionId || 0, 10 );
        const mapIds = options.mapIds || [];
        const batchSize = parseInt( options.batchSize || 25, 10 );
        const totals = options.totals || { resolved: 0, failed: 0 };

        return $.post( sheetsync.ajax_url, {
            action: 'sheetsync_bulk_resolve_conflicts',
            nonce: sheetsync.nonce,
            resolution: resolution,
            connection_id: connectionId,
            batch_size: batchSize,
            map_ids: mapIds,
        } ).then( function( response ) {
            if ( ! response.success || ! response.data ) {
                const msg = response.data && response.data.message
                    ? response.data.message
                    : ssConflictI18n( 'conflict_bulk_failed', 'Bulk resolve failed.' );
                return $.Deferred().reject( msg ).promise();
            }

            const data = response.data;
            totals.resolved += parseInt( data.resolved || 0, 10 );
            totals.failed += parseInt( data.failed || 0, 10 );

            if ( mapIds.length ) {
                mapIds.forEach( function( mapId ) {
                    ssConflictTables().find( 'tr[data-map-id="' + mapId + '"]' ).remove();
                } );
                ssUpdateConflictSelectionUi();
                if ( ! $( '.ss-conflicts-inbox-table tbody tr' ).length ) {
                    $( '#ss-conflicts-inbox-table' ).hide();
                    $( '#ss-conflicts-inbox-empty' ).prop( 'hidden', false );
                    $( '#ss-conflicts-bulk-bar' ).hide();
                }
            }

            const remaining = parseInt( data.remaining || 0, 10 );
            ssSetBulkProgress(
                ssConflictI18n( 'conflict_bulk_progress', 'Resolved %1$d (%2$d failed). %3$d remaining…' )
                    .replace( '%1$d', String( totals.resolved ) )
                    .replace( '%2$d', String( totals.failed ) )
                    .replace( '%3$d', String( remaining ) ),
                true
            );

            if ( remaining > 0 && ( parseInt( data.resolved || 0, 10 ) > 0 || mapIds.length === 0 ) ) {
                return ssRunBulkConflictBatch( {
                    resolution: resolution,
                    connectionId: connectionId,
                    mapIds: [],
                    batchSize: batchSize,
                    totals: totals,
                } );
            }

            return totals;
        } );
    }

    function ssBulkResolveConflicts( resolution, mapIds, connectionId ) {
        ssToggleBulkControls( true );
        ssSetBulkProgress( ssConflictI18n( 'conflict_diff_loading', 'Loading…' ), true );

        ssRunBulkConflictBatch( {
            resolution: resolution,
            connectionId: connectionId,
            mapIds: mapIds,
            batchSize: 25,
            totals: { resolved: 0, failed: 0 },
        } )
        .done( function( totals ) {
            ssSetBulkProgress(
                ssConflictI18n( 'conflict_bulk_done', 'Bulk resolve complete.' )
                    .replace( '%1$d', String( totals.resolved ) )
                    .replace( '%2$d', String( totals.failed ) ),
                true
            );
            const $anchor = $( '.sheetsync-wrap .sheetsync-card' ).first();
            $anchor.after(
                '<div class="ss-sync-toast ss-toast-success">' +
                ssEscHtml(
                    ssConflictI18n( 'conflict_bulk_done', 'Bulk resolve complete.' )
                        .replace( '%1$d', String( totals.resolved ) )
                        .replace( '%2$d', String( totals.failed ) )
                ) +
                '</div>'
            );
            window.setTimeout( function() {
                if ( mapIds.length ) {
                    window.location.reload();
                    return;
                }
                window.location.reload();
            }, 800 );
        } )
        .fail( function( message ) {
            window.alert( message || ssConflictI18n( 'conflict_bulk_failed', 'Bulk resolve failed.' ) );
            ssSetBulkProgress( '', false );
            ssToggleBulkControls( false );
        } );
    }

    $( document ).on( 'change', '.ss-conflict-select, #ss-conflicts-select-all, .ss-conflicts-select-all', function() {
        const $target = $( this );
        if ( $target.is( '#ss-conflicts-select-all, .ss-conflicts-select-all' ) ) {
            const checked = $target.is( ':checked' );
            ssConflictTables().find( '.ss-conflict-select' ).prop( 'checked', checked );
        }
        ssUpdateConflictSelectionUi();
    } );

    $( document ).on( 'click', '#ss-conflicts-bulk-apply', function( e ) {
        e.preventDefault();
        const resolution = String( $( '#ss-conflicts-bulk-action' ).val() || '' );
        if ( ! resolution ) {
            window.alert( ssConflictI18n( 'conflict_bulk_pick', 'Choose a bulk action.' ) );
            return;
        }
        const selected = ssCollectSelectedConflicts();
        if ( ! selected.length ) {
            window.alert( ssConflictI18n( 'conflict_bulk_none', 'Select at least one conflict.' ) );
            return;
        }
        const connectionId = parseInt( $( '#ss-conflicts-bulk-bar' ).data( 'connection-id' ) || 0, 10 );
        const mapIds = selected.map( function( item ) {
            return item.mapId;
        } );
        ssBulkResolveConflicts( resolution, mapIds, connectionId );
    } );

    $( document ).on( 'click', '.ss-conflicts-resolve-all', function( e ) {
        e.preventDefault();
        const resolution = String( $( this ).data( 'resolution' ) || '' );
        const total = parseInt( $( '#ss-conflicts-bulk-bar' ).data( 'total' ) || 0, 10 );
        const connectionId = parseInt( $( '#ss-conflicts-bulk-bar' ).data( 'connection-id' ) || 0, 10 );
        const confirmMsg = ssConflictI18n(
            'conflict_bulk_confirm_all',
            'Resolve all conflicts using this action?'
        ).replace( '%d', String( total || ssConflictTables().find( 'tbody tr' ).length ) );
        if ( ! window.confirm( confirmMsg ) ) {
            return;
        }
        ssBulkResolveConflicts( resolution, [], connectionId );
    } );

    
// ── Spin animation for dashicons ──────────────────────────────────────────
    const spinStyle = document.createElement( 'style' );
    spinStyle.textContent = '.ss-spin { animation: ss-rotate 1s linear infinite; }' +
                            '@keyframes ss-rotate { to { transform: rotate(360deg); } }';
    document.head.appendChild( spinStyle );

    
}( jQuery ) );
