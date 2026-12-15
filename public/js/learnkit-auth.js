/**
 * LearnKit — Auth Pages JS
 * Handles login form, register form, password strength, show/hide password.
 */
/* global learnkitAuth */
( function ( $ ) {
	'use strict';

	// ── Password strength scorer ──────────────────────────────────────────
	function scorePassword( pwd ) {
		var score = 0;
		if ( pwd.length >= 6  ) score++;
		if ( pwd.length >= 10 ) score++;
		if ( /[A-Z]/.test( pwd ) ) score++;
		if ( /[0-9]/.test( pwd ) ) score++;
		if ( /[^A-Za-z0-9]/.test( pwd ) ) score++;
		return score; // 0–5
	}

	function strengthClass( score ) {
		if ( score <= 1 ) return 'weak';
		if ( score === 2 ) return 'fair';
		if ( score === 3 ) return 'good';
		return 'strong';
	}

	function strengthLabel( cls ) {
		var labels = {
			weak  : learnkitAuth.i18n.pwdWeak,
			fair  : learnkitAuth.i18n.pwdFair,
			good  : learnkitAuth.i18n.pwdGood,
			strong: learnkitAuth.i18n.pwdStrong,
		};
		return labels[ cls ] || '';
	}

	// ── Show/hide password toggle ─────────────────────────────────────────
	function initPasswordToggles() {
		$( document ).on( 'click', '.lk-auth-toggle-pwd', function () {
			var $btn   = $( this );
			var $input = $btn.closest( '.lk-auth-input-wrap' ).find( '.lk-auth-input' );
			var isHidden = $input.attr( 'type' ) === 'password';
			$input.attr( 'type', isHidden ? 'text' : 'password' );
			$btn.find( '.lk-eye-show' ).toggle( ! isHidden );
			$btn.find( '.lk-eye-hide' ).toggle( isHidden );
		} );
	}

	// ── Notice helpers ────────────────────────────────────────────────────
	function showNotice( $el, msg, type ) {
		$el.removeClass( 'is-error is-success' )
		   .addClass( 'is-' + type )
		   .text( msg )
		   .show();
	}

	function hideNotice( $el ) {
		$el.hide().text( '' );
	}

	function setLoading( $form, loading ) {
		$form.find( '.lk-btn-text' ).toggle( ! loading );
		$form.find( '.lk-btn-spinner' ).toggle( loading );
		$form.find( '.lk-auth-btn' ).prop( 'disabled', loading );
	}

	// ── Login form ────────────────────────────────────────────────────────
	function initLoginForm() {
		var $form   = $( '#lk-login-form' );
		var $notice = $( '#lk-login-notice' );

		if ( ! $form.length ) return;

		$form.on( 'submit', function ( e ) {
			e.preventDefault();
			hideNotice( $notice );

			var log = $.trim( $( '#lk-login-log' ).val() );
			var pwd = $( '#lk-login-pwd' ).val();

			if ( ! log || ! pwd ) {
				showNotice( $notice, learnkitAuth.i18n.requiredFields, 'error' );
				return;
			}

			setLoading( $form, true );

			$.post( learnkitAuth.ajaxUrl, $form.serialize() + '&action=learnkit_ajax_login' )
				.done( function ( res ) {
					if ( res.success ) {
						showNotice( $notice, learnkitAuth.i18n.loginSuccess, 'success' );
						setTimeout( function () {
							window.location.href = res.data.redirect || learnkitAuth.dashboardUrl;
						}, 600 );
					} else {
						setLoading( $form, false );
						showNotice( $notice, res.data.message || learnkitAuth.i18n.error, 'error' );
					}
				} )
				.fail( function () {
					setLoading( $form, false );
					showNotice( $notice, learnkitAuth.i18n.error, 'error' );
				} );
		} );
	}

	// ── Register form ─────────────────────────────────────────────────────
	function initRegisterForm() {
		var $form   = $( '#lk-register-form' );
		var $notice = $( '#lk-register-notice' );

		if ( ! $form.length ) return;

		// Password strength meter — works on any visible .lk-reg-pwd input
		$form.on( 'input', '.lk-reg-pwd', function () {
			var pwd    = $( this ).val();
			var $field = $( this ).closest( '.lk-auth-field' );
			var $fill  = $field.find( '.lk-reg-pwd-bar' );
			var $label = $field.find( '.lk-reg-pwd-label' );

			if ( ! pwd ) {
				$fill.attr( 'class', 'lk-pwd-bar-fill lk-reg-pwd-bar' ).css( 'width', 0 );
				$label.attr( 'class', 'lk-pwd-label lk-reg-pwd-label' ).text( '' );
				return;
			}
			var cls = strengthClass( scorePassword( pwd ) );
			$fill.attr( 'class', 'lk-pwd-bar-fill lk-reg-pwd-bar ' + cls );
			$label.attr( 'class', 'lk-pwd-label lk-reg-pwd-label ' + cls ).text( strengthLabel( cls ) );
		} );

		$form.on( 'submit', function ( e ) {
			e.preventDefault();
			hideNotice( $notice );

			// Find active (not-disabled) password fields — respects role toggle
			var $activePwd  = $form.find( '.lk-reg-pwd:not(:disabled):visible' ).first();
			var $activePwd2 = $form.find( 'input[name="password_confirm"]:not(:disabled):visible' ).first();
			var first = $.trim( $form.find( 'input[name="first_name"]:not(:disabled)' ).val() || '' );
			var email = $.trim( $form.find( 'input[name="email"]:not(:disabled)' ).val() || '' );
			var pwd   = $activePwd.val() || '';
			var pwd2  = $activePwd2.val() || '';
			var $agreement = $form.find( 'input[name="agreement"]:not(:disabled)' );

			if ( ! first || ! email || ! pwd ) {
				showNotice( $notice, learnkitAuth.i18n.requiredFields, 'error' );
				return;
			}
			if ( pwd.length < 6 ) {
				showNotice( $notice, learnkitAuth.i18n.pwdTooShort, 'error' );
				return;
			}
			if ( pwd !== pwd2 ) {
				showNotice( $notice, learnkitAuth.i18n.pwdMismatch, 'error' );
				return;
			}
			if ( $agreement.length && ! $agreement.prop( 'checked' ) ) {
				showNotice( $notice, learnkitAuth.i18n.acceptTerms, 'error' );
				return;
			}

			setLoading( $form, true );

			var formData = new FormData( $form[0] );
			formData.append( 'action', 'learnkit_ajax_register' );

			$.ajax( {
				url: learnkitAuth.ajaxUrl,
				method: 'POST',
				data: formData,
				processData: false,
				contentType: false,
			} )
				.done( function ( res ) {
					if ( res.success ) {
						showNotice( $notice, res.data.message || learnkitAuth.i18n.registerSuccess, 'success' );
						if ( res.data.redirect ) {
							setTimeout( function () {
								window.location.href = res.data.redirect;
							}, 800 );
						} else {
							setLoading( $form, false );
							$form.find( 'input, select, textarea, button' ).prop( 'disabled', true );
						}
					} else {
						setLoading( $form, false );
						showNotice( $notice, res.data.message || learnkitAuth.i18n.error, 'error' );
					}
				} )
				.fail( function () {
					setLoading( $form, false );
					showNotice( $notice, learnkitAuth.i18n.error, 'error' );
				} );
		} );
	}

	// ── Forgot password form ──────────────────────────────────────────────
	function initForgotPasswordForm() {
		var $form    = $( '#lk-fp-form' );
		var $notice  = $( '#lk-fp-notice' );
		var $success = $( '#lk-fp-success' );
		var $successMsg = $( '#lk-fp-success-msg' );

		// Password strength meter on the reset-password form (reuses register
		// form CSS classes so no extra styles are needed).
		$( document ).on( 'input', '#lk-rp-pwd', function () {
			var pwd    = $( this ).val();
			var $field = $( this ).closest( '.lk-auth-field' );
			var $fill  = $field.find( '.lk-reg-pwd-bar' );
			var $label = $field.find( '.lk-reg-pwd-label' );
			if ( ! pwd ) {
				$fill.attr( 'class', 'lk-pwd-bar-fill lk-reg-pwd-bar' ).css( 'width', 0 );
				$label.attr( 'class', 'lk-pwd-label lk-reg-pwd-label' ).text( '' );
				return;
			}
			var cls = strengthClass( scorePassword( pwd ) );
			$fill.attr( 'class', 'lk-pwd-bar-fill lk-reg-pwd-bar ' + cls );
			$label.attr( 'class', 'lk-pwd-label lk-reg-pwd-label ' + cls ).text( strengthLabel( cls ) );
		} );

		if ( ! $form.length ) return;

		$form.on( 'submit', function ( e ) {
			e.preventDefault();
			hideNotice( $notice );

			var email = $.trim( $( '#lk-fp-email' ).val() );
			if ( ! email ) {
				showNotice( $notice, learnkitAuth.i18n.requiredFields, 'error' );
				return;
			}

			setLoading( $form, true );

			$.post( learnkitAuth.ajaxUrl, $form.serialize() + '&action=learnkit_ajax_lostpassword' )
				.done( function ( res ) {
					setLoading( $form, false );
					if ( res.success ) {
						$form.hide();
						$successMsg.text( res.data.message || learnkitAuth.i18n.resetSent );
						$success.show();
					} else {
						showNotice( $notice, res.data.message || learnkitAuth.i18n.error, 'error' );
					}
				} )
				.fail( function () {
					setLoading( $form, false );
					showNotice( $notice, learnkitAuth.i18n.error, 'error' );
				} );
		} );

		// "Try again" link — re-show form
		$( '#lk-fp-retry' ).on( 'click', function ( e ) {
			e.preventDefault();
			$success.hide();
			$form.show();
			$( '#lk-fp-email' ).val( '' ).trigger( 'focus' );
		} );
	}

	// ── Boot ──────────────────────────────────────────────────────────────
	$( function () {
		initPasswordToggles();
		initLoginForm();
		initRegisterForm();
		initForgotPasswordForm();
	} );

} )( jQuery );
