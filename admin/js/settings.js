/* global sheetsync, jQuery */
( function( $ ) {
	'use strict';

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

    

// ── Service Account JSON file upload / paste ───────────────────────────────
    function ssValidateServiceAccountJson( text ) {
        const trimmed = String( text || '' ).trim();
        if ( ! trimmed || trimmed.charAt( 0 ) !== '{' ) {
            return false;
        }
        try {
            const parsed = JSON.parse( trimmed );
            return parsed && parsed.type === 'service_account' && !! parsed.client_email;
        } catch ( err ) {
            return false;
        }
    }

    function ssJsonPasteStatus( message, isError ) {
        const $status = $( '#ss-json-paste-status' );
        if ( ! $status.length ) {
            return;
        }
        if ( ! message ) {
            $status.prop( 'hidden', true ).removeClass( 'is-error is-success' ).text( '' );
            return;
        }
        $status
            .prop( 'hidden', false )
            .removeClass( 'is-error is-success' )
            .addClass( isError ? 'is-error' : 'is-success' )
            .text( message );
    }

    function ssApplyServiceAccountJson( text, source ) {
        const trimmed = String( text || '' ).trim();
        if ( ! ssValidateServiceAccountJson( trimmed ) ) {
            ssJsonPasteStatus(
                sheetsync.i18n.invalid_json_paste || 'Clipboard does not contain valid Service Account JSON.',
                true
            );
            return false;
        }
        const $ta = $( '#ss-service-account-json' );
        if ( $ta.length ) {
            $ta.val( trimmed ).trigger( 'input' );
        }
        $( '#ss-json-upload-zone' ).addClass( 'is-filled' );
        const loadedMsg = sheetsync.i18n.json_loaded || 'JSON loaded — click Save Settings below.';
        ssJsonPasteStatus( '✅ ' + loadedMsg, false );
        if ( source === 'paste' && $ta.length ) {
            $ta.focus();
        }
        return true;
    }

    function ssLoadJsonFile( file ) {
        if ( ! file ) {
            return;
        }
        const reader = new FileReader();
        reader.onload = function( ev ) {
            if ( ! ssApplyServiceAccountJson( ev.target.result, 'file' ) ) {
                alert( sheetsync.i18n.invalid_json_file || 'Please upload a valid Service Account JSON key file.' );
            }
        };
        reader.onerror = function() {
            alert( sheetsync.i18n.invalid_json_file || 'Please upload a valid Service Account JSON key file.' );
        };
        reader.readAsText( file );
    }

    $( document ).on( 'click', '#ss-json-browse-btn', function( e ) {
        e.preventDefault();
        e.stopPropagation();
        $( '#ss-json-file-input' ).trigger( 'click' );
    } );

    $( document ).on( 'click', '#ss-json-upload-zone', function( e ) {
        if ( $( e.target ).closest( '#ss-json-browse-btn, #ss-json-file-input' ).length ) {
            return;
        }
        $( this ).focus();
    } );

    $( document ).on( 'paste', '#ss-json-upload-zone', function( e ) {
        const clip = e.originalEvent && e.originalEvent.clipboardData;
        if ( ! clip ) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();

        const items = clip.items;
        if ( items && items.length ) {
            for ( let i = 0; i < items.length; i++ ) {
                if ( items[ i ].kind === 'file' ) {
                    const file = items[ i ].getAsFile();
                    if ( file ) {
                        ssLoadJsonFile( file );
                        return;
                    }
                }
            }
        }

        const text = clip.getData( 'text/plain' );
        if ( text ) {
            ssApplyServiceAccountJson( text, 'paste' );
        }
    } );

    $( document ).on( 'input', '#ss-service-account-json', function() {
        const val = $( this ).val();
        if ( val && ssValidateServiceAccountJson( val ) ) {
            $( '#ss-json-upload-zone' ).addClass( 'is-filled' );
            ssJsonPasteStatus( '✅ ' + ( sheetsync.i18n.json_loaded || 'JSON loaded — click Save Settings below.' ), false );
        } else if ( ! val ) {
            $( '#ss-json-upload-zone' ).removeClass( 'is-filled' );
            ssJsonPasteStatus( '', false );
        }
    } );

    $( document ).on( 'change', '#ss-json-file-input', function() {
        if ( this.files && this.files[0] ) {
            ssLoadJsonFile( this.files[0] );
        }
    } );

    $( document ).on( 'dragover dragenter', '#ss-json-upload-zone', function( e ) {
        e.preventDefault();
        $( this ).addClass( 'is-dragover' );
    } );

    $( document ).on( 'dragleave dragend drop', '#ss-json-upload-zone', function( e ) {
        e.preventDefault();
        $( this ).removeClass( 'is-dragover' );
    } );

    $( document ).on( 'drop', '#ss-json-upload-zone', function( e ) {
        const files = e.originalEvent && e.originalEvent.dataTransfer
            ? e.originalEvent.dataTransfer.files
            : null;
        if ( files && files[0] ) {
            ssLoadJsonFile( files[0] );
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

    

// ── Test Google auth (token only) ──────────────────────────────────────────
    $( document ).on( 'click', '#ss-test-google-auth', function() {
        const $btn = $( this );
        const $out = $( '#ss-test-google-auth-result' );
        $btn.prop( 'disabled', true );
        $out.removeClass( 'is-error is-success' ).text( sheetsync.i18n.testing || 'Testing…' );

        $.post( sheetsync.ajax_url, {
            action : 'sheetsync_test_google_auth',
            nonce  : sheetsync.nonce,
        } )
        .done( function( res ) {
            if ( res.success ) {
                const msg = res.data.message || sheetsync.i18n.test_auth_success;
                $out.addClass( 'is-success' ).text( '✅ ' + msg );
            } else {
                const msg = ( res.data && res.data.message ) || sheetsync.i18n.test_auth_failed;
                $out.addClass( 'is-error' ).text( '✗ ' + msg );
            }
        } )
        .fail( function() {
            $out.addClass( 'is-error' ).text( '✗ ' + ( sheetsync.i18n.test_auth_failed || 'Failed' ) );
        } )
        .always( function() {
            $btn.prop( 'disabled', false );
        } );
    } );

    $( document ).on( 'click', '#ss-test-external-cron', function() {
        ssRunExternalCronTest( $( this ), $( '#ss-test-external-cron-result' ) );
    } );

    $( document ).on( 'click', '#ss-cron-wizard-test', function() {
        ssRunExternalCronTest( $( this ), $( '#ss-cron-wizard-test-result' ) );
    } );

    function ssRunExternalCronTest( $btn, $out ) {
        $btn.prop( 'disabled', true );
        $out.removeClass( 'is-error is-success' ).text( sheetsync.i18n.testing || 'Running…' );

        $.post( sheetsync.ajax_url, {
            action : 'sheetsync_test_external_cron',
            nonce  : sheetsync.nonce,
        } )
        .done( function( res ) {
            if ( res.success ) {
                const msg = ( res.data && res.data.message ) || 'OK';
                $out.addClass( 'is-success' ).text( '\u2705 ' + msg );
                ssCronWizardMarkTested( res.data );
            } else {
                const msg = ( res.data && res.data.message ) || 'Failed';
                $out.addClass( 'is-error' ).text( '\u2717 ' + msg );
            }
        } )
        .fail( function() {
            $out.addClass( 'is-error' ).text( '\u2717 Failed' );
        } )
        .always( function() {
            $btn.prop( 'disabled', false );
        } );
    }

    // ── Cron setup wizard ─────────────────────────────────────────────────────
    function ssCronWizardEnabled() {
        const $cb = $( '#ss-external-cron-enabled, input[name="external_cron_enabled"]' );
        return $cb.length && $cb.first().is( ':checked' );
    }

    function ssCronWizardSelectedHost() {
        const $checked = $( '#ss-cron-setup-wizard input[name="ss_cron_host"]:checked' );
        return $checked.length ? String( $checked.val() ) : '';
    }

    function ssCronWizardUpdatePanels() {
        const $wizard = $( '#ss-cron-setup-wizard' );
        if ( ! $wizard.length ) {
            return;
        }

        const enabled = ssCronWizardEnabled();
        const host    = ssCronWizardSelectedHost();
        const tested  = $wizard.data( 'tested' ) === 1 || $wizard.data( 'tested' ) === '1';
        const schedOk = $wizard.data( 'sched-ok' ) === 1 || $wizard.data( 'sched-ok' ) === '1' || tested;

        const i18n = sheetsync.i18n || {};
        const $enableStatus = $( '#ss-cron-setup-enable-status' );
        if ( enabled ) {
            $enableStatus.html( '<span class="ss-cron-setup-status-ok">\u2713 ' + ( i18n.cron_wizard_enabled_ok || 'Cron URL is enabled.' ) + '</span>' );
        } else {
            $enableStatus.html( '<span class="ss-cron-setup-status-warn">! ' + ( i18n.cron_wizard_enabled_warn || 'Not enabled yet.' ) + '</span>' );
        }

        $wizard.find( '.ss-cron-setup-panel-host' ).prop( 'hidden', ! enabled );
        $wizard.find( '.ss-cron-setup-panel-install' ).prop( 'hidden', true );
        if ( enabled && host ) {
            $wizard.find( '.ss-cron-setup-panel-install[data-host="' + host + '"]' ).prop( 'hidden', false );
            $wizard.find( '.ss-cron-setup-panel-verify' ).prop( 'hidden', false );
        } else {
            $wizard.find( '.ss-cron-setup-panel-verify' ).prop( 'hidden', true );
        }

        const order = { enable: 1, host: 2, install: 3, verify: 4 };
        let active  = 1;
        if ( enabled ) {
            active = 2;
        }
        if ( enabled && host ) {
            active = 3;
        }
        if ( enabled && host && ( tested || schedOk ) ) {
            active = 4;
        }

        $wizard.find( '.ss-cron-setup-step' ).each( function() {
            const $step = $( this );
            const key   = $step.data( 'step' );
            const n     = order[ key ] || 0;
            $step.removeClass( 'is-active is-done' );
            if ( n < active ) {
                $step.addClass( 'is-done' );
            } else if ( n === active ) {
                $step.addClass( 'is-active' );
            }
        } );
    }

    function ssCronWizardMarkTested( data ) {
        const $wizard = $( '#ss-cron-setup-wizard' );
        if ( ! $wizard.length ) {
            return;
        }
        $wizard.data( 'tested', 1 );
        if ( data && data.scheduler && data.scheduler.ok ) {
            $wizard.data( 'sched-ok', 1 );
            $( '#ss-cron-setup-scheduler-status' ).html(
                '<span class="ss-cron-setup-status-ok">\u2713 ' + ( sheetsync.i18n.cron_wizard_sched_ok || 'Scheduler looks healthy.' ) + '</span>'
            );
        }
        ssCronWizardUpdatePanels();
    }

    function ssCronCopyText( text, $btn ) {
        const i18n = sheetsync.i18n || {};
        if ( ! text ) {
            return;
        }
        const done = function() {
            if ( $btn && $btn.length ) {
                const orig = $btn.data( 'orig-label' ) || $btn.text();
                $btn.data( 'orig-label', orig ).text( i18n.cron_wizard_copied || 'Copied!' );
                setTimeout( function() { $btn.text( orig ); }, 2000 );
            }
        };
        if ( navigator.clipboard && navigator.clipboard.writeText ) {
            navigator.clipboard.writeText( text ).then( done ).catch( function() {
                window.prompt( i18n.cron_wizard_copy_fail || 'Copy:', text );
            } );
        } else {
            window.prompt( i18n.cron_wizard_copy_fail || 'Copy:', text );
        }
    }

    $( document ).on( 'change', '#ss-external-cron-enabled, input[name="external_cron_enabled"]', ssCronWizardUpdatePanels );
    $( document ).on( 'change', '#ss-cron-setup-wizard input[name="ss_cron_host"]', ssCronWizardUpdatePanels );

    $( document ).on( 'click', '.ss-cron-copy-command, .ss-cron-copy-value', function( e ) {
        e.preventDefault();
        const copy = $( this ).data( 'copy' ) || $( this ).closest( '.ss-cron-recipe-field, .ss-cron-recipe-command' ).find( 'code' ).first().text();
        ssCronCopyText( String( copy || '' ).trim(), $( this ) );
    } );

    $( function() {
        ssCronWizardUpdatePanels();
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

    // ── Settings: webhook secret (never embedded in page HTML) ─────────────────
    let ssWebhookSecretCache = '';

    $( document ).on( 'click', '#ss-reveal-secret', function() {
        const $field = $( '#webhook-secret-field' );
        const $btn   = $( this );
        if ( ! $field.length || $field.data( 'configured' ) !== 1 ) {
            return;
        }
        if ( $field.attr( 'type' ) === 'text' && ssWebhookSecretCache ) {
            $field.attr( 'type', 'password' ).val( '' );
            $btn.text( sheetsync.i18n.reveal_secret || 'Reveal' );
            return;
        }
        $btn.prop( 'disabled', true );
        $.post( sheetsync.ajax_url, {
            action        : 'sheetsync_reveal_webhook_secret',
            nonce         : sheetsync.nonce,
            connection_id : 0,
        } )
        .done( function( res ) {
            if ( res.success && res.data && res.data.secret ) {
                ssWebhookSecretCache = res.data.secret;
                $field.attr( 'type', 'text' ).val( res.data.secret );
                $btn.text( sheetsync.i18n.hide_secret || 'Hide' );
                if ( res.data.rotated ) {
                    window.alert( res.data.message || sheetsync.i18n.secret_rotated || 'Webhook secret was rotated. Update Apps Script.' );
                }
            } else {
                window.alert( res.data && res.data.message ? res.data.message : ( sheetsync.i18n.secret_load_failed || 'Failed to load secret.' ) );
            }
        } )
        .fail( function() {
            window.alert( sheetsync.i18n.secret_load_failed || 'Failed to load secret.' );
        } )
        .always( function() {
            $btn.prop( 'disabled', false );
        } );
    } );

    $( document ).on( 'click', '#ss-copy-secret', function() {
        const $copyBtn = $( this );
        const $field   = $( '#webhook-secret-field' );
        if ( ! $field.length || $field.data( 'configured' ) !== 1 ) {
            return;
        }
        const copySecret = function( secret ) {
            navigator.clipboard.writeText( secret ).then( function() {
                const orig = $copyBtn.text();
                $copyBtn.text( sheetsync.i18n.copied || 'Copied!' );
                setTimeout( function() { $copyBtn.text( orig ); }, 2000 );
            } );
        };
        if ( ssWebhookSecretCache ) {
            copySecret( ssWebhookSecretCache );
            return;
        }
        $copyBtn.prop( 'disabled', true );
        $.post( sheetsync.ajax_url, {
            action        : 'sheetsync_reveal_webhook_secret',
            nonce         : sheetsync.nonce,
            connection_id : 0,
        } )
        .done( function( res ) {
            if ( res.success && res.data && res.data.secret ) {
                ssWebhookSecretCache = res.data.secret;
                copySecret( res.data.secret );
                if ( res.data.rotated ) {
                    window.alert( res.data.message || sheetsync.i18n.secret_rotated || 'Webhook secret was rotated. Update Apps Script.' );
                }
            }
        } )
        .always( function() {
            $copyBtn.prop( 'disabled', false );
        } );
    } );

}( jQuery ) );
