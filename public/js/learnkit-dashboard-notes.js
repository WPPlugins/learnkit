/**
 * LearnKit — Dashboard: delete notes.
 */
/* global learnkitDashboardNotes */
(function($){
	$(document).on('click', '.lk-delete-note', function(){
		if ( ! confirm(learnkitDashboardNotes.i18n.deleteThisNote) ) return;
		var $item     = $(this).closest('.lk-note-item');
		var lessonId  = $(this).data('lesson-id');
		$.ajax({
			url:    learnkitDash.api_base + '/notes/' + lessonId,
			method: 'DELETE',
			beforeSend: function(xhr){ xhr.setRequestHeader('X-WP-Nonce', learnkitDash.rest_nonce); },
			success: function(){ $item.fadeOut(300, function(){ $(this).remove(); }); }
		});
	});
})(jQuery);
