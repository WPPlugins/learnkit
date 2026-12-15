/**
 * LearnKit — Announcements: delete buttons.
 */
/* global learnkitAnnouncementList */
( function() {
	// Delete button handler — uses learnkitUI per lms-notifications skill.
	document.querySelectorAll( '.lk-btn-delete' ).forEach( btn => {
		btn.addEventListener( 'click', async function( e ) {
			e.preventDefault();
			const annId = parseInt( this.dataset.annId, 10 );
			const ok = window.learnkitUI ? await window.learnkitUI.confirm({
				title:   learnkitAnnouncementList.i18n.deleteAnnouncement,
				message: learnkitAnnouncementList.i18n.thisCannotBeUndone,
				okLabel: learnkitAnnouncementList.i18n.delete,
				danger:  true,
			}) : true;
			if ( ! ok ) return;

			const formData = new FormData();
			formData.append( 'action', 'learnkit_delete_announcement' );
			formData.append( 'ann_id', annId );
			formData.append( '_wpnonce', learnkitAnnouncementList.deleteAnnouncementNonce );

			const progress = window.learnkitUI && window.learnkitUI.toast({ type: 'processing', title: learnkitAnnouncementList.i18n.deleting });

			fetch( learnkitAnnouncementList.ajaxUrl, {
				method: 'POST',
				body: formData
			} )
			.then( r => r.json() )
			.then( data => {
				if ( progress ) progress.dismiss();
				if ( data.success ) {
					const row = document.querySelector( '[data-ann-id="' + annId + '"]' );
					if ( row ) {
						row.style.opacity = '0.5';
						setTimeout( () => row.remove(), 150 );
					}
					if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'success', title: learnkitAnnouncementList.i18n.announcementDeleted });
				} else {
					if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'error', title: learnkitAnnouncementList.i18n.deleteFailed, message: data.data?.message || '' });
				}
			} )
			.catch( () => {
				if ( progress ) progress.dismiss();
				if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'error', title: learnkitAnnouncementList.i18n.networkError });
			} );
		} );
	} );
} )();
