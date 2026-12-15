/**
 * LearnKit — Assignments: create / edit modal and list rows.
 */
/* global learnkitAssignmentList */
(function($){
	'use strict';

	var ajaxUrl  = learnkitAssignmentList.ajaxUrl;
	var nonce    = $('#lk-asgn-form [name="learnkit_asgn_nonce"]').val();
	var loadNonce = learnkitAssignmentList.assignmentModalNonce;

	// ── Open / Close ──────────────────────────────────────────────────────────
	function openModal() {
		$('#lk-asgn-modal-overlay').fadeIn(180);
		$('body').addClass('lk-modal-open');
		$('#lk_asgn_title').focus();
	}

	function closeModal() {
		$('#lk-asgn-modal-overlay').fadeOut(160);
		$('body').removeClass('lk-modal-open');
		resetForm();
	}

	function resetForm() {
		$('#lk-asgn-form')[0].reset();
		$('#lk_asgn_id').val('0');
		$('#lk_asgn_lesson').html('<option value="">' + learnkitAssignmentList.i18n.noSpecificLesson + '</option>');
		$('#lk-asgn-ft-hidden').val('pdf,doc,docx,jpg,jpeg,png,webp');
		resetFileTypePills('pdf,doc,docx,jpg,jpeg,png,webp');
		$('#lk-asgn-save-msg').hide();
		$('#lk-asgn-modal-save').prop('disabled', false).text(learnkitAssignmentList.i18n.createAssignment);
		$('#lk-asgn-modal-title').html('<span class="dashicons dashicons-clipboard" style="margin-right:6px;opacity:.7;vertical-align:middle;"></span>' + learnkitAssignmentList.i18n.addAssignment);
	}

	function resetFileTypePills(activeTypes) {
		var active = activeTypes ? activeTypes.split(',').map(function(s){ return s.trim(); }) : [];
		$('.lk-asgn-ft-label').each(function(){
			var cb  = $(this).find('input[type="checkbox"]');
			var ext = cb.val();
			var on  = active.indexOf(ext) !== -1;
			cb.prop('checked', on);
			$(this).css({
				background:   on ? 'var(--lk-primary)' : '#fff',
				color:        on ? '#fff' : 'var(--lk-text)',
				borderColor:  on ? 'var(--lk-primary)' : 'var(--lk-border)'
			});
			if ( on ) $(this).addClass('is-checked'); else $(this).removeClass('is-checked');
		});
	}

	function syncFileTypes() {
		var checked = [];
		$('#lk-asgn-filetypes input[name="asgn_ft_cb[]"]:checked').each(function(){ checked.push($(this).val()); });
		$('#lk-asgn-ft-hidden').val( checked.join(',') );
	}

	function loadLessons(courseId, selectedId) {
		var sel = $('#lk_asgn_lesson');
		if ( ! courseId ) {
			sel.html('<option value="">' + learnkitAssignmentList.i18n.noSpecificLesson + '</option>');
			return;
		}
		sel.html('<option value="">' + learnkitAssignmentList.i18n.loading + '</option>');
		$.post(ajaxUrl, {
			action:    'learnkit_get_lessons_for_course',
			course_id: courseId,
			nonce:     learnkitAssignmentList.getLessonsNonce
		}, function(res){
			sel.html('<option value="">' + learnkitAssignmentList.i18n.noSpecificLesson + '</option>');
			if ( res.success && res.data ) {
				$.each(res.data, function(_, l){
					var opt = $('<option>').val(l.id).text(l.title);
					if ( parseInt(l.id) === parseInt(selectedId) ) opt.prop('selected', true);
					sel.append(opt);
				});
			}
		});
	}

	// ── Event bindings ────────────────────────────────────────────────────────
	$(document).on('click', '#lk-open-add-assignment, #lk-open-add-assignment-empty', function(){
		resetForm();
		openModal();
	});

	$(document).on('click', '#lk-asgn-modal-close, #lk-asgn-modal-cancel', closeModal);

	$('#lk-asgn-modal-overlay').on('click', function(e){
		if ( $(e.target).is('#lk-asgn-modal-overlay') ) closeModal();
	});

	$(document).on('keydown', function(e){
		if ( e.key === 'Escape' && $('#lk-asgn-modal-overlay').is(':visible') ) closeModal();
	});

	$('#lk_asgn_course').on('change', function(){
		loadLessons( $(this).val(), 0 );
	});

	$(document).on('click', '.lk-asgn-ft-label', function(){
		var cb = $(this).find('input[type="checkbox"]');
		cb.prop('checked', ! cb.prop('checked'));
		var on = cb.prop('checked');
		$(this).css({
			background:  on ? 'var(--lk-primary)' : '#fff',
			color:       on ? '#fff' : 'var(--lk-text)',
			borderColor: on ? 'var(--lk-primary)' : 'var(--lk-border)'
		});
		if (on) $(this).addClass('is-checked'); else $(this).removeClass('is-checked');
		syncFileTypes();
	});

	// ── Edit button ───────────────────────────────────────────────────────────
	$(document).on('click', '.lk-asgn-edit-btn', function(e){
		e.preventDefault();
		var aid = $(this).data('asgn-id');
		if ( ! aid ) return;

		$('#lk-asgn-modal-title').html(learnkitAssignmentList.i18n.loading);
		$('#lk-asgn-modal-save').prop('disabled', true).text(learnkitAssignmentList.i18n.loading);
		openModal();

		$.post(ajaxUrl, { action: 'learnkit_load_assignment', assignment_id: aid, nonce: loadNonce }, function(resp){
			if ( ! resp.success ) {
				showMsg(resp.data || learnkitAssignmentList.i18n.failedToLoadAssignment, 'error');
				return;
			}
			var d = resp.data;
			$('#lk_asgn_id').val( d.assignment_id );
			$('#lk_asgn_title').val( d.title );
			$('#lk_asgn_desc').val( d.description );
			$('#lk_asgn_instructions').val( d.instructions );
			$('#lk_asgn_course').val( d.course_id );
			$('#lk_asgn_total_pts').val( d.total_points );
			$('#lk_asgn_pass_pts').val( d.passing_points );
			$('#lk_asgn_max_attempts').val( d.max_attempts );
			$('#lk_asgn_due').val( d.due_date );
			$('#lk_asgn_late').prop('checked', d.allow_late_submission );
			$('#lk_asgn_plagiarism').prop('checked', d.plagiarism_check );
			$('#lk_asgn_status').val( d.status );
			resetFileTypePills( d.allowed_file_types );
			syncFileTypes();

			// Load lessons for the selected course, then set selected lesson
			if ( d.course_id ) {
				loadLessons( d.course_id, d.lesson_id );
			}

			$('#lk-asgn-modal-title').html('<span class="dashicons dashicons-clipboard" style="margin-right:6px;opacity:.7;vertical-align:middle;"></span>' + learnkitAssignmentList.i18n.editAssignment);
			$('#lk-asgn-modal-save').prop('disabled', false).text(learnkitAssignmentList.i18n.updateAssignment);
		}).fail(function(){
			showMsg(learnkitAssignmentList.i18n.requestFailed, 'error');
		});
	});

	// ── Save ──────────────────────────────────────────────────────────────────
	$('#lk-asgn-modal-save').on('click', function(){
		var title = $.trim($('#lk_asgn_title').val());
		if ( ! title ) {
			$('#lk_asgn_title').focus();
			return;
		}
		syncFileTypes();

		var isEdit = parseInt($('#lk_asgn_id').val()) > 0;
		var $btn = $(this).prop('disabled', true).text(learnkitAssignmentList.i18n.saving);
		$('#lk-asgn-save-msg').hide();

		$.post(ajaxUrl, $('#lk-asgn-form').serialize() + '&action=learnkit_save_assignment&nonce=' + loadNonce, function(resp){
			if ( resp.success ) {
				var msg = isEdit
					? learnkitAssignmentList.i18n.assignmentUpdated
					: learnkitAssignmentList.i18n.assignmentCreated;
				showMsg(msg, 'success');
				if ( isEdit ) {
					updateRow(resp.data);
				} else {
					appendRow(resp.data);
				}
				setTimeout(closeModal, 1200);
			} else {
				showMsg(resp.data || learnkitAssignmentList.i18n.somethingWentWrong, 'error');
				var btnText = isEdit
					? learnkitAssignmentList.i18n.updateAssignment
					: learnkitAssignmentList.i18n.createAssignment;
				$btn.prop('disabled', false).text(btnText);
			}
		}).fail(function(){
			showMsg(learnkitAssignmentList.i18n.requestFailed, 'error');
			$btn.prop('disabled', false).text(learnkitAssignmentList.i18n.createAssignment);
		});
	});

	function showMsg(msg, type) {
		$('#lk-asgn-save-msg')
			.removeClass('lk-msg-success lk-msg-error')
			.addClass('lk-msg-' + type)
			.css('color', type === 'error' ? '#ef4444' : '#16a34a')
			.text(msg).show();
	}

	function buildRow(d) {
		var pillCls   = d.status === 'publish' ? 'lk-status-pill--published' : 'lk-status-pill--draft';
		var statusLbl = d.status === 'publish'
			? learnkitAssignmentList.i18n.published
			: learnkitAssignmentList.i18n.draft;
		var dueHtml = d.due_str
			? '<span style="font-size:12px;' + (d.is_overdue ? 'color:#ef4444;' : 'color:var(--lk-text-muted);') + '">' + $('<span>').text(d.due_str).html() + '</span>'
			: '—';
		var attempts = d.max_attempts > 0
			? '<div class="lk-cell-meta">' + d.max_attempts + ' ' + learnkitAssignmentList.i18n.attemptS + '</div>'
			: '';
		var subs_url = d.subs_url;
		var delUrl   = learnkitAssignmentList.assignmentsDeleteUrl + d.assignment_id;

		return '<tr data-asgn-row="' + d.assignment_id + '">' +
			'<td><input type="checkbox" class="lk-row-check" value="' + d.assignment_id + '"></td>' +
			'<td class="lk-cell-title"><a href="#" class="lk-asgn-edit-btn" data-asgn-id="' + d.assignment_id + '">' + $('<span>').text(d.title).html() + '</a>' + attempts + '</td>' +
			'<td style="font-size:13px;">' + ( d.course_title ? $('<span>').text(d.course_title).html() : '<span style="color:var(--lk-text-muted);">—</span>' ) + '</td>' +
			'<td style="font-size:13px;"><strong>' + parseFloat(d.total_points).toFixed(0) + '</strong> pts<div style="font-size:11px;color:var(--lk-text-muted);">pass: ' + parseFloat(d.passing_points).toFixed(0) + '</div></td>' +
			'<td>' + dueHtml + '</td>' +
			'<td><a href="' + subs_url + '" style="font-weight:600;font-size:13px;">0</a></td>' +
			'<td><span class="lk-status-pill ' + pillCls + '" style="cursor:default;">' + statusLbl + '</span></td>' +
			'<td><div class="lk-action-cell">' +
				'<button type="button" class="lk-action-icon-btn lk-asgn-edit-btn" data-asgn-id="' + d.assignment_id + '"><span class="dashicons dashicons-edit"></span></button>' +
				'<div class="lk-dots-wrap"><button type="button" class="lk-dots-btn">•••</button>' +
				'<div class="lk-dots-menu">' +
					'<a href="#" class="lk-asgn-edit-btn" data-asgn-id="' + d.assignment_id + '"><span class="dashicons dashicons-edit"></span> ' + learnkitAssignmentList.i18n.edit + '</a>' +
					'<a href="' + subs_url + '"><span class="dashicons dashicons-clipboard"></span> ' + learnkitAssignmentList.i18n.submissions + '</a>' +
					'<hr>' +
					'<a href="' + delUrl + '" class="lk-menu-danger lk-confirm-delete"><span class="dashicons dashicons-trash"></span> ' + learnkitAssignmentList.i18n.delete + '</a>' +
				'</div></div>' +
			'</div></td>' +
		'</tr>';
	}

	function appendRow(d) {
		var $tbody = $('table.lk-data-table tbody');
		$tbody.find('.lk-empty-table').closest('tr').remove();
		$tbody.prepend( buildRow(d) );
	}

	function updateRow(d) {
		var $row = $('table.lk-data-table tbody').find('[data-asgn-row="' + d.assignment_id + '"]');
		if ( $row.length ) {
			$row.replaceWith( buildRow(d) );
		} else {
			appendRow(d);
		}
	}

}(jQuery));
