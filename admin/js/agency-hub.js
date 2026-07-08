/* global sheetsync, jQuery, ssAgencyHubI18n */
( function( $ ) {
	'use strict';

	// ── Agency Hub — branding, role matrix, PWA toggle ─────────────────────────
	var i18n = window.ssAgencyHubI18n || {};

	function esc( str ) {
		return $( '<div>' ).text( str || '' ).html();
	}

	function showInline( $el, msg, isError ) {
		$el.removeClass( 'is-error is-success' )
			.addClass( isError ? 'is-error' : 'is-success' )
			.text( msg );
	}

	function previewBranding() {
		var title = $.trim( $( '#ss_ag_wizard_title' ).val() ) || $.trim( $( '#ss_ag_wl_app_name' ).val() ) || 'SheetSync';
		var logo = $.trim( $( '#ss_ag_wizard_logo' ).val() ) || $.trim( $( '#ss_ag_wl_logo' ).val() );
		var primary = $( '#ss_ag_wl_primary' ).val() || '#6c63ff';
		var accent = $( '#ss_ag_wl_accent' ).val() || '#22d3a5';

		$( '#ss_ag_preview_title' ).text( title );
		$( '#ss_ag_branding_preview' ).css( {
			'--ss-wl-primary': primary,
			'--ss-wl-accent': accent,
		} );

		if ( logo ) {
			if ( ! $( '#ss_ag_preview_logo' ).length ) {
				$( '#ss_ag_preview_title' ).before( '<img alt="" class="ss-agency-preview-logo" id="ss_ag_preview_logo" />' );
			}
			$( '#ss_ag_preview_logo' ).attr( 'src', logo ).show();
		} else {
			$( '#ss_ag_preview_logo' ).hide();
		}
	}

	function collectRoleSettings() {
		var settings = {};
		$( '#ss_ag_role_matrix tbody tr' ).each( function() {
			var key = $( this ).data( 'setting-key' );
			if ( ! key ) {
				return;
			}
			var roles = [];
			$( this ).find( '.ss-ag-role-cell:checked' ).each( function() {
				roles.push( $( this ).data( 'role' ) );
			} );
			if ( roles.indexOf( 'administrator' ) === -1 ) {
				roles.unshift( 'administrator' );
			}
			settings[ key ] = roles.join( ',' );
		} );
		return settings;
	}

	$( '#ss_ag_wizard_title, #ss_ag_wizard_logo, #ss_ag_wl_app_name, #ss_ag_wl_logo, #ss_ag_wl_primary, #ss_ag_wl_accent' ).on( 'input change', previewBranding );

	$( '#ss_ag_save_branding' ).on( 'click', function() {
		var $btn = $( this );
		var $result = $( '#ss_ag_branding_result' );
		$btn.prop( 'disabled', true );

		var payload = {
			action: 'sheetsync_save_agency_branding',
			nonce: sheetsync.nonce,
			wizard_title: $( '#ss_ag_wizard_title' ).val(),
			wizard_logo: $( '#ss_ag_wizard_logo' ).val(),
			wizard_hide_support: $( '#ss_ag_wizard_hide_support' ).is( ':checked' ) ? '1' : '0',
			wl_app_name: $( '#ss_ag_wl_app_name' ).val() || '',
			wl_logo_url: $( '#ss_ag_wl_logo' ).val() || '',
			wl_primary_color: $( '#ss_ag_wl_primary' ).val() || '',
			wl_accent_color: $( '#ss_ag_wl_accent' ).val() || '',
			wl_hide_pro_badge: $( '#ss_ag_wl_hide_pro' ).is( ':checked' ) ? '1' : '0',
			pwa_enabled: $( '#ss_ag_pwa_enabled' ).is( ':checked' ) ? '1' : '0',
		};

		$.post( sheetsync.ajax_url, payload )
			.done( function( r ) {
				$btn.prop( 'disabled', false );
				if ( ! r.success ) {
					showInline( $result, ( r.data && r.data.message ) || i18n.saveFailed || 'Save failed.', true );
					return;
				}
				showInline( $result, r.data.message || i18n.saved || 'Saved.', false );
				previewBranding();
			} )
			.fail( function() {
				$btn.prop( 'disabled', false );
				showInline( $result, i18n.requestFailed || 'Request failed.', true );
			} );
	} );

	$( '#ss_ag_save_roles' ).on( 'click', function() {
		var $btn = $( this );
		var $result = $( '#ss_ag_roles_result' );
		$btn.prop( 'disabled', true );

		var roleSettings = collectRoleSettings();
		var settings = {};
		Object.keys( roleSettings ).forEach( function( k ) {
			settings[ 'settings[' + k + ']' ] = roleSettings[ k ];
		} );

		$.post( sheetsync.ajax_url, $.extend( {
			action: 'sheetsync_save_dashboard_settings',
			nonce: sheetsync.nonce,
		}, settings ) )
			.done( function( r ) {
				$btn.prop( 'disabled', false );
				if ( ! r.success ) {
					showInline( $result, ( r.data && r.data.message ) || i18n.saveFailed || 'Save failed.', true );
					return;
				}
				showInline( $result, i18n.permissionsSaved || 'Permissions saved.', false );
			} )
			.fail( function() {
				$btn.prop( 'disabled', false );
				showInline( $result, i18n.requestFailed || 'Request failed.', true );
			} );
	} );

	$( '#ss_ag_pwa_enabled' ).on( 'change', function() {
		if ( ! $( '#ss_ag_save_branding' ).length ) {
			return;
		}
		$( '#ss_ag_save_branding' ).trigger( 'click' );
	} );

	previewBranding();

}( jQuery ) );
