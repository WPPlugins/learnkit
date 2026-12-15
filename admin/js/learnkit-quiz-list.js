/**
 * LearnKit — Quizzes: create / edit quiz modal and questions.
 */
/* global learnkitQuizList */
(function($){
'use strict';

// ── State ────────────────────────────────────────────────────────────────────
var currentStep = 1;
var quizId      = 0;
var questions   = [];  // [{id, title, type, points}]
var currentQIdx = -1;  // index of question being edited
var mcImageFrame = null;

var nonce = learnkitQuizList.quizModalNonce;
var ajaxUrl = learnkitQuizList.ajaxUrl;

// ── Open / Close ─────────────────────────────────────────────────────────────
function openModal() {
	currentStep = 1; quizId = 0; questions = []; currentQIdx = -1;
	resetAll();
	$('#lk-quiz-modal-overlay').fadeIn(180);
	$('body').addClass('lk-modal-open');
	$('#lk_quiz_title').focus();
}
function closeModal() {
	$('#lk-quiz-modal-overlay').fadeOut(160);
	$('body').removeClass('lk-modal-open');
}

$(document).on('click','#lk-open-quiz-modal, #lk-open-quiz-modal-empty, #lk-add-first-question', openModal);
$(document).on('click','#lk-quiz-modal-close, #lk-quiz-cancel', closeModal);
$('#lk-quiz-modal-overlay').on('click', function(e){ if($(e.target).is(this)) closeModal(); });
$(document).on('keydown', function(e){ if(e.key==='Escape' && $('#lk-quiz-modal-overlay').is(':visible')) closeModal(); });

// Fullscreen
$('#lk-quiz-modal-fullscreen').on('click', function(){
	$('#lk-quiz-modal').toggleClass('lk-lesson-modal--fullscreen');
});

// ── Steps ────────────────────────────────────────────────────────────────────
function showStep(n) {
	currentStep = n;
	$('.lk-quiz-step-panel').hide();
	$('#lk-qstep-' + n).show();

	// Step indicators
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

	// Back button
	$('#lk-quiz-back').css('visibility', n > 1 ? 'visible' : 'hidden');

	// Next/Finish label
	if (n === 3) {
		$('#lk-quiz-next').text(learnkitQuizList.i18n.finish);
	} else {
		$('#lk-quiz-next').text(learnkitQuizList.i18n.saveContinue);
	}
}

$('#lk-quiz-back').on('click', function(){
	if (currentStep > 1) showStep(currentStep - 1);
});

// ── Next / Finish ─────────────────────────────────────────────────────────────
$('#lk-quiz-next').on('click', function(){
	if (currentStep === 1) saveStep1();
	else if (currentStep === 2) showStep(3);
	else if (currentStep === 3) saveStep3();
});

// ── STEP 1 Save ───────────────────────────────────────────────────────────────
function saveStep1() {
	var title = $.trim($('#lk_quiz_title').val());
	if (!title) {
		$('#lk_quiz_title').addClass('lk-input-error').focus();
		return;
	}
	$('#lk_quiz_title').removeClass('lk-input-error');

	var $btn = $('#lk-quiz-next').prop('disabled',true).text(learnkitQuizList.i18n.saving);

	$.post(ajaxUrl, {
		action:      'learnkit_quiz_modal_step1',
		nonce:       nonce,
		quiz_id:     quizId,
		title:       title,
		description: $('#lk_quiz_description').val()
	}, function(resp){
		$btn.prop('disabled',false).text(learnkitQuizList.i18n.saveContinue);
		if (resp.success) {
			quizId = resp.data.quiz_id;
			showStep(2);
			renderQuestionList();
		} else {
			showMsg(resp.data || learnkitQuizList.i18n.error, 'error');
		}
	}).fail(function(){ $btn.prop('disabled',false); });
}

// ── STEP 3 Save (Finish) ──────────────────────────────────────────────────────
function saveStep3() {
	var timeVal  = parseInt($('#lk_s_time_limit').val()) || 0;
	var timeUnit = $('#lk_s_time_unit').val();
	var timeSecs = timeUnit === 'hours' ? timeVal * 3600 : timeVal * 60;

	var $btn = $('#lk-quiz-next').prop('disabled',true).text(learnkitQuizList.i18n.saving);

	$.post(ajaxUrl, {
		action:           'learnkit_quiz_modal_step3',
		nonce:            nonce,
		quiz_id:          quizId,
		time_limit:       timeSecs,
		shuffle_questions:$('#lk_s_q_order').val() === 'random' ? 1 : 0,
		pass_percent:     $('#lk_s_pass_pct').val(),
		review_mode:      $('input[name="lk_s_feedback_mode"]:checked').val() === 'retry' ? 1 : 0,
		hide_number:      $('#lk_s_hide_number').is(':checked') ? 1 : 0,
		hide_timer:       $('#lk_s_hide_timer').is(':checked') ? 1 : 0,
		max_questions:    $('#lk_s_max_questions').val()
	}, function(resp){
		$btn.prop('disabled',false);
		if (resp.success) {
			var d = resp.data;
			// Update existing row title if editing, otherwise append new row
			var $existingRow = $('[data-quiz-id="'+ d.quiz_id +'"]').closest('tr');
			if ($existingRow.length) {
				$existingRow.find('.lk-cell-title a').text(d.title);
				$existingRow.find('td:nth-child(3)').text(d.question_count || 0);
			} else {
				appendQuizRow(d);
			}
			showMsg(learnkitQuizList.i18n.quizSavedSuccessfully, 'success');
			setTimeout(closeModal, 1200);
		} else {
			$btn.text(learnkitQuizList.i18n.finish);
			showMsg(resp.data || learnkitQuizList.i18n.error, 'error');
		}
	}).fail(function(){ $btn.prop('disabled',false).text(learnkitQuizList.i18n.finish); });
}

// ── Question List ─────────────────────────────────────────────────────────────
function renderQuestionList() {
	var $items = $('#lk-qlist-items');
	$('#lk-qlist-empty').toggle(questions.length === 0);

	// Remove all existing question items
	$items.find('.lk-qlist-item').remove();

	questions.forEach(function(q, idx){
		var typeLabels = learnkitQuizList.qTypes;
		var $item = $('<div class="lk-qlist-item" data-idx="'+ idx +'">')
			.html('<span class="lk-qlist-drag">&#8942;&#8942;</span><span class="lk-qlist-num">'+ (idx+1) +'. </span><span class="lk-qlist-title">'+ escHtml(q.title || '('+typeLabels[q.type]+')') +'</span>'+
				'<button class="lk-qlist-dots" type="button">•••</button>'+
				'<div class="lk-qlist-dots-menu" style="display:none;">'+
					'<a href="#" class="lk-qlist-edit">&#9998; ' + learnkitQuizList.i18n.edit + '</a>'+
					'<a href="#" class="lk-qlist-delete lk-menu-danger">&#128465; ' + learnkitQuizList.i18n.delete + '</a>'+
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
	$('#lk_question_type').val(q.type).trigger('change'); // renders empty answer area
	$('#lk_question_points').val(q.points);
	$('#lk_q_required').prop('checked',      q.is_required       ? true : false);
	$('#lk_q_randomize').prop('checked',     q.randomize_choices ? true : false);
	$('#lk_q_display_points').prop('checked', q.display_points !== undefined ? !!q.display_points : true);
	$('#lk-add-question').text(learnkitQuizList.i18n.updateQuestion);
	// Restore saved choices into the answer area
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
				'<input type="text" class="lk-choice-input lk-modal-input" value="' + escHtml(c.text || '') + '" placeholder="' + learnkitQuizList.i18n.option + '">' +
				'<input type="' + inputType + '" name="lk_correct" class="lk-choice-correct" title="' + learnkitQuizList.i18n.correctAnswer + '"' + (c.correct ? ' checked' : '') + '>' +
				'<button type="button" class="lk-choice-remove" title="Remove"><span class="lk-dots-btn" style="background:none;border:none;cursor:pointer;font-size:16px;color:#9ca3af;padding:2px 4px;">•••</span></button>'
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

// Tracks saved image choices: [{title, image_id, image_url}]
var imageChoices = [];

function renderAnswerArea(type) {
	var $area = $('#lk-answer-area').empty();
	imageChoices = [];

	if (type === 'mcq' || type === 'multiple_select') {
		var isMulti = type === 'multiple_select';
		var hint = isMulti
			? '<p class="lk-qeditor-hint">' + learnkitQuizList.i18n.selectOrAddAn + '</p>'
			: '<p class="lk-qeditor-hint">' + learnkitQuizList.i18n.selectOrAddAn + '</p>';
		$area.html(hint + '<div id="lk-choices-list" class="lk-choices-list"></div>' +
			'<button type="button" class="lk-btn lk-btn-outline" id="lk-add-choice" style="width:100%;margin-top:8px;">+ ' + learnkitQuizList.i18n.addAnOption + '</button>');
		addDefaultChoices(isMulti);

	} else if (type === 'true_false') {
		$area.html('<p class="lk-qeditor-hint">' + learnkitQuizList.i18n.selectOrAddAn + '</p>' +
			'<div class="lk-choices-list">' +
				'<div class="lk-choice-row"><span class="lk-choice-drag">&#8942;&#8942;</span><span class="lk-choice-text">True</span><input type="radio" name="lk_tf" value="true" class="lk-choice-correct"></div>' +
				'<div class="lk-choice-row"><span class="lk-choice-drag">&#8942;&#8942;</span><span class="lk-choice-text">False</span><input type="radio" name="lk_tf" value="false" class="lk-choice-correct"></div>' +
			'</div>');

	} else if (type === 'fill_blank') {
		$area.html('<p class="lk-qeditor-hint">' + learnkitQuizList.i18n.inputOptionsForThis + '</p>' +
			'<label class="lk-modal-label">' + learnkitQuizList.i18n.answerTitle + '</label>' +
			'<input type="text" class="lk-modal-input" id="lk_fb_title" placeholder="">' +
			'<p style="font-size:11px;color:#78829d;margin:6px 0;">' + learnkitQuizList.i18n.useTheDashVariable + '</p>' +
			'<label class="lk-modal-label" style="margin-top:10px;">' + learnkitQuizList.i18n.answer + ' <span style="color:#ef4444;">*</span></label>' +
			'<input type="text" class="lk-modal-input" id="lk_fb_answer" placeholder="' + learnkitQuizList.i18n.eGAppleBanana + '">' +
			'<p style="font-size:11px;color:#78829d;margin:6px 0;">' + learnkitQuizList.i18n.oneAnswerPerDash + '</p>' +
			'<button type="button" class="lk-btn lk-btn-outline" id="lk-fb-save-answer" style="width:100%;margin-top:8px;">' + learnkitQuizList.i18n.saveAndUpdateAnswer + '</button>' +
			'<div id="lk-fb-saved-msg" style="display:none;color:#16a34a;font-size:12px;font-weight:600;margin-top:6px;text-align:center;">✓ ' + learnkitQuizList.i18n.answerSaved + '</div>');

	} else if (type === 'image_choice') {
		$area.html(
			'<p class="lk-qeditor-hint">' + learnkitQuizList.i18n.addImageChoicesBelow + '</p>' +
			// Saved choices list
			'<div id="lk-img-choices-list" style="display:flex;flex-direction:column;gap:8px;margin-bottom:10px;"></div>' +
			// Entry form for a new image choice
			'<div class="lk-img-choice-entry" style="border:1px solid #e2e2ef;border-radius:8px;padding:12px;">' +
				'<label class="lk-modal-label">' + learnkitQuizList.i18n.answerTitle + ' <span style="color:#ef4444;">*</span></label>' +
				'<input type="text" class="lk-modal-input" id="lk_img_answer_title" placeholder="' + learnkitQuizList.i18n.enterAnswerText + '">' +
				'<p style="font-size:11px;color:#78829d;margin:6px 0 10px;">' + learnkitQuizList.i18n.theAnswersThatStudents + '</p>' +
				'<div class="lk-img-upload-row">' +
					'<div id="lk-img-preview-zone" class="lk-upload-zone" style="width:120px;min-height:80px;padding:12px;text-align:center;cursor:pointer;" title="' + learnkitQuizList.i18n.clickToUpload + '">' +
						'<span class="lk-upload-zone__icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg></span>' +
						'<span style="font-size:11px;color:#78829d;display:block;margin-top:4px;">Upload Image</span>' +
					'</div>' +
					'<div>' +
						'<p style="font-size:12px;color:#374151;font-weight:600;margin:0 0 4px;">' + learnkitQuizList.i18n.uploadImage + '</p>' +
						'<p style="font-size:11px;color:#78829d;margin:0 0 8px;">' + learnkitQuizList.i18n.fileSupportJpgJpeg + '<br>' + learnkitQuizList.i18n.recommendedSize700430 + '</p>' +
						'<button type="button" class="lk-btn lk-btn-outline lk-btn-sm" id="lk-upload-img-answer"><span class="dashicons dashicons-upload" style="font-size:14px;width:14px;height:14px;vertical-align:middle;margin-right:4px;"></span>' + learnkitQuizList.i18n.upload + '</button>' +
						'<input type="hidden" id="lk_img_answer_id" value="">' +
					'</div>' +
				'</div>' +
				'<button type="button" class="lk-btn lk-btn-outline" id="lk-img-save-answer" style="width:100%;margin-top:10px;">' + learnkitQuizList.i18n.saveAndUpdateAnswer + '</button>' +
			'</div>' +
			// Display format radios
			( '<div style="margin-top:12px;"><p style="font-size:12px;color:#374151;margin:0 0 6px;font-weight:500;">' + learnkitQuizList.i18n.displayFormatForAnswer + '</p>' ) +
				'<label style="margin-right:12px;font-size:12px;"><input type="radio" name="lk_img_display" value="text" checked> ' + learnkitQuizList.i18n.onlyText + '</label>' +
				'<label style="margin-right:12px;font-size:12px;"><input type="radio" name="lk_img_display" value="image"> ' + learnkitQuizList.i18n.onlyImage + '</label>' +
				'<label style="font-size:12px;"><input type="radio" name="lk_img_display" value="both"> ' + learnkitQuizList.i18n.textImageBoth + '</label>' +
			'</div>'
		);

	}
}

// ── Image choice upload (bound once, uses delegation) ────────────────────────
var imgAnswerFrame = null;

$(document).on('click', '#lk-upload-img-answer, #lk-img-preview-zone', function(e){
	e.preventDefault();
	if (!imgAnswerFrame) {
		imgAnswerFrame = wp.media({
			title:    learnkitQuizList.i18n.selectImage,
			button:   { text: learnkitQuizList.i18n.useImage },
			multiple: false,
			library:  { type: 'image' }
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

// ── "Save And Update Answer" — Fill Blank ─────────────────────────────────────
$(document).on('click', '#lk-fb-save-answer', function(){
	var ans = $.trim($('#lk_fb_answer').val());
	if (!ans) {
		$('#lk_fb_answer').addClass('lk-input-error').focus();
		return;
	}
	$('#lk_fb_answer').removeClass('lk-input-error');
	$('#lk-fb-saved-msg').show();
	setTimeout(function(){ $('#lk-fb-saved-msg').hide(); }, 2500);
});

// ── "Save And Update Answer" — Image Choice ───────────────────────────────────
$(document).on('click', '#lk-img-save-answer', function(){
	var title    = $.trim($('#lk_img_answer_title').val());
	var imageId  = $('#lk_img_answer_id').val();
	var imageUrl = $('#lk-img-preview-zone img').attr('src') || '';

	if (!title) {
		$('#lk_img_answer_title').addClass('lk-input-error').focus();
		showMsg(learnkitQuizList.i18n.pleaseEnterAnAnswer, 'error');
		return;
	}
	$('#lk_img_answer_title').removeClass('lk-input-error');

	// Add to imageChoices array
	var idx = imageChoices.length;
	imageChoices.push({ title: title, image_id: imageId, image_url: imageUrl, correct: false });

	// Render saved choices list
	renderImageChoicesList();

	// Reset entry form for next choice
	$('#lk_img_answer_title').val('');
	$('#lk_img_answer_id').val('');
	$('#lk-img-preview-zone').html('<span class="lk-upload-zone__icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg></span><span style="font-size:11px;color:#78829d;display:block;margin-top:4px;">Upload Image</span>');
});

// Render the list of saved image choices
function renderImageChoicesList() {
	var $list = $('#lk-img-choices-list').empty();
	imageChoices.forEach(function(choice, i){
		var thumb = choice.image_url
			? '<img src="'+ escHtml(choice.image_url) +'" style="width:40px;height:40px;object-fit:cover;border-radius:4px;">'
			: '<span style="width:40px;height:40px;background:#f3f4f6;border-radius:4px;display:inline-flex;align-items:center;justify-content:center;"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg></span>';
		var checked = choice.correct ? 'checked' : '';
		var $row = $('<div style="display:flex;align-items:center;gap:8px;padding:8px;border:1px solid #e2e2ef;border-radius:6px;background:#fafafa;">').html(
			thumb +
			'<span style="flex:1;font-size:13px;font-weight:500;">'+ escHtml(choice.title) +'</span>' +
			'<label style="display:flex;align-items:center;gap:4px;font-size:12px;color:#374151;cursor:pointer;">' +
				'<input type="radio" name="lk_img_correct" value="'+ i +'" '+ checked +'> ' + learnkitQuizList.i18n.correct +
			'</label>' +
			'<button type="button" class="lk-img-choice-delete" data-idx="'+ i +'" style="background:none;border:none;cursor:pointer;color:#ef4444;font-size:16px;padding:2px 6px;" title="Remove">&#215;</button>'
		);
		$list.append($row);
	});
}

// Mark correct image choice
$(document).on('change', 'input[name="lk_img_correct"]', function(){
	var idx = parseInt($(this).val());
	imageChoices.forEach(function(c, i){ c.correct = (i === idx); });
});

// Delete image choice
$(document).on('click', '.lk-img-choice-delete', function(){
	var idx = parseInt($(this).data('idx'));
	imageChoices.splice(idx, 1);
	renderImageChoicesList();
});

function addDefaultChoices(isMulti) {
	var $list = $('#lk-choices-list');
	['Option 1', 'Option 2'].forEach(function(t){
		appendChoice($list, t, isMulti);
	});
}

function appendChoice($list, text, isMulti) {
	var inputType = isMulti ? 'checkbox' : 'radio';
	var $row = $('<div class="lk-choice-row">').html(
		'<span class="lk-choice-drag">&#8942;&#8942;</span>' +
		'<input type="text" class="lk-choice-input lk-modal-input" value="'+ escHtml(text || '') +'" placeholder="' + learnkitQuizList.i18n.option + '">' +
		'<input type="'+ inputType +'" name="lk_correct" class="lk-choice-correct" title="' + learnkitQuizList.i18n.correctAnswer + '">' +
		'<button type="button" class="lk-choice-remove" title="Remove">&#8942;&#8942;' +
		'<span class="lk-dots-btn" style="background:none;border:none;cursor:pointer;font-size:16px;color:#9ca3af;padding:2px 4px;">•••</span>' +
		'</button>'
	);
	$list.append($row);
}

$(document).on('click','#lk-add-choice',function(){
	var type = $('#lk_question_type').val();
	appendChoice($('#lk-choices-list'), '', type === 'multiple_select');
});

$(document).on('click','.lk-choice-remove', function(){ $(this).closest('.lk-choice-row').remove(); });

// ── Add / Update Question ─────────────────────────────────────────────────────
$('#lk-add-question').on('click', function(){
	var title = $.trim($('#lk_question_title').val());
	var type  = $('#lk_question_type').val();
	var points= parseFloat($('#lk_question_points').val()) || 1;

	if (!title) { $('#lk_question_title').addClass('lk-input-error').focus(); return; }
	$('#lk_question_title').removeClass('lk-input-error');

	// ── Validate answers by type ──
	if (type === 'mcq' || type === 'multiple_select') {
		var $rows = $('#lk-choices-list .lk-choice-row');
		if ($rows.length < 2) {
			showMsg(learnkitQuizList.i18n.pleaseAddAtLeast, 'error');
			return;
		}
		var hasCorrect = false;
		$rows.each(function(){ if ($(this).find('.lk-choice-correct').is(':checked')) hasCorrect = true; });
		if (!hasCorrect) {
			showMsg(learnkitQuizList.i18n.pleaseSelectTheCorrect, 'error');
			return;
		}
		// Validate option texts not empty
		var hasEmpty = false;
		$rows.each(function(){ if (!$.trim($(this).find('.lk-choice-input').val())) hasEmpty = true; });
		if (hasEmpty) {
			showMsg(learnkitQuizList.i18n.pleaseFillInAll, 'error');
			return;
		}
	} else if (type === 'true_false') {
		if (!$('input[name="lk_tf"]:checked').length) {
			showMsg(learnkitQuizList.i18n.pleaseSelectTheCorrectAnswerTrue, 'error');
			return;
		}
	} else if (type === 'fill_blank') {
		var fbAns = $.trim($('#lk_fb_answer').val());
		if (!fbAns) {
			$('#lk_fb_answer').addClass('lk-input-error').focus();
			showMsg(learnkitQuizList.i18n.pleaseEnterTheAnswer, 'error');
			return;
		}
		$('#lk_fb_answer').removeClass('lk-input-error');
	} else if (type === 'image_choice') {
		if (imageChoices.length < 2) {
			showMsg(learnkitQuizList.i18n.pleaseAddAtLeast2Image, 'error');
			return;
		}
		var imgCorrect = imageChoices.some(function(c){ return c.correct; });
		if (!imgCorrect) {
			showMsg(learnkitQuizList.i18n.pleaseMarkTheCorrect, 'error');
			return;
		}
	}

	// Build choices payload
	var choices = buildChoicesPayload(type);

	var $btn = $(this).prop('disabled',true).text(learnkitQuizList.i18n.saving);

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
		$btn.prop('disabled',false).text(learnkitQuizList.i18n.addQuestion);
		if (resp.success) {
			var qData = {
				id: resp.data.question_id, title: title, type: type, points: points, choices: choices,
				is_required:       $('#lk_q_required').is(':checked') ? 1 : 0,
				randomize_choices: $('#lk_q_randomize').is(':checked') ? 1 : 0,
				display_points:    $('#lk_q_display_points').is(':checked') ? 1 : 0
			};
			if (currentQIdx >= 0) {
				questions[currentQIdx] = qData;
			} else {
				questions.push(qData);
			}
			currentQIdx = -1;
			resetQuestionEditor();
			renderQuestionList();
		} else {
			alert(resp.data || learnkitQuizList.i18n.errorSavingQuestion);
		}
	});
});

function buildChoicesPayload(type) {
	var choices = [];
	if (type === 'mcq' || type === 'multiple_select') {
		$('#lk-choices-list .lk-choice-row').each(function(){
			choices.push({
				text:    $(this).find('.lk-choice-input').val(),
				correct: $(this).find('.lk-choice-correct').is(':checked')
			});
		});
	} else if (type === 'true_false') {
		choices = [
			{ text:'True',  correct: $('input[name="lk_tf"][value="true"]').is(':checked')  },
			{ text:'False', correct: $('input[name="lk_tf"][value="false"]').is(':checked') }
		];
	} else if (type === 'fill_blank') {
		choices = [{ title: $.trim($('#lk_fb_title').val()), answer: $.trim($('#lk_fb_answer').val()) }];
	} else if (type === 'image_choice') {
		// Use the accumulated imageChoices array
		choices = imageChoices.map(function(c){
			return { title: c.title, image_id: c.image_id, image_url: c.image_url, correct: c.correct };
		});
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
	$('#lk-add-question').text(learnkitQuizList.i18n.addQuestion);
	renderAnswerArea('mcq');
}

// Description / Explanation toggles
$('#lk-add-q-desc').on('click', function(){ $('#lk-q-desc-wrap').toggle(); });
$('#lk-add-q-expl').on('click', function(){ $('#lk-q-expl-wrap').toggle(); });

// Step 1 description toggle
$('#lk-show-desc').on('click', function(){ $('#lk-desc-wrap').show(); $(this).hide(); });
$('#lk-hide-desc').on('click', function(){ $('#lk-desc-wrap').hide(); $('#lk-show-desc').show(); });

// Feedback mode selection
$(document).on('change','input[name="lk_s_feedback_mode"]',function(){
	$('.lk-quiz-feedback-option').removeClass('lk-quiz-feedback-option--selected');
	$(this).closest('.lk-quiz-feedback-option').addClass('lk-quiz-feedback-option--selected');
});
$(document).on('click','.lk-quiz-feedback-option',function(){
	$(this).find('input[type="radio"]').prop('checked',true).trigger('change');
});

// ── Helpers ───────────────────────────────────────────────────────────────────
function escHtml(str) {
	return $('<span>').text(str).html();
}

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
	resetQuestionEditor();
	showStep(1);
}

function appendQuizRow(data) {
	var $empty = $('#lk-quiz-table .lk-empty-table');
	if ($empty.length) $empty.remove();
	var delNonce = data.del_nonce || '';
	var delUrl   = learnkitQuizList.quizzesDeleteUrl + data.quiz_id + '&_wpnonce=' + delNonce;
	var gradeUrl = learnkitQuizList.quizzesManualGradingUrl + data.quiz_id;
	var qid      = data.quiz_id;
	var row = '<tr data-type="quiz">' +
		'<td><input type="checkbox" class="lk-row-check" value="'+ qid +'"></td>' +
		'<td class="lk-cell-title"><a href="#" class="lk-quiz-edit-modal" data-quiz-id="'+ qid +'">'+ escHtml(data.title) +'</a></td>' +
		'<td style="font-size:13px;font-weight:600;">'+ (data.question_count||0) +'</td>' +
		'<td style="color:var(--lk-text-muted,#6b7280);font-size:12px;">'+ escHtml(data.date) +'</td>' +
		'<td style="font-size:13px;">'+ escHtml(data.author) +'</td>' +
		'<td><button class="lk-status-pill lk-status-pill--published" type="button">Published <span class="lk-caret">&#9662;</span></button></td>' +
		'<td><div class="lk-action-cell">' +
			'<a href="#" class="lk-action-icon-btn lk-quiz-edit-modal" data-quiz-id="'+ qid +'" title="' + learnkitQuizList.i18n.edit + '"><span class="dashicons dashicons-edit"></span></a>' +
			'<div class="lk-dots-wrap">' +
				'<button type="button" class="lk-dots-btn">•••</button>' +
				'<div class="lk-dots-menu">' +
					'<a href="#" class="lk-quiz-edit-modal" data-quiz-id="'+ qid +'"><span class="dashicons dashicons-edit"></span>' + learnkitQuizList.i18n.edit + '</a>' +
					'<a href="'+ gradeUrl +'"><span class="dashicons dashicons-welcome-write-blog"></span>' + learnkitQuizList.i18n.manualGrading + '</a>' +
					'<hr>' +
					'<a href="'+ delUrl +'" class="lk-menu-danger lk-confirm-delete"><span class="dashicons dashicons-trash"></span>' + learnkitQuizList.i18n.trash + '</a>' +
				'</div>' +
			'</div>' +
		'</div></td>' +
	'</tr>';
	$('#lk-quiz-tbody').prepend(row);
}

// ── Open modal for editing existing quiz ────────────────────────────────────
$(document).on('click', '.lk-quiz-edit-modal', function(e) {
	e.preventDefault();
	var qid = $(this).data('quiz-id');
	if (!qid) return;

	// Show modal in loading state
	currentStep = 1; quizId = 0; questions = []; currentQIdx = -1;
	resetAll();
	$('#lk-quiz-modal-overlay').fadeIn(180);
	$('body').addClass('lk-modal-open');
	$('#lk_quiz_title').val(learnkitQuizList.i18n.loading).prop('disabled', true);
	$('#lk-quiz-next').prop('disabled', true);

	$.post(ajaxUrl, {
		action:   'learnkit_quiz_modal_load',
		nonce:    nonce,
		quiz_id:  qid
	}, function(resp) {
		$('#lk_quiz_title').prop('disabled', false);
		$('#lk-quiz-next').prop('disabled', false);
		if (!resp.success) { closeModal(); alert(resp.data || learnkitQuizList.i18n.errorLoadingQuiz); return; }

		var d = resp.data;
		quizId    = d.quiz_id;
		questions = d.questions || [];

		// Step 1 — title & description
		$('#lk_quiz_title').val(d.title || '');
		if (d.description) {
			$('#lk_quiz_description').val(d.description);
			$('#lk-desc-wrap').show();
			$('#lk-show-desc').hide();
		}

		// Step 3 — settings (pre-fill so they survive clicking back/next)
		var timeMins = d.time_limit ? Math.round(d.time_limit / 60) : 0;
		$('#lk_s_time_limit').val(timeMins);
		$('#lk_s_pass_pct').val(d.pass_percent || 80);
		$('#lk_s_q_order').val(d.shuffle_questions ? 'random' : 'sequential');
		$('#lk_s_hide_number').prop('checked', !!d.hide_number);
		$('#lk_s_hide_timer').prop('checked', !!d.hide_timer);
		$('#lk_s_max_questions').val(d.max_questions || 0);

		// Render question list so Step 2 shows them
		renderQuestionList();

		// Open at step 2 so user lands on the questions view
		showStep(2);
		$('#lk_quiz_title').focus();
	});
});

// Init answer area on page ready
renderAnswerArea('mcq');

}(jQuery));
