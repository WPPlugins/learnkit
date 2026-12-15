/**
 * LearnKit — Email settings: template editor modal.
 */
/* global learnkitSettingsEmail */
( function () {
	var ajaxUrl = learnkitSettingsEmail.ajaxUrl;
	var nonce   = learnkitSettingsEmail.lkTplNonce;
	var modal   = document.getElementById( 'lk-tpl-modal' );
	if ( ! modal ) { return; }

	var elEvent   = document.getElementById( 'lk-tpl-modal-event' );
	var elSubject = document.getElementById( 'lk-tpl-subject' );
	var elBody    = document.getElementById( 'lk-tpl-body' );
	var current   = '';

	function toast( type, title, msg ) { if ( window.learnkitUI ) { window.learnkitUI.toast( { type: type, title: title || '', message: msg || '' } ); } }
	function open() { modal.hidden = false; }
	function close() { modal.hidden = true; }

	function post( action, data ) {
		var fd = new FormData();
		fd.append( 'action', action );
		fd.append( 'nonce', nonce );
		Object.keys( data ).forEach( function ( k ) { fd.append( k, data[ k ] ); } );
		return fetch( ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd } ).then( function ( r ) { return r.json(); } );
	}

	function load( ev, label ) {
		current = ev;
		elEvent.textContent = label || ev;
		elSubject.value = '';
		elBody.value = learnkitSettingsEmail.i18n.loading;
		open();
		post( 'learnkit_get_email_template', { event: ev } ).then( function ( res ) {
			if ( res && res.success ) {
				elSubject.value = res.data.subject || '';
				elBody.value    = res.data.body || '';
			} else {
				elBody.value = '';
				toast( 'error', learnkitSettingsEmail.i18n.couldNotLoadTemplate, res && res.data ? res.data.message : '' );
			}
		} ).catch( function () { toast( 'error', learnkitSettingsEmail.i18n.networkError ); } );
	}

	document.querySelectorAll( '.lk-tpl-edit' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () { load( btn.getAttribute( 'data-event' ), btn.getAttribute( 'data-label' ) ); } );
	} );
	modal.querySelector( '.lk-tpl-modal__close' ).addEventListener( 'click', close );
	modal.querySelector( '.lk-tpl-modal__overlay' ).addEventListener( 'click', close );
	document.addEventListener( 'keydown', function ( e ) { if ( 'Escape' === e.key && ! modal.hidden ) { close(); } } );

	document.getElementById( 'lk-tpl-save' ).addEventListener( 'click', function () {
		post( 'learnkit_save_email_template', { event: current, subject: elSubject.value, body: elBody.value } ).then( function ( res ) {
			if ( res && res.success ) { toast( 'success', learnkitSettingsEmail.i18n.templateSaved ); close(); }
			else { toast( 'error', learnkitSettingsEmail.i18n.saveFailed, res && res.data ? res.data.message : '' ); }
		} ).catch( function () { toast( 'error', learnkitSettingsEmail.i18n.networkError ); } );
	} );

	document.getElementById( 'lk-tpl-reset' ).addEventListener( 'click', async function () {
		if ( window.learnkitUI && ! ( await window.learnkitUI.confirm( { title: learnkitSettingsEmail.i18n.resetToDefault, message: learnkitSettingsEmail.i18n.thisEventWillUse, okLabel: learnkitSettingsEmail.i18n.reset, danger: true } ) ) ) { return; }
		post( 'learnkit_reset_email_template', { event: current } ).then( function ( res ) {
			if ( res && res.success ) { toast( 'success', learnkitSettingsEmail.i18n.resetToDefault2 ); load( current, elEvent.textContent ); }
			else { toast( 'error', learnkitSettingsEmail.i18n.resetFailed, res && res.data ? res.data.message : '' ); }
		} ).catch( function () { toast( 'error', learnkitSettingsEmail.i18n.networkError ); } );
	} );
} )();
