/**
 * LearnKit — menu login icon: sign-in / register modal.
 */
/* global learnkitLoginModal */
( function () {
	var modal = document.getElementById( 'lk-login-modal' );
	if ( ! modal ) return;
	var ajaxUrl     = learnkitLoginModal.ajaxUrl;
	var dashboardUrl = learnkitLoginModal.dashboardUrl;

	function open()  { modal.classList.add( 'is-open' ); document.body.style.overflow = 'hidden'; setTimeout( function () { var f = modal.querySelector( '.lk-login-modal__panel.is-active input' ); if ( f ) f.focus(); }, 30 ); }
	function close() { modal.classList.remove( 'is-open' ); document.body.style.overflow = ''; }
	// Expose so the JS-fallback path (and any future caller) can open
	// the modal without re-implementing the toggle.
	window.learnkitOpenLoginModal = open;

	// Bind directly to every login-icon trigger in CAPTURE phase so we
	// run before any theme-level delegated handler (smooth-scroll
	// scripts, block-nav handlers, page-builder link interceptors, etc.)
	// can preventDefault / stopImmediatePropagation the click.
	function bindTrigger( el ) {
		if ( ! el || el.dataset.lkLoginBound ) return;
		el.dataset.lkLoginBound = '1';
		el.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			e.stopPropagation();
			open();
		}, true );
		// Also handle keyboard activation for a11y.
		el.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key || ' ' === e.key ) {
				e.preventDefault();
				open();
			}
		} );
	}
	function bindAll() {
		document.querySelectorAll( '[data-lk-open-login]' ).forEach( bindTrigger );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', bindAll );
	} else {
		bindAll();
	}
	// Re-scan after the nav-actions coordinator moves the icon, so
	// any node added to the wrapper still gets the direct binding.
	setTimeout( bindAll, 100 );

	// Fallback delegated listener in case the icon is added by a
	// late-running script (page builder, custom JS) after our scans.
	document.addEventListener( 'click', function ( e ) {
		var trigger = e.target.closest( '[data-lk-open-login]' );
		if ( trigger ) {
			if ( ! trigger.dataset.lkLoginBound ) {
				bindTrigger( trigger );
				e.preventDefault();
				e.stopPropagation();
				open();
			}
			return;
		}
		if ( e.target.closest( '[data-lk-close]' ) ) { e.preventDefault(); close(); return; }
		if ( e.target === modal ) close();
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Escape' && modal.classList.contains( 'is-open' ) ) close();
	} );

	// Tabs
	modal.querySelectorAll( '[data-lk-tab]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var name = btn.getAttribute( 'data-lk-tab' );
			modal.querySelectorAll( '[data-lk-tab]' ).forEach( function ( b ) { b.classList.toggle( 'is-active', b === btn ); } );
			modal.querySelectorAll( '[data-lk-panel]' ).forEach( function ( p ) { p.classList.toggle( 'is-active', p.getAttribute( 'data-lk-panel' ) === name ); } );
		} );
	} );

	function showNotice( which, msg, type ) {
		var n = modal.querySelector( '[data-lk-notice="' + which + '"]' );
		if ( ! n ) return;
		n.textContent = msg;
		n.classList.remove( 'is-error', 'is-success' );
		n.classList.add( type === 'success' ? 'is-success' : 'is-error' );
	}
	function hideNotice( which ) {
		var n = modal.querySelector( '[data-lk-notice="' + which + '"]' );
		if ( n ) { n.textContent = ''; n.classList.remove( 'is-error', 'is-success' ); }
	}
	function serialize( form ) {
		var fd = new FormData( form ); var out = []; fd.forEach( function ( v, k ) { out.push( encodeURIComponent( k ) + '=' + encodeURIComponent( v ) ); } );
		return out.join( '&' );
	}

	function bindForm( which, action, onSuccess ) {
		var form = modal.querySelector( '[data-lk-form="' + which + '"]' );
		if ( ! form ) return;
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			hideNotice( which );
			var btn = form.querySelector( '.lk-login-modal__submit' );
			if ( btn ) btn.disabled = true;

			var body = serialize( form ) + '&action=' + encodeURIComponent( action );
			fetch( ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body
			} )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					if ( btn ) btn.disabled = false;
					if ( res && res.success ) { onSuccess( res.data || {} ); }
					else { showNotice( which, ( res && res.data && res.data.message ) || 'Something went wrong.', 'error' ); }
				} )
				.catch( function () {
					if ( btn ) btn.disabled = false;
					showNotice( which, 'Network error. Please try again.', 'error' );
				} );
		} );
	}

	bindForm( 'login', 'learnkit_ajax_login', function ( data ) {
		showNotice( 'login', 'Signed in! Redirecting…', 'success' );
		setTimeout( function () { window.location.href = data.redirect || dashboardUrl; }, 500 );
	} );
	bindForm( 'register', 'learnkit_ajax_register', function ( data ) {
		showNotice( 'register', data.message || 'Account created! Redirecting…', 'success' );
		if ( data.redirect ) {
			setTimeout( function () { window.location.href = data.redirect; }, 700 );
		} else {
			setTimeout( function () { window.location.reload(); }, 900 );
		}
	} );
} )();
