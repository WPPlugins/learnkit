/**
 * LearnKit — Instructor dashboard: announcements.
 */
/* global learnkitInstructorAnnouncements */
(function($){
	$('#lk-announcement-form').on('submit', function(e){
		e.preventDefault();
		var $form = $(this);
		var $msg  = $('#lk-ann-msg');
		var $btn  = $form.find('button[type=submit]');
		$msg.css('color','#6b7280').text(learnkitInstructorAnnouncements.i18n.publishing);
		$btn.prop('disabled', true);
		$.post(
			learnkitInstructorAnnouncements.ajaxUrl,
			$form.serialize() + '&action=learnkit_publish_announcement'
		).done(function(res){
			if ( res && res.success ) {
				$msg.css('color','#059669').text(res.data.message);
				$form[0].reset();
			} else {
				$msg.css('color','#dc2626').text( (res && res.data && res.data.message) || learnkitInstructorAnnouncements.i18n.error );
			}
		}).fail(function(){
			$msg.css('color','#dc2626').text(learnkitInstructorAnnouncements.i18n.networkError);
		}).always(function(){
			$btn.prop('disabled', false);
		});
	});
})(jQuery);
