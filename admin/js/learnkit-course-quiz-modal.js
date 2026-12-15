/**
 * LearnKit — Course builder: quiz modal.
 */
/* global learnkitCourseQuizModal */
(function($){
'use strict';

// ── State ────────────────────────────────────────────────────────────────────
var currentStep          = 1;
var quizId               = 0;
var questions            = [];
var currentQIdx          = -1;
var mcImageFrame         = null;
var isExistingCurriculumItem = false; // true when editing a quiz already in curriculum

var nonce   = learnkitCourseQuizModal.quizModalNonce;
var ajaxUrl = learnkitCourseQuizModal.ajaxUrl;

// ── Open / Close ─────────────────────────────────────────────────────────────
function openModal() {
	currentStep = 1; quizId = 0; questions = []; currentQIdx = -1;
	isExistingCurriculumItem = false;
	resetAll();
	$('#lk-quiz-modal-overlay').fadeIn(180);
	$('body').addClass('lk-modal-open');
	$('#lk_quiz_title').focus();
}
function closeModal() {
	$('#lk-quiz-modal-overlay').fadeOut(160);
	$('body').removeClass('lk-modal-open');
}

// Expose for route handler
window.learnkitCbOpenQuizModal = openModal;

window.learnkitCbOpenQuizModalForEdit = function( qid, $item ) {
	currentStep = 1; quizId = 0; questions = []; currentQIdx = -1;
	isExistingCurriculumItem = true;
	resetAll();
	$('#lk-quiz-modal-overlay').fadeIn(180);
	$('body').addClass('lk-modal-open');

	// Scripts that add per-item settings to this modal fill them from the curriculum row.
	$(document).trigger('learnkit:curriculum-item:open', ['quiz', $item]);

	// Show loading state
	$('#lk-quiz-next').prop('disabled', true).text(learnkitCourseQuizModal.i18n.loading);

	$.post(ajaxUrl, {
		action:   'learnkit_quiz_modal_load',
		nonce:    nonce,
		quiz_id:  qid
	}, function( resp ) {
		$('#lk-quiz-next').prop('disabled', false).text(learnkitCourseQuizModal.i18n.saveContinue);
		if ( ! resp.success ) { return; }
		var d = resp.data;
		quizId    = d.quiz_id;
		questions = d.questions || [];

		// Pre-populate step 1
		$('#lk_quiz_title').val( d.title || '' );
		$('#lk_quiz_description').val( d.description || '' );

		// Pre-populate step 3 settings
		var timeSecs = parseInt( d.time_limit ) || 0;
		if ( timeSecs && timeSecs % 3600 === 0 ) {
			$('#lk_s_time_limit').val( timeSecs / 3600 );
			$('#lk_s_time_unit').val('hours');
		} else {
			$('#lk_s_time_limit').val( timeSecs ? Math.round( timeSecs / 60 ) : 0 );
			$('#lk_s_time_unit').val('minutes');
		}
		$('#lk_s_pass_pct').val( d.pass_percent || 80 );
		$('#lk_s_q_order').val( parseInt( d.shuffle_questions ) ? 'random' : 'fixed' );
		$('input[name="lk_s_feedback_mode"][value="' + ( parseInt( d.review_mode ) ? 'retry' : 'default' ) + '"]').prop('checked', true).trigger('change');
		$('#lk_s_hide_number').prop('checked', !!parseInt(d.hide_number));
		$('#lk_s_hide_timer').prop('checked', !!parseInt(d.hide_timer));
		$('#lk_s_max_questions').val(d.max_questions || 0);

		// Go to step 2 (question list)
		showStep(2);
		renderQuestionList();
		$('#lk_quiz_title').focus();
	}).fail(function(){
		$('#lk-quiz-next').prop('disabled', false).text(learnkitCourseQuizModal.i18n.saveContinue);
	});
};

$(document).on('click','#lk-add-first-question', openModal);
$(document).on('click','#lk-quiz-modal-close, #lk-quiz-cancel', closeModal);
$('#lk-quiz-modal-overlay').on('click', function(e){ if($(e.target).is(this)) closeModal(); });
$(document).on('keydown', function(e){ if(e.key==='Escape' && $('#lk-quiz-modal-overlay').is(':visible')) closeModal(); });

$('#lk-quiz-modal-fullscreen').on('click', function(){
	$('#lk-quiz-modal').toggleClass('lk-lesson-modal--fullscreen');
});

// ── Steps ────────────────────────────────────────────────────────────────────
function showStep(n) {
	currentStep = n;
	$('.lk-quiz-step-panel').hide();
	$('#lk-qstep-' + n).show();

	$('.lk-quiz-step').each(function(){
		var s = parseInt($(this).data('step'));
		$(this).removeClass('lk-quiz-step--active lk-quiz-step--done');
		if (s < n) {
			$(this).addClass('lk-quiz-step--done');
			$(this).find('.lk-quiz-step__num').html('<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>');
		} else if (s === n) {
			$(this).addClass('lk-quiz-step--active');
			$(this).find('.lk-quiz-step__num').text(s);
		} else {
			$(this).find('.lk-quiz-step__num').text(s);
		}
	});
	$('.lk-quiz-step__line').each(function(i){
		$(this).toggleClass('lk-quiz-step__line--done', i < n - 1);
	});

	$('#lk-quiz-back').css('visibility', n > 1 ? 'visible' : 'hidden');

	if (n === 3) {
		$('#lk-quiz-next').text(learnkitCourseQuizModal.i18n.finish);
	} else {
		$('#lk-quiz-next').text(learnkitCourseQuizModal.i18n.saveContinue);
	}
}

$('#lk-quiz-back').on('click', function(){
	if (currentStep > 1) showStep(currentStep - 1);
});

$('#lk-quiz-next').on('click', function(){
	if (currentStep === 1) saveStep1();
	else if (currentStep === 2) showStep(3);
	else if (currentStep === 3) saveStep3();
});

// ── STEP 1 Save ───────────────────────────────────────────────────────────────
function saveStep1() {
	var title = $.trim($('#lk_quiz_title').val());
	if (!title) { $('#lk_quiz_title').addClass('lk-input-error').focus(); return; }
	$('#lk_quiz_title').removeClass('lk-input-error');

	var $btn = $('#lk-quiz-next').prop('disabled',true).text(learnkitCourseQuizModal.i18n.saving);

	$.post(ajaxUrl, {
		action:      'learnkit_quiz_modal_step1',
		nonce:       nonce,
		quiz_id:     quizId,
		title:       title,
		description: $('#lk_quiz_description').val()
	}, function(resp){
		$btn.prop('disabled',false).text(learnkitCourseQuizModal.i18n.saveContinue);
		if (resp.success) {
			quizId = resp.data.quiz_id;
			showStep(2);
			renderQuestionList();
		} else {
			showMsg(resp.data || learnkitCourseQuizModal.i18n.error, 'error');
		}
	}).fail(function(){ $btn.prop('disabled',false); });
}

// ── STEP 3 Save (Finish) ──────────────────────────────────────────────────────
function saveStep3() {
	var timeVal  = parseInt($('#lk_s_time_limit').val()) || 0;
	var timeUnit = $('#lk_s_time_unit').val();
	var timeSecs = timeUnit === 'hours' ? timeVal * 3600 : timeVal * 60;

	var $btn = $('#lk-quiz-next').prop('disabled',true).text(learnkitCourseQuizModal.i18n.saving);

	$.post(ajaxUrl, {
		action:            'learnkit_quiz_modal_step3',
		nonce:             nonce,
		quiz_id:           quizId,
		course_id:         learnkitCourseQuizModal.courseId,
		time_limit:        timeSecs,
		shuffle_questions: $('#lk_s_q_order').val() === 'random' ? 1 : 0,
		pass_percent:      $('#lk_s_pass_pct').val(),
		review_mode:       $('input[name="lk_s_feedback_mode"]:checked').val() === 'retry' ? 1 : 0,
		hide_number:       $('#lk_s_hide_number').is(':checked') ? 1 : 0,
		hide_timer:        $('#lk_s_hide_timer').is(':checked') ? 1 : 0,
		max_questions:     $('#lk_s_max_questions').val()
	}, function(resp){
		$btn.prop('disabled',false);
		if (resp.success) {
			var d = resp.data;
			showMsg(learnkitCourseQuizModal.i18n.quizSavedSuccessfully, 'success');
			var editUrl = learnkitCourseQuizModal.quizzesEditUrl + d.quiz_id;
			var payload = {
				lesson_id:    d.quiz_id,
				lesson_title: d.title,
				lesson_type:  'quiz',
				edit_url:     editUrl
			};
			// Let per-item settings scripts save for the curriculum item
			if (isExistingCurriculumItem) {
				$(document).trigger('learnkit:curriculum-item:saved', ['quiz']);
			}
			// If editing an existing curriculum item, update its row; otherwise add it as new
			if ( isExistingCurriculumItem ) {
				$(document).trigger('learnkit:lesson:updated', [payload]);
			} else {
				$(document).trigger('learnkit:lesson:created', [payload]);
			}
			setTimeout(closeModal, 1200);
		} else {
			$btn.text(learnkitCourseQuizModal.i18n.finish);
			showMsg(resp.data || learnkitCourseQuizModal.i18n.error, 'error');
		}
	}).fail(function(){ $btn.prop('disabled',false).text(learnkitCourseQuizModal.i18n.finish); });
}

// ── Question List ─────────────────────────────────────────────────────────────
function renderQuestionList() {
	var $items = $('#lk-qlist-items');
	$('#lk-qlist-empty').toggle(questions.length === 0);
	$items.find('.lk-qlist-item').remove();

	questions.forEach(function(q, idx){
		var typeLabels = learnkitCourseQuizModal.qTypes;
		var $item = $('<div class="lk-qlist-item" data-idx="'+ idx +'">')
			.html('<span class="lk-qlist-drag">&#8942;&#8942;</span><span class="lk-qlist-num">'+ (idx+1) +'. </span><span class="lk-qlist-title">'+ escHtml(q.title || '('+typeLabels[q.type]+')') +'</span>'+
				'<button class="lk-qlist-dots" type="button">•••</button>'+
				'<div class="lk-qlist-dots-menu" style="display:none;">'+
					'<a href="#" class="lk-qlist-edit">&#9998; ' + learnkitCourseQuizModal.i18n.edit + '</a>'+
					'<a href="#" class="lk-qlist-delete lk-menu-danger">&#128465; ' + learnkitCourseQuizModal.i18n.delete + '</a>'+
				'</div>');
		$items.append($item);
	});
}

$(document).on('click','.lk-qlist-dots',function(e){
	e.stopPropagation();
	var $m = $(this).next('.lk-qlist-dots-menu');
	$('.lk-qlist-dots-menu').not($m).hide();
	$m.toggle();
});
$(document).on('click', function(){ $('.lk-qlist-dots-menu').hide(); });

$(document).on('click','.lk-qlist-delete',function(e){
	e.preventDefault();
	var idx = $(this).closest('.lk-qlist-item').data('idx');
	var q = questions[idx];
	$.post(ajaxUrl, { action:'learnkit_quiz_modal_delete_question', nonce:nonce, question_id:q.id, quiz_id:quizId });
	questions.splice(idx,1);
	renderQuestionList();
});

$(document).on('click','.lk-qlist-edit',function(e){
	e.preventDefault();
	var idx = $(this).closest('.lk-qlist-item').data('idx');
	loadQuestionForEdit(idx);
});

function loadQuestionForEdit(idx) {
	currentQIdx = idx;
	var q = questions[idx];
	$('#lk_question_title').val(q.title);
	$('#lk_question_type').val(q.type).trigger('change');
	$('#lk_question_points').val(q.points);
	$('#lk_q_required').prop('checked',      q.is_required       ? true : false);
	$('#lk_q_randomize').prop('checked',     q.randomize_choices ? true : false);
	$('#lk_q_display_points').prop('checked', q.display_points !== undefined ? !!q.display_points : true);
	$('#lk-add-question').text(learnkitCourseQuizModal.i18n.updateQuestion);
	if (q.choices && q.choices.length) {
		populateAnswerArea(q.type, q.choices);
	}
}

function populateAnswerArea(type, choices) {
	if (!choices || !choices.length) return;

	if (type === 'mcq' || type === 'multiple_select') {
		var isMulti = type === 'multiple_select';
		var $list = $('#lk-choices-list').empty();
		choices.forEach(function(c) {
			var inputType = isMulti ? 'checkbox' : 'radio';
			var $row = $('<div class="lk-choice-row">').html(
				'<span class="lk-choice-drag">&#8942;&#8942;</span>' +
				'<input type="text" class="lk-choice-input lk-modal-input" value="' + escHtml(c.text || '') + '" placeholder="' + learnkitCourseQuizModal.i18n.option + '">' +
				'<input type="' + inputType + '" name="lk_correct" class="lk-choice-correct" title="' + learnkitCourseQuizModal.i18n.correctAnswer + '"' + (c.correct ? ' checked' : '') + '>' +
				'<button type="button" class="lk-choice-remove" title="Remove" style="background:none;border:none;cursor:pointer;font-size:18px;color:#9ca3af;padding:2px 6px;line-height:1;">&#215;</button>'
			);
			$list.append($row);
		});
	} else if (type === 'true_false') {
		var trueCorrect  = choices.find(function(c){ return c.text === 'True'  && c.correct; });
		var falseCorrect = choices.find(function(c){ return c.text === 'False' && c.correct; });
		if (trueCorrect)  $('input[name="lk_tf"][value="true"]').prop('checked', true);
		if (falseCorrect) $('input[name="lk_tf"][value="false"]').prop('checked', true);
	} else if (type === 'fill_blank') {
		var fb = choices[0] || {};
		$('#lk_fb_title').val(fb.title || '');
		$('#lk_fb_answer').val(fb.answer || '');
	} else if (type === 'image_choice') {
		imageChoices = choices.map(function(c) {
			return { title: c.title || '', image_id: c.image_id || '', image_url: c.image_url || '', correct: !!c.correct };
		});
		renderImageChoicesList();
	}
}

// ── Answer Area ───────────────────────────────────────────────────────────────
$('#lk_question_type').on('change', function(){
	renderAnswerArea(this.value);
});

var imageChoices = [];

function renderAnswerArea(type) {
	var $area = $('#lk-answer-area').empty();
	imageChoices = [];

	if (type === 'mcq' || type === 'multiple_select') {
		var isMulti = type === 'multiple_select';
		$area.html('<p class="lk-qeditor-hint">' + learnkitCourseQuizModal.i18n.selectOrAddAn + '</p><div id="lk-choices-list" class="lk-choices-list"></div>' +
			'<button type="button" class="lk-btn lk-btn-outline" id="lk-add-choice" style="width:100%;margin-top:8px;">+ ' + learnkitCourseQuizModal.i18n.addAnOption + '</button>');
		addDefaultChoices(isMulti);

	} else if (type === 'true_false') {
		$area.html('<p class="lk-qeditor-hint">' + learnkitCourseQuizModal.i18n.selectOrAddAn + '</p>' +
			'<div class="lk-choices-list">' +
				'<div class="lk-choice-row"><span class="lk-choice-drag">&#8942;&#8942;</span><span class="lk-choice-text">True</span><input type="radio" name="lk_tf" value="true" class="lk-choice-correct"></div>' +
				'<div class="lk-choice-row"><span class="lk-choice-drag">&#8942;&#8942;</span><span class="lk-choice-text">False</span><input type="radio" name="lk_tf" value="false" class="lk-choice-correct"></div>' +
			'</div>');

	} else if (type === 'fill_blank') {
		$area.html('<p class="lk-qeditor-hint">' + learnkitCourseQuizModal.i18n.inputOptionsForThis + '</p>' +
			'<label class="lk-modal-label">' + learnkitCourseQuizModal.i18n.answerTitle + '</label>' +
			'<input type="text" class="lk-modal-input" id="lk_fb_title" placeholder="">' +
			'<p style="font-size:11px;color:#78829d;margin:6px 0;">' + learnkitCourseQuizModal.i18n.useTheDashVariable + '</p>' +
			'<label class="lk-modal-label" style="margin-top:10px;">' + learnkitCourseQuizModal.i18n.answer + ' <span style="color:#ef4444;">*</span></label>' +
			'<input type="text" class="lk-modal-input" id="lk_fb_answer" placeholder="' + learnkitCourseQuizModal.i18n.eGAppleBanana + '">' +
			'<p style="font-size:11px;color:#78829d;margin:6px 0;">' + learnkitCourseQuizModal.i18n.oneAnswerPerDash + '</p>' +
			'<button type="button" class="lk-btn lk-btn-outline" id="lk-fb-save-answer" style="width:100%;margin-top:8px;">' + learnkitCourseQuizModal.i18n.saveAndUpdateAnswer + '</button>' +
			'<div id="lk-fb-saved-msg" style="display:none;color:#16a34a;font-size:12px;font-weight:600;margin-top:6px;text-align:center;">✓ ' + learnkitCourseQuizModal.i18n.answerSaved + '</div>');



	} else if (type === 'image_choice') {
		$area.html(
			'<p class="lk-qeditor-hint">' + learnkitCourseQuizModal.i18n.addImageChoicesBelow + '</p>' +
			'<div id="lk-img-choices-list" style="display:flex;flex-direction:column;gap:8px;margin-bottom:10px;"></div>' +
			'<div class="lk-img-choice-entry" style="border:1px solid #e2e2ef;border-radius:8px;padding:12px;">' +
				'<label class="lk-modal-label">' + learnkitCourseQuizModal.i18n.answerTitle + ' <span style="color:#ef4444;">*</span></label>' +
				'<input type="text" class="lk-modal-input" id="lk_img_answer_title" placeholder="' + learnkitCourseQuizModal.i18n.enterAnswerText + '">' +
				'<div class="lk-img-upload-row">' +
					'<div id="lk-img-preview-zone" class="lk-upload-zone" style="width:120px;min-height:80px;padding:12px;text-align:center;cursor:pointer;">' +
						'<span class="lk-upload-zone__icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg></span>' +
						'<span style="font-size:11px;color:#78829d;display:block;margin-top:4px;">Upload Image</span>' +
					'</div>' +
					'<div>' +
						'<button type="button" class="lk-btn lk-btn-outline lk-btn-sm" id="lk-upload-img-answer"><span class="dashicons dashicons-upload" style="font-size:14px;width:14px;height:14px;vertical-align:middle;margin-right:4px;"></span>' + learnkitCourseQuizModal.i18n.upload + '</button>' +
						'<input type="hidden" id="lk_img_answer_id" value="">' +
					'</div>' +
				'</div>' +
				'<button type="button" class="lk-btn lk-btn-outline" id="lk-img-save-answer" style="width:100%;margin-top:10px;">' + learnkitCourseQuizModal.i18n.saveAndUpdateAnswer + '</button>' +
			'</div>'
		);
	}
}

// ── Image choice upload ────────────────────────────────────────────────────────
var imgAnswerFrame = null;
$(document).on('click', '#lk-upload-img-answer, #lk-img-preview-zone', function(e){
	e.preventDefault();
	if (!imgAnswerFrame) {
		imgAnswerFrame = wp.media({
			title: learnkitCourseQuizModal.i18n.selectImage,
			button: { text: learnkitCourseQuizModal.i18n.useImage },
			multiple: false, library: { type: 'image' }
		});
		imgAnswerFrame.on('select', function(){
			var att   = imgAnswerFrame.state().get('selection').first().toJSON();
			var thumb = att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url;
			$('#lk_img_answer_id').val(att.id);
			$('#lk-img-preview-zone').html('<img src="'+ escHtml(thumb) +'" style="max-width:100%;max-height:70px;border-radius:4px;">');
		});
	}
	imgAnswerFrame.open();
});

$(document).on('click', '#lk-fb-save-answer', function(){
	var ans = $.trim($('#lk_fb_answer').val());
	if (!ans) { $('#lk_fb_answer').addClass('lk-input-error').focus(); return; }
	$('#lk_fb_answer').removeClass('lk-input-error');
	$('#lk-fb-saved-msg').show();
	setTimeout(function(){ $('#lk-fb-saved-msg').hide(); }, 2500);
});

$(document).on('click', '#lk-img-save-answer', function(){
	var title   = $.trim($('#lk_img_answer_title').val());
	var imageId = $('#lk_img_answer_id').val();
	var imageUrl= $('#lk-img-preview-zone img').attr('src') || '';
	if (!title) { $('#lk_img_answer_title').addClass('lk-input-error').focus(); showMsg(learnkitCourseQuizModal.i18n.pleaseEnterAnAnswer, 'error'); return; }
	$('#lk_img_answer_title').removeClass('lk-input-error');
	imageChoices.push({ title: title, image_id: imageId, image_url: imageUrl, correct: false });
	renderImageChoicesList();
	$('#lk_img_answer_title').val('');
	$('#lk_img_answer_id').val('');
	$('#lk-img-preview-zone').html('<span class="lk-upload-zone__icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg></span><span style="font-size:11px;color:#78829d;display:block;margin-top:4px;">Upload Image</span>');
});

function renderImageChoicesList() {
	var $list = $('#lk-img-choices-list').empty();
	imageChoices.forEach(function(choice, i){
		var thumb = choice.image_url
			? '<img src="'+ escHtml(choice.image_url) +'" style="width:40px;height:40px;object-fit:cover;border-radius:4px;">'
			: '<span style="width:40px;height:40px;background:#f3f4f6;border-radius:4px;display:inline-flex;align-items:center;justify-content:center;"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg></span>';
		var checked = choice.correct ? 'checked' : '';
		var $row = $('<div style="display:flex;align-items:center;gap:8px;padding:8px;border:1px solid #e2e2ef;border-radius:6px;background:#fafafa;">').html(
			thumb + '<span style="flex:1;font-size:13px;font-weight:500;">'+ escHtml(choice.title) +'</span>' +
			'<label style="display:flex;align-items:center;gap:4px;font-size:12px;color:#374151;cursor:pointer;">' +
				'<input type="radio" name="lk_img_correct" value="'+ i +'" '+ checked +'> ' + learnkitCourseQuizModal.i18n.correct +
			'</label>' +
			'<button type="button" class="lk-img-choice-delete" data-idx="'+ i +'" style="background:none;border:none;cursor:pointer;color:#ef4444;font-size:16px;padding:2px 6px;">&#215;</button>'
		);
		$list.append($row);
	});
}

$(document).on('change', 'input[name="lk_img_correct"]', function(){
	var idx = parseInt($(this).val());
	imageChoices.forEach(function(c, i){ c.correct = (i === idx); });
});
$(document).on('click', '.lk-img-choice-delete', function(){
	imageChoices.splice(parseInt($(this).data('idx')), 1);
	renderImageChoicesList();
});

function addDefaultChoices(isMulti) {
	var $list = $('#lk-choices-list');
	['Option 1', 'Option 2'].forEach(function(t){ appendChoice($list, t, isMulti); });
}

function appendChoice($list, text, isMulti) {
	var inputType = isMulti ? 'checkbox' : 'radio';
	var $row = $('<div class="lk-choice-row">').html(
		'<span class="lk-choice-drag">&#8942;&#8942;</span>' +
		'<input type="text" class="lk-choice-input lk-modal-input" value="'+ escHtml(text || '') +'" placeholder="' + learnkitCourseQuizModal.i18n.option + '">' +
		'<input type="'+ inputType +'" name="lk_correct" class="lk-choice-correct" title="' + learnkitCourseQuizModal.i18n.correctAnswer + '">' +
		'<button type="button" class="lk-choice-remove" title="Remove" style="background:none;border:none;cursor:pointer;font-size:18px;color:#9ca3af;padding:2px 6px;line-height:1;">&#215;</button>'
	);
	$list.append($row);
}

$(document).on('click','#lk-add-choice',function(){
	appendChoice($('#lk-choices-list'), '', $('#lk_question_type').val() === 'multiple_select');
});
$(document).on('click','.lk-choice-remove', function(){ $(this).closest('.lk-choice-row').remove(); });

// ── Add / Update Question ─────────────────────────────────────────────────────
$('#lk-add-question').on('click', function(){
	var title  = $.trim($('#lk_question_title').val());
	var type   = $('#lk_question_type').val();
	var points = parseFloat($('#lk_question_points').val()) || 1;

	if (!title) { $('#lk_question_title').addClass('lk-input-error').focus(); return; }
	$('#lk_question_title').removeClass('lk-input-error');

	if (type === 'mcq' || type === 'multiple_select') {
		var $rows = $('#lk-choices-list .lk-choice-row');
		if ($rows.length < 2) { showMsg(learnkitCourseQuizModal.i18n.pleaseAddAtLeast, 'error'); return; }
		var hasCorrect = false;
		$rows.each(function(){ if ($(this).find('.lk-choice-correct').is(':checked')) hasCorrect = true; });
		if (!hasCorrect) { showMsg(learnkitCourseQuizModal.i18n.pleaseSelectTheCorrect, 'error'); return; }
		var hasEmpty = false;
		$rows.each(function(){ if (!$.trim($(this).find('.lk-choice-input').val())) hasEmpty = true; });
		if (hasEmpty) { showMsg(learnkitCourseQuizModal.i18n.pleaseFillInAll, 'error'); return; }
	} else if (type === 'true_false') {
		if (!$('input[name="lk_tf"]:checked').length) { showMsg(learnkitCourseQuizModal.i18n.pleaseSelectTheCorrectAnswerTrue, 'error'); return; }
	} else if (type === 'fill_blank') {
		var fbAns = $.trim($('#lk_fb_answer').val());
		if (!fbAns) { $('#lk_fb_answer').addClass('lk-input-error').focus(); showMsg(learnkitCourseQuizModal.i18n.pleaseEnterTheAnswer, 'error'); return; }
		$('#lk_fb_answer').removeClass('lk-input-error');
	} else if (type === 'image_choice') {
		if (imageChoices.length < 2) { showMsg(learnkitCourseQuizModal.i18n.pleaseAddAtLeast2Image, 'error'); return; }
		if (!imageChoices.some(function(c){ return c.correct; })) { showMsg(learnkitCourseQuizModal.i18n.pleaseMarkTheCorrect, 'error'); return; }
	}

	var choices = buildChoicesPayload(type);
	var $btn = $(this).prop('disabled',true).text(learnkitCourseQuizModal.i18n.saving);

	$.post(ajaxUrl, {
		action:       'learnkit_quiz_modal_add_question',
		nonce:        nonce,
		quiz_id:      quizId,
		question_id:  currentQIdx >= 0 ? questions[currentQIdx].id : 0,
		title:        title,
		type:         type,
		points:       points,
		choices:      JSON.stringify(choices),
		explanation:  $('#lk_question_explanation').val(),
		required:     $('#lk_q_required').is(':checked') ? 1 : 0,
		randomize:    $('#lk_q_randomize').is(':checked') ? 1 : 0,
		display_pts:  $('#lk_q_display_points').is(':checked') ? 1 : 0,
		neg_marks:    $('#lk_q_negative_marks').val()
	}, function(resp){
		$btn.prop('disabled',false).text(learnkitCourseQuizModal.i18n.addQuestion);
		if (resp.success) {
			var qData = {
				id: resp.data.question_id, title: title, type: type, points: points, choices: choices,
				is_required:       $('#lk_q_required').is(':checked') ? 1 : 0,
				randomize_choices: $('#lk_q_randomize').is(':checked') ? 1 : 0,
				display_points:    $('#lk_q_display_points').is(':checked') ? 1 : 0
			};
			if (currentQIdx >= 0) { questions[currentQIdx] = qData; } else { questions.push(qData); }
			currentQIdx = -1;
			resetQuestionEditor();
			renderQuestionList();
		} else {
			showMsg(resp.data || learnkitCourseQuizModal.i18n.errorSavingQuestion, 'error');
		}
	});
});

function buildChoicesPayload(type) {
	var choices = [];
	if (type === 'mcq' || type === 'multiple_select') {
		$('#lk-choices-list .lk-choice-row').each(function(){
			choices.push({ text: $(this).find('.lk-choice-input').val(), correct: $(this).find('.lk-choice-correct').is(':checked') });
		});
	} else if (type === 'true_false') {
		choices = [
			{ text:'True',  correct: $('input[name="lk_tf"][value="true"]').is(':checked') },
			{ text:'False', correct: $('input[name="lk_tf"][value="false"]').is(':checked') }
		];
	} else if (type === 'fill_blank') {
		choices = [{ title: $.trim($('#lk_fb_title').val()), answer: $.trim($('#lk_fb_answer').val()) }];
	} else if (type === 'image_choice') {
		choices = imageChoices.map(function(c){ return { title: c.title, image_id: c.image_id, image_url: c.image_url, correct: c.correct }; });
	}
	return choices;
}

$('#lk-reset-question').on('click', resetQuestionEditor);

function resetQuestionEditor() {
	currentQIdx = -1;
	imageChoices = [];
	$('#lk_question_title').val('');
	$('#lk_question_type').val('mcq');
	$('#lk_question_points').val(1);
	$('#lk_q_required').prop('checked',false);
	$('#lk_q_randomize').prop('checked',false);
	$('#lk_q_display_points').prop('checked',true);
	$('#lk_q_negative_marks').val(0);
	$('#lk_question_description').val('');
	$('#lk_question_explanation').val('');
	$('#lk-add-question').text(learnkitCourseQuizModal.i18n.addQuestion);
	renderAnswerArea('mcq');
}

$('#lk-add-q-desc').on('click', function(){ $('#lk-q-desc-wrap').toggle(); });
$('#lk-add-q-expl').on('click', function(){ $('#lk-q-expl-wrap').toggle(); });
$('#lk-show-desc').on('click', function(){ $('#lk-desc-wrap').show(); $(this).hide(); });
$('#lk-hide-desc').on('click', function(){ $('#lk-desc-wrap').hide(); $('#lk-show-desc').show(); });

$(document).on('change','input[name="lk_s_feedback_mode"]',function(){
	$('.lk-quiz-feedback-option').removeClass('lk-quiz-feedback-option--selected');
	$(this).closest('.lk-quiz-feedback-option').addClass('lk-quiz-feedback-option--selected');
});
$(document).on('click','.lk-quiz-feedback-option',function(){
	$(this).find('input[type="radio"]').prop('checked',true).trigger('change');
});

function escHtml(str) { return $('<span>').text(str).html(); }

function showMsg(msg, type) {
	$('#lk-quiz-save-msg').removeClass('lk-msg-success lk-msg-error').addClass('lk-msg-'+type).text(msg).show();
	setTimeout(function(){ $('#lk-quiz-save-msg').hide(); }, 4000);
}

function resetAll() {
	$('#lk_quiz_title').val('');
	$('#lk_quiz_description').val('');
	$('#lk-desc-wrap').hide();
	$('#lk-show-desc').show();
	$('#lk-qlist-items').find('.lk-qlist-item').remove();
	$('#lk_s_hide_number').prop('checked', false);
	$('#lk_s_hide_timer').prop('checked', false);
	$('#lk_s_time_limit').val(0);
	$('#lk_s_time_unit').val('minutes');
	$('#lk_s_q_order').val('random');
	$('#lk_s_pass_pct').val(80);
	$('#lk_s_max_questions').val(0);
	$('input[name="lk_s_feedback_mode"][value="default"]').prop('checked', true).trigger('change');
	resetQuestionEditor();
	showStep(1);
	// Dim the Next/Save button until the user changes something in step 1
	if ( window.learnkitModalDirty ) {
		window.learnkitModalDirty( document.getElementById('lk-quiz-next'), document.getElementById('lk-qstep-1') );
	}
}

})(jQuery);
