/**
 * LearnKit — General settings: show the menu login icon options when it is on.
 */
( function () {
	function syncMli() {
		var cb  = document.querySelector( 'input[type="checkbox"][name="learnkit_menu_login_icon"]' );
		var box = document.querySelector( '.lk-mli-children' );
		if ( ! cb || ! box ) return;
		box.style.display = cb.checked ? '' : 'none';
	}
	document.addEventListener( 'change', function ( e ) {
		if ( e.target && e.target.name === 'learnkit_menu_login_icon' ) syncMli();
	} );
	if ( document.readyState !== 'loading' ) syncMli();
	else document.addEventListener( 'DOMContentLoaded', syncMli );
} )();
