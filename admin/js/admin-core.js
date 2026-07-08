/* global sheetsync, jQuery */
( function( $ ) {
	'use strict';

	// ── Admin core — command palette (shared slim-bundle helper) ───────────────
	const SS_PALETTE_RECENT_KEY = 'sheetsync_palette_recent';
	let ssPaletteTimer = null;
	let ssPaletteActive = -1;
	let ssPaletteResults = [];
	let ssPalettePlaceholderIdx = 0;

	function ssPaletteI18n( key, fallback ) {
	    return ( sheetsync.i18n && sheetsync.i18n[ key ] ) || fallback;
	}

	function ssPalettePlaceholders() {
	    return [
	        ssPaletteI18n( 'palette_placeholder', 'Search connections, SKUs, orders…' ),
	        ssPaletteI18n( 'palette_placeholder_sku', 'Try a SKU' ),
	        ssPaletteI18n( 'palette_placeholder_order', 'Try order #1234' ),
	        ssPaletteI18n( 'palette_placeholder_conn', 'Jump to a connection' ),
	    ];
	}

	function ssPaletteIsMac() {
	    return /Mac|iPhone|iPad/i.test( navigator.platform || '' );
	}

	function ssPaletteReadRecent() {
	    try {
	        const raw = window.localStorage.getItem( SS_PALETTE_RECENT_KEY );
	        const parsed = raw ? JSON.parse( raw ) : [];
	        return Array.isArray( parsed ) ? parsed.slice( 0, 5 ) : [];
	    } catch ( e ) {
	        return [];
	    }
	}

	function ssPaletteWriteRecent( item ) {
	    if ( ! item || ! item.url ) {
	        return;
	    }
	    let list = ssPaletteReadRecent().filter( function( r ) {
	        return r.url !== item.url;
	    } );
	    list.unshift( {
	        type  : item.type || 'nav',
	        group : item.group || ssPaletteI18n( 'palette_recent', 'Recent' ),
	        label : item.label || '',
	        meta  : item.meta || '',
	        url   : item.url,
	    } );
	    list = list.slice( 0, 5 );
	    try {
	        window.localStorage.setItem( SS_PALETTE_RECENT_KEY, JSON.stringify( list ) );
	    } catch ( e ) {
	        // ignore quota errors
	    }
	}

	function ssPaletteTypeLabel( type ) {
	    const map = {
	        nav        : 'Navigation',
	        connection : 'Connection',
	        product    : 'Product',
	        order      : 'Order',
	    };
	    return map[ type ] || type;
	}

	function ssPaletteRenderResults( results, showRecentLabel ) {
	    const $list  = $( '#ss-command-palette-results' );
	    const $empty = $( '#ss-command-palette-empty' );
	    $list.empty();
	    ssPaletteResults = results || [];
	    ssPaletteActive  = ssPaletteResults.length ? 0 : -1;

	    if ( ! ssPaletteResults.length ) {
	        $empty.prop( 'hidden', false );
	        return;
	    }
	    $empty.prop( 'hidden', true );

	    let lastGroup = '';
	    ssPaletteResults.forEach( function( item, idx ) {
	        const group = item.group || '';
	        if ( group && group !== lastGroup ) {
	            $list.append(
	                $( '<li>', { class: 'ss-command-palette-group', role: 'presentation', text: group } )
	            );
	            lastGroup = group;
	        }
	        const $li = $( '<li>', {
	            class    : 'ss-command-palette-item' + ( idx === ssPaletteActive ? ' is-active' : '' ),
	            role     : 'option',
	            id       : 'ss-palette-item-' + idx,
	            'data-idx': idx,
	        } );
	        $li.append(
	            $( '<span>', { class: 'ss-command-palette-item-type', text: ssPaletteTypeLabel( item.type ) } ),
	            $( '<span>', { class: 'ss-command-palette-item-body' } ).append(
	                $( '<strong>', { class: 'ss-command-palette-item-label', text: item.label || '' } ),
	                item.meta ? $( '<span>', { class: 'ss-command-palette-item-meta description', text: item.meta } ) : null
	            )
	        );
	        $list.append( $li );
	    } );

	    if ( showRecentLabel && ssPaletteResults.length ) {
	        // group header already set on first item
	    }
	}

	function ssPaletteHighlight( idx ) {
	    ssPaletteActive = idx;
	    $( '#ss-command-palette-results .ss-command-palette-item' ).removeClass( 'is-active' );
	    const $active = $( '#ss-palette-item-' + idx );
	    if ( $active.length ) {
	        $active.addClass( 'is-active' );
	        const wrap = document.querySelector( '.ss-command-palette-results-wrap' );
	        if ( wrap ) {
	            const top = $active.position().top;
	            if ( top < 0 || top > wrap.clientHeight - 40 ) {
	                $active[0].scrollIntoView( { block: 'nearest' } );
	            }
	        }
	    }
	}

	function ssPaletteOpen() {
	    const $palette = $( '#ss-command-palette' );
	    if ( ! $palette.length ) {
	        return;
	    }
	    $palette.prop( 'hidden', false ).attr( 'aria-hidden', 'false' );
	    $( 'body' ).addClass( 'ss-command-palette-open' );
	    const $input = $( '#ss-command-palette-input' );
	    $input.val( '' ).trigger( 'focus' );
	    ssPaletteRotatePlaceholder( true );
	    const recent = ssPaletteReadRecent();
	    if ( recent.length ) {
	        const labeled = recent.map( function( r ) {
	            return Object.assign( {}, r, { group: ssPaletteI18n( 'palette_recent', 'Recent' ) } );
	        } );
	        ssPaletteRenderResults( labeled );
	    } else {
	        ssPaletteFetch( '' );
	    }
	}

	function ssPaletteClose() {
	    const $palette = $( '#ss-command-palette' );
	    $palette.prop( 'hidden', true ).attr( 'aria-hidden', 'true' );
	    $( 'body' ).removeClass( 'ss-command-palette-open' );
	    clearInterval( ssPalettePlaceholderTimer );
	    ssPalettePlaceholderTimer = null;
	}

	let ssPalettePlaceholderTimer = null;

	function ssPaletteRotatePlaceholder( start ) {
	    const $input = $( '#ss-command-palette-input' );
	    const placeholders = ssPalettePlaceholders();
	    if ( start ) {
	        ssPalettePlaceholderIdx = 0;
	        $input.attr( 'placeholder', placeholders[ 0 ] );
	        clearInterval( ssPalettePlaceholderTimer );
	        ssPalettePlaceholderTimer = setInterval( function() {
	            if ( $input.val() !== '' ) {
	                return;
	            }
	            ssPalettePlaceholderIdx = ( ssPalettePlaceholderIdx + 1 ) % placeholders.length;
	            $input.attr( 'placeholder', placeholders[ ssPalettePlaceholderIdx ] );
	        }, 4000 );
	    }
	}

	function ssPaletteFetch( q ) {
	    $.post( sheetsync.ajax_url, {
	        action : 'sheetsync_command_palette_search',
	        nonce  : sheetsync.nonce,
	        q      : q,
	    } )
	    .done( function( res ) {
	        if ( res.success ) {
	            ssPaletteRenderResults( ( res.data && res.data.results ) || [] );
	        }
	    } );
	}

	function ssPaletteNavigate( item ) {
	    if ( ! item || ! item.url ) {
	        return;
	    }
	    ssPaletteWriteRecent( item );
	    ssPaletteClose();
	    window.location.href = item.url;
	}

	$( function() {
	    if ( ssPaletteIsMac() ) {
	        $( '.ss-command-palette-kbd' ).text( '⌘K' );
	    }
	} );

	$( document ).on( 'click', '#ss-command-palette-trigger', function( e ) {
	    e.preventDefault();
	    ssPaletteOpen();
	} );

	$( document ).on( 'click', '[data-ss-palette-close]', function() {
	    ssPaletteClose();
	} );

	$( document ).on( 'keydown', function( e ) {
	    const isK = e.key === 'k' || e.key === 'K';
	    if ( isK && ( e.ctrlKey || e.metaKey ) && ! e.altKey ) {
	        const tag = ( document.activeElement && document.activeElement.tagName ) || '';
	        if ( tag === 'INPUT' || tag === 'TEXTAREA' || document.activeElement.isContentEditable ) {
	            return;
	        }
	        e.preventDefault();
	        if ( $( '#ss-command-palette' ).attr( 'aria-hidden' ) === 'true' ) {
	            ssPaletteOpen();
	        } else {
	            ssPaletteClose();
	        }
	        return;
	    }
	    if ( $( '#ss-command-palette' ).attr( 'aria-hidden' ) !== 'false' ) {
	        return;
	    }
	    if ( e.key === 'Escape' ) {
	        e.preventDefault();
	        ssPaletteClose();
	    } else if ( e.key === 'ArrowDown' ) {
	        e.preventDefault();
	        if ( ssPaletteResults.length ) {
	            ssPaletteHighlight( Math.min( ssPaletteResults.length - 1, ssPaletteActive + 1 ) );
	        }
	    } else if ( e.key === 'ArrowUp' ) {
	        e.preventDefault();
	        if ( ssPaletteResults.length ) {
	            ssPaletteHighlight( Math.max( 0, ssPaletteActive - 1 ) );
	        }
	    } else if ( e.key === 'Enter' && ssPaletteActive >= 0 ) {
	        e.preventDefault();
	        ssPaletteNavigate( ssPaletteResults[ ssPaletteActive ] );
	    }
	} );

	$( document ).on( 'input', '#ss-command-palette-input', function() {
	    const q = $.trim( $( this ).val() );
	    clearTimeout( ssPaletteTimer );
	    if ( q === '' ) {
	        const recent = ssPaletteReadRecent();
	        if ( recent.length ) {
	            ssPaletteRenderResults(
	                recent.map( function( r ) {
	                    return Object.assign( {}, r, { group: ssPaletteI18n( 'palette_recent', 'Recent' ) } );
	                } )
	            );
	        } else {
	            ssPaletteFetch( '' );
	        }
	        return;
	    }
	    ssPaletteTimer = setTimeout( function() {
	        ssPaletteFetch( q );
	    }, 220 );
	} );

	$( document ).on( 'click', '.ss-command-palette-item', function() {
	    const idx = parseInt( $( this ).data( 'idx' ), 10 );
	    if ( ! isNaN( idx ) && ssPaletteResults[ idx ] ) {
	        ssPaletteNavigate( ssPaletteResults[ idx ] );
	    }
	} );

	$( document ).on( 'mouseenter', '.ss-command-palette-item', function() {
	    const idx = parseInt( $( this ).data( 'idx' ), 10 );
	    if ( ! isNaN( idx ) ) {
	        ssPaletteHighlight( idx );
	    }
	} );


}( jQuery ) );
