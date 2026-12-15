/**
 * LearnKit — Students: filter popover.
 */
( function () {
	var btn = document.getElementById( 'lk-stu-filter-btn' );
	var pop = document.getElementById( 'lk-stu-filter-pop' );
	if ( ! btn || ! pop ) return;

	function reposition() {
		if ( pop.hidden ) return;
		var r     = btn.getBoundingClientRect();
		var width = pop.offsetWidth || 300;
		var top   = r.bottom + 6;
		var left  = Math.min( r.right - width, window.innerWidth - width - 12 );
		if ( left < 12 ) left = 12;
		pop.style.top  = top  + 'px';
		pop.style.left = left + 'px';
		pop.style.right = 'auto';
	}
	function close() { pop.hidden = true; btn.setAttribute( 'aria-expanded', 'false' ); }

	btn.addEventListener( 'click', function ( e ) {
		e.stopPropagation();
		pop.hidden = ! pop.hidden;
		btn.setAttribute( 'aria-expanded', String( ! pop.hidden ) );
		if ( ! pop.hidden ) reposition();
	} );
	window.addEventListener( 'resize', reposition );
	window.addEventListener( 'scroll', reposition, true );
	document.addEventListener( 'click', function ( e ) {
		if ( ! pop.hidden && ! pop.contains( e.target ) && ! btn.contains( e.target ) ) close();
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! pop.hidden ) { close(); btn.focus(); }
	} );
} )();
