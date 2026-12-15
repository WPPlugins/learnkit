/**
 * LearnKit — Add Instructor modal.
 */
/* global learnkitManualInstructor */
( function () {
	'use strict';
	var ajaxUrl = learnkitManualInstructor.ajaxUrl;
	var nonce   = learnkitManualInstructor.nonce;

	var modal      = document.getElementById( 'lk-mi-modal' );
	var openBtn    = document.getElementById( 'lk-mi-open-btn' );
	var closeBtn   = modal.querySelector( '.lk-me-close' );
	var notice     = modal.querySelector( '.lk-me-notice' );
	var emailInput = document.getElementById( 'lk-mi-email' );
	var suggest    = document.getElementById( 'lk-mi-suggest' );
	var existing   = document.getElementById( 'lk-mi-existing' );
	var existName  = document.getElementById( 'lk-mi-existing-name' );
	var existEmail = document.getElementById( 'lk-mi-existing-email' );
	var existClear = document.getElementById( 'lk-mi-existing-clear' );
	var newForm    = document.getElementById( 'lk-mi-newform' );
	var nameInput  = document.getElementById( 'lk-mi-name' );
	var pwdInput   = document.getElementById( 'lk-mi-password' );
	var pwdAuto    = document.getElementById( 'lk-mi-pwd-auto' );
	var pwdGenBtn  = document.getElementById( 'lk-mi-pwd-gen' );
	var createBtn  = document.getElementById( 'lk-mi-create' );
	var promoteRow = document.getElementById( 'lk-mi-promote-row' );
	var promoteBtn = document.getElementById( 'lk-mi-promote' );
	var emailWarn  = document.getElementById( 'lk-mi-email-warn' );
	var phoneWarn  = document.getElementById( 'lk-mi-phone-warn' );

	var selected = null;

	function open()  { modal.classList.add( 'is-open' ); resetUI(); setTimeout( function () { emailInput.focus(); }, 30 ); }
	function close() { modal.classList.remove( 'is-open' ); }
	function showNotice( msg, type ) { notice.textContent = msg; notice.className = 'lk-me-notice is-' + type; notice.style.display = 'block'; }
	function hideNotice() { notice.style.display = 'none'; notice.textContent = ''; notice.className = 'lk-me-notice'; }
	function resetUI() {
		hideNotice(); selected = null;
		emailInput.value = ''; nameInput.value = ''; pwdInput.value = '';
		pwdAuto.checked = true; pwdInput.disabled = true;
		newForm.style.display = 'none'; existing.style.display = 'none'; promoteRow.style.display = 'none';
		suggest.classList.remove( 'is-open' ); suggest.innerHTML = '';
		emailWarn.hidden = true; phoneWarn.hidden = true;
	}

	if ( openBtn )  openBtn.addEventListener( 'click', open );
	closeBtn.addEventListener( 'click', close );
	modal.addEventListener( 'click', function ( e ) { if ( e.target === modal ) close(); } );
	document.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' && modal.classList.contains( 'is-open' ) ) close(); } );

	function setNewFormEnabled( enable ) {
		[ nameInput, pwdInput, pwdAuto, pwdGenBtn, createBtn ].forEach( function ( el ) { el.disabled = ! enable; } );
		if ( enable && pwdAuto.checked ) pwdInput.disabled = true;
		var phoneLocal = modal.querySelector( '.lk-phone-intl[data-name="mi_phone"] .lk-phone-intl__local' );
		if ( phoneLocal ) phoneLocal.disabled = ! enable;
	}

	var debounceTimer;
	emailInput.addEventListener( 'input', function () {
		var q = emailInput.value.trim();
		clearTimeout( debounceTimer );
		if ( newForm.style.display === 'block' ) {
			setNewFormEnabled( /@.+\./.test( q ) );
			runUniqueChecks();
		}
		if ( q.length < 2 ) { suggest.classList.remove( 'is-open' ); newForm.style.display = 'none'; promoteRow.style.display = 'none'; return; }
		debounceTimer = setTimeout( function () { searchUsers( q ); }, 220 );
	} );

	function searchUsers( q ) {
		var fd = new FormData();
		fd.append( 'action', 'learnkit_me_search_users' );
		fd.append( 'nonce',  nonce );
		fd.append( 'q',      q );
		fetch( ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res.success ) return;
				renderSuggestions( res.data.users || [], q );
			} );
	}

	function renderSuggestions( users, query ) {
		suggest.innerHTML = '';
		if ( users.length ) {
			users.forEach( function ( u ) {
				var li = document.createElement( 'li' );
				li.innerHTML = '<strong>' + escapeHtml( u.name ) + '</strong><small>' + escapeHtml( u.email ) + '</small>';
				li.addEventListener( 'click', function () { pickExisting( u ); } );
				suggest.appendChild( li );
			} );
			suggest.classList.add( 'is-open' );
			newForm.style.display = 'none';
		} else {
			suggest.classList.remove( 'is-open' );
			if ( /@.+\./.test( query ) ) { showNewForm(); }
			else { newForm.style.display = 'none'; promoteRow.style.display = 'none'; }
		}
	}

	function showNewForm() {
		newForm.style.display = 'block';
		existing.style.display = 'none';
		promoteRow.style.display = 'none';
		setNewFormEnabled( /@.+\./.test( emailInput.value.trim() ) );
		runUniqueChecks();
	}

	function pickExisting( u ) {
		selected = u;
		existName.textContent = u.name;
		existEmail.textContent = u.email;
		existing.style.display = 'flex';
		newForm.style.display = 'none';
		suggest.classList.remove( 'is-open' );
		promoteRow.style.display = 'flex';
		emailInput.value = u.email;
	}

	existClear.addEventListener( 'click', function () {
		selected = null; existing.style.display = 'none'; promoteRow.style.display = 'none'; emailInput.focus();
	} );

	var uniqueDebounce;
	function runUniqueChecks() {
		clearTimeout( uniqueDebounce );
		uniqueDebounce = setTimeout( function () {
			var phoneEl = modal.querySelector( '.lk-phone-intl[data-name="mi_phone"] .lk-phone-intl__combined' );
			var fd = new FormData();
			fd.append( 'action', 'learnkit_me_check_unique' );
			fd.append( 'nonce',  nonce );
			fd.append( 'email',  emailInput.value.trim() );
			fd.append( 'phone',  phoneEl ? phoneEl.value : '' );
			fetch( ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					if ( ! res.success ) return;
					var emailTaken = !! res.data.email_taken;
					var phoneTaken = !! res.data.phone_taken;
					emailWarn.hidden = ! emailTaken;
					emailWarn.textContent = emailTaken ? learnkitManualInstructor.i18n.thisEmailIsAlready : '';
					phoneWarn.hidden = ! phoneTaken;
					phoneWarn.textContent = phoneTaken ? learnkitManualInstructor.i18n.thisContactNumberIs : '';
					var emailValid = /@.+\./.test( emailInput.value.trim() );
					var phoneVal   = ( phoneEl ? phoneEl.value : '' ).replace( /[^\d]/g, '' );
					var phoneValid = phoneVal.length >= 7;
					createBtn.disabled = ! emailValid || ! phoneValid || emailTaken || phoneTaken;
				} );
		}, 350 );
	}

	var phoneLocalEl = modal.querySelector( '.lk-phone-intl[data-name="mi_phone"] .lk-phone-intl__local' );
	if ( phoneLocalEl ) phoneLocalEl.addEventListener( 'input', runUniqueChecks );

	pwdAuto.addEventListener( 'change', function () {
		pwdInput.disabled = pwdAuto.checked;
		pwdInput.placeholder = pwdAuto.checked
			? learnkitManualInstructor.i18n.willBeAutoGenerated
			: learnkitManualInstructor.i18n.min6Characters;
		if ( pwdAuto.checked ) pwdInput.value = '';
	} );
	pwdGenBtn.addEventListener( 'click', function () {
		var s = '', chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#$%';
		for ( var i = 0; i < 12; i++ ) s += chars[ Math.floor( Math.random() * chars.length ) ];
		pwdInput.value = s; pwdAuto.checked = false; pwdInput.disabled = false;
	} );

	// Gender buttons
	var genderHidden = document.getElementById( 'lk-mi-gender' );
	modal.querySelectorAll( '.lk-mi-btn' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			modal.querySelectorAll( '.lk-mi-btn' ).forEach( function ( b ) { b.classList.remove( 'is-active' ); b.setAttribute( 'aria-checked', 'false' ); } );
			btn.classList.add( 'is-active' );
			btn.setAttribute( 'aria-checked', 'true' );
			genderHidden.value = btn.getAttribute( 'data-gender' );
		} );
	} );

	// Country auto-sync from phone widget
	var countrySel = document.getElementById( 'lk-mi-country' );
	var phoneIso   = modal.querySelector( '.lk-phone-intl[data-name="mi_phone"] .lk-phone-intl__iso' );
	function syncCountry() {
		if ( ! countrySel || ! phoneIso ) return;
		// Only auto-fill if the user hasn't manually picked a country yet.
		if ( countrySel.dataset.userPicked ) return;
		if ( phoneIso.value && countrySel.value !== phoneIso.value ) {
			countrySel.value = phoneIso.value;
		}
	}
	if ( countrySel ) {
		countrySel.addEventListener( 'change', function () { countrySel.dataset.userPicked = '1'; } );
	}
	if ( phoneIso ) {
		// Re-sync on every change of the phone country
		var phoneObserver = new MutationObserver( syncCountry );
		phoneObserver.observe( phoneIso, { attributes: true, attributeFilter: [ 'value' ] } );
		// Phone widget changes value via assignment, not attribute — also poll on input events
		var phoneCountrySelect = modal.querySelector( '.lk-phone-intl[data-name="mi_phone"] .lk-phone-intl__pop' );
		if ( phoneCountrySelect ) {
			phoneCountrySelect.addEventListener( 'click', function () { setTimeout( syncCountry, 0 ); } );
		}
		// Initial pre-fill
		setTimeout( syncCountry, 50 );
	}

	createBtn.addEventListener( 'click', function () {
		hideNotice();
		var phoneCombined = modal.querySelector( '.lk-phone-intl[data-name="mi_phone"] .lk-phone-intl__combined' );
		var fd = new FormData();
		fd.append( 'action',        'learnkit_me_create_instructor' );
		fd.append( 'nonce',         nonce );
		fd.append( 'email',         emailInput.value.trim() );
		fd.append( 'name',          nameInput.value.trim() );
		fd.append( 'phone',         phoneCombined ? phoneCombined.value : '' );
		fd.append( 'gender',        genderHidden.value );
		fd.append( 'date_of_birth', document.getElementById( 'lk-mi-dob'  ).value );
		fd.append( 'qualification', document.getElementById( 'lk-mi-qual' ).value );
		fd.append( 'country',       document.getElementById( 'lk-mi-country' ).value );
		fd.append( 'city',           document.getElementById( 'lk-mi-city' ).value );
		fd.append( 'expertise',      document.getElementById( 'lk-mi-expertise' ).value );
		fd.append( 'auto_password', pwdAuto.checked ? '1' : '0' );
		fd.append( 'password',      pwdInput.value );

		createBtn.disabled = true; createBtn.textContent = learnkitManualInstructor.i18n.adding;
		fetch( ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				createBtn.disabled = false; createBtn.textContent = learnkitManualInstructor.i18n.addInstructor;
				if ( res.success ) {
					var msg = res.data.mail_sent
						? learnkitManualInstructor.i18n.instructorAddedLoginEmail
						: learnkitManualInstructor.i18n.instructorAddedButThe;
					showNotice( msg, res.data.mail_sent ? 'success' : 'error' );
					setTimeout( function () { window.location.reload(); }, 900 );
				} else {
					showNotice( ( res.data && res.data.message ) || learnkitManualInstructor.i18n.couldNotCreateThe, 'error' );
				}
			} );
	} );

	promoteBtn.addEventListener( 'click', function () {
		if ( ! selected ) return;
		hideNotice();
		var fd = new FormData();
		fd.append( 'action',  'learnkit_me_create_instructor' );
		fd.append( 'nonce',   nonce );
		fd.append( 'promote', '1' );
		fd.append( 'user_id', selected.id );
		// The server-side ajax_create_instructor doesn't currently accept "promote"; show a hint.
		showNotice( learnkitManualInstructor.i18n.thisUserAlreadyExists, 'error' );
	} );

	function escapeHtml( s ) { return String( s ).replace( /[&<>"']/g, function ( c ) { return ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[ c ]); } ); }
} )();
