/* global sheetsync, jQuery */
( function( $ ) {
    'use strict';

// ── Manual Sync ────────────────────────────────────────────────────────────
    const jobWatchers = {};

    // FIX Minor: every text node built in this file goes through $('<span>').text().html(),
    // but href attribute values built from AJAX-response URL fields never did — a systemic
    // gap. These URLs are normally server-constructed admin/internal links, so exploitability
    // is low, but escape them the same way for defense-in-depth.
    function escAttr( str ) {
        return String( str === null || str === undefined ? '' : str )
            .replace( /&/g, '&amp;' )
            .replace( /"/g, '&quot;' )
            .replace( /</g, '&lt;' )
            .replace( />/g, '&gt;' );
    }

    function isServerBusyMessage( msg ) {
        if ( ! msg ) {
            return false;
        }
        return /503|service unavailable|timeout|connection pause|max execution|memory limit/i.test( String( msg ) );
    }

    function logsUrlForConnection( connId ) {
        const base = sheetsync.logs_url || '';
        if ( ! base ) {
            return '';
        }
        if ( ! connId ) {
            return base;
        }
        return base + ( base.indexOf( '?' ) >= 0 ? '&' : '?' ) + 'connection_id=' + encodeURIComponent( connId );
    }

    function conflictsUrl() {
        return sheetsync.conflicts_url || '';
    }

    function dispatchSyncFinished( detail ) {
        $( document ).trigger( 'sheetsync:sync-finished', [ detail || {} ] );
    }

    function showSyncSummaryModal( summary ) {
        summary = summary || {};
        const processed = parseInt( summary.processed, 10 ) || 0;
        const skipped   = parseInt( summary.skipped, 10 ) || 0;
        const errors    = parseInt( summary.errors, 10 ) || 0;
        const partial   = !! summary.partial;
        const failed    = !! summary.failed;
        const connId    = summary.connectionId || 0;
        const i18n      = sheetsync.i18n || {};

        let $modal = $( '#ss-sync-summary-modal' );
        if ( ! $modal.length ) {
            $modal = $(
                '<div id="ss-sync-summary-modal" class="ss-sync-summary-modal" role="dialog" aria-modal="true" aria-labelledby="ss-sync-summary-title" hidden>' +
                '<div class="ss-sync-summary-backdrop"></div>' +
                '<div class="ss-sync-summary-dialog sheetsync-card">' +
                '<button type="button" class="ss-sync-summary-close" aria-label="' + ( i18n.sync_summary_close || 'Close' ) + '">&times;</button>' +
                '<div class="ss-sync-summary-body"></div>' +
                '</div></div>'
            );
            $( 'body' ).append( $modal );
            $modal.on( 'click', '.ss-sync-summary-backdrop, .ss-sync-summary-close, .ss-sync-summary-dismiss', function() {
                $modal.attr( 'hidden', true );
            } );
        }

        let title = i18n.sync_summary_done || 'Sync complete';
        if ( failed ) {
            title = i18n.sync_summary_failed || 'Sync did not finish';
        } else if ( partial || errors > 0 ) {
            title = i18n.sync_summary_partial || 'Sync finished with issues';
        }

        let body = '<h2 id="ss-sync-summary-title">' + $( '<span>' ).text( title ).html() + '</h2>';
        if ( summary.userMessage ) {
            body += '<p class="description ss-sync-summary-message">' + $( '<span>' ).text( summary.userMessage ).html() + '</p>';
        }
        body += '<div class="ss-sync-summary-stats">' +
            '<div class="ss-sync-summary-stat"><span class="ss-sync-summary-stat-val">' + processed + '</span>' +
            '<span class="ss-sync-summary-stat-label">' + ( i18n.sync_summary_updated || 'Updated' ) + '</span></div>' +
            '<div class="ss-sync-summary-stat"><span class="ss-sync-summary-stat-val">' + skipped + '</span>' +
            '<span class="ss-sync-summary-stat-label">' + ( i18n.sync_summary_skipped || 'Skipped' ) + '</span></div>' +
            '<div class="ss-sync-summary-stat' + ( errors > 0 ? ' is-warn' : '' ) + '">' +
            '<span class="ss-sync-summary-stat-val">' + errors + '</span>' +
            '<span class="ss-sync-summary-stat-label">' + ( i18n.sync_summary_failed_rows || 'Failed rows' ) + '</span></div>' +
            '</div>';
        body += '<div class="ss-sync-summary-actions">';
        const logsLink = logsUrlForConnection( connId );
        if ( logsLink ) {
            body += '<a class="button button-secondary" href="' + escAttr( logsLink ) + '">' + ( i18n.view_logs || 'View sync logs' ) + '</a>';
        }
        const conflictsLink = conflictsUrl();
        if ( conflictsLink ) {
            body += '<a class="button button-secondary" href="' + escAttr( conflictsLink ) + '">' + ( i18n.view_conflicts || 'Review conflicts' ) + '</a>';
        }
        body += '<button type="button" class="button button-primary ss-sync-summary-dismiss">' +
            ( i18n.sync_summary_close || 'Done' ) + '</button></div>';

        $modal.find( '.ss-sync-summary-body' ).html( body );
        $modal.removeAttr( 'hidden' );
    }

    function buildSyncSummaryFromJob( job, connId, partial, failed ) {
        job = job || {};
        return {
            connectionId: connId || job.connection_id || 0,
            processed: parseInt( job.processed_count, 10 ) || parseInt( job.updated_count, 10 ) || 0,
            skipped: parseInt( job.skipped_count, 10 ) || 0,
            errors: parseInt( job.error_count, 10 ) || 0,
            partial: !! partial,
            failed: !! failed,
            userMessage: job.last_error || '',
        };
    }

    function buildSyncSummaryFromResponse( d, connId ) {
        d = d || {};
        const push = parseInt( d.push_processed, 10 ) || 0;
        const pull = parseInt( d.pull_processed, 10 ) || 0;
        let processed = parseInt( d.processed, 10 ) || 0;
        if ( ! processed && ( push || pull ) ) {
            processed = push + pull;
        }
        return {
            connectionId: connId,
            processed: processed,
            skipped: parseInt( d.skipped, 10 ) || 0,
            errors: parseInt( d.errors, 10 ) || 0,
            partial: !! d.partial,
            failed: false,
            userMessage: d.user_message || '',
        };
    }

    function isSheetTabError( msg ) {
        if ( ! msg ) {
            return false;
        }
        const m = String( msg ).toLowerCase();
        return m.indexOf( 'not found in spreadsheet' ) >= 0 || m.indexOf( 'sheet tab' ) >= 0;
    }

    function buildSyncErrorDetails( msg, connId, schedulerUrl, opts ) {
        opts = opts || {};
        let html = '';
        if ( isServerBusyMessage( msg ) && sheetsync.i18n.server_busy_hint ) {
            html += '<div class="ss-toast-detail">' + $( '<span>' ).text( sheetsync.i18n.server_busy_hint ).html() + '</div>';
        }
        const validationErrors = opts.validation_errors || [];
        if ( validationErrors.length ) {
            html += '<ul class="ss-sync-error-list">';
            validationErrors.forEach( function( err ) {
                html += '<li>' + $( '<span>' ).text( err ).html() + '</li>';
            } );
            html += '</ul>';
        }
        const fixUrl = opts.fix_url || '';
        const sheetNotReady = !! opts.sheet_not_ready || isSheetTabError( msg );
        if ( fixUrl ) {
            html += '<div class="ss-toast-detail"><a class="button button-small button-primary" href="' +
                escAttr( fixUrl ) + '">' + ( sheetsync.i18n.fix_connection || 'Fix connection' ) + '</a></div>';
        } else if ( sheetNotReady && connId ) {
            const connFix = 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' +
                encodeURIComponent( connId ) + '#tab-connection';
            html += '<div class="ss-toast-detail"><a class="button button-small button-primary" href="' +
                escAttr( connFix ) + '">' + ( sheetsync.i18n.fix_connection || 'Fix connection' ) + '</a></div>';
        }
        const logsUrl = logsUrlForConnection( connId );
        if ( logsUrl ) {
            html += '<div class="ss-toast-detail"><a href="' + escAttr( logsUrl ) + '">' +
                ( sheetsync.i18n.view_logs || 'View sync logs' ) + '</a></div>';
        }
        if ( schedulerUrl ) {
            html += '<div class="ss-toast-detail"><a href="' + escAttr( schedulerUrl ) + '" target="_blank" rel="noopener">' +
                ( sheetsync.i18n.scheduler_blocked || 'Fix Scheduled Actions' ) + '</a></div>';
        }
        const cronUrl = opts.external_cron_url || '';
        if ( cronUrl ) {
            html += '<div class="ss-toast-detail"><a class="button button-small button-primary" href="' +
                escAttr( cronUrl ) + '">' + ( sheetsync.i18n.enable_background_cron || 'Enable Background Cron' ) + '</a></div>';
        }
        if ( ! sheetNotReady ) {
            html += '<div class="ss-toast-detail"><button type="button" class="button button-small ss-sync-retry-btn">' +
                ( sheetsync.i18n.sync_retry || 'Run Sync Again' ) + '</button></div>';
        }
        return html;
    }

    function buildSyncErrorHtml( msg, connId, schedulerUrl, opts ) {
        return '❌ ' + $( '<span>' ).text( msg || sheetsync.i18n.sync_error ).html() +
            buildSyncErrorDetails( msg, connId, schedulerUrl, opts );
    }

    function buildSchedulerGateMessage( d ) {
        const ctx  = sheetsync.export_confirm || {};
        const rows = parseInt( d.total_estimate, 10 ) || parseInt( ctx.sheet_rows, 10 ) || 0;
        const eta  = parseInt( ctx.eta_minutes, 10 ) || 0;
        let tpl    = sheetsync.i18n.confirm_scheduler_degraded_large || sheetsync.i18n.confirm_scheduler_degraded
            || 'Background tasks are overdue. Fix Scheduled Actions first, or run slow sync and keep this tab open.';
        if ( rows > 0 ) {
            tpl = tpl.replace( /%1\$d/g, String( rows ) );
        }
        if ( eta > 0 ) {
            const slowEta = Math.max( eta, Math.ceil( eta * 2.2 ) );
            tpl = tpl.replace( /%2\$d/g, String( eta ) ).replace( /%3\$d/g, String( slowEta ) );
        }
        return tpl;
    }

    function effectivePollMs( job ) {
        const base = parseInt( sheetsync.sync_poll_ms, 10 ) || 2500;
        if ( job && ( job.scheduler_degraded || sheetsync.scheduler_degraded ) ) {
            return Math.max( base, parseInt( sheetsync.sync_poll_ms_slow, 10 ) || 4500 );
        }
        return base;
    }

    function effectiveDrainMs( job ) {
        const base = parseInt( sheetsync.sync_drain_ms, 10 ) || 3000;
        if ( job && ( job.scheduler_degraded || sheetsync.scheduler_degraded ) ) {
            return Math.max( base, parseInt( sheetsync.sync_drain_ms_slow, 10 ) || 5500 );
        }
        return base;
    }

    function buildFullExportConfirmMessage() {
        const ctx = sheetsync.export_confirm || {};
        const total = parseInt( ctx.sheet_rows, 10 ) || 0;
        const parents = parseInt( ctx.parent_products, 10 ) || 0;
        const vars = parseInt( ctx.variations, 10 ) || 0;
        const eta = parseInt( ctx.eta_minutes, 10 ) || 0;
        const detailTpl = sheetsync.i18n.confirm_full_export_detail;
        if ( total > 0 && detailTpl ) {
            return detailTpl
                .replace( '%1$d', total )
                .replace( '%2$d', parents )
                .replace( '%3$d', vars )
                .replace( '%4$d', eta > 0 ? eta : '?' );
        }
        return sheetsync.i18n.confirm_full_export
            || 'Full catalog export writes every product to the sheet and removes stale rows when it completes. Continue?';
    }

    function confirmFullExportOptions( syncStrategy ) {
        if ( syncStrategy !== 'full' ) {
            return { confirmed: true, pullBefore: false };
        }
        if ( ! window.confirm( buildFullExportConfirmMessage() ) ) {
            return { confirmed: false, pullBefore: false };
        }
        let pullBefore = false;
        const ctx = sheetsync.export_confirm || {};
        if ( ctx.is_two_way && sheetsync.i18n.confirm_pull_before_export ) {
            pullBefore = window.confirm( sheetsync.i18n.confirm_pull_before_export );
        }
        return { confirmed: true, pullBefore: pullBefore };
    }

    function orchestratorSyncUrl( connId ) {
        const base = ( sheetsync.rest_url || '' ).replace( /\/$/, '' );
        return base + '/connections/' + connId + '/sync';
    }

    function runManualSync( $btn, extraOpts ) {
        extraOpts = extraOpts || {};

        const connId   = $btn.data( 'connection-id' );
        if ( sheetsync.sync_tab_ab_variant && $( '#tab-sync' ).length ) {
            $.post( sheetsync.ajax_url, {
                action  : 'sheetsync_record_sync_tab_ab',
                nonce   : sheetsync.nonce,
                event   : 'sync_start',
                variant : sheetsync.sync_tab_ab_variant,
            } );
        }
        if ( ! extraOpts.forceDegraded && String( $btn.data( 'force-degraded' ) ) === '1' ) {
            extraOpts.forceDegraded = true;
            extraOpts.skipConfirm   = true;
        }
        let $result  = $btn.next( '.ss-sync-result' );
        if ( ! $result.length ) {
            $btn.after( '<span class="ss-sync-result"></span>' );
            $result = $btn.next( '.ss-sync-result' );
        }
        const origHtml = $btn.data( 'ss-orig-html' ) || $btn.html();
        $btn.data( 'ss-orig-html', origHtml );

        $btn.addClass( 'loading' ).html(
            '<span class="dashicons dashicons-update ss-spin"></span> ' + sheetsync.i18n.syncing
        );
        $btn.siblings( '.ss-sync-toast' ).remove();
        $result.remove();
        $( '#ss-manual-sync-panel .ss-sync-toast.ss-toast-error' ).remove();
        syncFeedbackAnchor( $btn ).siblings( '.ss-job-progress' ).remove();
        $( '.ss-sync-btn' ).not( $btn ).prop( 'disabled', true );

        let syncStrategy = extraOpts.syncStrategy || $btn.data( 'sync-strategy' ) || '';
        if ( ! syncStrategy ) {
            const $strategyInput = $( 'input[name="sync_strategy"]:checked' );
            if ( $strategyInput.length ) {
                syncStrategy = $strategyInput.val();
            } else {
                const $selectedCard = $( '.ss-strategy-card.selected input[name="sync_strategy"]' );
                if ( $selectedCard.length ) {
                    syncStrategy = $selectedCard.val();
                }
            }
        }

        const pullMode = extraOpts.pullMode || $btn.data( 'sync-pull-mode' ) || 'default';
        const jobDirection = extraOpts.jobDirection || $btn.data( 'sync-job-direction' ) || '';
        const intent       = extraOpts.intent || $btn.data( 'sync-intent' ) || '';
        const exportOpts = extraOpts.skipConfirm
            ? { confirmed: true, pullBefore: !! extraOpts.pullBeforeExport }
            : confirmFullExportOptions( syncStrategy );
        if ( ! exportOpts.confirmed ) {
            $btn.removeClass( 'loading' ).html( origHtml );
            $( '.ss-sync-btn' ).prop( 'disabled', false );
            return;
        }

        const $anchor   = syncFeedbackAnchor( $btn );
        const $progress = showProgressPlaceholder( $anchor );
        $progress.find( '.ss-toast-stats' ).after( editPanelProgressHintsHtml() );
        const watch     = startJobWatch( {
            connId   : connId,
            jobId    : 0,
            $btn     : $btn,
            origHtml : origHtml,
            $toast   : $progress,
            requiresTabOpen: false,
        } );

        const syncPayload = {
            intent               : intent,
            sync_strategy        : syncStrategy,
            sync_job_direction   : jobDirection,
            sync_pull_mode       : pullMode,
            confirm_full_export  : syncStrategy === 'full' ? 1 : 0,
            pull_before_export   : exportOpts.pullBefore ? 1 : 0,
            force_degraded_sync  : extraOpts.forceDegraded ? 1 : 0,
        };

        const useOrchestrator = !!( sheetsync.rest_url && sheetsync.rest_nonce );

        $.ajax( {
            url        : useOrchestrator ? orchestratorSyncUrl( connId ) : sheetsync.ajax_url,
            type       : useOrchestrator ? 'POST' : 'POST',
            timeout    : 28000,
            dataType   : 'json',
            contentType: useOrchestrator ? 'application/json' : 'application/x-www-form-urlencoded; charset=UTF-8',
            data       : useOrchestrator
                ? JSON.stringify( syncPayload )
                : Object.assign( { action: 'sheetsync_manual_sync', nonce: sheetsync.nonce, connection_id: connId }, syncPayload ),
            beforeSend : useOrchestrator
                ? function( xhr ) {
                    xhr.setRequestHeader( 'X-WP-Nonce', sheetsync.rest_nonce );
                }
                : undefined,
        } )
        .done( function( response ) {
            watch.setAjaxSettled( true );
            const d = useOrchestrator ? ( response || {} ) : ( response.data || {} );
            const ok = useOrchestrator ? ( response.job_id || response.success ) : response.success;

            if ( d.requires_tab_open ) {
                watch.setRequiresTabOpen( true );
                if ( $progress && sheetsync.i18n.requires_tab_open_hint ) {
                    $progress.find( '.ss-tab-open-hint' ).remove();
                    $progress.append(
                        '<div class="ss-toast-detail ss-tab-open-hint description">ℹ️ ' +
                        $( '<span>' ).text( sheetsync.i18n.requires_tab_open_hint ).html() +
                        '</div>'
                    );
                }
            }

            if ( d.scheduler_hard_block && ! extraOpts.forceDegraded ) {
                watch.stop();
                $progress.remove();
                $btn.removeClass( 'loading' ).html( origHtml );
                $( '.ss-sync-btn' ).prop( 'disabled', false );
                const errHtml = buildSyncErrorHtml(
                    d.message,
                    connId,
                    d.scheduler_tools_url || '',
                    { external_cron_url: d.external_cron_url || '' }
                );
                $btn.after( '<div class="ss-sync-toast ss-toast-error">' + errHtml + '</div>' );
                return;
            }

            if ( d.scheduler_blocked && ! extraOpts.forceDegraded ) {
                watch.stop();
                $progress.remove();
                $btn.removeClass( 'loading' ).html( origHtml );
                $( '.ss-sync-btn' ).prop( 'disabled', false );
                const degradeMsg = buildSchedulerGateMessage( d );
                if ( window.confirm( degradeMsg ) ) {
                    runManualSync( $btn, {
                        intent         : intent,
                        syncStrategy   : syncStrategy,
                        pullMode       : pullMode,
                        jobDirection   : jobDirection,
                        skipConfirm    : true,
                        pullBeforeExport: exportOpts.pullBefore,
                        forceDegraded  : true,
                    } );
                } else {
                    const errHtml = buildSyncErrorHtml( d.message, connId, d.scheduler_tools_url || '' );
                    $btn.after( '<div class="ss-sync-toast ss-toast-error">' + errHtml + '</div>' );
                }
                return;
            }

            if ( d.job_id ) {
                watch.setJobId( d.job_id );
                watch.kick();
            }

            if ( ok && ! d.async && ! d.show_progress && ! d.job_id ) {
                watch.stop();
                if ( $progress ) {
                    $progress.remove();
                }
                $( '.ss-sync-btn' ).prop( 'disabled', false );
                renderSyncSuccessToast( $btn, d );
                showSyncSummaryModal( buildSyncSummaryFromResponse( d, connId ) );
                dispatchSyncFinished( { success: true, partial: !!d.partial, failed: false, connectionId: connId, job: d } );
                return;
            }

            if ( ok || d.job_id || d.async || d.show_progress ) {
                if ( ( d.scheduler_warning || d.scheduler_degraded ) && d.scheduler_message && $progress ) {
                    $progress.find( '.ss-scheduler-hint' ).remove();
                    $progress.append(
                        '<div class="ss-toast-detail ss-scheduler-hint">⚠️ ' +
                        $( '<span>' ).text( d.scheduler_message ).html() + '</div>'
                    );
                }
                if ( ( d.scheduler_degraded || d.scheduler_soft_gate || sheetsync.server_friendly ) && $progress
                    && sheetsync.i18n.server_friendly_hint
                    && ! $progress.find( '.ss-server-friendly-hint' ).length ) {
                    $progress.append(
                        '<div class="ss-toast-detail ss-server-friendly-hint">ℹ️ ' +
                        $( '<span>' ).text( sheetsync.i18n.server_friendly_hint ).html() + '</div>'
                    );
                }
                return;
            }

            if ( ! watch.hasJob() ) {
                watch.stop();
                if ( $progress ) {
                    $progress.remove();
                }
                $( '.ss-sync-btn' ).prop( 'disabled', false );
                const msg = d.message || sheetsync.i18n.sync_error;
                const errOpts = {
                    fix_url           : d.fix_url || '',
                    sheet_not_ready   : !! d.sheet_not_ready,
                    validation_errors : d.validation_errors || [],
                };
                const errHtml = buildSyncErrorHtml( msg, connId, d.scheduler_tools_url || '', errOpts );
                const $err = $( '<div class="ss-sync-toast ss-toast-error">' + errHtml + '</div>' );
                $btn.after( $err );
                if ( ! errOpts.sheet_not_ready && ! isSheetTabError( msg ) ) {
                    $err.find( '.ss-sync-retry-btn' ).on( 'click', function() {
                        $err.remove();
                        runManualSync( $btn, {
                            intent         : intent,
                            syncStrategy   : syncStrategy,
                            pullMode       : pullMode,
                            jobDirection   : jobDirection,
                            skipConfirm    : syncStrategy !== 'full',
                            pullBeforeExport: exportOpts.pullBefore,
                            forceDegraded  : !! extraOpts.forceDegraded,
                        } );
                    } );
                }
            }
        } )
        .fail( function( xhr ) {
            watch.setAjaxSettled( true );
            const d = ( xhr && xhr.responseJSON ) ? xhr.responseJSON : {};
            if ( d.scheduler_hard_block && ! extraOpts.forceDegraded ) {
                watch.stop();
                $progress.remove();
                $btn.removeClass( 'loading' ).html( origHtml );
                $( '.ss-sync-btn' ).prop( 'disabled', false );
                const errHtml = buildSyncErrorHtml(
                    d.message,
                    connId,
                    d.scheduler_tools_url || '',
                    { external_cron_url: d.external_cron_url || '' }
                );
                $btn.after( '<div class="ss-sync-toast ss-toast-error">' + errHtml + '</div>' );
                return;
            }

            if ( d.scheduler_blocked && ! extraOpts.forceDegraded ) {
                watch.stop();
                $progress.remove();
                $btn.removeClass( 'loading' ).html( origHtml );
                $( '.ss-sync-btn' ).prop( 'disabled', false );
                const degradeMsg = buildSchedulerGateMessage( d );
                if ( window.confirm( degradeMsg ) ) {
                    runManualSync( $btn, {
                        intent         : intent,
                        syncStrategy   : syncStrategy,
                        pullMode       : pullMode,
                        jobDirection   : jobDirection,
                        skipConfirm    : true,
                        pullBeforeExport: exportOpts.pullBefore,
                        forceDegraded  : true,
                    } );
                }
                return;
            }
            watch.stop();
            $( '.ss-sync-btn' ).prop( 'disabled', false );
            $btn.removeClass( 'loading' ).html( origHtml );
            if ( $progress ) {
                $progress.remove();
            }
            const failData = d.data || d;
            const failMsg  = failData.message || ( xhr.statusText || sheetsync.i18n.sync_error );
            const failOpts = {
                fix_url           : failData.fix_url || '',
                sheet_not_ready   : !! failData.sheet_not_ready,
                validation_errors : failData.validation_errors || [],
            };
            if ( failMsg && ( failOpts.sheet_not_ready || ! watch.hasJob() ) ) {
                const errHtml = buildSyncErrorHtml( failMsg, connId, failData.scheduler_tools_url || '', failOpts );
                $btn.after( '<div class="ss-sync-toast ss-toast-error">' + errHtml + '</div>' );
            }
        } )
        .always( function() {
            if ( ! $btn.data( 'ss-polling' ) ) {
                $btn.removeClass( 'loading' ).html( origHtml );
                $( '.ss-sync-btn' ).prop( 'disabled', false );
            }
        } );
    }

    $( document ).on( 'click', '.ss-sync-btn', function( e ) {
        if ( 'ss-sync-now-btn' === this.id || 'ss-wizard-first-sync' === this.id ) {
            return;
        }
        e.preventDefault();
        runManualSync( $( this ) );
    } );

    $( document ).on( 'click', '#ss-sync-now-btn', function( e ) {
        e.preventDefault();
        const $intent = $( 'input[name="sync_intent"]:checked' );
        if ( ! $intent.length ) {
            return;
        }
        runManualSync( $( this ), {
            intent: $intent.val() || '',
            syncStrategy: $intent.attr( 'data-strategy' ) || 'smart',
            jobDirection: $intent.attr( 'data-job-direction' ) || '',
            pullMode:     $intent.attr( 'data-pull-mode' ) || 'default',
        } );
    } );

    $( document ).on( 'change', 'input[name="sync_intent"]', function() {
        $( '.ss-intent-card' ).removeClass( 'is-selected' );
        $( this ).closest( '.ss-intent-card' ).addClass( 'is-selected' );
    } );

    $( document ).on( 'click', '.ss-direction-pill:not(.is-active)', function( e ) {
        e.preventDefault();
        const $pill = $( this );
        if ( $pill.hasClass( 'is-locked' ) ) {
            const msg = sheetsync.i18n.direction_pro_required || '';
            if ( sheetsync.upgrade_url && window.confirm( msg ) ) {
                window.open( sheetsync.upgrade_url, '_blank', 'noopener' );
            }
            return;
        }

        const direction = $pill.data( 'direction' );
        const connId    = $pill.closest( '.ss-intent-sync-panel' ).data( 'connection-id' );
        if ( ! direction || ! connId ) {
            return;
        }

        const $hint = $pill.closest( '.ss-intent-sync-panel' ).find( '.ss-direction-save-hint' );
        const hintOrig = $hint.text();
        $pill.closest( '.ss-direction-pills' ).find( '.ss-direction-pill' ).prop( 'disabled', true );
        $pill.addClass( 'is-saving' );
        if ( sheetsync.i18n.direction_saving ) {
            $hint.text( sheetsync.i18n.direction_saving );
        }

        $.post( sheetsync.ajax_url, {
            action         : 'sheetsync_set_sync_direction',
            nonce          : sheetsync.nonce,
            connection_id  : connId,
            sync_direction : direction,
        } ).done( function( response ) {
            if ( response.success ) {
                if ( sheetsync.i18n.direction_saved ) {
                    $hint.text( sheetsync.i18n.direction_saved );
                }
                window.location.reload();
                return;
            }
            const msg = ( response.data && response.data.message ) ? response.data.message : sheetsync.i18n.sync_error;
            window.alert( msg );
            $pill.removeClass( 'is-saving' );
            $pill.closest( '.ss-direction-pills' ).find( '.ss-direction-pill' ).prop( 'disabled', false );
            $hint.text( hintOrig );
        } ).fail( function() {
            window.alert( sheetsync.i18n.sync_error );
            $pill.removeClass( 'is-saving' );
            $pill.closest( '.ss-direction-pills' ).find( '.ss-direction-pill' ).prop( 'disabled', false );
            $hint.text( hintOrig );
        } );
    } );

    $( document ).on( 'click', '.ss-tab-link', function( e ) {
        e.preventDefault();
        const href = $( this ).attr( 'href' );
        if ( ! href ) {
            return;
        }
        const $tab = $( '.ss-tab[href="' + href + '"]' );
        if ( $tab.length ) {
            $tab.trigger( 'click' );
        }
    } );

    function syncFeedbackAnchor( $btn ) {
        const $actions = $btn.closest( '.ss-sync-actions' );
        if ( $actions.length ) {
            return $actions;
        }
        const $card = $btn.closest( '.sheetsync-card' );
        return $card.length ? $card : $btn;
    }

    function progressToastHtml() {
        return (
            '<div class="ss-sync-toast ss-toast-success ss-job-progress ss-job-progress-block">' +
            '<div class="ss-progress-bar"><div class="ss-progress-fill" style="width:2%"></div></div>' +
            '<div class="ss-toast-stats">' + ( sheetsync.i18n.sync_queued || 'Processing…' ) + '</div></div>'
        );
    }

    function showProgressPlaceholder( $anchor ) {
        const $panel = $( '#ss-manual-sync-panel' );
        if ( $panel.length ) {
            $panel.find( '.ss-job-progress' ).remove();
            $panel.prepend( progressToastHtml() );
            return $panel.find( '.ss-job-progress' ).first();
        }
        $anchor.siblings( '.ss-job-progress' ).remove();
        $anchor.after( progressToastHtml() );
        return $anchor.next( '.ss-job-progress' );
    }

    function formatJobProgressLine( job, opts ) {
        opts = opts || {};
        const done      = parseInt( job.processed_count, 10 ) || 0;
        let total       = parseInt( job.total_estimate, 10 ) || 0;
        const direction = job.direction || '';
        const phase     = job.phase || '';
        const updated   = parseInt( job.updated_count, 10 );
        const jobId     = parseInt( job.id, 10 ) || 0;
        const jobPrefix = ( ! opts.hideJobId && jobId > 0 )
            ? ( sheetsync.i18n.sync_job_label || 'Job #%d' ).replace( '%d', jobId ) + ' | '
            : '';

        if ( direction === 'pull' || phase === 'pull' ) {
            if ( total > 0 ) {
                total = Math.max( total, done );
                const displayDone  = Math.min( done, total );
                const updatedCount = ! isNaN( updated ) ? updated : 0;
                const skipped      = parseInt( job.skipped_count, 10 ) || 0;
                const tpl          = sheetsync.i18n.sync_pull_scanned || 'Scanned %1$d / %2$d rows · %3$d updated';
                let line           = jobPrefix + tpl
                    .replace( '%1$d', displayDone )
                    .replace( '%2$d', total )
                    .replace( '%3$d', updatedCount );
                if ( skipped > 0 && job.mode !== 'full' ) {
                    line += ' · ' + ( sheetsync.i18n.sync_unchanged_rows || '%d unchanged' ).replace( '%d', skipped );
                }
                return line;
            }
            const upd = ! isNaN( updated ) ? updated : done;
            return jobPrefix + ( sheetsync.i18n.sync_pull_rows || 'Importing from sheet' ) + ': ' + upd + ' ' + ( sheetsync.i18n.rows_label || 'rows' );
        }

        if ( total > 0 ) {
            total = Math.max( total, done );
            const displayDone = Math.min( done, total );
            const tpl = sheetsync.i18n.sync_export_progress || sheetsync.i18n.sync_in_progress || 'Export in progress: %1$d / %2$d rows';
            return jobPrefix + tpl.replace( '%1$d', displayDone ).replace( '%2$d', total );
        }

        const modeLabel = job.mode === 'full' ? 'Full' : 'Smart';
        const totalLabel = total > 0 ? ' / ' + total : '';
        let line = jobPrefix + modeLabel + ' | ' + ( sheetsync.i18n.phase_label || 'Phase' ) + ': ' + ( job.phase || '…' ) +
            ' | ✅ ' + done + totalLabel + ' ' + ( sheetsync.i18n.rows_label || 'rows' );
        if ( ( job.error_count || 0 ) > 0 ) {
            line += ' | ⚠️ ' + job.error_count + ' ' + ( sheetsync.i18n.failed_rows_label || 'rows failed' );
        }
        return line;
    }

    function formatConnectionCardProgress( job ) {
        const done  = parseInt( job.processed_count, 10 ) || 0;
        let total   = parseInt( job.total_estimate, 10 ) || 0;
        if ( total > 0 ) {
            total = Math.max( total, done );
            const tpl = sheetsync.i18n.sync_in_progress || 'Sync in progress: %1$d / %2$d rows';
            return tpl.replace( '%1$d', Math.min( done, total ) ).replace( '%2$d', total );
        }
        return sheetsync.i18n.sync_queued || 'Sync in progress…';
    }

    function activeJobRestUrl( connId ) {
        return sheetsync.rest_url + 'connections/' + connId + '/active-job?_=' + Date.now();
    }

    function jobRestUrl( jobId ) {
        return sheetsync.rest_url + 'jobs/' + jobId + '?_=' + Date.now();
    }

    function refreshAllProgressUi( connId, job ) {
        if ( ! job || ! job.id ) {
            return;
        }
        $( '.ss-conn-sync-status[data-conn-id="' + connId + '"]' ).text( formatConnectionCardProgress( job ) );
        const $panel = $( '#ss-manual-sync-panel' );
        if ( $panel.length && parseInt( $panel.data( 'connection-id' ), 10 ) === connId ) {
            const $blocks = $panel.find( '.ss-job-progress' );
            if ( $blocks.length > 1 ) {
                $blocks.slice( 1 ).remove();
            }
            $panel.find( '.ss-job-progress' ).each( function() {
                updateJobProgressToast( $( this ), job );
            } );
        }
    }

    function editPanelProgressHintsHtml( backgroundOnly ) {
        const tabHint = backgroundOnly
            ? ( sheetsync.i18n.sync_background_hint || '' )
            : ( sheetsync.i18n.sync_keep_tab_open || 'Keep this tab open until sync completes.' );
        return (
            '<div class="ss-sync-tab-hint description" style="margin-top:6px;">' +
            $( '<span>' ).text( tabHint ).html() +
            '</div>' +
            '<div class="ss-smart-diff-hint description" style="margin-top:4px;">' +
            $( '<span>' ).text( sheetsync.i18n.sync_smart_diff_hint || '' ).html() +
            '</div>'
        );
    }

    function ensureEditPanelProgressBlock( connId ) {
        const $panel = $( '#ss-manual-sync-panel' );
        if ( ! $panel.length || parseInt( $panel.data( 'connection-id' ), 10 ) !== connId ) {
            return $();
        }
        let $progress = $panel.find( '.ss-job-progress' ).first();
        if ( ! $progress.length ) {
            $panel.find( '.ss-job-progress' ).remove();
            $panel.prepend( progressToastHtml() );
            $progress = $panel.find( '.ss-job-progress' ).first();
            $progress.find( '.ss-toast-stats' ).after( editPanelProgressHintsHtml() );
        } else if ( $panel.find( '.ss-job-progress' ).length > 1 ) {
            $panel.find( '.ss-job-progress' ).slice( 1 ).remove();
        }
        if ( $progress.length && ! $progress.find( '.ss-sync-tab-hint' ).length ) {
            $progress.find( '.ss-toast-stats' ).after( editPanelProgressHintsHtml() );
        }
        return $progress;
    }

    function ensureJobWatcherForConn( connId, job ) {
        const key = 'conn_' + connId;
        if ( jobWatchers[ key ] || ! job || ! job.id ) {
            return;
        }
        const $progress = ensureEditPanelProgressBlock( connId );
        if ( ! $progress.length ) {
            return;
        }
        const watcher = startJobWatch( {
            connId   : connId,
            jobId    : job.id,
            $btn     : null,
            origHtml : '',
            $toast   : $progress,
        } );
        watcher.setAjaxSettled( true );
    }

    function collectProgressConnIds() {
        const ids = {};
        $( '.ss-conn-sync-status[data-conn-id]' ).each( function() {
            const connId = parseInt( $( this ).data( 'conn-id' ), 10 );
            if ( connId ) {
                ids[ connId ] = true;
            }
        } );
        const $panel = $( '#ss-manual-sync-panel' );
        if ( $panel.length ) {
            const connId = parseInt( $panel.data( 'connection-id' ), 10 );
            if ( connId ) {
                ids[ connId ] = true;
            }
        }
        return Object.keys( ids ).map( function( id ) {
            return parseInt( id, 10 );
        } );
    }

    function fetchActiveJob( connId ) {
        return $.ajax( {
            url        : activeJobRestUrl( connId ),
            method     : 'GET',
            cache      : false,
            beforeSend : function( xhr ) {
                xhr.setRequestHeader( 'X-WP-Nonce', sheetsync.rest_nonce );
            },
        } );
    }

    function handleActiveJobPollResult( connId, job ) {
        if ( ! job || ! job.id || job.status === 'completed' || job.status === 'failed' ) {
            return;
        }
        $( '#ss-manual-sync-panel .ss-sync-toast.ss-toast-error' ).remove();
        ensureEditPanelProgressBlock( connId );
        refreshAllProgressUi( connId, job );
        ensureJobWatcherForConn( connId, job );
    }

    function updateJobProgressToast( $toast, job ) {
        if ( ! $toast || ! $toast.length ) {
            return;
        }
        $toast.find( '.ss-phase-hint' ).remove();
        const phaseLabel = job.phase_label || '';
        if ( phaseLabel && ( job.status === 'running' || job.status === 'pending' || ! job.status ) ) {
            $toast.find( '.ss-toast-stats' ).before(
                '<div class="ss-phase-hint description" style="margin-bottom:4px;font-weight:600;">' +
                $( '<span>' ).text( phaseLabel ).html() +
                '</div>'
            );
        }
        $toast.find( '.ss-toast-stats' ).text( formatJobProgressLine( job ) );
        const done  = parseInt( job.processed_count, 10 ) || 0;
        let total = parseInt( job.total_estimate, 10 ) || 0;
        if ( total > 0 ) {
            total = Math.max( total, done );
        }
        const pct   = job.progress_pct != null
            ? Math.min( 100, job.progress_pct )
            : ( total > 0 ? Math.min( 100, Math.round( ( Math.min( done, total ) / total ) * 100 ) ) : null );
        if ( pct != null ) {
            $toast.find( '.ss-progress-fill' ).css( 'width', pct + '%' );
        }
        const eta = parseInt( job.eta_minutes, 10 );
        $toast.find( '.ss-eta-hint' ).remove();
        if ( eta > 0 && ( job.status === 'running' || ! job.status ) ) {
            const degraded = job.scheduler_degraded || sheetsync.scheduler_degraded;
            const etaTpl = degraded
                ? ( sheetsync.i18n.sync_eta_degraded || sheetsync.i18n.sync_eta_remaining )
                : ( sheetsync.i18n.sync_eta_remaining || '~%d min remaining (estimate)' );
            $toast.find( '.ss-toast-stats' ).after(
                '<div class="ss-eta-hint description" style="margin-top:6px;">' +
                $( '<span>' ).text( etaTpl.replace( '%d', eta ) ).html() +
                '</div>'
            );
        }
    }

    function jobExportMostlyComplete( job ) {
        return false;
    }

    function startJobWatch( opts ) {
        const connId = opts.connId;
        const key    = 'conn_' + connId;
        if ( jobWatchers[ key ] ) {
            jobWatchers[ key ].stop();
        }

        const state = {
            jobId         : opts.jobId || 0,
            ajaxSettled   : false,
            stopped       : false,
            stallTicks    : 0,
            lastDone      : -1,
            emptyTicks    : 0,
            pollTimer     : null,
            drainInFlight : false,
            tickInFlight  : false,
            lastDrainAt   : 0,
            drainAttempts : 0,
            backgroundOnly: !! opts.backgroundOnly,
            pollMs        : opts.backgroundOnly ? 6000 : effectivePollMs( null ),
            drainMs       : effectiveDrainMs( null ),
            $btn          : opts.$btn || null,
            origHtml      : opts.origHtml || '',
            $toast        : opts.$toast || null,
            requiresTabOpen: !!opts.requiresTabOpen,
        };

        function setDrainHint( show ) {
            if ( ! state.$toast || ! state.$toast.length ) {
                return;
            }
            state.$toast.find( '.ss-drain-hint' ).remove();
            if ( show ) {
                state.$toast.append(
                    '<div class="ss-toast-detail ss-drain-hint description" style="margin-top:6px;">' +
                    $( '<span>' ).text( sheetsync.i18n.sync_draining_tab || 'Processing batch in this tab…' ).html() +
                    '</div>'
                );
            }
        }

        function noteHostTimeout() {
            $.post( sheetsync.ajax_url, {
                action: 'sheetsync_note_host_timeout',
                nonce : sheetsync.nonce,
            } );
        }

        function shouldInlineDrain( job, force ) {
            if ( state.stopped ) {
                return !! force;
            }
            if ( force ) {
                return true;
            }
            if ( document.visibilityState !== 'visible' ) {
                return false;
            }

            const tabRequired = state.requiresTabOpen
                || ( job && job.requires_tab_open )
                || sheetsync.scheduler_degraded;
            if ( job && job.requires_tab_open === false && ! state.requiresTabOpen && ! sheetsync.scheduler_degraded ) {
                return false;
            }
            if ( ! tabRequired ) {
                return false;
            }

            const now      = Date.now();
            const done     = parseInt( ( job && job.processed_count ) || 0, 10 ) || 0;
            const hasJob   = !!( job && job.id );
            const stalled  = state.stallTicks >= 2;
            const atStart  = done < 1 && state.drainAttempts < 1;
            const connWait = state.ajaxSettled && connId && ! hasJob && state.drainAttempts < 2;
            const periodic = state.backgroundOnly
                ? ( now - state.lastDrainAt ) > 45000
                : ( now - state.lastDrainAt ) > ( state.drainMs || 3000 );

            if ( ! hasJob ) {
                return connWait || stalled;
            }

            const status = job.status || '';
            if ( status !== 'pending' && status !== 'running' ) {
                return false;
            }
            if ( ! stalled && ! atStart && ! periodic ) {
                return false;
            }
            if ( done > 0 && ! stalled && ! periodic ) {
                return false;
            }
            return true;
        }

        function maybeDrainJob( job, force ) {
            if ( state.stopped || state.tickInFlight ) {
                return;
            }
            if ( shouldInlineDrain( job, force ) ) {
                tick( force );
            }
        }

        function clearPollTimer() {
            if ( state.pollTimer ) {
                clearInterval( state.pollTimer );
                state.pollTimer = null;
            }
        }

        function schedulePoll( delayMs ) {
            if ( state.stopped ) {
                return;
            }
            if ( ! state.pollTimer ) {
                state.pollTimer = setInterval( tick, state.pollMs || 2500 );
            }
            if ( delayMs === 0 ) {
                tick();
            }
        }

        function fetchJobById( jobId, onSuccess, onFail ) {
            $.ajax( {
                url        : jobRestUrl( jobId ),
                method     : 'GET',
                cache      : false,
                beforeSend : function( xhr ) {
                    xhr.setRequestHeader( 'X-WP-Nonce', sheetsync.rest_nonce );
                },
            } ).done( onSuccess ).fail( onFail || function() {
                /* interval keeps trying */
            } );
        }

        if ( state.$btn ) {
            state.$btn.data( 'ss-polling', true );
        }

        function finishPoll( success, job, partial ) {
            if ( state.stopped ) {
                return;
            }
            state.stopped = true;
            clearPollTimer();
            delete jobWatchers[ key ];

            if ( state.$btn ) {
                state.$btn.removeData( 'ss-polling' ).removeClass( 'loading' ).html( state.origHtml );
            }
            $( '.ss-sync-btn' ).prop( 'disabled', false );

            if ( ! state.$toast || ! state.$toast.length ) {
                return;
            }

            if ( success ) {
                if ( job && job.progress_pct != null ) {
                    state.$toast.find( '.ss-progress-fill' ).css( 'width', '100%' );
                }
                const suffix = partial
                    ? ( sheetsync.i18n.sync_partial_done || 'Export mostly complete.' )
                    : ( sheetsync.i18n.sync_complete || 'Sync Complete!' );
                state.$toast.find( '.ss-toast-stats' ).append( ' — ' + suffix );
                if ( partial ) {
                    state.$toast.append(
                        '<div class="ss-toast-detail">⚠️ ' + $( '<span>' ).text( suffix ).html() + '</div>'
                    );
                }
                showSyncSummaryModal( buildSyncSummaryFromJob( job, connId, partial, false ) );
                dispatchSyncFinished( { success: true, partial: !!partial, failed: false, connectionId: connId, job: job || {} } );
            } else {
                state.$toast.removeClass( 'ss-toast-success' ).addClass( 'ss-toast-error' );
                const errText = ( job && job.last_error ) ? job.last_error : sheetsync.i18n.sync_error;
                state.$toast.find( '.ss-toast-stats' ).text( errText );
                const errOpts = { sheet_not_ready: isSheetTabError( errText ) };
                state.$toast.append( buildSyncErrorDetails( errText, connId, '', errOpts ) );
                showSyncSummaryModal( buildSyncSummaryFromJob( job || {}, connId, false, true ) );
                dispatchSyncFinished( { success: false, partial: false, failed: true, connectionId: connId, job: job || {} } );
                if ( ! errOpts.sheet_not_ready ) {
                    state.$toast.find( '.ss-sync-retry-btn' ).on( 'click', function() {
                        if ( state.$btn && state.$btn.length ) {
                            state.$toast.fadeOut( 200, function() { $( this ).remove(); } );
                            runManualSync( state.$btn, { skipConfirm: true } );
                        }
                    } );
                }
            }

            if ( success ) {
                setTimeout( function() {
                    state.$toast.fadeOut( 400, function() { $( this ).remove(); } );
                }, 12000 );
            }
        }

        function handleJobTick( job ) {
            const status = job.status || '';
            const done   = parseInt( job.processed_count, 10 ) || 0;

            if ( job.scheduler_degraded && state.pollMs < effectivePollMs( job ) ) {
                state.pollMs  = effectivePollMs( job );
                state.drainMs = effectiveDrainMs( job );
                clearPollTimer();
                state.pollTimer = setInterval( tick, state.pollMs );
            }

            refreshAllProgressUi( connId, job );

            if ( done === state.lastDone && ( status === 'pending' || status === 'running' ) ) {
                ++state.stallTicks;
            } else {
                state.stallTicks = 0;
                state.drainAttempts = 0;
                state.lastDone   = done;
                state.$toast.find( '.ss-scheduler-hint' ).remove();
            }

            if ( state.stallTicks >= 12 && state.drainAttempts >= 2 && done < 1 && state.$toast ) {
                if ( ! state.$toast.find( '.ss-scheduler-hint' ).length ) {
                    state.$toast.append(
                        '<div class="ss-toast-detail ss-scheduler-hint">⚠️ ' +
                        ( sheetsync.i18n.scheduler_stalled || 'Queue stalled — run pending actions under WooCommerce → Status → Scheduled Actions.' ) +
                        '</div>'
                    );
                }
                state.stallTicks = 0;
            }

            if ( status === 'completed' ) {
                finishPoll( true, job, false );
            } else if ( status === 'failed' ) {
                finishPoll( false, job, false );
            } else {
                /* setInterval continues polling */
            }
        }

        function tick( forceDrain ) {
            if ( state.stopped || ! connId || state.tickInFlight ) {
                return;
            }

            const jobStub     = {
                id              : state.jobId,
                status          : 'running',
                processed_count : state.lastDone,
            };
            const inlineDrain = shouldInlineDrain( jobStub, !! forceDrain );

            if ( inlineDrain ) {
                state.lastDrainAt = Date.now();
                ++state.drainAttempts;
                setDrainHint( true );
            }

            state.tickInFlight = true;
            const useRestTick = !!( sheetsync.rest_url && sheetsync.rest_nonce );
            const tickRequest = useRestTick
                ? {
                    url        : orchestratorSyncUrl( connId ) + '?job_id=' + ( state.jobId || 0 ) + '&inline_drain=' + ( inlineDrain ? 'true' : 'false' ),
                    type       : 'GET',
                    timeout    : 28000,
                    dataType   : 'json',
                    cache      : false,
                    beforeSend : function( xhr ) {
                        xhr.setRequestHeader( 'X-WP-Nonce', sheetsync.rest_nonce );
                    },
                }
                : {
                    url     : sheetsync.ajax_url,
                    type    : 'POST',
                    timeout : 28000,
                    dataType: 'json',
                    data    : {
                        action        : 'sheetsync_sync_tick',
                        nonce         : sheetsync.nonce,
                        connection_id : connId,
                        job_id        : state.jobId || 0,
                        inline_drain  : inlineDrain ? 1 : 0,
                    },
                };

            $.ajax( tickRequest ).done( function( response ) {
                if ( useRestTick ) {
                    if ( ! response ) {
                        return;
                    }
                    const job = response.job || null;
                    if ( job && job.id ) {
                        state.jobId      = job.id;
                        state.emptyTicks = 0;
                        if ( job.requires_tab_open ) {
                            state.requiresTabOpen = true;
                        }
                        if ( inlineDrain ) {
                            const newDone = parseInt( job.processed_count, 10 ) || 0;
                            if ( newDone > state.lastDone ) {
                                state.stallTicks    = 0;
                                state.drainAttempts = 0;
                                state.$toast && state.$toast.find( '.ss-scheduler-hint' ).remove();
                            }
                        }
                        handleJobTick( job );
                    } else {
                        ++state.emptyTicks;
                    }
                    return;
                }

                if ( ! response.success ) {
                    return;
                }
                const job = ( response.data && response.data.job ) ? response.data.job : null;
                if ( job && job.id ) {
                    state.jobId      = job.id;
                    state.emptyTicks = 0;
                    if ( inlineDrain ) {
                        const newDone = parseInt( job.processed_count, 10 ) || 0;
                        if ( newDone > state.lastDone ) {
                            state.stallTicks    = 0;
                            state.drainAttempts = 0;
                            state.$toast.find( '.ss-scheduler-hint' ).remove();
                        }
                    }
                    handleJobTick( job );
                    return;
                }

                ++state.emptyTicks;
                if ( state.ajaxSettled && state.jobId && state.emptyTicks >= 4 && state.emptyTicks % 4 === 0 ) {
                    tick( true );
                }
                if ( state.ajaxSettled && state.emptyTicks >= 25 ) {
                    if ( state.$toast ) {
                        state.$toast.removeClass( 'ss-toast-success' ).addClass( 'ss-toast-error' );
                        state.$toast.find( '.ss-toast-stats' ).text(
                            sheetsync.i18n.scheduler_stalled || 'Background queue did not start.'
                        );
                    }
                    finishPoll( false, null, false );
                }
            } ).fail( function( xhr, textStatus ) {
                if ( state.stopped || ! state.jobId ) {
                    return;
                }
                const httpStatus = xhr && xhr.status ? parseInt( xhr.status, 10 ) : 0;
                const isServerBusy = httpStatus === 503 || httpStatus === 502 || httpStatus === 504;
                const retryable    = isServerBusy || textStatus === 'timeout' || textStatus === 'error';
                if ( ! retryable ) {
                    return;
                }
                noteHostTimeout();
                if ( state.$toast && state.$toast.length && sheetsync.i18n.sync_connection_timeout ) {
                    state.$toast.find( '.ss-timeout-hint' ).remove();
                    state.$toast.append(
                        '<div class="ss-toast-detail ss-timeout-hint description" style="margin-top:6px;">⚠️ ' +
                        $( '<span>' ).text( sheetsync.i18n.sync_connection_timeout ).html() +
                        '</div>'
                    );
                }
                setTimeout( function() {
                    if ( ! state.stopped && state.jobId ) {
                        tick( true );
                    }
                }, isServerBusy ? 5000 : 2500 );
            } ).always( function() {
                state.tickInFlight = false;
                setDrainHint( false );
            } );
        }

        const api = {
            setJobId( id ) {
                if ( id ) {
                    state.jobId = id;
                }
            },
            setAjaxSettled( settled ) {
                state.ajaxSettled = !! settled;
            },
            setRequiresTabOpen( enabled ) {
                state.requiresTabOpen = !! enabled;
            },
            setBackgroundOnly( enabled ) {
                state.backgroundOnly = !! enabled;
                state.pollMs         = state.backgroundOnly ? 6000 : 2500;
                clearPollTimer();
                if ( ! state.stopped ) {
                    schedulePoll( 0 );
                }
            },
            hasJob() {
                return !! state.jobId;
            },
            kick() {
                schedulePoll( 0 );
                if ( state.jobId ) {
                    tick( true );
                }
            },
            stop() {
                state.stopped = true;
                clearPollTimer();
                delete jobWatchers[ key ];
                if ( state.$btn ) {
                    state.$btn.removeData( 'ss-polling' );
                }
            },
        };

        jobWatchers[ key ] = api;
        schedulePoll( 0 );
        return api;
    }

    function renderSyncSuccessToast( $btn, d ) {
        const typeLabels = {
            'orders'            : '📋 All Orders',
            'orders_pending'    : '⏳ Pending Payment',
            'orders_processing' : '⚙️ Processing',
            'orders_on-hold'    : '🔔 On Hold',
            'orders_completed'  : '✅ Completed',
            'orders_cancelled'  : '❌ Cancelled',
            'orders_refunded'   : '↩️ Refunded',
            'orders_failed'     : '🚫 Failed',
            'orders_draft'      : '📝 Draft',
            'products'          : '📦 Products',
        };
        const connType  = d.connection_type || '';
        const typeLabel = typeLabels[ connType ] || connType;

        let dateBadge = '';
        if ( d.date_type === 'single' && d.date_single ) {
            dateBadge = '<span class="ss-badge ss-badge-date">📅 ' + $( '<span>' ).text( d.date_single ).html() + '</span>';
        } else if ( d.date_type === 'range' ) {
            const from = d.date_from || '…';
            const to   = d.date_to   || '…';
            dateBadge = '<span class="ss-badge ss-badge-date">📅 ' +
                $( '<span>' ).text( from ).html() + ' → ' + $( '<span>' ).text( to ).html() + '</span>';
        }

        let parts = [];
        if ( d.mode === 'full' ) {
            parts.push( '<span class="ss-stat ss-stat-skip">🔄 ' + ( sheetsync.i18n.progress_full_relink || 'Full re-link' ) + '</span>' );
        } else if ( d.direction === 'bootstrap' || d.bootstrap ) {
            parts.push( '<span class="ss-stat ss-stat-skip">🔗 ' + ( sheetsync.i18n.first_sync_label || 'First sync (full link)' ) + '</span>' );
        } else if ( d.mode ) {
            parts.push( '<span class="ss-stat ss-stat-skip">⚡ ' + ( sheetsync.i18n.progress_changes_only || 'Changes only' ) + '</span>' );
        }
        if ( typeof d.push_processed === 'number' && ( d.push_processed > 0 || d.pull_processed > 0 ) ) {
            parts.push( '<span class="ss-stat ss-stat-ok">✅ ' + d.push_processed + ' → sheet</span>' );
            if ( d.pull_processed > 0 ) {
                parts.push( '<span class="ss-stat ss-stat-ok">✅ ' + d.pull_processed + ' ← sheet</span>' );
            }
        } else if ( d.processed > 0 ) {
            parts.push( '<span class="ss-stat ss-stat-ok">✅ ' + d.processed + ' row' + ( d.processed === 1 ? '' : 's' ) + ' updated</span>' );
        }
        if ( d.skipped   > 0 ) parts.push( '<span class="ss-stat ss-stat-skip">⏭ ' + d.skipped   + ' unchanged</span>' );
        if ( d.errors    > 0 ) parts.push( '<span class="ss-stat ss-stat-err">⚠️ ' + d.errors + ' row(s) failed</span>' );
        if ( parts.length === 0 ) parts.push( '<span class="ss-stat ss-stat-ok">✅ ' + sheetsync.i18n.sync_complete + '</span>' );

        const detail = d.user_message
            ? '<div class="ss-toast-detail">' + $( '<span>' ).text( d.user_message ).html() + '</div>'
            : '';

        const html =
            '<div class="ss-sync-toast ss-toast-success">' +
                '<div class="ss-toast-header">' +
                    ( typeLabel ? '<span class="ss-badge ss-badge-type">' + typeLabel + '</span>' : '' ) +
                    dateBadge +
                '</div>' +
                '<div class="ss-toast-stats">' + parts.join( '' ) + '</div>' +
                detail +
            '</div>';

        $btn.after( html );
    }

    let activeJobPollTimer = null;

    function stopActiveJobPoll() {
        if ( activeJobPollTimer ) {
            clearInterval( activeJobPollTimer );
            activeJobPollTimer = null;
        }
    }

    // FIX M-19: this used to poll every visible connection every 2.5s for as long as the
    // tab stayed open, regardless of whether any sync job was actually running — it only
    // required a connection's status element to exist in the DOM. Manual "Sync Now" clicks
    // are handled by their own separate watch (see runManualSync()); this interval exists
    // only to pick up a job that's *already* running on page load (e.g. from a background
    // cron/webhook sync), so once a full round confirms nothing is active, it stops.
    function pollAllActiveJobs() {
        if ( ! sheetsync.rest_url ) {
            return;
        }
        const connIds = collectProgressConnIds();
        if ( ! connIds.length ) {
            stopActiveJobPoll();
            return;
        }
        let pending    = connIds.length;
        let anyActive  = false;
        connIds.forEach( function( connId ) {
            fetchActiveJob( connId )
                .done( function( res ) {
                    const job = res.job || {};
                    if ( job && job.id && job.status !== 'completed' && job.status !== 'failed' ) {
                        anyActive = true;
                    }
                    handleActiveJobPollResult( connId, job );
                } )
                .always( function() {
                    pending--;
                    if ( pending === 0 && ! anyActive ) {
                        stopActiveJobPoll();
                    }
                } );
        } );
    }

    function scheduleActiveJobPoll() {
        stopActiveJobPoll();
        if ( ! collectProgressConnIds().length ) {
            return;
        }
        pollAllActiveJobs();
        activeJobPollTimer = setInterval( pollAllActiveJobs, 2500 );
    }

    scheduleActiveJobPoll();

    document.addEventListener( 'visibilitychange', function() {
        if ( document.visibilityState !== 'visible' ) {
            return;
        }
        Object.keys( jobWatchers ).forEach( function( key ) {
            const watcher = jobWatchers[ key ];
            if ( watcher && typeof watcher.kick === 'function' ) {
                watcher.kick();
            }
        } );
        pollAllActiveJobs();
    } );

    
// ── Delete connection confirmation ────────────────────────────────────────
    $( document ).on( 'submit', '.ss-delete-form', function() {
        return window.confirm( sheetsync.i18n.confirm_delete );
    } );

    
    window.sheetsyncRunManualSync = runManualSync;

}( jQuery ) );
