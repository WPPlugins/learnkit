/**
 * LearnKit — Dashboard: remove bookmarks.
 */
(function($){
	$(document).on('click', '.lk-remove-bookmark', function(){
		var $item    = $(this).closest('.lk-bookmark-item');
		var lessonId = $(this).data('lesson-id');
		$.ajax({
			url:    learnkitDash.api_base + '/bookmarks/' + lessonId,
			method: 'DELETE',
			beforeSend: function(xhr){ xhr.setRequestHeader('X-WP-Nonce', learnkitDash.rest_nonce); },
			success: function(){ $item.fadeOut(300, function(){ $(this).remove(); }); }
		});
	});
})(jQuery);
