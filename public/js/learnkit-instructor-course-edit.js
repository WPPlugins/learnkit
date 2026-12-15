/**
 * LearnKit — Instructor dashboard: course editor.
 */
/* global learnkitInstructorCourseEdit */
(function($){
	$('#lk-price-type').on('change', function(){
		$('#lk-price-wrap').toggle( this.value === 'paid' );
	});

	$('#lk-course-form').on('submit', function(e){
		e.preventDefault();
		var $form = $(this);
		var $msg  = $('#lk-course-msg');
		var $btns = $form.find('button[type=submit]');
		var action = ( e.originalEvent && e.originalEvent.submitter ) ? e.originalEvent.submitter.value : 'submit';

		var fd = new FormData( this );
		fd.append( 'action', 'learnkit_save_course' );
		fd.append( 'save_action', action );

		$msg.css('color','#6b7280').text(learnkitInstructorCourseEdit.i18n.saving);
		$btns.prop('disabled', true);

		$.ajax({
			url: learnkitInstructorCourseEdit.ajaxUrl,
			method: 'POST',
			data: fd,
			processData: false,
			contentType: false
		}).done(function(res){
			if ( res && res.success ) {
				$msg.css('color','#059669').text(res.data.message);
				if ( res.data.redirect ) {
					setTimeout(function(){ window.location.href = res.data.redirect; }, 700);
				}
			} else {
				$msg.css('color','#dc2626').text( (res && res.data && res.data.message) || learnkitInstructorCourseEdit.i18n.error );
			}
		}).fail(function(){
			$msg.css('color','#dc2626').text(learnkitInstructorCourseEdit.i18n.networkError);
		}).always(function(){
			$btns.prop('disabled', false);
		});
	});
})(jQuery);
