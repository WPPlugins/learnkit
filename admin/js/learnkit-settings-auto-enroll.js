/**
 * LearnKit — General settings: show the auto-enroll options when it is on.
 */
( function () {
	function syncAe() {
		var cb  = document.querySelector( 'input[type="checkbox"][name="learnkit_auto_enroll"]' );
		var box = document.querySelector( '.lk-ae-children' );
		if ( ! cb || ! box ) return;
		box.style.display = cb.checked ? '' : 'none';
	}
	document.addEventListener( 'change', function ( e ) {
		if ( e.target && e.target.name === 'learnkit_auto_enroll' ) syncAe();
	} );
	if ( document.readyState !== 'loading' ) syncAe();
	else document.addEventListener( 'DOMContentLoaded', syncAe );
} )();
