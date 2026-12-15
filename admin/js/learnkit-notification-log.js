/**
 * LearnKit — Notifications: email template editor and log actions.
 */
/* global learnkitNotificationLog */
(function($) {
	var ajaxUrl = learnkitNotificationLog.ajaxUrl;

	// Email template save/reset
	$('#lk-save-tmpl').on('click', function() {
		var btn = $(this);
		btn.prop('disabled', true).text(learnkitNotificationLog.i18n.saving);
		$.post(ajaxUrl, {
			action:   'learnkit_save_email_template',
			nonce:    btn.data('nonce'),
			event:    btn.data('event'),
			subject:  $('#lk-tmpl-subject').val(),
			body:     $('#lk-tmpl-body').val(),
		}, function(res) {
			$('#lk-tmpl-msg').css({
				background: res.success ? '#f0fdf4' : '#fef2f2',
				color: res.success ? '#15803d' : '#b91c1c',
				display: 'block'
			}).text(res.data ? res.data.message : learnkitNotificationLog.i18n.error);
			btn.prop('disabled', false).text(learnkitNotificationLog.i18n.saveTemplate);
		});
	});

	$('#lk-reset-tmpl').on('click', function() {
		if (!confirm(learnkitNotificationLog.i18n.resetThisTemplateTo)) return;
		var btn = $(this);
		$.post(ajaxUrl, { action: 'learnkit_reset_email_template', nonce: btn.data('nonce'), event: btn.data('event') }, function() { location.reload(); });
	});
})(jQuery);
