/* global sheetsync, jQuery */
( function( $ ) {
    'use strict';

// FIX Minor: escape href values the same way text nodes already are in this file
// (defense-in-depth consistency fix).
    function escAttr( str ) {
        return String( str === null || str === undefined ? '' : str )
            .replace( /&/g, '&amp;' )
            .replace( /"/g, '&quot;' )
            .replace( /</g, '&lt;' )
            .replace( />/g, '&gt;' );
    }

// ── Share-required error detail (ported from the unused admin-script.js bundle —
//    this connection-edit.js bundle never loaded that file, so the "share this sheet
//    with our service account" error used to throw a ReferenceError here) ─────────
    function ssBuildShareErrorHtml( data ) {
        const $wrap = $( '<div>' ).addClass( 'ss-share-error-detail' );
        $wrap.append( $( '<p>' ).text( data.message || '' ) );

        const email = data.share_email || sheetsync.account_email || '';
        if ( email ) {
            const $emailRow = $( '<p>' );
            $emailRow.append( $( '<code>' ).text( email ) );
            $emailRow.append( ' ' );
            const $copy = $( '<button>', {
                type  : 'button',
                class : 'button button-small ss-copy-email-btn',
                text  : sheetsync.i18n.copy_email || 'Copy email',
            } ).attr( 'data-email', email );
            $emailRow.append( $copy );
            $wrap.append( $emailRow );
        }

        const steps = data.share_steps || sheetsync.share_steps || [];
        if ( steps.length ) {
            const $ol = $( '<ol>' );
            steps.forEach( function( step ) {
                $ol.append( $( '<li>' ).text( step ) );
            } );
            $wrap.append( $ol );
        }
        return $wrap;
    }

// ── Check sheet before sync ────────────────────────────────────────────────
    $( document ).on( 'click', '.ss-check-sheet-btn', function( e ) {
        e.preventDefault();
        const $btn    = $( this );
        const connId  = $btn.data( 'connection-id' );
        const $panel  = $( '#ss-sheet-check-results' );
        const orig    = $btn.html();

        $btn.prop( 'disabled', true ).html(
            '<span class="dashicons dashicons-update ss-spin"></span> ' + ( sheetsync.i18n.checking_sheet || 'Checking…' )
        );
        $panel.show().html( '<p class="ss-check-loading">' + ( sheetsync.i18n.checking_sheet || 'Checking…' ) + '</p>' );

        $.post( sheetsync.ajax_url, {
            action        : 'sheetsync_check_sheet',
            nonce         : sheetsync.nonce,
            connection_id : connId,
        } )
        .done( function( response ) {
            if ( ! response.success || ! response.data ) {
                $panel.html( '<p class="ss-check-item ss-check-error">❌ ' + ( response.data && response.data.message ? response.data.message : 'Check failed' ) + '</p>' );
                return;
            }
            const d      = response.data;
            const issues = d.issues || [];
            const stats  = d.stats || {};
            const summary = d.summary || {};
            const products = summary.products || {};
            const counts = summary.counts || {};
            const totalRows = parseInt( products.total_rows, 10 ) || parseInt( d.rows_checked, 10 ) || 0;
            const ready = summary.ready === true || d.ok === true;

            let html = '<div class="ss-check-summary ' + ( ready ? 'ss-check-ok' : 'ss-check-bad' ) + '">' +
                ( ready ? '✅ ' : '⚠️ ' ) +
                ( ready ? ( sheetsync.i18n.check_passed || 'Ready to import' ) : ( sheetsync.i18n.check_failed || 'Fix issues before sync' ) ) +
                '</div>';

            html += '<div class="ss-check-summary-grid">' +
                '<div class="ss-check-summary-block"><strong>' + ( sheetsync.i18n.check_summary_products || 'Products' ) + '</strong><ul>' +
                '<li>' + ( sheetsync.i18n.check_stats_simple || 'Simple' ) + ': ' + ( parseInt( products.simple, 10 ) || parseInt( stats.simple, 10 ) || 0 ) + '</li>' +
                '<li>' + ( sheetsync.i18n.check_stats_parents || 'Variable parents' ) + ': ' + ( parseInt( products.variable_parents, 10 ) || parseInt( stats.variable_parents, 10 ) || 0 ) + '</li>' +
                '<li>' + ( sheetsync.i18n.check_stats_variations || 'Variations' ) + ': ' + ( parseInt( products.variations, 10 ) || parseInt( stats.variations, 10 ) || 0 ) + '</li>' +
                '<li>' + ( sheetsync.i18n.check_total_rows || 'Total rows' ) + ': ' + totalRows + '</li>' +
                '</ul></div>';

            html += '<div class="ss-check-summary-block"><strong>' + ( sheetsync.i18n.check_summary_errors || 'Errors' ) + '</strong><ul>' +
                '<li>' + ( sheetsync.i18n.check_invalid_prices || 'Invalid prices' ) + ': ' + ( parseInt( counts.invalid_prices, 10 ) || 0 ) + '</li>' +
                '<li>' + ( sheetsync.i18n.check_duplicate_sku || 'Duplicate SKU' ) + ': ' + ( parseInt( counts.duplicate_sku, 10 ) || 0 ) + '</li>' +
                '<li>' + ( sheetsync.i18n.check_missing_required || 'Missing required fields' ) + ': ' + ( parseInt( counts.missing_required, 10 ) || 0 ) + '</li>' +
                '</ul></div>';

            html += '<div class="ss-check-summary-block"><strong>' + ( sheetsync.i18n.check_summary_warnings || 'Warnings' ) + '</strong><ul>' +
                '<li>' + ( sheetsync.i18n.check_missing_attributes || 'Missing attributes' ) + ': ' + ( parseInt( counts.missing_attributes, 10 ) || 0 ) + '</li>' +
                '<li>' + ( sheetsync.i18n.check_missing_terms || 'Missing attribute values' ) + ': ' + ( parseInt( counts.missing_attribute_terms, 10 ) || 0 ) + '</li>' +
                '</ul></div></div>';

            html += '<ul class="ss-check-list">';
            issues.forEach( function( item ) {
                const icon = item.level === 'error' ? '❌' : ( item.level === 'warn' ? '⚠️' : '✅' );
                let link = '';
                if ( item.edit_url ) {
                    link = ' <a href="' + escAttr( item.edit_url ) + '" target="_blank" rel="noopener">Edit product</a>';
                }
                let detail = '';
                if ( item.column || item.value || item.expected ) {
                    detail = '<div class="ss-check-detail">';
                    if ( item.column ) {
                        detail += '<span class="ss-check-detail-line"><strong>' + ( sheetsync.i18n.check_column || 'Column' ) + ':</strong> ' + $( '<span>' ).text( item.column ).html() + '</span>';
                    }
                    if ( item.value ) {
                        detail += '<span class="ss-check-detail-line"><strong>' + ( sheetsync.i18n.check_value || 'Value' ) + ':</strong> ' + $( '<span>' ).text( item.value ).html() + '</span>';
                    }
                    if ( item.expected ) {
                        detail += '<span class="ss-check-detail-line"><strong>' + ( sheetsync.i18n.check_expected || 'Expected' ) + ':</strong> ' + $( '<span>' ).text( item.expected ).html() + '</span>';
                    }
                    detail += '</div>';
                }
                html += '<li class="ss-check-item ss-check-' + item.level + '">' + icon + ' ' +
                    $( '<span>' ).text( item.message || '' ).html() + link + detail + '</li>';
            } );
            html += '</ul>';
            $panel.html( html );
        } )
        .fail( function() {
            $panel.html( '<p class="ss-check-item ss-check-error">❌ Request failed.</p>' );
        } )
        .always( function() {
            $btn.prop( 'disabled', false ).html( orig );
        } );
    } );

    
// ── Recommended column layout (A–U) ───────────────────────────────────────
    $( document ).on( 'click', '.ss-write-template-btn', function( e ) {
        e.preventDefault();
        const $btn   = $( this );
        const connId = $btn.data( 'connection-id' );
        const orig   = $btn.html();
        $btn.prop( 'disabled', true ).text( 'Writing…' );
        $.post( sheetsync.ajax_url, {
            action        : 'sheetsync_write_template',
            nonce         : sheetsync.nonce,
            connection_id : connId,
        } )
        .done( function( res ) {
            if ( res.success ) {
                alert( res.data.message || 'Done' );
            } else {
                alert( ( res.data && res.data.message ) || 'Failed' );
            }
        } )
        .fail( function() { alert( 'Request failed' ); } )
        .always( function() { $btn.prop( 'disabled', false ).html( orig ); } );
    } );

    $( document ).on( 'click', '.ss-apply-recommended-map-btn', function( e ) {
        e.preventDefault();
        const preset = $( this ).data( 'map-preset' ) || 'full';
        const map = preset === 'minimal'
            ? ( sheetsync.minimal_map || {} )
            : ( sheetsync.recommended_map || {} );
        Object.keys( map ).forEach( function( field ) {
            const cfg = map[ field ];
            const $col = $( 'input[name="field_map[' + field + '][column]"]' );
            const $key = $( 'input[name="field_map[' + field + '][key]"]' );
            if ( $col.length && cfg.column ) {
                $col.val( cfg.column );
            }
            if ( $key.length ) {
                $key.prop( 'checked', field === 'product_id' ? false : !! cfg.key );
            }
        } );
        $( '.ss-apply-recommended-map-btn' ).after(
            '<span class="ss-recommended-applied" style="color:#059669;margin-left:8px;">✅ Applied — click Save Field Mapping.</span>'
        );
        setTimeout( function() {
            $( '.ss-recommended-applied' ).fadeOut( function() { $( this ).remove(); } );
        }, 6000 );
    } );

    $( document ).on( 'click', '#ss-test-image-url-btn, .ss-conn-test-image-url-btn', function( e ) {
        e.preventDefault();
        const $btn  = $( this );
        const $conn = $btn.closest( '.ss-catalog-image-test' );
        const url   = ( $conn.length ? $conn.find( '#ss-conn-test-image-url' ).val() : $( '#ss-test-image-url' ).val() || '' ).trim();
        const $out  = $conn.length ? $conn.find( '#ss-conn-test-image-url-result' ) : $( '#ss-test-image-url-result' );
        $out.text( '…' );
        $.post( sheetsync.ajax_url, {
            action    : 'sheetsync_test_image_url',
            nonce     : sheetsync.nonce,
            image_url : url,
        } )
        .done( function( res ) {
            if ( res.success ) {
                $out.css( 'color', '#065f46' ).text( '✅ ' + ( res.data.message || 'OK' ) );
            } else {
                $out.css( 'color', '#991b1b' ).text( '❌ ' + ( res.data && res.data.message ? res.data.message : 'Failed' ) );
            }
        } )
        .fail( function() { $out.css( 'color', '#991b1b' ).text( '❌ Request failed' ); } );
    } );

    // ── Spreadsheet URL → ID ───────────────────────────────────────────────────
    function ssExtractSpreadsheetId( input ) {
        const raw = ( input || '' ).trim();
        if ( ! raw ) {
            return '';
        }
        const match = raw.match( /spreadsheets\/d\/([a-zA-Z0-9_-]+)/ );
        return match ? match[1] : raw;
    }

    function ssApplySpreadsheetUrl( $source, $target ) {
        const id = ssExtractSpreadsheetId( $source.val() );
        if ( id ) {
            $target.val( id );
        }
    }

    $( document ).on( 'input paste', '#spreadsheet_url', function() {
        ssApplySpreadsheetUrl( $( this ), $( '#spreadsheet_id' ) );
    } );

    $( document ).on( 'blur', '#spreadsheet_id', function() {
        const id = ssExtractSpreadsheetId( $( this ).val() );
        if ( id && id !== $( this ).val().trim() ) {
            $( this ).val( id );
        }
    } );

    
// ── Copy service account email ─────────────────────────────────────────────
    $( document ).on( 'click', '.ss-copy-email-btn', function() {
        const email = $( this ).data( 'email' ) || sheetsync.account_email || '';
        if ( ! email ) {
            return;
        }
        const $btn = $( this );
        navigator.clipboard.writeText( email ).then( function() {
            const orig = $btn.text();
            $btn.text( sheetsync.i18n.copied || 'Copied!' );
            setTimeout( function() { $btn.text( orig ); }, 2000 );
        } );
    } );

    
// ── Sheet readiness stepper ───────────────────────────────────────────────
    function ssReadinessFormParams() {
        let spreadsheetId = $( '#spreadsheet_id' ).val().trim();
        if ( $( '#spreadsheet_url' ).length && ! spreadsheetId ) {
            ssApplySpreadsheetUrl( $( '#spreadsheet_url' ), $( '#spreadsheet_id' ) );
            spreadsheetId = $( '#spreadsheet_id' ).val().trim();
        }
        spreadsheetId = ssExtractSpreadsheetId( spreadsheetId );
        return {
            connection_id  : parseInt( $( 'input[name="connection_id"]' ).val(), 10 ) || sheetsync.watch_connection_id || 0,
            spreadsheet_id : spreadsheetId,
            sheet_name     : $( '#sheet_name' ).val().trim(),
            header_row     : parseInt( $( 'input[name="header_row"]' ).val(), 10 ) || 1,
        };
    }

    function ssRenderSheetReadinessCompact( readiness ) {
        const $card = $( '#ss-sheet-readiness-card-sync' );
        if ( ! $card.length || ! readiness ) {
            return;
        }
        const allOk = !! readiness.ok;
        $card.removeClass( 'ss-sheet-readiness-ok ss-sheet-readiness-warn' )
            .addClass( allOk ? 'ss-sheet-readiness-ok' : 'ss-sheet-readiness-warn' );
        $card.find( '.ss-sheet-readiness-title .dashicons' )
            .removeClass( 'dashicons-yes-alt dashicons-warning' )
            .addClass( allOk ? 'dashicons-yes-alt' : 'dashicons-warning' );
        $( '#ss-sheet-readiness-sync-message' ).text( readiness.message || '' );
        const $fix = $card.find( '.ss-sheet-readiness-actions a.button-primary' );
        if ( readiness.fix_url ) {
            if ( $fix.length ) {
                $fix.attr( 'href', readiness.fix_url );
            }
        }
    }

    function ssRenderSheetReadiness( readiness ) {
        const $card = $( '#ss-sheet-readiness-card' );
        if ( ! $card.length || ! readiness ) {
            ssRenderSheetReadinessCompact( readiness );
            return;
        }

        const i18n = sheetsync.i18n || {};
        const allOk  = !! readiness.ok;
        $card.removeClass( 'ss-sheet-readiness-ok ss-sheet-readiness-warn' )
            .addClass( allOk ? 'ss-sheet-readiness-ok' : 'ss-sheet-readiness-warn' );
        $card.find( '.ss-sheet-readiness-title .dashicons' )
            .removeClass( 'dashicons-yes-alt dashicons-warning' )
            .addClass( allOk ? 'dashicons-yes-alt' : 'dashicons-warning' );

        ( readiness.steps || [] ).forEach( function( step ) {
            const key = step.key || '';
            const $li = $card.find( '.ss-sheet-readiness-step[data-step="' + key + '"]' );
            if ( ! $li.length ) {
                return;
            }
            const ok = !! step.ok;
            $li.removeClass( 'is-done is-pending' ).addClass( ok ? 'is-done' : 'is-pending' );
            $li.find( '.ss-sheet-readiness-step-hint' ).text( step.hint || '' );
            $li.find( '.ss-sheet-readiness-step-status' ).text( ok ? '\u2713' : '!' );
            const $fix = $li.find( '.ss-sheet-readiness-step-fix' );
            if ( ok ) {
                $fix.remove();
            } else if ( step.fix_url ) {
                if ( $fix.length ) {
                    $fix.attr( 'href', step.fix_url ).text( step.fix_label || 'Fix' );
                } else {
                    $li.find( '.ss-sheet-readiness-step-body' ).append(
                        $( '<a>', { class: 'ss-sheet-readiness-step-fix', href: step.fix_url, text: step.fix_label || 'Fix' } )
                    );
                }
            }
        } );

        $( '#ss-sheet-readiness-summary' ).text( readiness.message || '' );

        const preview = readiness.header_preview || [];
        const $preview = $( '#ss-sheet-readiness-header-preview' );
        if ( preview.length ) {
            let listText = preview.join( ', ' );
            const total = parseInt( readiness.header_count, 10 ) || preview.length;
            if ( total > preview.length ) {
                listText += ' (+' + ( total - preview.length ) + ' more)';
            }
            $( '#ss-sheet-readiness-header-list' ).text( listText );
            $preview.prop( 'hidden', false );
        } else {
            $preview.prop( 'hidden', true );
        }

        if ( readiness.spreadsheet_id ) {
            $card.attr( 'data-spreadsheet-id', readiness.spreadsheet_id );
            const sheetUrl = 'https://docs.google.com/spreadsheets/d/' + encodeURIComponent( readiness.spreadsheet_id ) + '/edit';
            let $open = $( '#ss-sheet-readiness-open' );
            if ( ! $open.length ) {
                $open = $( '<a>', {
                    id    : 'ss-sheet-readiness-open',
                    class : 'button',
                    href  : sheetUrl,
                    target: '_blank',
                    rel   : 'noopener noreferrer',
                    text  : i18n.open_in_sheets || 'Open in Google Sheets',
                } );
                $card.find( '.ss-sheet-readiness-actions' ).append( $open );
            } else {
                $open.attr( 'href', sheetUrl );
            }
        }

        const $panel = $( '#ss-intent-sync-panel' );
        if ( $panel.length ) {
            $panel.attr( 'data-sheet-ready', allOk ? '1' : '0' );
            if ( readiness.fix_url ) {
                $panel.attr( 'data-sheet-fix-url', readiness.fix_url );
            }
        }

        ssRenderSheetReadinessCompact( readiness );
    }

    function ssRequestSheetReadiness( $btn ) {
        const i18n   = sheetsync.i18n || {};
        const params = ssReadinessFormParams();
        const orig   = $btn ? $btn.html() : '';

        if ( $btn ) {
            $btn.prop( 'disabled', true ).html(
                '<span class="dashicons dashicons-update ss-spin"></span> ' + ( i18n.readiness_checking || 'Checking…' )
            );
        }

        return $.post( sheetsync.ajax_url, $.extend( { action: 'sheetsync_get_sheet_readiness', nonce: sheetsync.nonce }, params ) )
        .done( function( response ) {
            if ( response.success && response.data ) {
                ssRenderSheetReadiness( response.data );
            }
        } )
        .always( function() {
            if ( $btn ) {
                $btn.prop( 'disabled', false ).html( orig );
            }
        } );
    }

    $( document ).on( 'click', '#ss-sheet-readiness-refresh', function( e ) {
        e.preventDefault();
        ssRequestSheetReadiness( $( this ) );
    } );

    // ── Test Connection ────────────────────────────────────────────────────────
    $( document ).on( 'click', '#ss-test-connection', function( e ) {
        e.preventDefault();

        const $btn = $( this );
        let spreadsheetId = $( '#spreadsheet_id' ).val().trim();
        const sheetName = $( '#sheet_name' ).val().trim();
        const $result = $( '#ss-test-result' );

        if ( $( '#spreadsheet_url' ).length && ! spreadsheetId ) {
            ssApplySpreadsheetUrl( $( '#spreadsheet_url' ), $( '#spreadsheet_id' ) );
            spreadsheetId = $( '#spreadsheet_id' ).val().trim();
        }

        spreadsheetId = ssExtractSpreadsheetId( spreadsheetId );
        if ( spreadsheetId ) {
            $( '#spreadsheet_id' ).val( spreadsheetId );
        }

        if ( ! spreadsheetId ) {
            $result.attr( 'class', 'ss-test-result error' )
                .text( sheetsync.i18n.paste_url_or_id || 'Please enter a Spreadsheet ID or URL first.' )
                .show();
            return;
        }

        $btn.text( sheetsync.i18n.testing ).prop( 'disabled', true );
        $result.hide().empty();

        $.post( sheetsync.ajax_url, {
            action         : 'sheetsync_test_connection',
            nonce          : sheetsync.nonce,
            spreadsheet_id : spreadsheetId,
            sheet_name     : sheetName,
            connection_id  : parseInt( $( 'input[name="connection_id"]' ).val(), 10 ) || sheetsync.watch_connection_id || 0,
            header_row     : parseInt( $( 'input[name="header_row"]' ).val(), 10 ) || 1,
        } )
        .done( function( response ) {
            if ( response.success ) {
                const d = response.data;

                const $strong = $( '<strong>' ).text( '\u2713 Connected to: ' );
                const $title  = $( document.createTextNode( d.title ) );
                const $sheets = $( document.createTextNode(
                    ' \u2014 Sheets: ' + ( d.sheets ? d.sheets.length : 0 )
                ) );
                $result.attr( 'class', 'ss-test-result success' )
                       .empty()
                       .append( $strong, $title, $( '<br>' ), $sheets );

                const sheetUrl = 'https://docs.google.com/spreadsheets/d/' + encodeURIComponent( spreadsheetId ) + '/edit';
                const $openLink = $( '<a>', {
                    href   : sheetUrl,
                    target : '_blank',
                    rel    : 'noopener noreferrer',
                    class  : 'button button-small',
                    text   : sheetsync.i18n.open_in_sheets || 'Open in Google Sheets',
                } );
                $result.append( $( '<p>' ).css( 'marginTop', '8px' ).append( $openLink ) );

                if ( d.sheet_tab_warning ) {
                    $result.append( $( '<p>' ).css( { color: '#b45309', marginTop: '8px' } ).text( d.sheet_tab_warning ) );
                } else if ( d.sheet_tab_found && sheetName ) {
                    $result.append( $( '<p>' ).css( { color: '#059669', marginTop: '8px' } ).text( '\u2713 Tab "' + sheetName + '" found.' ) );
                }

                if ( d.sheets && $( '#sheet_name_select' ).length ) {
                    const $sel = $( '#sheet_name_select' );
                    const cur  = $sel.data( 'current' );
                    $sel.empty();
                    d.sheets.forEach( function( s ) {
                        $sel.append( $( '<option>', { value: s, text: s } ).prop( 'selected', s === cur ) );
                    } );
                    $sel.closest( '.ss-sheet-select-row' ).show();
                }

                if ( d.readiness ) {
                    ssRenderSheetReadiness( d.readiness );
                }

                $result.show();
            } else {
                const d = response.data || {};
                $result.attr( 'class', 'ss-test-result error' ).empty();
                if ( d.error_type === 'share_required' ) {
                    $result.append( ssBuildShareErrorHtml( d ) );
                } else {
                    $result.text( '\u2717 ' + ( d.message || 'Connection failed.' ) );
                }
                $result.show();
            }
        } )
        .fail( function() {
            $result.attr( 'class', 'ss-test-result error' ).text( '\u2717 Request failed.' ).show();
        } )
        .always( function() {
            $btn.text( sheetsync.i18n.test_connection || 'Test Connection' ).prop( 'disabled', false );
        } );
    } );

    // ── Copy to clipboard ──────────────────────────────────────────────────────
    $( document ).on( 'click', '.ss-copy-btn', function() {
        const target = $( this ).data( 'target' );
        const text   = $( target ).text();
        navigator.clipboard.writeText( text ).then( () => {
            const $btn = $( this );
            $btn.text( 'Copied!' );
            setTimeout( () => $btn.text( 'Copy' ), 2000 );
        } );
    } );

    // ── Field Mapping form validation ─────────────────────────────────────────
    $( document ).on( 'submit', 'form:has(.column-input)', function( e ) {
        let hasMapping = false;
        let hasIdentity = false;
        let keyFieldSet = false;
        let keyFieldHasColumn = true;

        $( '.column-input:enabled', this ).each( function() {
            const val = $( this ).val().trim();
            const $row = $( this ).closest( 'tr' );
            const isKey = $row.find( 'input[type="checkbox"]' ).is( ':checked' );
            const nameMatch = ( $( this ).attr( 'name' ) || '' ).match( /field_map\[([^\]]+)\]/ );
            const fieldKey = nameMatch ? nameMatch[1] : '';

            if ( val !== '' ) {
                hasMapping = true;
                if ( fieldKey === '_sku' || fieldKey === 'product_id' ) {
                    hasIdentity = true;
                }
            }
            if ( isKey ) {
                keyFieldSet = true;
                if ( val === '' ) keyFieldHasColumn = false;
            }
        } );

        if ( ! hasMapping ) {
            e.preventDefault();
            alert( sheetsync.i18n.field_map_required );
            return false;
        }

        if ( hasMapping && ! hasIdentity ) {
            e.preventDefault();
            alert( sheetsync.i18n.identity_column_required || 'Map SKU or Product ID.' );
            return false;
        }

        if ( keyFieldSet && ! keyFieldHasColumn ) {
            // Warn if key field has no column, but do not block save
            if ( ! window.confirm( sheetsync.i18n.key_field_empty_confirm ) ) {
                e.preventDefault();
                return false;
            }
        }
    } );
    $( document ).on( 'input', '.column-input', function() {
        this.value = this.value.toUpperCase().replace( /[^A-Z]/g, '' );
    } );

    // ── Delete connection confirmation ────────────────────────────────────────
    $( document ).on( 'submit', '.ss-delete-form', function() {
        return window.confirm( sheetsync.i18n.confirm_delete );
    } );

    // ── Apply filters, banding, row groups (WC → Sheet) ───────────────────────
    $( document ).on( 'click', '.ss-apply-sheet-formatting-btn', function( e ) {
        e.preventDefault();
        const $btn   = $( this );
        const connId = $btn.data( 'connection-id' );
        const orig   = $btn.html();

        $btn.prop( 'disabled', true ).html(
            '<span class="dashicons dashicons-update ss-spin"></span> ' + ( sheetsync.i18n.applying_formatting || 'Applying filters & styling…' )
        );

        $.post( sheetsync.ajax_url, {
            action        : 'sheetsync_apply_sheet_formatting',
            nonce         : sheetsync.nonce,
            connection_id : connId,
        } )
        .done( function( response ) {
            const msg = response.success
                ? ( response.data.message || 'OK' )
                : ( response.data && response.data.message ) || sheetsync.i18n.sync_error;
            syncFeedbackAnchor( $btn ).after(
                '<div class="ss-sync-toast ' + ( response.success ? 'ss-toast-success' : 'ss-toast-error' ) + '">' +
                $( '<span>' ).text( msg ).html() + '</div>'
            );
        } )
        .fail( function() {
            syncFeedbackAnchor( $btn ).after(
                '<div class="ss-sync-toast ss-toast-error">' + sheetsync.i18n.sync_error + '</div>'
            );
        } )
        .always( function() {
            $btn.prop( 'disabled', false ).html( orig );
        } );
    } );

    // ── Write export headers (WC → Sheet) ─────────────────────────────────────
    $( document ).on( 'click', '.ss-prepare-sheet-headers-btn', function( e ) {
        e.preventDefault();
        const $btn   = $( this );
        const connId = $btn.data( 'connection-id' );
        const orig   = $btn.html();

        $btn.prop( 'disabled', true ).html(
            '<span class="dashicons dashicons-update ss-spin"></span> ' + ( sheetsync.i18n.writing_headers || 'Writing headers…' )
        );

        $.post( sheetsync.ajax_url, {
            action        : 'sheetsync_write_export_headers',
            nonce         : sheetsync.nonce,
            connection_id : connId,
        } )
        .done( function( response ) {
            const msg = response.success
                ? ( response.data.message || 'OK' )
                : ( response.data && response.data.message ) || sheetsync.i18n.sync_error;
            syncFeedbackAnchor( $btn ).after(
                '<div class="ss-sync-toast ' + ( response.success ? 'ss-toast-success' : 'ss-toast-error' ) + '">' +
                $( '<span>' ).text( msg ).html() + '</div>'
            );
        } )
        .fail( function() {
            syncFeedbackAnchor( $btn ).after(
                '<div class="ss-sync-toast ss-toast-error">' + sheetsync.i18n.sync_error + '</div>'
            );
        } )
        .always( function() {
            $btn.prop( 'disabled', false ).html( orig );
        } );
    } );

    // ── Header auto-map one-flow (preview → review → apply) ───────────────────
    function headerMapFlowContext( $el ) {
        const $flow = $el.closest( '#ss-header-map-flow, .ss-header-map-flow' );
        return {
            $flow  : $flow,
            connId : parseInt( $flow.data( 'connection-id' ), 10 ) || 0,
            nonce  : $flow.data( 'nonce' ) || sheetsync.nonce,
            $status: $flow.find( '.ss-header-map-status' ),
            $review: $flow.find( '#ss-header-map-review' ),
        };
    }

    function setHeaderMapStep( $flow, step ) {
        if ( ! $flow || ! $flow.length ) {
            return;
        }
        const order = { read: 1, review: 2, save: 3 };
        const active = order[ step ] || 1;
        $flow.find( '.ss-header-map-step' ).each( function() {
            const $s = $( this );
            const n  = order[ $s.data( 'step' ) ] || 0;
            $s.removeClass( 'is-active is-done' );
            if ( n < active ) {
                $s.addClass( 'is-done' );
            } else if ( n === active ) {
                $s.addClass( 'is-active' );
            }
        } );
    }

    function applyMatchedFieldsToForm( matched ) {
        ( matched || [] ).forEach( function( m ) {
            const $input = $( 'input[name="field_map[' + m.wc_field + '][column]"]' );
            if ( ! $input.length ) {
                return;
            }
            $input.prop( 'disabled', false );
            const highlight = m.wc_field === 'product_id' ? '#dbeafe' : '#dcfce7';
            $input.val( m.col_letter ).css( 'background', highlight ).trigger( 'change' );
            const $row = $input.closest( 'tr' );
            if ( m.wc_field === 'product_id' ) {
                $row.addClass( 'ss-identity-matched' );
            }
            const $cb = $row.find( 'input[type="checkbox"]' );
            $cb.prop( 'disabled', false );
            if ( m.wc_field === '_sku' ) {
                $cb.prop( 'checked', true );
            } else if ( m.wc_field === 'product_id' ) {
                $cb.prop( 'checked', false );
            }
        } );
        $( '#ss-mapping-table-advanced' ).show();
        $( '.ss-advanced-mapping-wrap' ).show();
    }

    function renderHeaderMapReview( ctx, d ) {
        d = d || {};
        const i18n = sheetsync.i18n || {};
        const $tbody = ctx.$review.find( '#ss-header-map-tbody' );
        $tbody.empty();

        ( d.matched || [] ).forEach( function( m ) {
            $tbody.append(
                '<tr><td><code>' + $( '<span>' ).text( m.col_letter || '' ).html() + '</code></td>' +
                '<td>' + $( '<span>' ).text( m.header || '' ).html() + '</td>' +
                '<td><strong>' + $( '<span>' ).text( m.label || m.wc_field || '' ).html() + '</strong></td></tr>'
            );
        } );

        const $unmatched = ctx.$review.find( '#ss-header-map-unmatched' );
        if ( d.unmatched && d.unmatched.length ) {
            const list = d.unmatched.map( function( u ) {
                return ( u.col_letter || '?' ) + '=' + ( u.header || '?' );
            } ).join( ', ' );
            $unmatched.html(
                '<strong>' + ( i18n.header_map_unmatched || 'Unmatched:' ) + '</strong> ' +
                $( '<span>' ).text( list ).html()
            ).prop( 'hidden', false );
        } else {
            $unmatched.prop( 'hidden', true ).empty();
        }

        const $identity = ctx.$review.find( '#ss-header-map-identity-warn' );
        if ( d.has_identity === false ) {
            $identity.text( i18n.header_map_identity_warn || '' ).prop( 'hidden', false );
        } else {
            $identity.prop( 'hidden', true ).empty();
        }

        let intro = d.notice || i18n.header_map_preview_ok || '';
        if ( ! intro && d.matched && d.matched.length ) {
            intro = d.matched.length + ' ' + ( i18n.fields_matched || 'matched' );
        }
        ctx.$review.find( '.ss-header-map-review-intro' ).text( intro );

        const canApply = ( d.matched && d.matched.length > 0 );
        ctx.$review.find( '.ss-header-map-apply-btn' ).prop( 'disabled', ! canApply );
        ctx.$review.prop( 'hidden', false );
        setHeaderMapStep( ctx.$flow, 'review' );
    }

    function requestHeaderMap( ctx, flowStep, $btn, origHtml ) {
        const i18n = sheetsync.i18n || {};
        ctx.$status.removeClass( 'is-error is-success' ).text(
            flowStep === 'preview'
                ? ( i18n.header_map_reading || i18n.importing || 'Reading…' )
                : ( i18n.header_map_applying || 'Saving…' )
        );
        if ( $btn ) {
            $btn.prop( 'disabled', true );
        }

        return $.post( sheetsync.ajax_url, {
            action        : 'sheetsync_import_headers',
            nonce         : ctx.nonce,
            connection_id : ctx.connId,
            flow_step     : flowStep,
        } ).always( function() {
            if ( $btn ) {
                $btn.prop( 'disabled', false ).html( origHtml );
            }
        } );
    }

    $( document ).on( 'click', '.ss-import-headers-btn, .ss-header-map-start-btn', function( e ) {
        e.preventDefault();

        const $btn  = $( this );
        const ctx   = headerMapFlowContext( $btn );
        const orig  = $btn.html();

        if ( ! ctx.connId ) {
            ctx.$status.addClass( 'is-error' ).text( '❌ Invalid connection.' );
            return;
        }

        ctx.$review.find( '#ss-header-map-sync-cta' ).prop( 'hidden', true );
        setHeaderMapStep( ctx.$flow, 'read' );

        requestHeaderMap( ctx, 'preview', $btn, orig )
        .done( function( response ) {
            const i18n = sheetsync.i18n || {};
            if ( ! response.success ) {
                const msg = ( response.data && response.data.message ) || 'Import failed.';
                ctx.$status.addClass( 'is-error' ).text( '❌ ' + msg );
                return;
            }
            const d = response.data || {};
            if ( ! d.matched || ! d.matched.length ) {
                ctx.$status.addClass( 'is-error' ).text( '❌ ' + ( i18n.header_map_no_matches || 'No matches.' ) );
                ctx.$review.prop( 'hidden', true );
                return;
            }
            ctx.$status.addClass( 'is-success' ).text( '✅ ' + d.matched.length + ' ' + ( i18n.fields_matched || 'matched' ) );
            renderHeaderMapReview( ctx, d );
        } )
        .fail( function( jqXHR ) {
            let errMsg = '❌ Request failed.';
            try {
                const resp = JSON.parse( jqXHR.responseText );
                if ( resp && resp.data && resp.data.message ) {
                    errMsg = '❌ ' + resp.data.message;
                }
            } catch ( err ) {}
            if ( jqXHR.status === 429 || errMsg.toLowerCase().indexOf( 'quota' ) !== -1 ) {
                errMsg = '⏳ Google API quota exceeded. Wait 30–60 seconds and try again.';
            }
            ctx.$status.addClass( 'is-error' ).text( errMsg );
        } );
    } );

    $( document ).on( 'click', '.ss-header-map-apply-btn', function( e ) {
        e.preventDefault();

        const $btn  = $( this );
        const ctx   = headerMapFlowContext( $btn );
        const i18n  = sheetsync.i18n || {};
        const orig  = $btn.html();

        if ( ! ctx.connId ) {
            return;
        }

        setHeaderMapStep( ctx.$flow, 'save' );
        requestHeaderMap( ctx, 'apply', $btn, orig )
        .done( function( response ) {
            if ( ! response.success ) {
                const msg = ( response.data && response.data.message ) || 'Save failed.';
                ctx.$status.addClass( 'is-error' ).text( '❌ ' + msg );
                setHeaderMapStep( ctx.$flow, 'review' );
                return;
            }
            const d = response.data || {};
            applyMatchedFieldsToForm( d.matched || [] );

            if ( d.auto_generated ) {
                $( '#sheetsync_map_profile' ).val( 'full' );
                $( 'input[name="ss_map_profile_ui"][value="full"]' ).prop( 'checked', true );
                $( '.ss-map-profile-card' ).removeClass( 'is-selected' );
                $( 'input[name="ss_map_profile_ui"][value="full"]' ).closest( '.ss-map-profile-card' ).addClass( 'is-selected' );
            } else {
                $( '#sheetsync_map_profile' ).val( 'custom' );
                $( 'input[name="ss_map_profile_ui"][value="custom"]' ).prop( 'checked', true );
            }

            let msg = i18n.header_map_applied || 'Mapping saved!';
            if ( d.notice ) {
                msg = d.notice;
            } else if ( d.matched && d.matched.length ) {
                msg = '✅ ' + d.matched.length + ' ' + ( i18n.fields_matched || 'saved' );
            }
            ctx.$status.removeClass( 'is-error' ).addClass( 'is-success' ).text( msg );
            ctx.$review.find( '#ss-header-map-sync-cta' ).prop( 'hidden', false );
            setHeaderMapStep( ctx.$flow, 'save' );
            ctx.$flow.find( '.ss-header-map-step[data-step="save"]' ).addClass( 'is-done' );

            $( document ).trigger( 'sheetsync:header-map-applied', [ { connectionId: ctx.connId, data: d } ] );
        } )
        .fail( function() {
            ctx.$status.addClass( 'is-error' ).text( '❌ ' + ( i18n.sync_error || 'Request failed.' ) );
            setHeaderMapStep( ctx.$flow, 'review' );
        } );
    } );

    // ── Category filter picker (searchable multi-select) ─────────────────────
    function ssCategoryPickerSyncHidden( $picker ) {
        const ids = [];
        $picker.find( '.ss-category-picker-item.is-selected' ).each( function() {
            ids.push( parseInt( $( this ).data( 'id' ), 10 ) );
        } );
        ids.sort( function( a, b ) { return a - b; } );
        $picker.find( '#sheetsync_sync_category_ids' ).val( ids.join( ',' ) );
        return ids;
    }

    function ssCategoryPickerRenderChips( $picker ) {
        const i18n   = sheetsync.i18n || {};
        const $wrap  = $picker.find( '#ss-category-picker-selected' );
        const $chips = $picker.find( '#ss-category-picker-chips' );
        const ids    = ssCategoryPickerSyncHidden( $picker );

        $chips.empty();
        if ( ! ids.length ) {
            $wrap.prop( 'hidden', true );
            return;
        }

        $wrap.prop( 'hidden', false );
        $picker.find( '.ss-category-picker-item.is-selected' ).each( function() {
            const $item  = $( this );
            const id     = $item.data( 'id' );
            const label  = $item.data( 'label' ) || $item.data( 'name' ) || '';
            const name   = $item.data( 'name' ) || label;
            const remove = ( i18n.category_picker_remove || 'Remove' ) + ' ' + name;
            $chips.append(
                '<span class="ss-category-chip" data-id="' + id + '">' +
                '<span class="ss-category-chip-label">' + $( '<span>' ).text( label ).html() + '</span>' +
                '<button type="button" class="ss-category-chip-remove" aria-label="' + $( '<span>' ).text( remove ).html() + '">&times;</button>' +
                '</span>'
            );
        } );
    }

    function ssCategoryPickerSetSelected( $picker, id, selected ) {
        const $item = $picker.find( '.ss-category-picker-item[data-id="' + id + '"]' );
        if ( ! $item.length ) {
            return;
        }
        $item.toggleClass( 'is-selected', !! selected );
        $item.attr( 'aria-selected', selected ? 'true' : 'false' );
        ssCategoryPickerRenderChips( $picker );
    }

    function ssCategoryPickerFilterList( $picker, query ) {
        const q = String( query || '' ).trim().toLowerCase();
        let visible = 0;
        $picker.find( '.ss-category-picker-item' ).each( function() {
            const hay = String( $( this ).data( 'search' ) || '' );
            const show = ! q || hay.indexOf( q ) !== -1;
            $( this ).toggle( show );
            if ( show ) {
                visible++;
            }
        } );
        $picker.find( '#ss-category-picker-no-results' ).prop( 'hidden', visible > 0 || ! q );
    }

    function ssCategoryPickerInit( $picker ) {
        if ( ! $picker.length || $picker.data( 'ss-category-init' ) ) {
            return;
        }
        $picker.data( 'ss-category-init', true );

        const raw = String( $picker.find( '#sheetsync_sync_category_ids' ).val() || '' );
        if ( raw.trim() ) {
            raw.split( ',' ).forEach( function( part ) {
                const id = parseInt( String( part ).trim(), 10 );
                if ( id > 0 ) {
                    const $item = $picker.find( '.ss-category-picker-item[data-id="' + id + '"]' );
                    if ( $item.length ) {
                        $item.addClass( 'is-selected' ).attr( 'aria-selected', 'true' );
                    }
                }
            } );
        }
        ssCategoryPickerRenderChips( $picker );
    }

    $( function() {
        ssCategoryPickerInit( $( '#ss-category-filter-picker' ) );
    } );

    $( document ).on( 'input', '#ss-category-picker-search', function() {
        ssCategoryPickerFilterList( $( '#ss-category-filter-picker' ), $( this ).val() );
    } );

    $( document ).on( 'click', '.ss-category-picker-toggle', function( e ) {
        e.preventDefault();
        const $item   = $( this ).closest( '.ss-category-picker-item' );
        const $picker = $item.closest( '.ss-category-filter-picker' );
        const id      = parseInt( $item.data( 'id' ), 10 );
        ssCategoryPickerSetSelected( $picker, id, ! $item.hasClass( 'is-selected' ) );
    } );

    $( document ).on( 'click', '.ss-category-chip-remove', function( e ) {
        e.preventDefault();
        const $chip   = $( this ).closest( '.ss-category-chip' );
        const $picker = $chip.closest( '.ss-category-filter-picker' );
        const id      = parseInt( $chip.data( 'id' ), 10 );
        ssCategoryPickerSetSelected( $picker, id, false );
    } );

    $( document ).on( 'click', '#ss-category-picker-clear', function( e ) {
        e.preventDefault();
        const $picker = $( '#ss-category-filter-picker' );
        $picker.find( '.ss-category-picker-item.is-selected' ).each( function() {
            $( this ).removeClass( 'is-selected' ).attr( 'aria-selected', 'false' );
        } );
        ssCategoryPickerRenderChips( $picker );
    } );

    // ── Tab navigation ────────────────────────────────────────────────────────
    function ssSettingsSyncExternalPanels( target ) {
        const $wrap = $( '.sheetsync-settings-wrap' );
        if ( ! $wrap.length ) {
            return;
        }
        $wrap.find( '.ss-tab-panel-external' ).hide();
        if ( ! target ) {
            return;
        }
        const panelId = String( target ).replace( '#', '' );
        $wrap.find( '.ss-tab-panel-external[data-ss-settings-panel="' + panelId + '"]' ).show();
    }

    $( document ).on( 'click', '.ss-tab', function( e ) {
        e.preventDefault();
        const target = $( this ).attr( 'href' );

        $( '.ss-tab' ).removeClass( 'active' );
        $( this ).addClass( 'active' );

        $( '.ss-tab-panel' ).hide();
        $( target ).show();

        ssSettingsSyncExternalPanels( target );

        // If showing connection tab, init date filter visibility
        if ( target === '#tab-connection' ) {
            setTimeout( ss_date_filter_init, 30 );
        }

        // Update URL hash without scrolling
        history.replaceState( null, '', target );
    } );

    // Activate tab from URL hash on load
    // Supports both #tab-field-mapping and legacy #field-mapping formats
    const hash = window.location.hash;
    let activated = false;
    if ( hash ) {
        // Try exact match first
        let $tabLink = $( '.ss-tab[href="' + hash + '"]' );
        // Try adding 'tab-' prefix if no exact match (e.g. #field-mapping → #tab-field-mapping)
        if ( ! $tabLink.length ) {
            const prefixed = hash.replace( '#', '#tab-' );
            $tabLink = $( '.ss-tab[href="' + prefixed + '"]' );
        }
        if ( $tabLink.length ) {
            $tabLink.trigger( 'click' );
            activated = true;
        }
    }
    if ( ! activated ) {
        $( '.ss-tab:first' ).addClass( 'active' );
        $( '.ss-tab-panel:first' ).show();
        // After making the first panel visible, run date filter init
        const firstHref = $( '.ss-tab:first' ).attr( 'href' );
        if ( firstHref === '#tab-connection' ) {
            ss_date_filter_init();
        }
        ssSettingsSyncExternalPanels( firstHref );
    } else {
        ssSettingsSyncExternalPanels( hash );
    }

    // ── Spin animation for dashicons ──────────────────────────────────────────
    const spinStyle = document.createElement( 'style' );
    spinStyle.textContent = '.ss-spin { animation: ss-rotate 1s linear infinite; }' +
                            '@keyframes ss-rotate { to { transform: rotate(360deg); } }';
    document.head.appendChild( spinStyle );

    // ── Sync Strategy Cards — visual selection ────────────────────────────
    $( document ).on( 'change', '.ss-strategy-card input[type="radio"]', function() {
        $( '.ss-strategy-card' ).removeClass( 'selected' );
        $( this ).closest( '.ss-strategy-card' ).addClass( 'selected' );
    } );

    // ── Schedule Options — visual selection ──────────────────────────────
    $( document ).on( 'change', '.ss-schedule-option input[type="radio"]', function() {
        $( '.ss-schedule-option' ).removeClass( 'selected' );
        $( this ).closest( '.ss-schedule-option' ).addClass( 'selected' );
    } );

    // ── Date Filter ───────────────────────────────────────────────────────

    function ss_date_filter_init() {
        const $type_select = $( '#sheetsync_connection_type' );
        if ( ! $type_select.length ) return;

        // Read value from the selected option directly — more reliable than .val()
        // because .val() can return null/wrong value when the selected option is disabled.
        const val      = $type_select.find( 'option:selected' ).val() || $type_select.val() || '';
        const is_order = val !== '' && val !== 'products';

        if ( is_order ) {
            $( '#sheetsync-date-filter-row' ).show();
        } else {
            $( '#sheetsync-date-filter-row' ).hide();
        }

        // Sub-fields
        const dtype = $( '#sheetsync_date_type' ).val() || 'all';
        if ( typeof ss_order_date_sync_custom_panel === 'function' ) {
            ss_order_date_sync_custom_panel();
        } else {
            if ( dtype === 'single' ) {
                $( '#sheetsync-date-single' ).show();
                $( '#sheetsync-date-range'  ).hide();
            } else if ( dtype === 'range' ) {
                $( '#sheetsync-date-single' ).hide();
                $( '#sheetsync-date-range'  ).show();
            } else {
                $( '#sheetsync-date-single' ).hide();
                $( '#sheetsync-date-range'  ).hide();
            }
        }
    }

    // Connection Type change → instant show/hide, no reload
    $( document ).on( 'change', '#sheetsync_connection_type', function() {
        const val      = $( this ).find( 'option:selected' ).val() || $( this ).val() || '';
        const is_order = val !== '' && val !== 'products';
        if ( is_order ) {
            $( '#sheetsync-date-filter-row' ).show();
        } else {
            $( '#sheetsync-date-filter-row' ).hide();
            $( '#sheetsync-date-single' ).hide();
            $( '#sheetsync-date-range'  ).hide();
        }
    } );

    // Date sub-type change
    $( document ).on( 'change', '#sheetsync_date_type', function() {
        ss_order_date_sync_custom_panel();
    } );

    function ss_order_date_format( d ) {
        const y = d.getFullYear();
        const m = String( d.getMonth() + 1 ).padStart( 2, '0' );
        const day = String( d.getDate() ).padStart( 2, '0' );
        return y + '-' + m + '-' + day;
    }

    function ss_order_date_sync_custom_panel() {
        const dtype = $( '#sheetsync_date_type' ).val() || 'all';
        const customChip = $( '.ss-order-date-chip[data-date-mode="custom"]' ).hasClass( 'is-active' );
        const showCustom = customChip && dtype !== 'all';

        $( '#sheetsync_date_type' ).toggle( showCustom );

        if ( dtype === 'single' ) {
            $( '#sheetsync-date-single' ).show();
            $( '#sheetsync-date-range' ).hide();
            $( '#ss-order-date-custom-panel' ).prop( 'hidden', ! showCustom );
        } else if ( dtype === 'range' ) {
            $( '#sheetsync-date-single' ).hide();
            $( '#sheetsync-date-range' ).show();
            const last7 = $( '.ss-order-date-chip[data-date-mode="last_7"]' ).hasClass( 'is-active' );
            $( '#ss-order-date-custom-panel' ).prop( 'hidden', last7 || ! showCustom );
        } else {
            $( '#sheetsync-date-single' ).hide();
            $( '#sheetsync-date-range' ).hide();
            $( '#ss-order-date-custom-panel' ).prop( 'hidden', true );
        }
    }

    $( document ).on( 'click', '.ss-order-date-chip', function() {
        const mode = $( this ).data( 'date-mode' );
        $( '.ss-order-date-chip' ).removeClass( 'is-active' );
        $( this ).addClass( 'is-active' );

        if ( mode === 'all' ) {
            $( '#sheetsync_date_type' ).val( 'all' );
        } else if ( mode === 'last_7' ) {
            const today = new Date();
            const from = new Date();
            from.setDate( today.getDate() - 7 );
            $( '#sheetsync_date_type' ).val( 'range' );
            $( 'input[name="order_date_from"]' ).val( ss_order_date_format( from ) );
            $( 'input[name="order_date_to"]' ).val( ss_order_date_format( today ) );
        } else {
            if ( $( '#sheetsync_date_type' ).val() === 'all' ) {
                $( '#sheetsync_date_type' ).val( 'range' );
            }
        }
        ss_order_date_sync_custom_panel();
    } );

    // Run init only if the connection tab is already visible on page load.
    // PHP already renders the correct show/hide state via inline style,
    // so we only re-run if JS tab switching has not yet occurred.
    if ( $( '#tab-connection' ).is( ':visible' ) ) {
        ss_date_filter_init();
    }

    // ── One-click bootstrap ────────────────────────────────────────────────────
    function ssRenderBootstrapSteps( $list, steps, fixes ) {
        $list.empty();
        ( steps || [] ).forEach( function( step, i ) {
            const icon = step.status === 'ok' ? '✅' : ( step.status === 'warn' ? '⚠️' : '❌' );
            const $li = $( '<li>' ).addClass( 'ss-bootstrap-step ss-bs-' + ( step.status || 'pending' ) );
            $li.append( $( '<span>' ).addClass( 'ss-bs-num' ).text( ( i + 1 ) + '/4' ) );
            $li.append( $( '<strong>' ).text( step.label || '' ) );
            $li.append( $( '<span>' ).addClass( 'ss-bs-msg' ).text( step.message || '' ) );
            $li.prepend( document.createTextNode( icon + ' ' ) );
            $list.append( $li );
        } );
        const $fixes = $( '#ss-bootstrap-fixes' );
        if ( fixes && fixes.length ) {
            let html = '<h4>' + ( sheetsync.i18n.bootstrap_failed || 'Fix suggestions' ) + '</h4><ul>';
            fixes.forEach( function( f ) {
                html += '<li>' + $( '<span>' ).text( f.message || '' ).html() + '</li>';
            } );
            html += '</ul>';
            $fixes.html( html ).show();
        } else {
            $fixes.hide().empty();
        }
    }

    $( document ).on( 'click', '.ss-bootstrap-sheet-btn', function( e ) {
        e.preventDefault();
        const $btn   = $( this );
        const connId = $btn.data( 'connection-id' );
        const $modal = $( '#ss-bootstrap-modal' );
        const $list  = $( '#ss-bootstrap-steps' );
        const orig   = $btn.text();

        $modal.show();
        $list.html( '<li class="ss-bs-pending">' + ( sheetsync.i18n.bootstrap_title || 'Setting up…' ) + '</li>' );
        $( '#ss-bootstrap-fixes' ).hide().empty();
        $btn.prop( 'disabled', true ).text( sheetsync.i18n.bootstrap_title || 'Setting up…' );

        $.post( sheetsync.ajax_url, {
            action        : 'sheetsync_bootstrap_connection',
            nonce         : sheetsync.nonce,
            connection_id : connId,
        } )
        .done( function( res ) {
            const data = res.data || {};
            ssRenderBootstrapSteps( $list, data.steps, data.fixes );
            if ( res.success ) {
                $( '#ss-bootstrap-modal-title' ).text( sheetsync.i18n.bootstrap_done || 'Done' );
            }
        } )
        .fail( function( xhr ) {
            const data = xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data : {};
            ssRenderBootstrapSteps( $list, data.steps || [], data.fixes || [] );
        } )
        .always( function() {
            $btn.prop( 'disabled', false ).text( orig );
        } );
    } );

    $( document ).on( 'click', '#ss-bootstrap-modal-close', function() {
        $( '#ss-bootstrap-modal' ).hide();
    } );

    // ── Webhook test from WP admin ─────────────────────────────────────────────
    $( document ).on( 'click', '.ss-test-webhook-btn', function() {
        const $btn   = $( this );
        const connId = $btn.data( 'connection-id' );
        const $out   = $btn.siblings( '.ss-webhook-test-result' );
        $out.text( '…' );
        $.post( sheetsync.ajax_url, {
            action        : 'sheetsync_test_webhook',
            nonce         : sheetsync.nonce,
            connection_id : connId,
        } )
        .done( function( res ) {
            if ( res.success ) {
                $out.css( 'color', '#065f46' ).text( '✅ ' + ( res.data.message || sheetsync.i18n.webhook_test_ok ) );
                const $badge = $( '.ss-realtime-status-badge' ).first();
                if ( $badge.length ) {
                    $badge.removeClass( 'ss-rt-pending ss-rt-off' ).addClass( 'ss-rt-verified' );
                    $badge.text( sheetsync.i18n.webhook_verified_label || 'Active — trigger verified' );
                }
            } else {
                $out.css( 'color', '#991b1b' ).text( '❌ ' + ( res.data && res.data.message ? res.data.message : sheetsync.i18n.webhook_test_fail ) );
            }
        } )
        .fail( function() {
            $out.css( 'color', '#991b1b' ).text( '❌ ' + ( sheetsync.i18n.webhook_test_fail || 'Failed' ) );
        } );
    } );

    // ── Mapping profile cards ──────────────────────────────────────────────────
    function ssApplyMapPreset( preset ) {
        const map = preset === 'simple' || preset === 'minimal'
            ? ( sheetsync.minimal_map || {} )
            : ( sheetsync.recommended_map || {} );
        Object.keys( map ).forEach( function( field ) {
            const cfg = map[ field ];
            const $col = $( 'input[name="field_map[' + field + '][column]"]' );
            const $key = $( 'input[name="field_map[' + field + '][key]"]' );
            if ( $col.length && cfg.column ) {
                $col.val( cfg.column );
            }
            if ( $key.length ) {
                $key.prop( 'checked', field === 'product_id' ? false : !! cfg.key );
            }
        } );
        $( '#sheetsync_map_profile' ).val( preset === 'simple' ? 'simple' : ( preset === 'custom' ? 'custom' : 'full' ) );
    }

    $( document ).on( 'change', 'input[name="ss_map_profile_ui"]', function() {
        const preset = $( this ).val();
        $( '.ss-map-profile-card' ).removeClass( 'is-selected' );
        $( this ).closest( '.ss-map-profile-card' ).addClass( 'is-selected' );
        if ( preset === 'custom' ) {
            $( '#ss-mapping-table-advanced' ).show();
            $( '.ss-advanced-mapping-wrap' ).hide();
            $( '#sheetsync_map_profile' ).val( 'custom' );
        } else {
            ssApplyMapPreset( preset );
            $( '#ss-mapping-table-advanced' ).hide();
            $( '.ss-advanced-mapping-wrap' ).show();
        }
    } );

    $( document ).on( 'click', '#ss-toggle-advanced-mapping, .ss-toggle-advanced-mapping', function( e ) {
        e.preventDefault();
        $( '#ss-mapping-table-advanced' ).slideToggle();
        $( 'input[name="ss_map_profile_ui"][value="custom"]' ).prop( 'checked', true );
        $( '.ss-map-profile-card' ).removeClass( 'is-selected' );
        $( 'input[name="ss_map_profile_ui"][value="custom"]' ).closest( '.ss-map-profile-card' ).addClass( 'is-selected' );
        $( '#sheetsync_map_profile' ).val( 'custom' );
    } );

    // Email sync report (Sync Reports page)
    $( document ).on( 'click', '.ss-send-report-email-btn', function() {
        const $btn = $( this );
        const $out = $btn.siblings( '.ss-send-report-result' );
        $btn.prop( 'disabled', true );
        $out.text( sheetsync.i18n.email_report_sending || 'Sending…' );

        $.post( sheetsync.ajax_url, {
            action : 'sheetsync_send_email_report',
            nonce  : sheetsync.nonce,
            period : $btn.data( 'period' ) || 'daily',
        } )
        .done( function( res ) {
            if ( res.success ) {
                $out.css( 'color', '#065f46' ).text( res.data.message || sheetsync.i18n.email_report_sent );
            } else {
                $out.css( 'color', '#991b1b' ).text(
                    ( res.data && res.data.message ) ? res.data.message : ( sheetsync.i18n.email_report_error || 'Failed' )
                );
            }
        } )
        .fail( function() {
            $out.css( 'color', '#991b1b' ).text( sheetsync.i18n.email_report_error || 'Failed' );
        } )
        .always( function() {
            $btn.prop( 'disabled', false );
        } );
    } );

    // Off-peak full publish (AJAX quick schedule)
    $( document ).on( 'click', '.ss-schedule-off-peak-btn', function() {
        const $btn   = $( this );
        const connId = $btn.data( 'connection-id' );
        const $card  = $btn.closest( '.ss-off-peak-publish-card' );
        const $feedback = $card.find( '#ss-off-peak-publish-feedback' );
        const $status   = $card.find( '#ss-off-peak-publish-status' );

        $btn.prop( 'disabled', true );
        $feedback.text( sheetsync.i18n.off_peak_scheduling || 'Scheduling…' );

        $.post( sheetsync.ajax_url, {
            action        : 'sheetsync_schedule_off_peak_publish',
            nonce         : sheetsync.nonce,
            connection_id : connId,
            hour          : $btn.data( 'hour' ) || 2,
            minute        : $btn.data( 'minute' ) || 0,
            one_shot      : $btn.data( 'one-shot' ) ? 1 : 0,
            recurring     : $btn.data( 'one-shot' ) ? 0 : 1,
        } )
        .done( function( res ) {
            if ( res.success ) {
                $feedback.css( 'color', '#065f46' ).text( res.data.message || sheetsync.i18n.off_peak_scheduled );
                if ( res.data.next_run ) {
                    const oneTime = $btn.data( 'one-shot' ) ? ' <em>(one time)</em>' : '';
                    $status.removeAttr( 'hidden' ).html(
                        '<p class="ss-off-peak-publish-next-run">' +
                        '<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span> ' +
                        $( '<span>' ).text( res.data.next_run ).html() +
                        oneTime +
                        '</p>'
                    );
                }
            } else {
                $feedback.css( 'color', '#991b1b' ).text(
                    ( res.data && res.data.message ) ? res.data.message : ( sheetsync.i18n.off_peak_error || 'Could not schedule.' )
                );
            }
        } )
        .fail( function() {
            $feedback.css( 'color', '#991b1b' ).text( sheetsync.i18n.off_peak_error || 'Could not schedule.' );
        } )
        .always( function() {
            $btn.prop( 'disabled', false );
        } );
    } );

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

    // Real-time panel visibility when legacy toggle form submits (fallback)
    $( document ).on( 'change', '.ss-realtime-toggle-form input[type="checkbox"]', function() {
        $( '.ss-realtime-setup-panel' ).toggle( $( this ).is( ':checked' ) );
    } );

    
// Two-way conflict resolution
    $( document ).on( 'change', '#ss-on-conflict-select', function() {
        const isMerge = $( this ).val() === 'merge';
        $( '#ss-merge-policy-details' ).toggle( isMerge );
    } );

    
// ── Mobile sticky sync bar (connection Sync tab) ───────────────────────
    function ss_mobile_sync_bar_sync() {
        const $bar = $( '#ss-mobile-sync-bar' );
        if ( ! $bar.length ) {
            return;
        }
        const onSyncTab = $( '#tab-sync' ).is( ':visible' );
        const isMobile  = window.matchMedia( '(max-width: 782px)' ).matches;
        const show      = onSyncTab && isMobile;
        $bar.prop( 'hidden', ! show ).attr( 'aria-hidden', show ? 'false' : 'true' );
    }

    $( document ).on( 'click', '#ss-mobile-sync-run', function() {
        const $sync = $( '#ss-sync-now-btn' );
        if ( $sync.length ) {
            $sync.trigger( 'click' );
        }
    } );

    $( document ).on( 'click', '.ss-tab[href="#tab-sync"]', function() {
        setTimeout( ss_mobile_sync_bar_sync, 50 );
    } );

    $( window ).on( 'resize', ss_mobile_sync_bar_sync );

    if ( $( '#ss-mobile-sync-bar' ).length ) {
        ss_mobile_sync_bar_sync();
        const ssTabObserver = new MutationObserver( ss_mobile_sync_bar_sync );
        const ssTabPanel = document.getElementById( 'tab-sync' );
        if ( ssTabPanel ) {
            ssTabObserver.observe( ssTabPanel, { attributes: true, attributeFilter: [ 'style', 'class' ] } );
        }
    }
}( jQuery ) );
