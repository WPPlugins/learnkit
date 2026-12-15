/**
 * LearnKit — Payment Verification Form JS
 * Handles: order lookup auto-fill, file preview, form submit via AJAX.
 */
/* global learnkitPV */
( function ( $ ) {
	'use strict';

	var MAX_SIZE = 5 * 1024 * 1024; // 5 MB
	var ALLOWED  = [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf' ];

	$( function () {

		var $form        = $( '#lk-pv-form' );
		var $successBox  = $( '#lk-pv-success' );
		var $errorBox    = $( '#lk-pv-error' );
		var $orderInfo   = $( '#lk-pv-order-info' );
		var $lookupMsg   = $( '#lk-pv-lookup-msg' );
		var $submitBtn   = $( '#lk-pv-submit-btn' );
		var $fileInput   = $( '#lk-pv-receipt' );
		var $fileArea    = $( '#lk-pv-file-area' );
		var $fileName    = $( '#lk-pv-file-name' );
		var $filePreview = $( '#lk-pv-receipt-preview' );

		if ( ! $form.length ) return;

		// ── Order lookup ──────────────────────────────────────────────────

		$( '#lk-pv-lookup-btn' ).on( 'click', function () {
			var uid = $.trim( $( '#lk-pv-order-uid' ).val() );
			if ( ! uid ) return;

			var $btn = $( this );
			$btn.prop( 'disabled', true ).text( learnkitPV.i18n.lookingUp );
			$lookupMsg.text( '' ).css( 'color', '' );
			$orderInfo.hide();

			$.post( learnkitPV.ajaxUrl, {
				action    : 'learnkit_pv_get_order',
				nonce     : learnkitPV.nonce,
				order_uid : uid,
			} )
			.done( function ( res ) {
				$btn.prop( 'disabled', false ).text( 'Look Up' );
				if ( res.success ) {
					var d = res.data;
					$( '#lk-pv-course-name' ).text( d.course_name || '–' );
					$( '#lk-pv-fee-amount'  ).text( d.fee_amount ? d.currency + ' ' + d.fee_amount : '–' );
					$( '#lk-pv-course-id'   ).val( d.course_id   || '' );
					$( '#lk-pv-fee-input'   ).val( d.fee_amount  || '' );
					$( '#lk-pv-amount'      ).val( d.fee_amount ? ( d.currency ? d.currency + ' ' : '' ) + d.fee_amount : '' );

					// Auto-fill student fields if empty
					if ( ! $.trim( $( '#lk-pv-student-name' ).val() ) ) {
						$( '#lk-pv-student-name' ).val( d.student_name || '' );
					}
					if ( ! $.trim( $( '#lk-pv-student-email' ).val() ) ) {
						$( '#lk-pv-student-email' ).val( d.student_email || '' );
					}

					$lookupMsg.css( 'color', 'green' ).text( '✓ Order found' );
					$orderInfo.show();
				} else {
					$lookupMsg.css( 'color', 'red' ).text( res.data || learnkitPV.i18n.orderNotFound );
				}
			} )
			.fail( function () {
				$btn.prop( 'disabled', false ).text( 'Look Up' );
				$lookupMsg.css( 'color', 'red' ).text( learnkitPV.i18n.error );
			} );
		} );

		// Trigger lookup on Enter in order ID field
		$( '#lk-pv-order-uid' ).on( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				$( '#lk-pv-lookup-btn' ).trigger( 'click' );
			}
		} );

		// ── File input ────────────────────────────────────────────────────

		$fileInput.on( 'change', function () {
			handleFile( this.files[0] );
		} );

		// Drag & drop
		$fileArea.on( 'dragover', function ( e ) {
			e.preventDefault();
			$( this ).addClass( 'drag-over' );
		} );
		$fileArea.on( 'dragleave drop', function () {
			$( this ).removeClass( 'drag-over' );
		} );

		function handleFile( file ) {
			if ( ! file ) return;

			$filePreview.hide().empty();
			clearError();

			if ( file.size > MAX_SIZE ) {
				showError( learnkitPV.i18n.fileTooLarge );
				return;
			}
			if ( ALLOWED.indexOf( file.type ) === -1 ) {
				showError( learnkitPV.i18n.invalidFile );
				return;
			}

			$fileName.text( file.name );

			if ( file.type.indexOf( 'image/' ) === 0 ) {
				var reader = new FileReader();
				reader.onload = function ( e ) {
					$filePreview.html( '<img src="' + e.target.result + '" alt="">' ).show();
				};
				reader.readAsDataURL( file );
			}
		}

		// ── Form submit ───────────────────────────────────────────────────

		$form.on( 'submit', function ( e ) {
			e.preventDefault();
			clearError();

			// Basic validation
			var orderUid = $.trim( $( '#lk-pv-order-uid' ).val() );
			var bank     = $.trim( $( '#lk-pv-bank-name' ).val() );
			var date     = $.trim( $( '#lk-pv-payment-date' ).val() );
			var name     = $.trim( $( '#lk-pv-student-name' ).val() );
			var email    = $.trim( $( '#lk-pv-student-email' ).val() );
			var file     = $fileInput[0].files[0];

			if ( ! orderUid || ! bank || ! date || ! name || ! email || ! file ) {
				showError( learnkitPV.i18n.requiredFields );
				return;
			}

			$submitBtn.prop( 'disabled', true ).text( learnkitPV.i18n.submitting );

			var formData = new FormData( $form[0] );
			formData.set( 'action', 'learnkit_pv_submit' );
			formData.set( 'nonce',  learnkitPV.nonce );

			$.ajax( {
				url        : learnkitPV.ajaxUrl,
				method     : 'POST',
				data       : formData,
				processData: false,
				contentType: false,
			} )
			.done( function ( res ) {
				$submitBtn.prop( 'disabled', false ).text( 'Submit Verification' );
				if ( res.success ) {
					$form.hide();
					$successBox.text( res.data.message || learnkitPV.i18n.submitted ).show();
					$( 'html, body' ).animate( { scrollTop: $successBox.offset().top - 80 }, 400 );
				} else {
					showError( res.data || learnkitPV.i18n.error );
				}
			} )
			.fail( function () {
				$submitBtn.prop( 'disabled', false ).text( 'Submit Verification' );
				showError( learnkitPV.i18n.error );
			} );
		} );

		// ── Helpers ───────────────────────────────────────────────────────

		function showError( msg ) {
			$errorBox.text( msg ).show();
			$( 'html, body' ).animate( { scrollTop: $errorBox.offset().top - 80 }, 300 );
		}

		function clearError() {
			$errorBox.hide().text( '' );
		}

	} );

} )( jQuery );
