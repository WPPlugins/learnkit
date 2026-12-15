/**
 * LearnKit — Payment Confirmations Admin JS
 * Handles: action buttons (approve/reject/cancel/fail), note modal, receipt lightbox.
 */
/* global learnkitPVAdmin */
( function ( $ ) {
	'use strict';

	var $noteModal    = null;
	var $receiptModal = null;
	var pendingAction = null; // { id, action }

	// ── Init ──────────────────────────────────────────────────────────────

	$( function () {
		$noteModal    = $( '#lk-pvc-note-modal' );
		$receiptModal = $( '#lk-pvc-receipt-modal' );

		// Action buttons
		$( document ).on( 'click', '.lk-pvc-act', onActionClick );

		// Note modal confirm
		$( '#lk-pvc-note-confirm' ).on( 'click', onNoteConfirm );

		// Close modals
		$( document ).on( 'click', '.lk-pvc-modal-close, .lk-pvc-modal-overlay', closeModals );

		// Receipt lightbox
		$( document ).on( 'click', '.lk-pvc-view-receipt', onViewReceipt );

		// Esc key
		$( document ).on( 'keydown', function ( e ) {
			if ( e.key === 'Escape' ) closeModals();
		} );
	} );

	// ── Action button click ───────────────────────────────────────────────

	function onActionClick( e ) {
		e.preventDefault();
		var $btn   = $( this );
		var id     = parseInt( $btn.data( 'id' ), 10 );
		var action = $btn.data( 'action' );

		pendingAction = { id: id, action: action };

		var actionLabels = {
			approve : learnkitPVAdmin.i18n.approved,
			reject  : learnkitPVAdmin.i18n.rejected,
			cancel  : learnkitPVAdmin.i18n.cancelled,
			fail    : learnkitPVAdmin.i18n.failed,
		};

		$( '#lk-pvc-note-title' ).text(
			action.charAt(0).toUpperCase() + action.slice(1) + ' #' + id
		);
		$( '#lk-pvc-note-text' ).val( '' );
		openModal( $noteModal );
	}

	// ── Note modal confirm ────────────────────────────────────────────────

	function onNoteConfirm() {
		if ( ! pendingAction ) return;

		var note   = $( '#lk-pvc-note-text' ).val();
		var id     = pendingAction.id;
		var action = pendingAction.action;
		pendingAction = null;

		closeModals();

		var $row = $( '.lk-pvc-row[data-id="' + id + '"]' );
		$row.addClass( 'lk-acting' );

		$.post( learnkitPVAdmin.ajaxUrl, {
			action     : 'learnkit_pv_action',
			_ajax_nonce: learnkitPVAdmin.nonce,
			id         : id,
			pv_action  : action,
			note       : note,
		} )
		.done( function ( res ) {
			if ( res.success ) {
				location.reload();
			} else {
				$row.removeClass( 'lk-acting' );
				if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'error', title: learnkitPVAdmin.i18n.error || 'Error', message: res.data || '' });
			}
		} )
		.fail( function () {
			$row.removeClass( 'lk-acting' );
			if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'error', title: learnkitPVAdmin.i18n.error || 'Network error' });
		} );
	}

	// ── Receipt lightbox ──────────────────────────────────────────────────

	function onViewReceipt( e ) {
		e.preventDefault();
		var url = $( this ).data( 'url' );
		$( '#lk-pvc-receipt-img' ).attr( 'src', url );
		openModal( $receiptModal );
	}

	// ── Modal helpers ─────────────────────────────────────────────────────

	function openModal( $modal ) {
		$( 'body' ).css( 'overflow', 'hidden' );
		$modal.show();
	}

	function closeModals() {
		$noteModal.hide();
		$receiptModal.hide();
		$( 'body' ).css( 'overflow', '' );
	}

} )( jQuery );
