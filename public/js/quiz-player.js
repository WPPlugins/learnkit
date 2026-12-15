/**
 * Quiz Player — frontend JS.
 * Handles: start/resume attempt, render questions, save answers, submit, timer.
 *
 * @package LearnKit
 */
/* global jQuery */
(function ($) {
	'use strict';

	// ── State ─────────────────────────────────────────────────────────────────
	var state = {
		attemptId:  null,
		quizId:     null,
		questions:  [],
		current:    0,
		answers:    {},   // { questionId: value }
		timerSecs:  0,
		timerInt:   null,
		nonce:      null,
		rest:       null,
	};

	var LETTER = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];

	// ── API ──────────────────────────────────────────────────────────────────

	// args: query arguments, joined by learnkitRestUrl() ("?" or "&": state.rest is
	// "…/wp-json/learnkit/v1" or "…/?rest_route=/learnkit/v1" with plain permalinks).
	function api(method, path, data, args) {
		return $.ajax({
			url:         window.learnkitRestUrl(state.rest + path, args),
			method:      method,
			data:        data ? JSON.stringify(data) : undefined,
			contentType: 'application/json',
			beforeSend:  function (xhr) { xhr.setRequestHeader('X-WP-Nonce', state.nonce); },
		});
	}

	// ── Timer ────────────────────────────────────────────────────────────────

	function startTimer(seconds, startedAtMs) {
		var elapsed = startedAtMs ? Math.floor((Date.now() - startedAtMs) / 1000) : 0;
		state.timerSecs = Math.max(0, seconds - elapsed);
		state.timerInt  = setInterval(function () {
			state.timerSecs--;
			renderTimer();
			if (state.timerSecs <= 0) {
				clearInterval(state.timerInt);
				submitQuiz(true); // auto-submit
			}
		}, 1000);
		renderTimer();
	}

	function renderTimer() {
		var s   = state.timerSecs;
		var m   = Math.floor(s / 60);
		var sec = s % 60;
		var display = (m < 10 ? '0' : '') + m + ':' + (sec < 10 ? '0' : '') + sec;
		$('#lk-timer-display').text(display);
		var $timer = $('#lk-quiz-timer');
		if (s <= 60) {
			$timer.addClass('lk-quiz-timer--critical');
		} else if (s <= 120) {
			$timer.addClass('lk-quiz-timer--warning');
		}
	}

	// ── Load questions ────────────────────────────────────────────────────────

	function loadQuestions(quizId) {
		// The course the quiz is opened in (set by course-quiz.php): the questions are checked against that
		// course's curriculum and enrollment, not only against the quiz's own course.
		var courseId = parseInt($('#lk-player').data('course-id'), 10) || 0;
		return api('GET', '/quizzes/' + quizId + '/questions', null, courseId ? { course_id: courseId } : null);
	}

	// ── Render quiz ───────────────────────────────────────────────────────────

	function renderQuiz() {
		var q     = state.questions[state.current];
		var total = state.questions.length;
		var saved = state.answers[q.id];
		var pct   = Math.round((state.current) / total * 100);

		var html =
			// ── Progress bar ──
			'<div class="lk-qp-progress">' +
				'<div class="lk-qp-progress__top">' +
					'<span class="lk-qp-progress__label">Question ' + (state.current + 1) + ' of ' + total + '</span>' +
					'<span class="lk-qp-progress__pct">' + pct + '% complete</span>' +
				'</div>' +
				'<div class="lk-qp-progress__bar">' +
					'<div class="lk-qp-progress__fill" style="width:' + pct + '%;"></div>' +
				'</div>' +
			'</div>' +

			// ── Question card ──
			'<div class="lk-qp-card">' +
				'<div class="lk-qp-card__num">Question ' + (state.current + 1) + '</div>' +
				'<div class="lk-qp-card__text">' + escHtml(q.question_text || '') + '</div>' +
				'<div class="lk-qp-choices" id="lk-choices">' +
					renderChoices(q, saved) +
				'</div>' +
			'</div>' +

			// ── Navigation ──
			'<div class="lk-qp-nav">' +
				(state.current > 0
					? '<button class="lk-qp-btn lk-qp-btn--ghost" id="lk-prev"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg> Previous</button>'
					: '<span></span>'
				) +
				'<div class="lk-qp-nav__dots">' + renderDots(total, state.current) + '</div>' +
				(state.current < total - 1
					? '<button class="lk-qp-btn lk-qp-btn--primary" id="lk-next">Next <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg></button>'
					: '<button class="lk-qp-btn lk-qp-btn--submit" id="lk-submit-quiz"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg> Submit Quiz</button>'
				) +
			'</div>';

		$('#lk-quiz-body').html(html);
	}

	function renderDots(total, current) {
		var html = '';
		var max  = Math.min(total, 10);
		for (var i = 0; i < max; i++) {
			html += '<span class="lk-qp-dot' + (i === current ? ' lk-qp-dot--active' : (i < current ? ' lk-qp-dot--done' : '')) + '"></span>';
		}
		if (total > 10) html += '<span class="lk-qp-dot__more">+' + (total - 10) + '</span>';
		return html;
	}

	function escHtml(str) {
		return String(str).replace(/[&<>"']/g, function (m) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
		});
	}

	function renderChoices(q, saved) {
		var html    = '';
		var choices = q.choices_data || (q.choices ? JSON.parse(q.choices) : []);

		if (q.type === 'fill_blank') {
			html = '<div class="lk-qp-blanks">';
			(choices || []).forEach(function (c, i) {
				html += '<div class="lk-qp-blank-row">' +
					'<span class="lk-qp-blank-num">Blank ' + (i + 1) + '</span>' +
					'<input type="text" class="lk-qp-input lk-blank-input" data-blank="' + i + '" value="' + escHtml(saved && saved[i] ? saved[i] : '') + '" placeholder="Type your answer…">' +
					'</div>';
			});
			html += '</div>';

		} else {
			// mcq, true_false, multiple_select, image_choice
			var isMulti   = q.type === 'multiple_select';
			var inputType = isMulti ? 'checkbox' : 'radio';
			(choices || []).forEach(function (c, i) {
				var isChecked = false;
				if (isMulti && Array.isArray(saved)) {
					isChecked = saved.indexOf(c.text) > -1;
				} else if (!isMulti && saved === c.text) {
					isChecked = true;
				}
				var imgHtml = (c.image && q.type === 'image_choice')
					? '<img src="' + escHtml(c.image) + '" class="lk-qp-choice-img" alt="">'
					: '';
				var letter  = LETTER[i] || String(i + 1);
				html +=
					'<label class="lk-qp-choice' + (isChecked ? ' lk-qp-choice--selected' : '') + '">' +
					'<input type="' + inputType + '" name="lk_q_' + q.id + '" value="' + escHtml(c.text) + '" class="lk-answer-option"' + (isChecked ? ' checked' : '') + '>' +
					'<span class="lk-qp-choice__letter">' + letter + '</span>' +
					imgHtml +
					'<span class="lk-qp-choice__text">' + escHtml(c.text) + '</span>' +
					'<span class="lk-qp-choice__check"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg></span>' +
					'</label>';
			});
		}
		return html;
	}

	// ── Collect current answer ────────────────────────────────────────────────

	function collectAnswer() {
		var q = state.questions[state.current];
		var answer;

		if (q.type === 'fill_blank') {
			answer = [];
			$('.lk-blank-input').each(function () { answer.push($(this).val().trim()); });

		} else if (q.type === 'ordering') {
		} else if (q.type === 'multiple_select') {
			answer = [];
			$('.lk-answer-option:checked').each(function () { answer.push($(this).val()); });

		} else {
			answer = $('input[name="lk_q_' + q.id + '"]:checked').val() || null;
		}

		state.answers[q.id] = answer;
		return answer;
	}

	function saveCurrentAnswer() {
		var q      = state.questions[state.current];
		var answer = collectAnswer();
		if (answer === null || answer === '' || (Array.isArray(answer) && !answer.length)) return $.Deferred().resolve();
		return api('POST', '/attempts/' + state.attemptId + '/answer', { question_id: q.id, answer: answer });
	}

	// ── Navigation ───────────────────────────────────────────────────────────

	$(document).on('click', '#lk-next', function () {
		var $btn = $(this).prop('disabled', true);
		saveCurrentAnswer().always(function () {
			state.current++;
			renderQuiz();
			$btn.prop('disabled', false);
		});
	});

	$(document).on('click', '#lk-prev', function () {
		collectAnswer();
		state.current--;
		renderQuiz();
	});

	// ── Choice selection ──────────────────────────────────────────────────────

	$(document).on('change', '.lk-answer-option', function () {
		var $label = $(this).closest('.lk-qp-choice');
		if ($(this).attr('type') === 'radio') {
			$('.lk-qp-choice').removeClass('lk-qp-choice--selected');
		}
		if ($(this).prop('checked')) {
			$label.addClass('lk-qp-choice--selected');
		} else {
			$label.removeClass('lk-qp-choice--selected');
		}
	});

	// ── Submit ───────────────────────────────────────────────────────────────

	function submitQuiz(autoSubmit) {
		clearInterval(state.timerInt);
		saveCurrentAnswer().always(function () {
			if (!autoSubmit && !confirm((window.learnkitQuizView && window.learnkitQuizView.confirmSubmit) || 'Submit quiz? You cannot change answers after submitting.')) return;

			$('#lk-quiz-body').html(
				'<div class="lk-qp-loading">' +
					'<div class="lk-qp-spinner"></div>' +
					'<p>Submitting your quiz…</p>' +
				'</div>'
			);

			api('POST', '/attempts/' + state.attemptId + '/submit').done(function (result) {
				// The result screen needs the quiz-attempt nonce (learnkitQuizView, added by quiz-player.php).
				var resultNonce = ( window.learnkitQuizView && window.learnkitQuizView.resultNonce ) ? window.learnkitQuizView.resultNonce : '';
				// Keep the quiz route's own query arguments (plain permalinks: ?learnkit_quiz_id=…&learnkit_course_id=…);
				// dropping the whole query string sent plain-permalink sites to the front page.
				var here = new URL( window.location.href ), url = new URL( here.origin + here.pathname );
				[ 'learnkit_quiz_id', 'learnkit_course_id' ].forEach( function ( k ) {
					if ( here.searchParams.has( k ) ) {
						url.searchParams.set( k, here.searchParams.get( k ) );
					}
				} );
				url.searchParams.set( 'quiz_result', '1' );
				url.searchParams.set( 'attempt_id', String( result.attempt_id ) );
				url.searchParams.set( '_lknonce', resultNonce );
				window.location.href = url.toString();
			}).fail(function (xhr) {
				$('#lk-quiz-body').html(
					'<div class="lk-qp-error">' +
						'<p>' + (xhr.responseJSON ? xhr.responseJSON.message : 'Error submitting quiz. Please try again.') + '</p>' +
						'<button class="lk-qp-btn lk-qp-btn--primary" onclick="location.reload()">Try Again</button>' +
					'</div>'
				);
			});
		});
	}

	$(document).on('click', '#lk-submit-quiz', function () { submitQuiz(false); });

	// ── Start / Resume ───────────────────────────────────────────────────────

	function initQuiz($btn, attemptId) {
		state.quizId    = parseInt($btn.data('quiz-id'), 10);
		state.nonce     = $btn.data('nonce');
		state.rest      = $btn.data('rest');
		state.attemptId = attemptId;

		$('#lk-quiz-body').html(
			'<div class="lk-qp-loading">' +
				'<div class="lk-qp-spinner"></div>' +
				'<p>Loading questions…</p>' +
			'</div>'
		).show();
		$('#lk-quiz-start, .lk-quiz-resume-notice').hide();

		loadQuestions(state.quizId).done(function (questions) {
			state.questions = questions;
			state.current   = 0;
			renderQuiz();

			var $timer = $('#lk-quiz-timer');
			if ($timer.length) {
				var secs = parseInt($timer.data('seconds'), 10);
				startTimer(secs, null);
			}
		}).fail(function () {
			$('#lk-quiz-body').html(
				'<div class="lk-qp-error"><p>Could not load quiz questions. Please try again.</p>' +
				'<button class="lk-qp-btn lk-qp-btn--primary" onclick="location.reload()">Retry</button></div>'
			);
		});
	}

	$(document).on('click', '#lk-start-quiz', function () {
		var $btn = $(this).prop('disabled', true);
		$btn.html('<span class="lk-qp-spinner lk-qp-spinner--sm"></span> Starting…');
		state.nonce = $btn.data('nonce');
		state.rest  = $btn.data('rest');
		var quizId  = parseInt($btn.data('quiz-id'), 10);

		// Read course_id from the .lk-player wrapper (set by course-quiz.php).
		// For shared quizzes (same id in multiple courses' curricula) this is
		// the only way the server learns which course context the student is
		// in — without it the server falls back to the quiz row's stored
		// course_id and writes progress to the wrong course.
		var courseId = parseInt($('#lk-player').data('course-id'), 10) || 0;

		$.ajax({
			url:         $btn.data('rest') + '/quizzes/' + quizId + '/start',
			method:      'POST',
			contentType: 'application/json',
			data:        JSON.stringify({ course_id: courseId }),
			beforeSend:  function (xhr) { xhr.setRequestHeader('X-WP-Nonce', $btn.data('nonce')); },
		}).done(function (res) {
			initQuiz($btn, res.attempt_id);
		}).fail(function (xhr) {
			$btn.prop('disabled', false).text('Start Quiz');
			alert(xhr.responseJSON ? xhr.responseJSON.message : 'Could not start quiz.');
		});
	});

	$(document).on('click', '#lk-resume-quiz', function () {
		initQuiz($(this), parseInt($(this).data('attempt-id'), 10));
	});

	// ── Sortable for ordering ─────────────────────────────────────────────────

})(jQuery);
