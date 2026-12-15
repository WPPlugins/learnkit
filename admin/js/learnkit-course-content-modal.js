/**
 * LearnKit — Course builder: open the lesson / quiz / assignment modals.
 */
(function($){
'use strict';
$(document).on('learnkit:open-content-modal', function(e, type){
	if (type === 'lesson')         { window.learnkitOpenLessonModal && window.learnkitOpenLessonModal(); }
	else if (type === 'quiz')      { window.learnkitCbOpenQuizModal && window.learnkitCbOpenQuizModal(); }
	else if (type === 'assignment'){ window.learnkitCbOpenAsgnModal && window.learnkitCbOpenAsgnModal(); }
});

$(document).on('learnkit:edit-quiz', function(e, lessonId, $item){
	window.learnkitCbOpenQuizModalForEdit && window.learnkitCbOpenQuizModalForEdit( lessonId, $item );
});

$(document).on('learnkit:edit-assignment', function(e, lessonId, $item){
	window.learnkitCbOpenAsgnModalForEdit && window.learnkitCbOpenAsgnModalForEdit( lessonId, $item );
});
})(jQuery);
