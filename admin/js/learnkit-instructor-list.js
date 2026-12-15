/**
 * LearnKit — Instructors: approve / reject applications.
 */
/* global learnkitInstructorList */
(function($) {
	var ajaxUrl = learnkitInstructorList.ajaxUrl;

	// Approve
	$(document).on('click', '.lk-approve-instructor', function() {
		var btn   = $(this);
		var id    = btn.data('id');
		var nonce = btn.data('nonce');
		btn.prop('disabled', true).text(learnkitInstructorList.i18n.approving);

		$.post(ajaxUrl, { action: 'learnkit_approve_instructor', user_id: id, nonce: nonce }, function(res) {
			if (res.success) {
				$('#lk-instructor-row-' + id).fadeOut(400, function() { $(this).remove(); });
			} else {
				alert(res.data ? res.data.message : learnkitInstructorList.i18n.anErrorOccurred);
				btn.prop('disabled', false).text(learnkitInstructorList.i18n.approve);
			}
		});
	});

	// Toggle reject form
	$(document).on('click', '.lk-reject-instructor', function() {
		var id = $(this).data('id');
		$('.lk-dots-menu').removeClass('open');
		$('#lk-reject-' + id).slideToggle(200);
	});

	// Confirm reject
	$(document).on('click', '.lk-reject-confirm', function() {
		var btn    = $(this);
		var id     = btn.data('id');
		var nonce  = btn.data('nonce');
		var reason = $('#lk-reject-' + id + ' .lk-reject-reason').val();

		btn.prop('disabled', true).text(learnkitInstructorList.i18n.rejecting);

		$.post(ajaxUrl, {
			action: 'learnkit_reject_instructor',
			user_id: id,
			reason: reason,
			nonce: nonce
		}, function(res) {
			if (res.success) {
				$('#lk-instructor-row-' + id).fadeOut(400, function() { $(this).remove(); });
			} else {
				alert(res.data ? res.data.message : learnkitInstructorList.i18n.anErrorOccurred);
				btn.prop('disabled', false).text(learnkitInstructorList.i18n.confirmReject);
			}
		});
	});
})(jQuery);
