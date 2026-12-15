/**
 * Quiz Builder — admin JS.
 * Handles: question add/edit/remove, drag-to-reorder, lesson loader, bank picker.
 *
 * @package LearnKit
 */
/* global learnkitQuizBuilderData, jQuery */
(function ($) {
	'use strict';

	// Only the builder screen provides the data object.
	if ( typeof learnkitQuizBuilderData === 'undefined' ) {
		return;
	}

	var quiz  = learnkitQuizBuilderData.quizId;
	var rest  = learnkitQuizBuilderData.restUrl;
	var nonce = learnkitQuizBuilderData.nonce;

	var TYPES = {
		mcq:             'MCQ (Single Choice)',
		multiple_select: 'Multiple Select',
		true_false:      'True / False',
		fill_blank:      'Fill in the Blank',
		image_choice:    'Image Choice',
		ordering:        'Ordering',
		matching:        'Matching',
		hotspot:         'Hotspot',
	};

	// ── Helpers ──────────────────────────────────────────────────────────────

	// args: query arguments, joined by learnkitRestUrl() ("?" or "&": rest is
	// "…/wp-json/learnkit/v1" or "…/?rest_route=/learnkit/v1" with plain permalinks).
	function apiRequest(method, path, data, args) {
		return $.ajax({
			url:    window.learnkitRestUrl(rest + path, args),
			method: method,
			data:   JSON.stringify(data),
			contentType: 'application/json',
			beforeSend: function (xhr) {
				xhr.setRequestHeader('X-WP-Nonce', nonce);
			},
		});
	}

	function notify(msg, type) {
		type = type || 'success';
		var $n = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + msg + '</p></div>');
		$('.wrap.learnkit-page').prepend($n);
		setTimeout(function () { $n.fadeOut(400, function () { $n.remove(); }); }, 4000);
	}

	// ── Question list rendering ───────────────────────────────────────────────

	function buildQuestionRow(q) {
		var typeLabel = TYPES[q.type] || q.type;
		var pts = parseFloat(q.quiz_points || q.points || 1).toFixed(1);
		var topic = q.topic_tag ? ' · ' + q.topic_tag : '';
		return $(
			'<div class="lk-question-row" data-question-id="' + q.id + '" ' +
			'style="display:flex;align-items:flex-start;gap:10px;padding:14px 20px;border-bottom:1px solid var(--lk-border);">' +
			'<span class="dashicons dashicons-move lk-drag-handle" style="color:var(--lk-text-muted);cursor:grab;margin-top:2px;"></span>' +
			'<div style="flex:1;min-width:0;">' +
				'<div style="font-size:13px;font-weight:600;color:var(--lk-text);margin-bottom:2px;">' + $('<div>').text(q.question_text || '(no text)').html() + '</div>' +
				'<div style="font-size:12px;color:var(--lk-text-muted);">' + typeLabel + ' · ' + pts + ' pts' + topic + '</div>' +
			'</div>' +
			'<button type="button" class="lk-btn lk-btn-sm lk-btn-ghost lk-edit-question" data-id="' + q.id + '">Edit</button>' +
			'<button type="button" class="lk-btn lk-btn-sm lk-btn-ghost lk-remove-question" data-id="' + q.id + '" style="color:#ef4444;" title="Remove from quiz">×</button>' +
			'</div>'
		);
	}

	function reloadQuestions() {
		if (!quiz) return;
		apiRequest('GET', '/quizzes/' + quiz + '/questions').done(function (rows) {
			var $list = $('#lk-question-list');
			$list.empty();
			if (rows.length) {
				$.each(rows, function (i, q) { $list.append(buildQuestionRow(q)); });
				$('#lk-no-questions').remove();
			} else {
				$list.html('<div id="lk-no-questions" style="padding:32px;text-align:center;color:var(--lk-text-muted);font-size:13px;">No questions yet. Add a new question or pick from the bank.</div>');
			}
			$('#lk-quiz-questions-card .lk-card-head h3').html(
				'Questions <span style="font-weight:400;font-size:13px;color:var(--lk-text-muted);">(' + rows.length + ')</span>'
			);
		});
	}

	// ── Question editor modal ────────────────────────────────────────────────

	function buildChoicesHtml(type, choices) {
		choices = choices || [];
		if (!choices.length) {
			if (type === 'true_false') {
				choices = [{ text: 'True', is_correct: true }, { text: 'False', is_correct: false }];
			} else {
				choices = [{ text: '', is_correct: false }, { text: '', is_correct: false }];
			}
		}

		if (type === 'hotspot') {
			return '<p style="font-size:13px;color:var(--lk-text-muted);">No choices needed for this type.</p>';
		}

		var html = '<div id="lk-choices-list">';

		if (type === 'fill_blank') {
			$.each(choices, function (i, c) {
				html += '<div class="lk-choice-row" style="display:flex;gap:8px;margin-bottom:8px;">' +
					'<input type="text" class="lk-input lk-choice-answer" value="' + ($('<div>').text(c.answer || '').html()) + '" placeholder="Expected answer for blank ' + (i + 1) + '…" style="flex:1;">' +
					'<button type="button" class="lk-btn lk-btn-sm lk-remove-choice" style="color:#ef4444;">×</button></div>';
			});
		} else {
			var isMulti = (type === 'multiple_select');
			var inputType = isMulti ? 'checkbox' : 'radio';
			$.each(choices, function (i, c) {
				html += '<div class="lk-choice-row" style="display:flex;gap:8px;margin-bottom:8px;align-items:center;">' +
					'<input type="' + inputType + '" name="lk_correct_choice" class="lk-choice-correct" value="' + i + '" ' + (c.is_correct ? 'checked' : '') + ' title="Mark as correct">' +
					'<input type="text" class="lk-input lk-choice-text" value="' + ($('<div>').text(c.text || '').html()) + '" placeholder="Choice…" style="flex:1;">' +
					'<button type="button" class="lk-btn lk-btn-sm lk-remove-choice" style="color:#ef4444;">×</button></div>';
			});
		}

		html += '</div>';

		var canAdd = !['true_false'].includes(type);
		if (canAdd) {
			html += '<button type="button" id="lk-add-choice" class="lk-btn lk-btn-sm" style="margin-top:4px;">+ Add Choice</button>';
		}
		return html;
	}

	function openQuestionModal(questionData) {
		questionData = questionData || {};
		var isNew = !questionData.id;
		$('#lk-modal-title').text(isNew ? 'Add Question' : 'Edit Question');

		var type = questionData.type || 'mcq';
		var choices = questionData.choices_data || (questionData.choices ? JSON.parse(questionData.choices) : null) || null;

		var typeOptions = '';
		$.each(TYPES, function (val, lbl) {
			typeOptions += '<option value="' + val + '"' + (val === type ? ' selected' : '') + '>' + lbl + '</option>';
		});

		var html =
			'<input type="hidden" id="lk-q-id" value="' + (questionData.id || '') + '">' +
			'<div class="lk-field" style="margin-bottom:14px;">' +
				'<label class="lk-label" style="display:block;margin-bottom:4px;">Question Type</label>' +
				'<select id="lk-q-type" class="lk-select">' + typeOptions + '</select>' +
			'</div>' +
			'<div class="lk-field" style="margin-bottom:14px;">' +
				'<label class="lk-label" style="display:block;margin-bottom:4px;">Question Text <span style="color:red;">*</span></label>' +
				'<textarea id="lk-q-text" class="lk-input" rows="3" placeholder="Enter your question…">' + $('<div>').text(questionData.question_text || '').html() + '</textarea>' +
			'</div>' +
			'<div class="lk-field" style="margin-bottom:14px;" id="lk-choices-wrap">' +
				'<label class="lk-label" style="display:block;margin-bottom:4px;">Answer Choices</label>' +
				buildChoicesHtml(type, choices) +
			'</div>' +
			'<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:14px;">' +
				'<div class="lk-field"><label class="lk-label" style="display:block;margin-bottom:4px;">Points</label>' +
					'<input type="number" id="lk-q-points" class="lk-input" value="' + (questionData.points || 1) + '" min="0" step="0.5"></div>' +
				'<div class="lk-field"><label class="lk-label" style="display:block;margin-bottom:4px;">Difficulty</label>' +
					'<select id="lk-q-difficulty" class="lk-select">' +
					['easy', 'medium', 'hard'].map(function (d) {
						return '<option value="' + d + '"' + (d === (questionData.difficulty || 'medium') ? ' selected' : '') + '>' + (d.charAt(0).toUpperCase() + d.slice(1)) + '</option>';
					}).join('') + '</select></div>' +
				'<div class="lk-field"><label class="lk-label" style="display:block;margin-bottom:4px;">Topic Tag</label>' +
					'<input type="text" id="lk-q-topic" class="lk-input" value="' + $('<div>').text(questionData.topic_tag || '').html() + '" placeholder="e.g. Chapter 1"></div>' +
			'</div>' +
			'<div class="lk-field" style="margin-bottom:16px;">' +
				'<label class="lk-label" style="display:block;margin-bottom:4px;">Explanation (shown after quiz)</label>' +
				'<textarea id="lk-q-explanation" class="lk-input" rows="2">' + $('<div>').text(questionData.explanation || '').html() + '</textarea>' +
			'</div>' +
			'<div style="display:flex;gap:10px;">' +
				'<button type="button" id="lk-save-question" class="lk-btn lk-btn-primary">Save Question</button>' +
				'<button type="button" id="lk-modal-close-btn" class="lk-btn">Cancel</button>' +
			'</div>';

		$('#lk-modal-body').html(html);
		$('#lk-question-modal').css('display', 'flex');

		// Type change → rebuild choices
		$('#lk-q-type').on('change', function () {
			var newType = $(this).val();
			$('#lk-choices-wrap .lk-label').next().remove();
			$('#lk-choices-wrap').append(buildChoicesHtml(newType, null));
		});

		// Add choice
		$(document).on('click', '#lk-add-choice', function () {
			var currentType = $('#lk-q-type').val();
			var $list = $('#lk-choices-list');
			var newRow;
			if (currentType === 'fill_blank') {
				newRow = '<div class="lk-choice-row" style="display:flex;gap:8px;margin-bottom:8px;"><input type="text" class="lk-input lk-choice-answer" placeholder="Expected answer…" style="flex:1;"><button type="button" class="lk-btn lk-btn-sm lk-remove-choice" style="color:#ef4444;">×</button></div>';
			} else {
				var isMulitple = currentType === 'multiple_select';
				newRow = '<div class="lk-choice-row" style="display:flex;gap:8px;margin-bottom:8px;align-items:center;"><input type="' + (isMulitple ? 'checkbox' : 'radio') + '" name="lk_correct_choice" class="lk-choice-correct"><input type="text" class="lk-input lk-choice-text" placeholder="Choice…" style="flex:1;"><button type="button" class="lk-btn lk-btn-sm lk-remove-choice" style="color:#ef4444;">×</button></div>';
			}
			$list.append(newRow);
		});

		// Remove choice
		$(document).on('click', '.lk-remove-choice', function () {
			$(this).closest('.lk-choice-row').remove();
		});

		// Save question
		$('#lk-save-question').off('click').on('click', function () {
			var qId     = parseInt($('#lk-q-id').val(), 10) || null;
			var qType   = $('#lk-q-type').val();
			var qText   = $('#lk-q-text').val().trim();
			var points  = parseFloat($('#lk-q-points').val()) || 1;
			var diff    = $('#lk-q-difficulty').val();
			var topic   = $('#lk-q-topic').val().trim();
			var expl    = $('#lk-q-explanation').val().trim();

			if (!qText) { if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'warning', title: 'Question text is required.' }); return; }

			// Build choices from DOM
			var choices = [];
			if (qType === 'fill_blank') {
				$('.lk-choice-answer').each(function () { choices.push({ answer: $(this).val().trim() }); });
			} else if (!['hotspot'].includes(qType)) {
				var isMulti = qType === 'multiple_select';
				$('.lk-choice-row').each(function () {
					var $row = $(this);
					choices.push({
						text: $row.find('.lk-choice-text').val().trim(),
						is_correct: isMulti ? $row.find('.lk-choice-correct').prop('checked') : $row.find('.lk-choice-correct').prop('checked'),
					});
				});
				// For radio: only the selected one is correct
				if (!isMulti) {
					var selectedIndex = $('input[name="lk_correct_choice"]:checked').closest('.lk-choice-row').index();
					choices.forEach(function (c, i) { c.is_correct = (i === selectedIndex); });
				}
			}

			var payload = {
				type: qType, question_text: qText, choices: choices.length ? choices : null,
				points: points, difficulty: diff, topic_tag: topic, explanation: expl,
			};

			var savePromise;
			if (qId) {
				savePromise = apiRequest('PUT', '/questions/' + qId, payload).then(function (saved) {
					// Update quiz-question points override if needed
					return apiRequest('DELETE', '/quizzes/' + quiz + '/questions/' + qId).then(function () {
						return apiRequest('POST', '/quizzes/' + quiz + '/questions', { question_id: qId, points: points });
					});
				});
			} else {
				// Create in bank then add to quiz
				savePromise = apiRequest('POST', '/questions', $.extend({ bank_id: 0 }, payload)).then(function (created) {
					return apiRequest('POST', '/quizzes/' + quiz + '/questions', { question_id: created.id, points: points });
				});
			}

			savePromise.done(function () {
				closeModal();
				reloadQuestions();
				notify('Question saved.');
			}).fail(function (xhr) {
				notify(xhr.responseJSON ? xhr.responseJSON.message : 'Error saving question.', 'error');
			});
		});
	}

	function closeModal() {
		$('#lk-question-modal').hide();
		$('#lk-modal-body').empty();
		$(document).off('click', '#lk-add-choice');
		$(document).off('click', '.lk-remove-choice');
	}

	// ── Bank picker modal ────────────────────────────────────────────────────

	function loadBankQuestions() {
		var bankId = $('#lk-bank-filter-bank').val();
		var type   = $('#lk-bank-filter-type').val();
		var search = $('#lk-bank-search').val();
		var args   = { per_page: 50, page: 1, bank_id: bankId, type: type, search: search };

		apiRequest('GET', '/questions', undefined, args).done(function (data) {
			var $list = $('#lk-bank-question-list');
			$list.empty();
			if (!data.questions || !data.questions.length) {
				$list.html('<div style="padding:20px;text-align:center;color:var(--lk-text-muted);font-size:13px;">No questions found.</div>');
				return;
			}
			$.each(data.questions, function (i, q) {
				var typeLabel = TYPES[q.type] || q.type;
				var $row = $(
					'<div style="display:flex;align-items:center;gap:10px;padding:12px 20px;border-bottom:1px solid var(--lk-border);">' +
					'<div style="flex:1;min-width:0;">' +
						'<div style="font-size:13px;font-weight:500;">' + $('<div>').text(q.question_text || '').html() + '</div>' +
						'<div style="font-size:12px;color:var(--lk-text-muted);">' + typeLabel + ' · ' + q.points + ' pts' + (q.topic_tag ? ' · ' + q.topic_tag : '') + '</div>' +
					'</div>' +
					'<button type="button" class="lk-btn lk-btn-primary lk-btn-sm lk-bank-add-q" data-id="' + q.id + '" data-pts="' + q.points + '">Add</button>' +
					'</div>'
				);
				$list.append($row);
			});
		});
	}

	// ── Remove question from quiz ────────────────────────────────────────────

	async function removeQuestion(questionId) {
		var ok = window.learnkitUI
			? await window.learnkitUI.confirm({ title: 'Remove question?', message: 'It will be removed from this quiz.', okLabel: 'Remove', danger: true })
			: window.confirm( 'Remove this question from the quiz?' );
		if ( ! ok ) return;
		apiRequest('DELETE', '/quizzes/' + quiz + '/questions/' + questionId).done(function () {
			$('.lk-question-row[data-question-id="' + questionId + '"]').remove();
			reloadQuestions();
			notify('Question removed.');
		});
	}

	// ── Drag & drop reorder ───────────────────────────────────────────────────

	function initSortable() {
		if (typeof $.fn.sortable === 'undefined') return;
		$('#lk-question-list').sortable({
			handle: '.lk-drag-handle',
			stop: function () {
				var ids = [];
				$('.lk-question-row').each(function () { ids.push(parseInt($(this).data('question-id'), 10)); });
				apiRequest('PUT', '/quizzes/' + quiz + '/questions/reorder', { question_ids: ids });
			},
		});
	}

	// ── Load lessons for selected course ────────────────────────────────────

	$('#lk-quiz-course-select').on('change', function () {
		var courseId = $(this).val();
		var $sel = $('#lk-quiz-lesson-select');
		$sel.html('<option value="0">Loading…</option>').prop('disabled', true);
		if (!courseId) {
			$sel.html('<option value="0">Course-level quiz</option>').prop('disabled', false);
			return;
		}
		$.post(ajaxurl, { action: 'learnkit_get_lessons_for_course', course_id: courseId, nonce: learnkitQuizBuilderData.lessonsNonce }, function (res) {
			$sel.html('<option value="0">Course-level quiz</option>').prop('disabled', false);
			if (res.success && res.data) {
				$.each(res.data, function (i, l) {
					$sel.append('<option value="' + l.id + '">' + $('<div>').text(l.title).html() + '</option>');
				});
			}
		});
	});

	// ── Event bindings ───────────────────────────────────────────────────────

	$(document).on('click', '#lk-add-new-question', function () {
		openQuestionModal();
	});

	$(document).on('click', '#lk-modal-close, #lk-modal-close-btn', function () {
		closeModal();
	});

	$(document).on('click', '.lk-edit-question', function () {
		var qId = parseInt($(this).data('id'), 10);
		apiRequest('GET', '/questions/' + qId).done(function (q) {
			if (q.choices) { try { q.choices_data = JSON.parse(q.choices); } catch(e) {} }
			openQuestionModal(q);
		});
	});

	$(document).on('click', '.lk-remove-question', function () {
		removeQuestion(parseInt($(this).data('id'), 10));
	});

	// Bank modal
	$(document).on('click', '#lk-add-from-bank', function () {
		$('#lk-bank-modal').css('display', 'flex');
		loadBankQuestions();
	});
	$(document).on('click', '#lk-bank-modal-close', function () {
		$('#lk-bank-modal').hide();
	});
	$(document).on('input', '#lk-bank-search', function () { clearTimeout(this._t); this._t = setTimeout(loadBankQuestions, 350); });
	$(document).on('change', '#lk-bank-filter-bank, #lk-bank-filter-type', loadBankQuestions);

	$(document).on('click', '.lk-bank-add-q', function () {
		var qId  = parseInt($(this).data('id'), 10);
		var pts  = parseFloat($(this).data('pts')) || 1;
		apiRequest('POST', '/quizzes/' + quiz + '/questions', { question_id: qId, points: pts })
			.done(function () {
				reloadQuestions();
				$('#lk-bank-modal').hide();
				notify('Question added to quiz.');
			}).fail(function (xhr) {
				notify(xhr.responseJSON ? xhr.responseJSON.message : 'Could not add question.', 'error');
			});
	});

	// Close modals on backdrop click
	$('#lk-question-modal, #lk-bank-modal').on('click', function (e) {
		if ($(e.target).is(this)) { $(this).hide(); closeModal(); }
	});

	initSortable();

})(jQuery);
