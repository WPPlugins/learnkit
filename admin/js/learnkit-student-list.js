/**
 * LearnKit — Students: row actions.
 */
/* global learnkitStudentList */
(function($){
	// ── Row actions: suspend / reactivate / terminate / delete ──────────
	var ajaxUrl         = learnkitStudentList.ajaxUrl;
	var nonce           = learnkitStudentList.lkActionNonce;

	function call( action, payload, cb ) {
		var fd = new FormData();
		fd.append( 'action', action );
		fd.append( 'nonce',  nonce );
		Object.keys( payload ).forEach( function ( k ) { fd.append( k, payload[ k ] ); } );
		fetch( ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) { return r.json(); } ).then( cb );
	}

	// Enroll Student row action — open the manual-enrollment modal pre-filled at step 2.
	$( document ).on( 'click', '.lk-stu-enroll', function ( e ) {
		e.preventDefault();
		if ( typeof window.learnkitOpenEnroll !== 'function' ) { alert( 'Manual enrollment is unavailable.' ); return; }
		window.learnkitOpenEnroll( {
			id:    parseInt( $( this ).data( 'uid' ), 10 ),
			name:  $( this ).data( 'name' )  || '',
			email: $( this ).data( 'email' ) || ''
		} );
	} );

	$( document ).on( 'click', '.lk-stu-row-act', async function ( e ) {
		e.preventDefault();
		var $btn = $( this );
		var act  = $btn.data( 'act' );
		var uid  = parseInt( $btn.data( 'uid' ), 10 );
		var prompts = {
			suspend:   { title: learnkitStudentList.i18n.suspendStudent, message: learnkitStudentList.i18n.theyWillLoseAccess,                  okLabel: learnkitStudentList.i18n.suspend, danger: true  },
			terminate: { title: learnkitStudentList.i18n.terminateStudent, message: learnkitStudentList.i18n.allActiveEnrollmentsWill,              okLabel: learnkitStudentList.i18n.terminate, danger: true  },
			'delete':  { title: learnkitStudentList.i18n.deleteStudent, message: learnkitStudentList.i18n.permanentlyDeleteThisUser, okLabel: learnkitStudentList.i18n.delete, danger: true  }
		};
		if ( prompts[ act ] ) {
			var ok = await window.learnkitUI.confirm( prompts[ act ] );
			if ( ! ok ) return;
		}

		var done = function ( res ) {
			window.learnkitUI.alert( { title: res.success ? learnkitStudentList.i18n.done : learnkitStudentList.i18n.actionFailed, message: ( res.data && res.data.message ) || '' } )
				.then( function () { if ( res.success ) window.location.reload(); } );
		};

		if ( 'delete' === act ) {
			call( 'learnkit_student_delete', { user_id: uid }, done );
			return;
		}
		var statusMap = { suspend: 'suspended', activate: 'active', terminate: 'terminated' };
		call( 'learnkit_student_status', { user_id: uid, status: statusMap[ act ] }, done );
	} );
})(jQuery);
