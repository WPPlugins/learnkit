/**
 * LearnKit — Enrollments: filters, view / edit modal, actions.
 */
/* global learnkitEnrollmentList */
(function($){
	var ajaxUrl = learnkitEnrollmentList.ajaxUrl;
	var nonce   = learnkitEnrollmentList.nonce;
	var i18n    = {
		view:        learnkitEnrollmentList.i18n.enrollmentDetails,
		edit:        learnkitEnrollmentList.i18n.editEnrollment,
		save:        learnkitEnrollmentList.i18n.saveChanges,
		close:       learnkitEnrollmentList.i18n.close,
		suspend_t:   learnkitEnrollmentList.i18n.suspendEnrollment,
		suspend_m:   learnkitEnrollmentList.i18n.theStudentWillLose,
		suspend_b:   learnkitEnrollmentList.i18n.suspend,
		reactivate_t:learnkitEnrollmentList.i18n.reactivateEnrollment,
		reactivate_m:learnkitEnrollmentList.i18n.restoreTheStudentS,
		reactivate_b:learnkitEnrollmentList.i18n.reactivate,
		remove_t:    learnkitEnrollmentList.i18n.removeUnenroll,
		remove_m:    learnkitEnrollmentList.i18n.theStudentWillBe,
		remove_b:    learnkitEnrollmentList.i18n.remove,
		err:         learnkitEnrollmentList.i18n.actionFailed,
		ok:          learnkitEnrollmentList.i18n.done,
		net:         learnkitEnrollmentList.i18n.networkErrorPleaseTry,
		statusLabels:{
			active:    learnkitEnrollmentList.i18n.active,
			suspended: learnkitEnrollmentList.i18n.suspended,
			inactive:  learnkitEnrollmentList.i18n.removed
		}
	};

	// ── Filter popover ────────────────────────────────────────────────
	(function(){
		var btn = document.getElementById( 'lk-en-filter-btn' );
		var pop = document.getElementById( 'lk-en-filter-pop' );
		if ( ! btn || ! pop ) return;
		function reposition(){
			if ( pop.hidden ) return;
			var r = btn.getBoundingClientRect();
			var w = pop.offsetWidth || 300;
			var left = Math.min( r.right - w, window.innerWidth - w - 12 );
			if ( left < 12 ) left = 12;
			pop.style.top  = ( r.bottom + 6 ) + 'px';
			pop.style.left = left + 'px';
			pop.style.right = 'auto';
		}
		function close(){ pop.hidden = true; btn.setAttribute( 'aria-expanded', 'false' ); }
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
	})();

	// ── AJAX helper ──────────────────────────────────────────────────
	function call( action, payload ){
		var fd = new FormData();
		fd.append( 'action', action );
		fd.append( 'nonce',  nonce );
		Object.keys( payload || {} ).forEach( function ( k ) { fd.append( k, payload[ k ] ); } );
		return fetch( ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) { return r.json(); } );
	}

	// ── Modal helpers ────────────────────────────────────────────────
	var $modal  = $( '#lk-en-modal' );
	var $title  = $( '#lk-en-modal-title' );
	var $body   = $( '#lk-en-modal-body' );
	var $footer = $( '#lk-en-modal-footer' );

	function openModal( title ){
		$title.text( title );
		$body.html( '<div style="text-align:center;padding:30px;color:#94a3b8;"><span class="dashicons dashicons-update" style="animation:lk-spin 1s linear infinite;"></span></div>' );
		$footer.attr( 'hidden', true ).empty();
		$modal.removeAttr( 'hidden' );
		document.body.style.overflow = 'hidden';
	}
	function closeModal(){
		$modal.attr( 'hidden', true );
		document.body.style.overflow = '';
	}
	$( document ).on( 'click', '[data-lk-en-close]', closeModal );
	$( document ).on( 'keydown', function ( e ) { if ( 'Escape' === e.key && ! $modal.attr( 'hidden' ) ) closeModal(); } );

	function escapeHtml( s ){
		return String( s == null ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[ c ];
		} );
	}
	function formatDate( s ){ if ( ! s ) return '—'; var d = new Date( s.replace( ' ', 'T' ) ); return isNaN( d ) ? s : d.toLocaleString(); }

	function renderView( d ){
		var statusLabel = i18n.statusLabels[ d.status ] || d.status;
		var pct = ( d.progress && d.progress.percent ) || 0;
		var modeRow = '';
		( d.extra_rows || [] ).forEach( function ( r ) {
			modeRow +=
				'<dt>' + escapeHtml( r.label ) + '</dt><dd>' + escapeHtml( r.value ) +
				( r.note ? ' &middot; <span style="color:#64748b;">' + escapeHtml( r.note ) + '</span>' : '' ) +
				'</dd>';
		} );
		var html =
			'<div style="display:flex;align-items:center;gap:12px;margin-bottom:16px;">' +
				'<img src="' + escapeHtml( d.avatar ) + '" alt="" style="width:48px;height:48px;border-radius:50%;">' +
				'<div>' +
					'<div style="font-size:15px;font-weight:600;color:#0f172a;">' + escapeHtml( d.student_name ) + '</div>' +
					'<div style="font-size:12.5px;color:#64748b;">' + escapeHtml( d.student_email ) + '</div>' +
				'</div>' +
			'</div>' +
			'<dl class="lk-en-detail-grid">' +
				'<dt>ID</dt><dd>#' + d.id + '</dd>' +
				'<dt>Course</dt><dd>' + escapeHtml( d.course_title || '—' ) + '</dd>' +
				'<dt>Status</dt><dd>' + escapeHtml( statusLabel ) + '</dd>' +
				modeRow +
				'<dt>Enrolled</dt><dd>' + escapeHtml( formatDate( d.enrolled_at ) ) + '</dd>' +
				'<dt>Expires</dt><dd>' + ( d.expires_at ? escapeHtml( formatDate( d.expires_at ) ) : '<span style="color:#94a3b8;">No expiry</span>' ) + '</dd>' +
				'<dt>Completed</dt><dd>' + ( d.completed_at ? escapeHtml( formatDate( d.completed_at ) ) : '<span style="color:#94a3b8;">—</span>' ) + '</dd>' +
				'<dt>Progress</dt><dd>' + d.progress.completed + ' / ' + d.progress.total + ' (' + pct + '%)<div class="lk-en-progress"><i style="width:' + pct + '%;"></i></div></dd>' +
			'</dl>';
		$body.html( html );
	}

	function renderEdit( d ){
		var sel = function ( v ) { return d.status === v ? ' selected' : ''; };
		// `expires_at` from MySQL is "YYYY-MM-DD HH:MM:SS" — datetime-local needs "YYYY-MM-DDTHH:MM".
		var exp = d.expires_at ? d.expires_at.replace( ' ', 'T' ).slice( 0, 16 ) : '';
		var html =
			'<div style="margin-bottom:14px;font-size:13px;color:#475569;">' +
				'<strong>' + escapeHtml( d.student_name ) + '</strong> — ' + escapeHtml( d.course_title || '' ) +
			'</div>' +
			'<form id="lk-en-edit-form">' +
				'<div class="lk-en-edit-row">' +
					'<label>Status</label>' +
					'<select name="status">' +
						'<option value="active"'    + sel( 'active'    ) + '>' + escapeHtml( i18n.statusLabels.active )    + '</option>' +
						'<option value="suspended"' + sel( 'suspended' ) + '>' + escapeHtml( i18n.statusLabels.suspended ) + '</option>' +
						'<option value="inactive"'  + sel( 'inactive'  ) + '>' + escapeHtml( i18n.statusLabels.inactive )  + '</option>' +
					'</select>' +
				'</div>' +
				'<div class="lk-en-edit-row">' +
					'<label>Expires at</label>' +
					'<input type="datetime-local" name="expires_at" value="' + escapeHtml( exp ) + '">' +
					'<span style="font-size:11.5px;color:#94a3b8;">Leave blank for no expiry.</span>' +
				'</div>' +
			'</form>';
		$body.html( html );
		$footer
			.removeAttr( 'hidden' )
			.html(
				'<button type="button" class="lk-btn lk-btn-outline lk-btn-sm" data-lk-en-close>' + escapeHtml( i18n.close ) + '</button>' +
				'<button type="button" class="lk-btn lk-btn-primary lk-btn-sm" id="lk-en-save">' + escapeHtml( i18n.save )  + '</button>'
			);
	}

	// ── Row actions dispatcher ───────────────────────────────────────
	$( document ).on( 'click', '.lk-en-act', async function ( e ) {
		e.preventDefault();
		var $a = $( this );
		var act = $a.data( 'act' );
		var enId = parseInt( $a.closest( 'tr' ).data( 'enId' ), 10 );
		if ( ! enId ) return;

		if ( 'view' === act || 'edit' === act ) {
			openModal( 'view' === act ? i18n.view : i18n.edit );
			$modal.data( 'enId', enId );
			var res = await call( 'learnkit_enrollment_view', { enrollment_id: enId } );
			if ( ! res.success ) {
				$body.html( '<div style="color:#b91c1c;">' + escapeHtml( ( res.data && res.data.message ) || i18n.err ) + '</div>' );
				return;
			}
			if ( 'view' === act ) {
				renderView( res.data );
				$footer.removeAttr( 'hidden' ).html(
					'<button type="button" class="lk-btn lk-btn-primary lk-btn-sm" data-lk-en-close>' + escapeHtml( i18n.close ) + '</button>'
				);
			} else {
				renderEdit( res.data );
			}
			return;
		}

		if ( 'suspend' === act || 'reactivate' === act || 'remove' === act ) {
			var prompts = {
				suspend:    { title: i18n.suspend_t,    message: i18n.suspend_m,    okLabel: i18n.suspend_b,    danger: true,  action: 'learnkit_enrollment_suspend'    },
				reactivate: { title: i18n.reactivate_t, message: i18n.reactivate_m, okLabel: i18n.reactivate_b, danger: false, action: 'learnkit_enrollment_reactivate' },
				remove:     { title: i18n.remove_t,     message: i18n.remove_m,     okLabel: i18n.remove_b,     danger: true,  action: 'learnkit_enrollment_remove'     }
			};
			var p = prompts[ act ];
			var ok = await window.learnkitUI.confirm( { title: p.title, message: p.message, okLabel: p.okLabel, danger: p.danger } );
			if ( ! ok ) return;
			var r = await call( p.action, { enrollment_id: enId } );
			await window.learnkitUI.alert( {
				title:   r.success ? i18n.ok : i18n.err,
				message: ( r.data && r.data.message ) || ''
			} );
			if ( r.success ) window.location.reload();
		}
	} );

	// Save edit — the modal stashes the enrollment id on open above.
	$( document ).on( 'click', '#lk-en-save', async function () {
		var $form = $( '#lk-en-edit-form' );
		var enId  = parseInt( $modal.data( 'enId' ), 10 );
		if ( ! $form.length || ! enId ) return;

		this.disabled = true;
		var r = await call( 'learnkit_enrollment_update', {
			enrollment_id: enId,
			status:        $form.find( '[name="status"]' ).val(),
			expires_at:    $form.find( '[name="expires_at"]' ).val()
		} );
		this.disabled = false;
		await window.learnkitUI.alert( {
			title:   r.success ? i18n.ok : i18n.err,
			message: ( r.data && r.data.message ) || ''
		} );
		if ( r.success ) window.location.reload();
	} );
})(jQuery);
