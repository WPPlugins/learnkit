/**
 * LearnKit — Notification preferences: channel toggles and save.
 */
/* global learnkitNotificationPreferences */
(function($) {
	var ajaxUrl = learnkitNotificationPreferences.ajaxUrl;

	// Toggle styling
	$(document).on('change', '.lk-toggle input', function() {
		var on    = $(this).prop('checked');
		var track = $(this).siblings('span');
		var thumb = track.children('span');
		track.css('background', on ? '#6d28d9' : '#d1d5db');
		thumb.css('left', on ? '18px' : '2px');
	});

	// Save preferences
	$('#lk-save-prefs').on('click', function() {
		var btn   = $(this);
		var prefs = {};
		$('#lk-prefs-form input[name^="prefs"]').each(function() {
			var key = $(this).attr('name').replace('prefs[', '').replace(']', '');
			prefs[key] = $(this).prop('checked') ? 1 : 0;
		});
		btn.prop('disabled', true).text(learnkitNotificationPreferences.i18n.saving);
		$.post(ajaxUrl, {
			action: 'learnkit_save_notification_preferences',
			nonce:  btn.data('nonce'),
			prefs:  prefs,
		}, function(res) {
			$('#lk-prefs-msg').css({ background: res.success ? '#f0fdf4' : '#fef2f2', color: res.success ? '#15803d' : '#b91c1c', display: 'block' })
				.text(res.data ? res.data.message : learnkitNotificationPreferences.i18n.error);
			btn.prop('disabled', false).text(learnkitNotificationPreferences.i18n.savePreferences);
		});
	});

	function lkToast(type, title, message) {
		if (window.learnkitUI && window.learnkitUI.toast) { window.learnkitUI.toast({ type: type, title: title || '', message: message || '' }); }
	}
})(jQuery);
