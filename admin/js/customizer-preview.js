/**
 * LearnKit Customizer Live Preview
 *
 * Uses postMessage transport to apply setting changes instantly in the
 * Customizer preview iframe without a full page reload.
 */

( function ( $, api ) {
	'use strict';

	// ── CSS custom property bindings ──────────────────────────────────────

	var cssVarMap = {
		learnkit_color_primary    : '--lk-color-primary',
		learnkit_color_secondary  : '--lk-color-secondary',
		learnkit_color_accent     : '--lk-color-accent',
		learnkit_color_text       : '--lk-color-text',
		learnkit_color_bg         : '--lk-color-bg',
		learnkit_color_button_text: '--lk-color-btn-text',
	};

	$.each( cssVarMap, function ( setting, cssVar ) {
		api( setting, function ( value ) {
			value.bind( function ( newVal ) {
				document.documentElement.style.setProperty( cssVar, newVal );
			} );
		} );
	} );

	// ── Typography: font family ───────────────────────────────────────────

	api( 'learnkit_font_heading', function ( value ) {
		value.bind( function ( font ) {
			document.documentElement.style.setProperty( '--lk-font-heading', "'" + font + "', sans-serif" );
			loadGoogleFont( font );
		} );
	} );

	api( 'learnkit_font_body', function ( value ) {
		value.bind( function ( font ) {
			document.documentElement.style.setProperty( '--lk-font-body', "'" + font + "', sans-serif" );
			loadGoogleFont( font );
		} );
	} );

	// ── Typography: font sizes ────────────────────────────────────────────

	api( 'learnkit_font_size_base', function ( value ) {
		value.bind( function ( size ) {
			document.documentElement.style.setProperty( '--lk-font-size-base', size + 'px' );
		} );
	} );

	api( 'learnkit_font_size_heading', function ( value ) {
		value.bind( function ( size ) {
			document.documentElement.style.setProperty( '--lk-font-size-h1', size + 'px' );
		} );
	} );

	// ── Layout: cards per row ─────────────────────────────────────────────

	api( 'learnkit_cards_per_row', function ( value ) {
		value.bind( function ( n ) {
			document.documentElement.style.setProperty( '--lk-cards-per-row', n );
		} );
	} );

	// ── Layout: card style ────────────────────────────────────────────────

	api( 'learnkit_card_style', function ( value ) {
		value.bind( function ( style ) {
			document.documentElement.dataset.lkCardStyle = style;
		} );
	} );

	// ── Dark mode ─────────────────────────────────────────────────────────

	var DARK_CSS = [
		'--lk-color-text: #f9fafb',
		'--lk-color-bg: #111827',
	].join( ';' );

	api( 'learnkit_dark_mode', function ( value ) {
		value.bind( function ( mode ) {
			var wrap  = document.querySelector( '.lk-wrap' );
			var style = document.getElementById( 'lk-dark-mode-override' );

			if ( ! style ) {
				style    = document.createElement( 'style' );
				style.id = 'lk-dark-mode-override';
				document.head.appendChild( style );
			}

			if ( 'on' === mode ) {
				style.textContent = '.lk-wrap { ' + DARK_CSS + '; background-color: var(--lk-color-bg); color: var(--lk-color-text); }';
			} else if ( 'auto' === mode ) {
				style.textContent = '@media (prefers-color-scheme: dark) { .lk-wrap { ' + DARK_CSS + '; background-color: var(--lk-color-bg); color: var(--lk-color-text); } }';
			} else {
				style.textContent = '';
			}
		} );
	} );

	// ── Utility: load a Google Font dynamically ───────────────────────────

	function loadGoogleFont( font ) {
		var id  = 'lk-gf-' + font.replace( /\s+/g, '-' ).toLowerCase();
		if ( document.getElementById( id ) ) return;
		var link  = document.createElement( 'link' );
		link.id   = id;
		link.rel  = 'stylesheet';
		link.href = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent( font ) + ':wght@400;500;600;700&display=swap';
		document.head.appendChild( link );
	}

} )( jQuery, wp.customize );
