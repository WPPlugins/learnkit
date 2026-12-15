/**
 * LearnKit — Dashboard: profile tabs and avatar.
 */
/* global learnkitDashboardProfile */
(function($){
	$('#lk-profile-form').on('submit', function(e){
		e.preventDefault();
		var $btn = $('#lk-profile-submit').prop('disabled', true).text('Saving…');
		$.post(learnkitDash.ajax_url, {
			action: 'learnkit_save_profile',
			nonce:  learnkitDash.nonce,
			display_name: $('#lk-display-name').val(),
			phone: $('#lk-phone').val(),
			bio:   $('#lk-bio').val(),
		}, function(res){
			$('#lk-profile-msg')
				.removeClass('lk-notice--error')
				.addClass( res.success ? 'lk-notice--success' : 'lk-notice--error' )
				.text( res.data )
				.show();
		}).always(function(){
			$btn.prop('disabled', false).text(learnkitDashboardProfile.i18n.saveProfile);
		});
	});
})(jQuery);
