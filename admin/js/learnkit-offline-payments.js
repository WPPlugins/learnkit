/**
 * LearnKit — Offline payments: approve / reject / cancel.
 */
/* global learnkitOfflinePayments */
(function($) {
	var i18n = learnkitOfflinePayments.i18n;

	// Message of a failed request: the server's own message (also on 4xx / 5xx answers), else a fallback.
	function failMessage(xhr, fallback) {
		var r = xhr && xhr.responseJSON;
		return (r && r.data && r.data.message) ? r.data.message : fallback;
	}

	// After a change the page is reloaded so the view counts and the status column stay right.
	function done(btn, title) {
		window.learnkitUI.toast({ type: 'success', title: title });
		btn.closest('tr').css('opacity', '.5');
		setTimeout(function() { window.location.reload(); }, 900);
	}

	function post(btn, action, extra, labels) {
		var progress = window.learnkitUI.toast({ type: 'processing', title: labels.busy });
		btn.prop('disabled', true).text(labels.busyShort || labels.busy);
		$.post(ajaxurl, $.extend({ action: action, nonce: btn.data('nonce'), order_id: btn.data('order-id') }, extra), function(res) {
			progress.dismiss();
			if (res && res.success) {
				done(btn, labels.ok);
			} else {
				window.learnkitUI.toast({ type: 'error', title: labels.failed, message: (res && res.data && res.data.message) ? res.data.message : i18n.pleaseTryAgain });
				btn.prop('disabled', false).text(labels.idle);
			}
		}).fail(function(xhr) {
			progress.dismiss();
			window.learnkitUI.toast({ type: 'error', title: labels.failed, message: failMessage(xhr, i18n.networkError) });
			btn.prop('disabled', false).text(labels.idle);
		});
	}

	// Approve
	$(document).on('click', '.lk-offline-approve', async function() {
		var btn = $(this);
		var ok  = await window.learnkitUI.confirm({ title: i18n.approvePayment, message: i18n.approveThisPaymentAnd, okLabel: i18n.approve });
		if (!ok) return;
		post(btn, 'learnkit_approve_offline_payment', {}, { busy: i18n.approving2, busyShort: i18n.approving, ok: i18n.paymentApproved, failed: i18n.approvalFailed, idle: i18n.approve });
	});

	// Toggle reject form
	$(document).on('click', '.lk-offline-reject-toggle', function() {
		$('#lk-reject-form-' + $(this).data('id')).slideToggle(200);
	});

	// Confirm reject
	$(document).on('click', '.lk-offline-reject-confirm', function() {
		var btn = $(this);
		post(btn, 'learnkit_reject_offline_payment', { reason: btn.closest('div').find('.lk-reject-reason').val() || '' }, { busy: i18n.rejecting2, busyShort: i18n.rejecting, ok: i18n.paymentRejected, failed: i18n.rejectionFailed, idle: i18n.confirmReject });
	});

	// Cancel (for example an order that never received a proof)
	$(document).on('click', '.lk-offline-cancel', async function() {
		var btn = $(this);
		var ok  = await window.learnkitUI.confirm({ title: i18n.cancelOrder, message: i18n.cancelOrderMessage, okLabel: i18n.cancelOrderButton });
		if (!ok) return;
		post(btn, 'learnkit_cancel_offline_payment', {}, { busy: i18n.cancelling, ok: i18n.orderCancelled, failed: i18n.cancelFailed, idle: i18n.cancelOrderButton });
	});
})(jQuery);
