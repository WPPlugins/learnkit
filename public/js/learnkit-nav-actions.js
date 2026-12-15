/**
 * LearnKit — group every .lk-nav-action inside a <nav> into one .lk-nav-actions container.
 */
( function () {
	function wrap() {
		document.querySelectorAll( 'nav' ).forEach( function ( nav ) {
			var actions = nav.querySelectorAll( ':scope > .lk-nav-action' );
			if ( actions.length === 0 ) return;
			var existing = nav.querySelector( ':scope > .lk-nav-actions' );
			var container = existing;
			if ( ! container ) {
				container = document.createElement( 'div' );
				container.className = 'lk-nav-actions';
				nav.appendChild( container );
			}
			actions.forEach( function ( a ) { container.appendChild( a ); } );
		} );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', wrap );
	} else {
		wrap();
	}
} )();
