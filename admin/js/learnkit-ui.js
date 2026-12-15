/**
 * LearnKit — themed alert / confirm / select dialogs and toasts (window.learnkitUI).
 */
/* global learnkitUIL10n */
( function () {
	if ( window.learnkitUI ) return;

	var modal   = document.getElementById( 'lk-ui-modal' );
	if ( ! modal ) return;
	var titleEl = modal.querySelector( '.lk-ui-modal__title' );
	var bodyEl  = modal.querySelector( '.lk-ui-modal__body' );
	var listEl  = modal.querySelector( '.lk-ui-modal__list' );
	var actions = modal.querySelector( '.lk-ui-modal__actions' );
	var okBtn   = modal.querySelector( '.lk-ui-modal__ok' );
	var cancelBtn = modal.querySelector( '.lk-ui-modal__cancel' );
	var closeBtn  = modal.querySelector( '.lk-ui-modal__close' );

	var resolver = null;
	function settle( value ) {
		if ( ! resolver ) return;
		var fn = resolver; resolver = null;
		modal.classList.remove( 'is-open', 'is-danger' );
		modal.hidden = true;
		listEl.hidden = true; listEl.innerHTML = '';
		actions.hidden = false;
		fn( value );
	}

	function show( opts ) {
		opts = opts || {};
		titleEl.textContent = opts.title || '';
		bodyEl.innerHTML = ''; // reset
		if ( opts.message ) {
			var p = document.createElement( 'p' );
			p.textContent = opts.message;
			p.style.margin = '0';
			bodyEl.appendChild( p );
		}
		okBtn.textContent     = opts.okLabel     || learnkitUIL10n.i18n.ok;
		cancelBtn.textContent = opts.cancelLabel || learnkitUIL10n.i18n.cancel;
		modal.classList.toggle( 'is-danger', !! opts.danger );
		modal.hidden = false;
		modal.classList.add( 'is-open' );
	}

	okBtn.addEventListener( 'click', function () { settle( true ); } );
	cancelBtn.addEventListener( 'click', function () { settle( false ); } );
	closeBtn.addEventListener( 'click', function () { settle( null ); } );
	modal.addEventListener( 'click', function ( e ) { if ( e.target === modal ) settle( null ); } );
	document.addEventListener( 'keydown', function ( e ) {
		if ( ! modal.classList.contains( 'is-open' ) ) return;
		if ( 'Escape' === e.key ) settle( null );
	} );

	// ── Toast container — lazy-mounted on first use ───────────────────
	function getToastStack() {
		var stack = document.getElementById( 'lk-ui-toasts' );
		if ( ! stack ) {
			stack = document.createElement( 'div' );
			stack.id = 'lk-ui-toasts';
			stack.className = 'lk-ui-toasts';
			document.body.appendChild( stack );
		}
		return stack;
	}
	var TOAST_GLYPH = {
		success    : '✓',  // ✓
		error      : '✕',  // ✕
		warning    : '!',
		processing : '⋯',  // ⋯
	};
	function spawnToast( opts ) {
		opts = opts || {};
		var type = ( opts.type && TOAST_GLYPH[ opts.type ] ) ? opts.type : 'success';
		// processing toasts default to no auto-dismiss (caller resolves);
		// every other variant auto-dismisses after 4s unless overridden.
		var duration = ( 'number' === typeof opts.duration )
			? opts.duration
			: ( 'processing' === type ? 0 : 4000 );

		var stack = getToastStack();
		var el = document.createElement( 'div' );
		el.className = 'lk-ui-toast lk-ui-toast--' + type;
		var icon = document.createElement( 'span' );
		icon.className = 'lk-ui-toast__icon';
		icon.textContent = TOAST_GLYPH[ type ];
		var body = document.createElement( 'div' );
		body.className = 'lk-ui-toast__body';
		if ( opts.title ) {
			var t = document.createElement( 'div' );
			t.className = 'lk-ui-toast__title';
			t.textContent = opts.title;
			body.appendChild( t );
		}
		if ( opts.message ) {
			var m = document.createElement( 'div' );
			m.className = 'lk-ui-toast__msg';
			m.textContent = opts.message;
			body.appendChild( m );
		}
		var close = document.createElement( 'button' );
		close.type = 'button';
		close.className = 'lk-ui-toast__close';
		close.setAttribute( 'aria-label', 'Close' );
		close.innerHTML = '&times;';
		el.appendChild( icon );
		el.appendChild( body );
		el.appendChild( close );
		stack.appendChild( el );

		// Trigger enter transition on next frame.
		requestAnimationFrame( function () { el.classList.add( 'is-in' ); } );

		var dismissTimer = null;
		function dismiss() {
			if ( dismissTimer ) { clearTimeout( dismissTimer ); dismissTimer = null; }
			el.classList.remove( 'is-in' );
			el.classList.add( 'is-out' );
			setTimeout( function () { if ( el.parentNode ) el.parentNode.removeChild( el ); }, 220 );
		}
		close.addEventListener( 'click', dismiss );
		if ( duration > 0 ) {
			dismissTimer = setTimeout( dismiss, duration );
		}
		return { dismiss: dismiss, element: el };
	}

	// ── Auto-bind for `data-lk-confirm` links/buttons ─────────────────
	// Drop-in replacement for `onclick="return confirm('…')"`. Any link
	// or button carrying `data-lk-confirm="Are you sure?"` opens an
	// `learnkitUI.confirm()` dialog and only navigates / submits after OK.
	// Supports: data-lk-confirm-title, data-lk-confirm-ok, data-lk-confirm-danger
	document.addEventListener( 'click', async function ( e ) {
		var el = e.target.closest( '[data-lk-confirm]' );
		if ( ! el ) return;
		if ( el.dataset.lkConfirmed === '1' ) return;
		e.preventDefault();
		e.stopImmediatePropagation();
		var ok = await spawnConfirm({
			title:   el.getAttribute( 'data-lk-confirm-title' ) || 'Confirm',
			message: el.getAttribute( 'data-lk-confirm' ) || '',
			okLabel: el.getAttribute( 'data-lk-confirm-ok' ) || 'OK',
			danger:  '1' === el.getAttribute( 'data-lk-confirm-danger' ) || 'true' === el.getAttribute( 'data-lk-confirm-danger' ),
		});
		if ( ! ok ) return;
		el.dataset.lkConfirmed = '1';
		if ( el.tagName === 'A' ) { window.location.href = el.href; return; }
		// Buttons inside a form: re-submit the form.
		if ( el.tagName === 'BUTTON' && el.form ) { el.form.submit(); return; }
		el.click();
	}, true );

	function spawnConfirm ( opts ) {
		return new Promise( function ( resolve ) {
			resolver = function ( v ) { resolve( !! v ); };
			show( opts );
			cancelBtn.style.display = '';
		} );
	}

	window.learnkitUI = {
		alert: function ( opts ) {
			return new Promise( function ( resolve ) {
				resolver = function () { resolve(); };
				show( opts );
				cancelBtn.style.display = 'none';
			} );
		},
		confirm: function ( opts ) {
			return new Promise( function ( resolve ) {
				resolver = function ( v ) { resolve( !! v ); };
				show( opts );
				cancelBtn.style.display = '';
			} );
		},
		/**
		 * Non-blocking toast. Returns { dismiss(), element }.
		 *
		 *   learnkitUI.toast({ type: 'success'|'error'|'warning'|'processing',
		 *                title, message, duration })
		 *
		 * `processing` defaults to a sticky toast (duration 0) so the
		 * caller can hold a handle and dismiss it once the operation
		 * completes. Every other variant auto-dismisses after 4 seconds
		 * unless an explicit `duration` is provided.
		 */
		toast: function ( opts ) { return spawnToast( opts ); },
		select: function ( opts ) {
			return new Promise( function ( resolve ) {
				resolver = function ( v ) { resolve( v ); };
				show( opts );
				cancelBtn.style.display = '';
				actions.hidden = true; // selection happens by click on an option
				listEl.hidden = false;
				listEl.innerHTML = '';
				( opts.options || [] ).forEach( function ( o ) {
					var btn = document.createElement( 'button' );
					btn.type = 'button';
					btn.className = 'lk-ui-modal__opt';
					var left = document.createElement( 'div' );
					var label = document.createElement( 'div' );
					label.textContent = o.label;
					label.style.fontWeight = '600';
					left.appendChild( label );
					if ( o.meta ) {
						var meta = document.createElement( 'div' );
						meta.className = 'lk-ui-modal__opt-meta';
						meta.textContent = o.meta;
						left.appendChild( meta );
					}
					btn.appendChild( left );
					if ( o.tag ) {
						var tag = document.createElement( 'span' );
						tag.className = 'lk-ui-modal__opt-tag ' + ( o.tagKind || 'ok' );
						tag.textContent = o.tag;
						btn.appendChild( tag );
					}
					btn.addEventListener( 'click', function () { settle( o.value ); } );
					listEl.appendChild( btn );
				} );
			} );
		}
	};
} )();
