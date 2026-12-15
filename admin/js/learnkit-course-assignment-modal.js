/**
 * LearnKit — Course builder: assignment modal.
 */
/* global learnkitCourseAssignmentModal */
(function($){
'use strict';

var ajaxUrl  = learnkitCourseAssignmentModal.ajaxUrl;
var loadNonce = learnkitCourseAssignmentModal.assignmentModalNonce;

function openAsgnModal() {
	resetAsgnForm();
	$('#lk-asgn-modal-overlay').fadeIn(180);
	$('body').addClass('lk-modal-open');
	setTimeout(function(){ $('#lk_asgn_title').focus(); }, 150);
}

function closeAsgnModal() {
	$('#lk-asgn-modal-overlay').fadeOut(160);
	$('body').removeClass('lk-modal-open');
	resetAsgnForm();
}

function resetAsgnForm() {
	$('#lk-asgn-form')[0].reset();
	$('#lk_asgn_id').val('0');
	$('#lk_asgn_lesson').html('<option value="">' + learnkitCourseAssignmentModal.i18n.noSpecificLesson + '</option>');
	$('#lk-asgn-ft-hidden').val('pdf,doc,docx,zip');
	resetFileTypePills('pdf,doc,docx,zip');
	$('#lk-asgn-save-msg').hide();
	$('#lk-asgn-modal-save').text(learnkitCourseAssignmentModal.i18n.createAssignment);
	$('#lk-asgn-modal-title').html('<span class="dashicons dashicons-clipboard" style="margin-right:6px;opacity:.7;vertical-align:middle;"></span>' + learnkitCourseAssignmentModal.i18n.addAssignment);
	// Dim the save button until the user changes something
	if ( window.learnkitModalDirty ) {
		window.learnkitModalDirty( document.getElementById('lk-asgn-modal-save'), document.getElementById('lk-asgn-form') );
	}

	// Course dropdown: PHP already pre-selects / locks it, but form.reset() clears the value.
	// Re-apply the pre-selection after reset.
	if ( learnkitCourseAssignmentModal.hasCourse ) {
		$('#lk_asgn_course').val(learnkitCourseAssignmentModal.courseId);
		// Ensure the hidden field carries the value since the select is disabled
		if ( ! $('#lk-asgn-course-hidden').length ) {
			$('#lk_asgn_course').after('<input type="hidden" id="lk-asgn-course-hidden" name="course_id" value="' + learnkitCourseAssignmentModal.courseId + '">');
			$('#lk_asgn_course').removeAttr('name'); // avoid duplicate; hidden field carries the value
		}
	}
}

function resetFileTypePills(activeTypes) {
	var active = activeTypes ? activeTypes.split(',').map(function(s){ return s.trim(); }) : [];
	$('.lk-asgn-ft-label').each(function(){
		var cb  = $(this).find('input[type="checkbox"]');
		var on  = active.indexOf(cb.val()) !== -1;
		cb.prop('checked', on);
		$(this).css({ background: on ? 'var(--lk-primary)' : '#fff', color: on ? '#fff' : 'var(--lk-text)', borderColor: on ? 'var(--lk-primary)' : 'var(--lk-border)' });
		if (on) $(this).addClass('is-checked'); else $(this).removeClass('is-checked');
	});
}

function syncFileTypes() {
	var checked = [];
	$('#lk-asgn-filetypes input[name="asgn_ft_cb[]"]:checked').each(function(){ checked.push($(this).val()); });
	$('#lk-asgn-ft-hidden').val(checked.join(','));
}

function loadAsgnLessons(courseId) {
	var sel = $('#lk_asgn_lesson');
	if (!courseId) { sel.html('<option value="">' + learnkitCourseAssignmentModal.i18n.noSpecificLesson + '</option>'); return; }
	sel.html('<option value="">' + learnkitCourseAssignmentModal.i18n.loading + '</option>');
	$.post(ajaxUrl, {
		action:    'learnkit_get_lessons_for_course',
		course_id: courseId,
		nonce:     learnkitCourseAssignmentModal.getLessonsNonce
	}, function(res){
		sel.html('<option value="">' + learnkitCourseAssignmentModal.i18n.noSpecificLesson + '</option>');
		if (res.success && res.data) {
			$.each(res.data, function(_, l){
				sel.append($('<option>').val(l.id).text(l.title));
			});
		}
	});
}

// Expose for route handler
window.learnkitCbOpenAsgnModal = openAsgnModal;

window.learnkitCbOpenAsgnModalForEdit = function( aid, $item ) {
	resetAsgnForm();
	$('#lk-asgn-modal-overlay').fadeIn(180);
	$('body').addClass('lk-modal-open');

	// Scripts that add per-item settings to this modal fill them from the curriculum row.
	$(document).trigger('learnkit:curriculum-item:open', ['assignment', $item]);

	// Show loading state
	$('#lk-asgn-modal-save').prop('disabled', true).text(learnkitCourseAssignmentModal.i18n.loading);

	$.post(ajaxUrl, {
		action:        'learnkit_load_assignment',
		nonce:         loadNonce,
		assignment_id: aid
	}, function( resp ) {
		if ( ! resp.success ) {
			$('#lk-asgn-modal-save').prop('disabled', false).text(learnkitCourseAssignmentModal.i18n.updateAssignment);
			return;
		}
		var d = resp.data;

		// Pre-populate fields
		$('#lk_asgn_id').val( d.assignment_id );
		$('#lk_asgn_title').val( d.title || '' );
		$('#lk_asgn_description').val( d.description || '' );
		$('#lk_asgn_instructions').val( d.instructions || '' );
		$('#lk_asgn_max_file_size').val( d.max_file_size || 10 );
		$('#lk_asgn_max_files').val( d.max_files || 1 );
		$('#lk_asgn_total_points').val( d.total_points || 100 );
		$('#lk_asgn_passing_points').val( d.passing_points || 60 );
		$('#lk_asgn_due_date').val( d.due_date || '' );
		$('#lk_asgn_max_attempts').val( d.max_attempts || 0 );
		if ( d.allow_late_submission ) { $('input[name="asgn_allow_late"]').prop('checked', true); }
		if ( d.plagiarism_check )     { $('input[name="asgn_plagiarism"]').prop('checked', true); }
		$('#lk_asgn_status').val( d.status || 'publish' );
		resetFileTypePills( d.allowed_file_types || 'pdf,doc,docx,zip' );
		$('#lk-asgn-ft-hidden').val( d.allowed_file_types || 'pdf,doc,docx,zip' );

		// Update modal header and button text (leave disabled — dirty tracking applied below)
		$('#lk-asgn-modal-title').html('<span class="dashicons dashicons-clipboard" style="margin-right:6px;opacity:.7;vertical-align:middle;"></span>' + learnkitCourseAssignmentModal.i18n.editAssignment);
		$('#lk-asgn-modal-save').text(learnkitCourseAssignmentModal.i18n.updateAssignment);

		// Load lessons for course then set selected lesson, then apply dirty tracking
		// once ALL fields (including the async lesson dropdown) are fully populated.
		if ( d.course_id ) {
			loadAsgnLessons( d.course_id );
			setTimeout(function(){
				$('#lk_asgn_lesson').val( d.lesson_id || '' );
				if ( window.learnkitModalDirty ) {
					window.learnkitModalDirty( document.getElementById('lk-asgn-modal-save'), document.getElementById('lk-asgn-form') );
				}
			}, 500);
		} else {
			// No async lesson load — apply dirty tracking immediately
			if ( window.learnkitModalDirty ) {
				window.learnkitModalDirty( document.getElementById('lk-asgn-modal-save'), document.getElementById('lk-asgn-form') );
			}
		}

		setTimeout(function(){ $('#lk_asgn_title').focus(); }, 150);
	}).fail(function(){
		$('#lk-asgn-modal-save').prop('disabled', false).text(learnkitCourseAssignmentModal.i18n.updateAssignment);
	});
};

$(document).on('click', '#lk-asgn-modal-close, #lk-asgn-modal-cancel', closeAsgnModal);
$('#lk-asgn-modal-overlay').on('click', function(e){ if ($(e.target).is('#lk-asgn-modal-overlay')) closeAsgnModal(); });
$(document).on('keydown', function(e){ if (e.key === 'Escape' && $('#lk-asgn-modal-overlay').is(':visible')) closeAsgnModal(); });

$('#lk_asgn_course').on('change', function(){ loadAsgnLessons($(this).val()); });

$(document).on('click', '.lk-asgn-ft-label', function(){
	var cb = $(this).find('input[type="checkbox"]');
	cb.prop('checked', !cb.prop('checked'));
	var on = cb.prop('checked');
	$(this).css({ background: on ? 'var(--lk-primary)' : '#fff', color: on ? '#fff' : 'var(--lk-text)', borderColor: on ? 'var(--lk-primary)' : 'var(--lk-border)' });
	if (on) $(this).addClass('is-checked'); else $(this).removeClass('is-checked');
	syncFileTypes();
});

$('#lk-asgn-modal-save').on('click', function(){
	var title = $.trim($('#lk_asgn_title').val());
	if (!title) { $('#lk_asgn_title').focus(); return; }
	syncFileTypes();

	var $btn = $(this).prop('disabled', true).text(learnkitCourseAssignmentModal.i18n.saving);
	$('#lk-asgn-save-msg').hide();

	var isEdit = parseInt($('#lk_asgn_id').val(), 10) > 0;
	$.post(ajaxUrl, $('#lk-asgn-form').serialize() + '&action=learnkit_save_assignment&nonce=' + loadNonce, function(resp){
		if (resp.success) {
			var d = resp.data;
			var successMsg = isEdit
				? learnkitCourseAssignmentModal.i18n.assignmentUpdated
				: learnkitCourseAssignmentModal.i18n.assignmentCreated;
			showAsgnMsg(successMsg, 'success');
			// Let per-item settings scripts save for the curriculum item
			if (isEdit) $(document).trigger('learnkit:curriculum-item:saved', ['assignment']);
			var editUrl = learnkitCourseAssignmentModal.assignmentsEditUrl + d.assignment_id;
			var payload = {
				lesson_id:    d.assignment_id,
				lesson_title: d.title,
				lesson_type:  'assignment',
				edit_url:     editUrl
			};
			if ( isEdit ) {
				$(document).trigger('learnkit:lesson:updated', [payload]);
			} else {
				$(document).trigger('learnkit:lesson:created', [payload]);
			}
			setTimeout(closeAsgnModal, 1200);
		} else {
			showAsgnMsg(resp.data || learnkitCourseAssignmentModal.i18n.somethingWentWrong, 'error');
			var btnLabel = isEdit
				? learnkitCourseAssignmentModal.i18n.updateAssignment
				: learnkitCourseAssignmentModal.i18n.createAssignment;
			$btn.prop('disabled', false).text(btnLabel);
		}
	}).fail(function(){
		showAsgnMsg(learnkitCourseAssignmentModal.i18n.requestFailed, 'error');
		var btnLabel = isEdit
			? learnkitCourseAssignmentModal.i18n.updateAssignment
			: learnkitCourseAssignmentModal.i18n.createAssignment;
		$btn.prop('disabled', false).text(btnLabel);
	});
});

function showAsgnMsg(msg, type) {
	$('#lk-asgn-save-msg')
		.css('color', type === 'error' ? '#ef4444' : '#16a34a')
		.text(msg).show();
}

})(jQuery);
