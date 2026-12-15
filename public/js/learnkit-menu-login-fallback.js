/**
 * LearnKit — menu login icon: inject the icon when no menu filter added it.
 */
/* global learnkitMenuLoginFallback */
( function () {
	if ( document.querySelector( '.lk-menu-login-item' ) ) return;
	// Standalone icon (anchor, not <li>) so it sits next to the menu
	// instead of being subject to the menu's flex-wrap calculation.
	var solo = learnkitMenuLoginFallback.solo;
	// Fallback as a list-item, used only if we can't find a nav element.
	var html = learnkitMenuLoginFallback.item;

	// Scoring: pick the <ul> that's most likely the actual primary nav.
	// We rank by direct <li> child count, then by horizontal width.
	// An empty list (e.g. a logo container) scores 0 and is skipped.
	function score( ul ) {
		if ( ! ul ) return 0;
		var lis = 0;
		for ( var i = 0; i < ul.children.length; i++ ) {
			if ( 'LI' === ul.children[ i ].tagName ) lis++;
		}
		if ( lis < 2 ) return 0; // a real menu has at least a couple of items
		var rect = ul.getBoundingClientRect();
		return ( lis * 100 ) + Math.min( 100, Math.floor( rect.width / 10 ) );
	}

	function findMenu() {
		var pool = new Set();
		// Strong-signal selectors first.
		[
			'.wp-block-navigation .wp-block-navigation__container',
			'.wp-block-navigation__responsive-container-inner > ul',
			'#primary-menu', '#main-menu',
			'#site-navigation ul', '.main-navigation ul',
			'nav.primary ul', 'nav.main ul',
			'nav[aria-label*="primary" i] ul',
			'nav[aria-label*="main"    i] ul',
			'header nav ul',
			'header ul',
			'[role="navigation"] ul'
		].forEach( function ( sel ) {
			document.querySelectorAll( sel ).forEach( function ( el ) { pool.add( el ); } );
		} );

		var best = null, bestScore = 0;
		pool.forEach( function ( ul ) {
			var s = score( ul );
			if ( s > bestScore ) { bestScore = s; best = ul; }
		} );
		return best;
	}

	function inject() {
		if ( document.querySelector( '.lk-menu-login-item' ) ) return;
		var ul = findMenu();
		if ( ! ul ) return;
		// Walk up to the closest <nav>; if found, append the icon as a
		// sibling of the UL there. This avoids the flex-wrap issue
		// where the icon would otherwise drop to a new row when the
		// menu items already fill the available width.
		var nav = ul.closest( 'nav' );
		if ( nav ) {
			nav.insertAdjacentHTML( 'beforeend', solo );
		} else {
			// No <nav> ancestor — append into the UL as a list-item.
			ul.insertAdjacentHTML( 'beforeend', html );
		}
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', inject );
	} else {
		inject();
	}
} )();
