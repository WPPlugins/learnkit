/**
 * LearnKit — international phone field (country picker + dial code).
 */
( function () {
	function init( wrap ) {
		if ( wrap.dataset.lkPhoneInit ) return;
		wrap.dataset.lkPhoneInit = '1';

		var trigger  = wrap.querySelector( '.lk-phone-intl__trigger' );
		var flagSpan = wrap.querySelector( '.lk-phone-intl__flag' );
		var dial     = wrap.querySelector( '.lk-phone-intl__dial' );
		var loc      = wrap.querySelector( '.lk-phone-intl__local' );
		var comb     = wrap.querySelector( '.lk-phone-intl__combined' );
		var iso      = wrap.querySelector( '.lk-phone-intl__iso' );
		var pop      = wrap.querySelector( '.lk-phone-intl__pop' );
		var search   = wrap.querySelector( '.lk-phone-intl__search' );
		var list     = wrap.querySelector( '.lk-phone-intl__list' );
		var empty    = wrap.querySelector( '.lk-phone-intl__empty' );
		var items    = Array.prototype.slice.call( list.querySelectorAll( '.lk-phone-intl__item' ) );
		var focusIdx = -1;

		function open() {
			pop.hidden = false;
			trigger.setAttribute( 'aria-expanded', 'true' );
			search.value = '';
			filter( '' );
			setTimeout( function () { search.focus(); }, 0 );
		}
		function close() {
			pop.hidden = true;
			trigger.setAttribute( 'aria-expanded', 'false' );
			focusIdx = -1;
			items.forEach( function ( i ) { i.classList.remove( 'is-focus' ); } );
		}
		function syncCombined() {
			var raw = ( loc.value || '' ).replace( /[^\d]/g, '' );
			comb.value = raw ? ( dial.textContent + raw ) : '';
		}
		function pick( item ) {
			items.forEach( function ( i ) { i.classList.toggle( 'is-selected', i === item ); } );
			iso.value         = item.dataset.iso;
			dial.textContent  = item.dataset.dial;
			flagSpan.textContent = item.querySelector( '.lk-phone-intl__item-flag' ).textContent;
			wrap.dataset.iso  = item.dataset.iso;
			syncCombined();
			close();
			loc.focus();
		}
		function filter( q ) {
			q = ( q || '' ).trim().toLowerCase();
			var anyVisible = false;
			var visible = [];
			items.forEach( function ( i ) {
				var match = ! q || i.dataset.search.indexOf( q ) !== -1;
				i.hidden = ! match;
				if ( match ) { anyVisible = true; visible.push( i ); }
			} );
			empty.hidden = anyVisible;
			focusIdx = visible.length ? 0 : -1;
			items.forEach( function ( i ) { i.classList.remove( 'is-focus' ); } );
			if ( focusIdx >= 0 ) visible[ 0 ].classList.add( 'is-focus' );
		}

		trigger.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			if ( pop.hidden ) open(); else close();
		} );
		search.addEventListener( 'input', function () { filter( search.value ); } );
		search.addEventListener( 'keydown', function ( e ) {
			var visible = items.filter( function ( i ) { return ! i.hidden; } );
			if ( ! visible.length ) return;
			if ( e.key === 'ArrowDown' ) { e.preventDefault(); focusIdx = Math.min( visible.length - 1, focusIdx + 1 ); }
			else if ( e.key === 'ArrowUp' ) { e.preventDefault(); focusIdx = Math.max( 0, focusIdx - 1 ); }
			else if ( e.key === 'Enter' )    { e.preventDefault(); if ( visible[ focusIdx ] ) pick( visible[ focusIdx ] ); return; }
			else if ( e.key === 'Escape' )   { e.preventDefault(); close(); trigger.focus(); return; }
			else { return; }
			items.forEach( function ( i ) { i.classList.remove( 'is-focus' ); } );
			var el = visible[ focusIdx ];
			el.classList.add( 'is-focus' );
			el.scrollIntoView( { block: 'nearest' } );
		} );
		list.addEventListener( 'click', function ( e ) {
			var t = e.target.closest( '.lk-phone-intl__item' );
			if ( t ) pick( t );
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( ! pop.hidden && ! wrap.contains( e.target ) ) close();
		} );

		loc.addEventListener( 'input', syncCombined );
		syncCombined();
	}
	function scan() { document.querySelectorAll( '.lk-phone-intl' ).forEach( init ); }
	document.addEventListener( 'DOMContentLoaded', scan );
	scan();
	window.learnkitPhoneIntlScan = scan;
} )();
