/**
 * LearnKit — Student profile: enrollment actions.
 */
/* global learnkitStudentProfile */
( function () {
	var ajaxUrl = learnkitStudentProfile.ajaxUrl;
	var nonce   = learnkitStudentProfile.nonce;
	var userId  = learnkitStudentProfile.studentId;
	var listUrl = learnkitStudentProfile.backUrl;

	function call( action, payload, cb ) {
		var fd = new FormData();
		fd.append( 'action', action );
		fd.append( 'nonce',  nonce );
		fd.append( 'user_id', userId );
		Object.keys( payload ).forEach( function ( k ) { fd.append( k, payload[ k ] ); } );
		fetch( ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) { return r.json(); } )
			.then( cb );
	}

	var prompts = {
		suspend:   { title: learnkitStudentProfile.i18n.suspendStudent, message: learnkitStudentProfile.i18n.theyWillLoseAccess, okLabel: learnkitStudentProfile.i18n.suspend, danger: true  },
		terminate: { title: learnkitStudentProfile.i18n.terminateStudent, message: learnkitStudentProfile.i18n.allActiveEnrollmentsWill, okLabel: learnkitStudentProfile.i18n.terminate, danger: true  },
		'delete':  { title: learnkitStudentProfile.i18n.deleteStudent, message: learnkitStudentProfile.i18n.permanentlyDeleteThisUser, okLabel: learnkitStudentProfile.i18n.delete, danger: true  }
	};
	var statusMap = { suspend: 'suspended', activate: 'active', terminate: 'terminated' };

	document.querySelectorAll( '.lk-stu-act' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', async function () {
			var act = btn.getAttribute( 'data-act' );
			if ( prompts[ act ] && ! ( await window.learnkitUI.confirm( prompts[ act ] ) ) ) return;

			var done = function ( redirect ) {
				return function ( res ) {
					window.learnkitUI.alert( { title: res.success ? learnkitStudentProfile.i18n.done : learnkitStudentProfile.i18n.actionFailed, message: ( res.data && res.data.message ) || '' } )
						.then( function () { if ( res.success ) window.location.href = redirect; } );
				};
			};

			if ( 'delete' === act ) {
				call( 'learnkit_student_delete', {}, done( listUrl ) );
			} else {
				call( 'learnkit_student_status', { status: statusMap[ act ] }, done( window.location.href ) );
			}
		} );
	} );
} )();
