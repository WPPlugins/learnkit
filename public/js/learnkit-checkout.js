/**
 * LearnKit — Checkout: gateway selection, guest fields, place order.
 */
/* global learnkitCheckout */
(function($) {
	'use strict';
	var ajaxUrl = learnkitCheckout.ajaxUrl;
	var nonce   = learnkitCheckout.nonce;
	var symbol  = learnkitCheckout.currency;

	function fmt(n) { return symbol + parseFloat(n).toFixed(2); }

	// ── Guest account panel ───────────────────────────────────────────────
	// The page never asks whether an email has an account (no enumeration);
	// the visitor picks "Sign in" or "Create account" and the server decides.
	var isGuest = learnkitCheckout.isGuest;

	// ── Guest panel mode toggle (register ↔ login) ────────────────────────
	if (isGuest) {
		var $panel = $('#lk-guest-account');

		function setGuestMode(mode) {
			$panel.attr('data-mode', mode);
			if (mode === 'login') {
				$('#lk-guest-heading').text(learnkitCheckout.i18n.signIn);
				$('#lk-guest-toggle-prompt').text(learnkitCheckout.i18n.donTHaveAn);
				$('#lk-guest-toggle-mode').text(learnkitCheckout.i18n.createOne);
				$('#lk-guest-name-row').hide();
				$('#lk-guest-pwd-label').text(learnkitCheckout.i18n.password);
				$('#lk-guest-pwd-hint').text(learnkitCheckout.i18n.enterThePasswordFor);
				$('#lk-guest-password').attr('autocomplete', 'current-password').attr('placeholder', '');
				$('#lk-guest-login-btn').show();
			} else {
				$('#lk-guest-heading').text(learnkitCheckout.i18n.createYourAccount);
				$('#lk-guest-toggle-prompt').text(learnkitCheckout.i18n.alreadyHaveAnAccount);
				$('#lk-guest-toggle-mode').text(learnkitCheckout.i18n.signIn2);
				$('#lk-guest-name-row').show();
				$('#lk-guest-pwd-label').text(learnkitCheckout.i18n.createPassword);
				$('#lk-guest-pwd-hint').text(learnkitCheckout.i18n.anAccountWillBe);
				$('#lk-guest-password').attr('autocomplete', 'new-password').attr('placeholder', learnkitCheckout.i18n.min6Characters);
				$('#lk-guest-login-btn').hide();
				$('#lk-guest-login-msg').hide();
			}
		}

		$('#lk-guest-toggle-mode').on('click', function(e) {
			e.preventDefault();
			setGuestMode($panel.attr('data-mode') === 'login' ? 'register' : 'login');
		});

		// Inline sign-in — logs the user in and reloads the checkout page.
		$('#lk-guest-login-btn').on('click', function() {
			var email = $('#lk-guest-email').val().trim();
			var pwd   = $('#lk-guest-password').val();
			var $msg  = $('#lk-guest-login-msg');
			$msg.hide();
			if (!email || !pwd) {
				$msg.text(learnkitCheckout.i18n.enterYourEmailAnd).show();
				return;
			}
			var $btn = $(this);
			var orig = $btn.text();
			$btn.prop('disabled', true).text(learnkitCheckout.i18n.signingIn);
			$.post(ajaxUrl, {
				action: 'learnkit_inline_login',
				nonce: nonce,
				email: email,
				password: pwd
			}, function(res) {
				if (res && res.success) {
					window.location.reload();
				} else {
					$msg.text((res && res.data && res.data.message) || learnkitCheckout.i18n.invalidEmailOrPassword).show();
					$btn.prop('disabled', false).text(orig);
				}
			}).fail(function() {
				$msg.text(learnkitCheckout.i18n.networkError).show();
				$btn.prop('disabled', false).text(orig);
			});
		});

	}

	// Gateway selection
	$(document).on('change', '[name="lk_gateway"]', function() {
		var id = $(this).val();
		$('.lk-gw-fields').hide();
		$('#lk-gw-fields-' + id).show();
		// update radio border highlight
		$('.lk-gateway-option').css('border-color', '#e0e0e0');
		$(this).closest('.lk-gateway-option').css('border-color', '#e53935');
		// Swap submit button label for offline vs online gateways
		var $btn = $('#lk-checkout-submit');
		if ($btn.length) {
			$btn.text(id === 'offline' ? $btn.data('enroll-label') : $btn.data('pay-label'));
		}
	});

	// Show first gateway fields on load
	var firstGw = $('[name="lk_gateway"]:first');
	if (firstGw.length) {
		firstGw.trigger('change');
	}

	// Collect guest fields + client-side validation when not logged in.
	function getGuestPayload() {
		if (!isGuest) return { valid: true, data: {} };
		var email = $('#lk-guest-email').val().trim();
		var pwd   = $('#lk-guest-password').val();
		var first = $('#lk-guest-first').val().trim();
		var last  = $('#lk-guest-last').val().trim();
		if (!email || !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) {
			return { valid: false, message: learnkitCheckout.i18n.pleaseEnterAValid };
		}
		if (!pwd || pwd.length < 6) {
			return { valid: false, message: learnkitCheckout.i18n.passwordMustBeAt };
		}
		if ($('#lk-guest-account').attr('data-mode') !== 'login' && !first) {
			return { valid: false, message: learnkitCheckout.i18n.firstNameIsRequired };
		}
		return {
			valid: true,
			data: {
				guest_email:      email,
				guest_password:   pwd,
				guest_first_name: first,
				guest_last_name:  last
			}
		};
	}

	// Free enrollment
	$('#lk-free-enroll').on('click', function() {
		var guest = getGuestPayload();
		if (!guest.valid) {
			alert(guest.message);
			return;
		}
		var $btn = $(this);
		$btn.prop('disabled', true).text(learnkitCheckout.i18n.enrolling);

		var safetyTimer = setTimeout(function() {
			$btn.prop('disabled', false).text(learnkitCheckout.i18n.enrollNow);
		}, 15000);

		$.post(ajaxUrl, $.extend({
			action: 'learnkit_checkout_submit',
			nonce: nonce,
			gateway: 'free',
			gateway_data: {}
		}, guest.data), function(res) {
			clearTimeout(safetyTimer);
			if (res.success && res.data.redirect) {
				window.location.href = res.data.redirect;
			} else {
				alert((res.data && res.data.message) || learnkitCheckout.i18n.enrollmentFailedPleaseTry);
				$btn.prop('disabled', false).text(learnkitCheckout.i18n.enrollNow);
			}
		}).fail(function() {
			clearTimeout(safetyTimer);
			alert(learnkitCheckout.i18n.networkErrorPleaseTry);
			$btn.prop('disabled', false).text(learnkitCheckout.i18n.enrollNow);
		});
	});

	// Paid checkout submit
	$('#lk-checkout-submit').on('click', function() {
		var gateway = $('[name="lk_gateway"]:checked').val();
		if (!gateway) {
			$('#lk-checkout-error').show().text(learnkitCheckout.i18n.pleaseSelectAPayment);
			return;
		}

		var gatewayData = {};
		$('#lk-gw-fields-' + gateway + ' input, #lk-gw-fields-' + gateway + ' select').each(function() {
			if ($(this).attr('name')) {
				gatewayData[$(this).attr('name')] = $(this).val();
			}
		});

		var guest = getGuestPayload();
		if (!guest.valid) {
			$('#lk-checkout-error').show().text(guest.message);
			return;
		}

		var $btn     = $(this);
		var origText = $btn.data('pay-label') || $btn.text();
		$btn.prop('disabled', true).text(learnkitCheckout.i18n.processing);
		$('#lk-checkout-error').hide();

		function fail(message) {
			$('#lk-checkout-error').show().text(message);
			$btn.prop('disabled', false).text(origText);
		}

		function submitOrder() {
			var safetyTimer = setTimeout(function() {
				fail(learnkitCheckout.i18n.requestTimedOutPlease);
			}, 15000);

			$.post(ajaxUrl, $.extend({
				action: 'learnkit_checkout_submit',
				nonce: nonce,
				gateway: gateway,
				gateway_data: gatewayData
			}, guest.data), function(res) {
				clearTimeout(safetyTimer);
				if (res.success && res.data.redirect) {
					window.location.href = res.data.redirect;
				} else {
					fail((res.data && res.data.message) || learnkitCheckout.i18n.paymentFailedPleaseTry);
				}
			}).fail(function() {
				clearTimeout(safetyTimer);
				fail(learnkitCheckout.i18n.networkErrorPleaseTry);
			});
		}

		// Offline payment proof: upload the file first; the order only carries the token the server returns.
		var proofInput = 'offline' === gateway ? document.getElementById('lk-offline-proof') : null;
		if (!proofInput || !proofInput.files || !proofInput.files.length) {
			submitOrder();
			return;
		}
		var proofData = new FormData();
		proofData.append('action', 'learnkit_upload_payment_proof');
		proofData.append('nonce', nonce);
		proofData.append('offline_proof_file', proofInput.files[0]);
		$.ajax({
			url: ajaxUrl,
			type: 'POST',
			data: proofData,
			processData: false,
			contentType: false
		}).done(function(res) {
			if (res && res.success && res.data && res.data.token) {
				gatewayData.offline_proof_token = res.data.token;
				submitOrder();
			} else {
				fail((res && res.data && res.data.message) || learnkitCheckout.i18n.paymentFailedPleaseTry);
			}
		}).fail(function(xhr) {
			var res = xhr && xhr.responseJSON;
			fail((res && res.data && res.data.message) || learnkitCheckout.i18n.networkErrorPleaseTry);
		});
	});

})(jQuery);
