/**
 * LearnKit — Instructor dashboard: quiz editor.
 */
/* global learnkitInstructorQuizEdit */
(function($){
	var REST  = learnkitInstructorQuizEdit.restRoot;
	var NONCE = learnkitInstructorQuizEdit.restNonce;
	var QUIZ_ID = learnkitInstructorQuizEdit.quizId;
	var questions = learnkitInstructorQuizEdit.questions;

	function api( method, path, data ) {
		return $.ajax({
			url: REST + path,
			method: method,
			contentType: 'application/json',
			data: data ? JSON.stringify(data) : undefined,
			beforeSend: function(xhr){ xhr.setRequestHeader('X-WP-Nonce', NONCE); }
		});
	}
	function esc(s){ return $('<div>').text(s == null ? '' : s).html(); }
	function qmsg( text, ok ) {
		$('#lk-q-msg').css('color', ok ? '#059669' : '#dc2626').text(text);
		setTimeout(function(){ $('#lk-q-msg').text(''); }, 2500);
	}

	// ── Settings save ──────────────────────────────────────────────────────
	$('#lk-quiz-settings').on('submit', function(e){
		e.preventDefault();
		var $f = $(this);
		var data = {
			title:             $f.find('[name=title]').val(),
			description:       $f.find('[name=description]').val(),
			time_limit:        parseInt($f.find('[name=time_limit]').val()||0,10),
			pass_percent:      parseFloat($f.find('[name=pass_percent]').val()||0),
			retake_limit:      parseInt($f.find('[name=retake_limit]').val()||0,10),
			retake_cooldown:   parseInt($f.find('[name=retake_cooldown]').val()||0,10),
			show_results:      $f.find('[name=show_results]').val(),
			status:            $f.find('[name=status]').val(),
			shuffle_questions: $f.find('[name=shuffle_questions]').is(':checked') ? 1 : 0,
			shuffle_answers:   $f.find('[name=shuffle_answers]').is(':checked') ? 1 : 0,
			review_mode:       $f.find('[name=review_mode]').is(':checked') ? 1 : 0
		};
		$('#lk-quiz-save-msg').css('color','#6b7280').text(learnkitInstructorQuizEdit.i18n.saving);
		api('POST', 'quizzes/' + QUIZ_ID, data).done(function(){
			$('#lk-quiz-save-msg').css('color','#059669').text(learnkitInstructorQuizEdit.i18n.saved);
			setTimeout(function(){ $('#lk-quiz-save-msg').text(''); }, 1800);
		}).fail(function(xhr){
			$('#lk-quiz-save-msg').css('color','#dc2626').text(xhr.responseJSON && xhr.responseJSON.message || learnkitInstructorQuizEdit.i18n.saveFailed);
		});
	});

	// ── Question list render ──────────────────────────────────────────────
	function renderQuestions() {
		var $list = $('#lk-questions-list').empty();
		if ( ! questions.length ) {
			$list.html('<p style="color:#6b7280;font-size:13px;padding:10px 0;">' + learnkitInstructorQuizEdit.i18n.noQuestionsYetClick + '</p>');
			return;
		}
		questions.forEach(function(q, i){
			$list.append(
				'<div class="lk-q-row" data-item-id="'+ q.id +'" style="display:flex;align-items:center;gap:10px;padding:10px 12px;border:1px solid #e5e7eb;border-radius:6px;margin-bottom:6px;background:#fff;">'+
					'<span style="color:#9ca3af;font-weight:600;min-width:22px;">'+ (i+1) +'.</span>'+
					'<span style="font-size:11px;background:#eef2ff;color:#4338ca;padding:2px 6px;border-radius:10px;text-transform:uppercase;">'+ esc(q.type) +'</span>'+
					'<span style="flex:1;font-size:13px;">'+ esc((q.question_text||'').replace(/<[^>]+>/g,'').slice(0,90)) +'</span>'+
					'<span style="font-size:11px;color:#6b7280;">'+ (q.quiz_points||q.points||1) +' pt</span>'+
					'<button type="button" class="lk-btn lk-btn-ghost lk-btn-sm lk-q-edit">' + learnkitInstructorQuizEdit.i18n.edit + '</button>'+
					'<button type="button" class="lk-btn lk-btn-ghost lk-btn-sm lk-q-del" style="color:#dc2626;">✕</button>'+
				'</div>'
			);
		});
	}
	renderQuestions();

	// ── Modal helpers ─────────────────────────────────────────────────────
	function openModal() { $('#lk-q-modal').css('display','flex'); }
	function closeModal() { $('#lk-q-modal').hide(); }
	$('#lk-q-cancel').on('click', closeModal);

	function choiceRow(c, idx, type) {
		var inputType = (type === 'multiple_select') ? 'checkbox' : 'radio';
		var isCorrect = !!(c && c.is_correct);
		return '<div class="lk-choice" style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">'+
			'<input type="'+ inputType +'" name="lk-correct" class="lk-choice-correct" '+ (isCorrect?'checked':'') +'>'+
			'<input type="text" class="lk-choice-text" value="'+ esc(c && c.text || '') +'" placeholder="' + learnkitInstructorQuizEdit.i18n.choiceText + '" style="flex:1;padding:7px 9px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">'+
			'<button type="button" class="lk-btn lk-btn-ghost lk-btn-sm lk-choice-del" style="color:#dc2626;">✕</button>'+
		'</div>';
	}

	function renderChoices(type, existing) {
		var $wrap = $('#lk-q-choices').empty();
		var $addBtn = $('#lk-q-add-choice');
		if ( type === 'fill_blank' ) {
			$wrap.html('<input type="text" id="lk-q-blank-answer" value="'+ esc(existing && existing[0] && existing[0].answer || '') +'" placeholder="' + learnkitInstructorQuizEdit.i18n.expectedAnswer + '" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">');
			$addBtn.hide();
			return;
		}
		$addBtn.show();
		if ( type === 'true_false' ) {
			var tf = existing && existing.length === 2 ? existing : [{text:'True',is_correct:true},{text:'False',is_correct:false}];
			tf.forEach(function(c,i){ $wrap.append(choiceRow(c,i,'mcq')); });
			$addBtn.hide();
			return;
		}
		var list = existing && existing.length ? existing : [{text:'',is_correct:false},{text:'',is_correct:false}];
		list.forEach(function(c,i){ $wrap.append(choiceRow(c,i,type)); });
	}

	$('#lk-q-type').on('change', function(){
		renderChoices($(this).val(), null);
	});

	$('#lk-q-add-choice').on('click', function(){
		var type = $('#lk-q-type').val();
		$('#lk-q-choices').append(choiceRow({text:'',is_correct:false}, 0, type));
	});

	$(document).on('click', '.lk-choice-del', function(){
		$(this).closest('.lk-choice').remove();
	});

	// ── Add / Edit question ───────────────────────────────────────────────
	$('#lk-add-question').on('click', function(){
		$('#lk-q-modal-title').text(learnkitInstructorQuizEdit.i18n.newQuestion);
		$('#lk-q-id').val('');
		$('#lk-q-text').val('');
		$('#lk-q-explanation').val('');
		$('#lk-q-points').val(1);
		$('#lk-q-difficulty').val('medium');
		$('#lk-q-type').val('mcq');
		renderChoices('mcq', null);
		openModal();
	});

	$(document).on('click', '.lk-q-edit', function(){
		var qid = $(this).closest('.lk-q-row').data('item-id');
		var q = questions.find(function(x){ return x.id == qid; });
		if ( ! q ) return;
		$('#lk-q-modal-title').text(learnkitInstructorQuizEdit.i18n.editQuestion);
		$('#lk-q-id').val(q.id);
		$('#lk-q-type').val(q.type);
		$('#lk-q-text').val(q.question_text || '');
		$('#lk-q-explanation').val(q.explanation || '');
		$('#lk-q-points').val(q.quiz_points || q.points || 1);
		$('#lk-q-difficulty').val(q.difficulty || 'medium');
		renderChoices(q.type, q.choices_data || (q.choices ? JSON.parse(q.choices) : null));
		openModal();
	});

	$('#lk-q-save').on('click', function(){
		var type = $('#lk-q-type').val();
		var choices = [];
		if ( type === 'fill_blank' ) {
			choices.push({ answer: $('#lk-q-blank-answer').val() });
		} else {
			$('#lk-q-choices .lk-choice').each(function(){
				choices.push({
					text: $(this).find('.lk-choice-text').val(),
					is_correct: $(this).find('.lk-choice-correct').is(':checked')
				});
			});
			if ( ! choices.length ) { qmsg(learnkitInstructorQuizEdit.i18n.addAtLeastOne, false); return; }
			if ( ! choices.some(function(c){ return c.is_correct; }) ) { qmsg(learnkitInstructorQuizEdit.i18n.markAtLeastOne, false); return; }
		}

		var payload = {
			quiz_id:       QUIZ_ID,
			type:          type,
			question_text: $('#lk-q-text').val(),
			choices:       choices,
			explanation:   $('#lk-q-explanation').val(),
			difficulty:    $('#lk-q-difficulty').val(),
			points:        parseFloat($('#lk-q-points').val()||1)
		};

		var qid = $('#lk-q-id').val();
		var req = qid
			? api('POST', 'questions/' + qid, payload)
			: api('POST', 'questions', payload);

		req.done(function(saved){
			if ( ! qid && saved && saved.id ) {
				// Attach new question to the quiz
				api('POST', 'quizzes/' + QUIZ_ID + '/questions', { question_id: saved.id, points: payload.points }).done(function(){
					reloadQuestions();
				});
			} else {
				reloadQuestions();
			}
			closeModal();
			qmsg(learnkitInstructorQuizEdit.i18n.saved, true);
		}).fail(function(xhr){
			qmsg(xhr.responseJSON && xhr.responseJSON.message || learnkitInstructorQuizEdit.i18n.saveFailed, false);
		});
	});

	$(document).on('click', '.lk-q-del', function(){
		if ( ! confirm(learnkitInstructorQuizEdit.i18n.deleteThisQuestion) ) return;
		var qid = $(this).closest('.lk-q-row').data('item-id');
		api('DELETE', 'questions/' + qid).done(function(){
			questions = questions.filter(function(q){ return q.id != qid; });
			renderQuestions();
			qmsg(learnkitInstructorQuizEdit.i18n.deleted, true);
		});
	});

	function reloadQuestions() {
		api('GET', 'quizzes/' + QUIZ_ID + '/questions').done(function(list){
			questions = list || [];
			questions.forEach(function(q){
				if ( q.choices && ! q.choices_data ) {
					try { q.choices_data = JSON.parse(q.choices); } catch(e){ q.choices_data = []; }
				}
			});
			renderQuestions();
		});
	}
})(jQuery);
