/**
 * LearnKit — Instructor dashboard: curriculum builder.
 */
/* global learnkitInstructorCurriculum */
(function($){
	var REST  = learnkitInstructorCurriculum.restRoot;
	var NONCE = learnkitInstructorCurriculum.restNonce;
	var COURSE_ID = learnkitInstructorCurriculum.courseId;
	var state = learnkitInstructorCurriculum.curriculum;

	function api( method, path, data ) {
		return $.ajax({
			url: REST + path,
			method: method,
			contentType: 'application/json',
			data: data ? JSON.stringify(data) : undefined,
			beforeSend: function(xhr){ xhr.setRequestHeader('X-WP-Nonce', NONCE); }
		});
	}
	function msg( text, ok ) {
		$('#lk-curr-msg').css('color', ok ? '#059669' : '#dc2626').text(text);
		setTimeout(function(){ $('#lk-curr-msg').text(''); }, 2500);
	}
	function esc(s){ return $('<div>').text(s == null ? '' : s).html(); }

	function render() {
		var $root = $('#lk-curr-sections').empty();
		if ( ! state.length ) {
			$root.html('<p style="color:#6b7280;font-size:13px;padding:14px 0;">' + learnkitInstructorCurriculum.i18n.noSectionsYetAdd + '</p>');
			return;
		}
		state.forEach(function(sec){
			var $sec = $(
				'<div class="lk-curr-sec" data-section-id="'+ sec.section_id +'" style="border:1px solid #e5e7eb;border-radius:8px;margin-bottom:12px;background:#fafafa;">'+
					'<div class="lk-curr-sec-head" style="display:flex;align-items:center;gap:8px;padding:10px 12px;border-bottom:1px solid #e5e7eb;background:#f3f4f6;border-radius:8px 8px 0 0;">'+
						'<span class="lk-sec-drag" style="cursor:move;color:#9ca3af;">⋮⋮</span>'+
						'<input type="text" class="lk-sec-title" value="'+ esc(sec.title) +'" style="flex:1;padding:6px 8px;border:1px solid transparent;background:transparent;font-weight:600;font-size:13px;border-radius:4px;">'+
						'<button type="button" class="lk-btn lk-btn-ghost lk-btn-sm lk-sec-add-lesson">+ ' + learnkitInstructorCurriculum.i18n.lesson + '</button>'+
					'<button type="button" class="lk-btn lk-btn-ghost lk-btn-sm lk-sec-add-quiz">+ ' + learnkitInstructorCurriculum.i18n.quiz + '</button>'+
					'<button type="button" class="lk-btn lk-btn-ghost lk-btn-sm lk-sec-add-assignment">+ ' + learnkitInstructorCurriculum.i18n.assignment + '</button>'+
						'<button type="button" class="lk-btn lk-btn-ghost lk-btn-sm lk-sec-delete" style="color:#dc2626;">✕</button>'+
					'</div>'+
					'<ul class="lk-curr-items" style="list-style:none;margin:0;padding:8px;min-height:30px;"></ul>'+
				'</div>'
			);
			var $ul = $sec.find('.lk-curr-items');
			sec.items.forEach(function(it){
				$ul.append(itemHtml(it));
			});
			$root.append($sec);

			Sortable.create($ul[0], {
				group: 'lk-items',
				animation: 150,
				handle: '.lk-item-drag',
				onEnd: persistItemOrder
			});
		});

		Sortable.create($('#lk-curr-sections')[0], {
			animation: 150,
			handle: '.lk-sec-drag',
			onEnd: persistSectionOrder
		});
	}

	function itemHtml(it) {
		var canEdit = true;
		return '<li class="lk-curr-item" data-item-id="'+ it.item_id +'" data-lesson-id="'+ it.lesson_id +'" data-lesson-type="'+ esc(it.lesson_type) +'" style="display:flex;align-items:center;gap:8px;padding:8px 10px;background:#fff;border:1px solid #e5e7eb;border-radius:6px;margin-bottom:6px;">'+
			'<span class="lk-item-drag" style="cursor:move;color:#9ca3af;">⋮⋮</span>'+
			'<span style="font-size:11px;background:#eef2ff;color:#4338ca;padding:2px 6px;border-radius:10px;text-transform:uppercase;">'+ esc(it.lesson_type) +'</span>'+
			'<span style="flex:1;font-size:13px;">'+ esc(it.lesson_title) +'</span>'+
			(it.duration ? '<span style="font-size:11px;color:#6b7280;">'+ esc(it.duration) +'</span>' : '')+
			(canEdit ? '<button type="button" class="lk-btn lk-btn-ghost lk-btn-sm lk-item-edit">' + learnkitInstructorCurriculum.i18n.edit + '</button>' : '')+
			'<button type="button" class="lk-btn lk-btn-ghost lk-btn-sm lk-item-delete" style="color:#dc2626;">✕</button>'+
		'</li>';
	}

	function persistSectionOrder() {
		var order = $('#lk-curr-sections .lk-curr-sec').map(function(){ return $(this).data('section-id'); }).get();
		api('POST', 'curriculum/sections/reorder', { order: order });
		state.sort(function(a,b){ return order.indexOf(a.section_id) - order.indexOf(b.section_id); });
	}

	function persistItemOrder() {
		var order = [];
		$('#lk-curr-sections .lk-curr-sec').each(function(){
			var sid = $(this).data('section-id');
			$(this).find('.lk-curr-item').each(function(){
				order.push({ item_id: $(this).data('item-id'), section_id: sid });
			});
		});
		api('POST', 'curriculum/items/reorder', { order: order }).done(function(){
			msg(learnkitInstructorCurriculum.i18n.orderSaved, true);
		});
	}

	// Add section
	$('#lk-add-section').on('click', function(){
		var title = $('#lk-new-section-title').val().trim();
		if ( ! title ) { $('#lk-new-section-title').focus(); return; }
		api('POST', 'curriculum/' + COURSE_ID + '/sections', { title: title }).done(function(res){
			if ( res && res.success ) {
				state.push({ section_id: res.data.section_id, title: res.data.title, sort_order: res.data.sort_order, items: [] });
				$('#lk-new-section-title').val('');
				render();
				msg(learnkitInstructorCurriculum.i18n.sectionAdded, true);
			}
		}).fail(function(xhr){ msg(xhr.responseJSON && xhr.responseJSON.message || learnkitInstructorCurriculum.i18n.error, false); });
	});

	// Section title rename on blur
	$(document).on('change blur', '.lk-sec-title', function(){
		var $sec = $(this).closest('.lk-curr-sec');
		var sid = $sec.data('section-id');
		var title = $(this).val().trim();
		if ( ! title ) return;
		api('PUT', 'curriculum/sections/' + sid, { title: title }).done(function(){
			var s = state.find(function(x){ return x.section_id === sid; });
			if (s) s.title = title;
			msg(learnkitInstructorCurriculum.i18n.sectionRenamed, true);
		});
	});

	// Delete section
	$(document).on('click', '.lk-sec-delete', function(){
		if ( ! confirm(learnkitInstructorCurriculum.i18n.deleteThisSectionAnd) ) return;
		var $sec = $(this).closest('.lk-curr-sec');
		var sid = $sec.data('section-id');
		api('DELETE', 'curriculum/sections/' + sid).done(function(){
			state = state.filter(function(x){ return x.section_id !== sid; });
			render();
			msg(learnkitInstructorCurriculum.i18n.sectionDeleted, true);
		});
	});

	// Add lesson to section
	$(document).on('click', '.lk-sec-add-lesson', function(){
		var $sec = $(this).closest('.lk-curr-sec');
		var sid = $sec.data('section-id');
		var title = prompt(learnkitInstructorCurriculum.i18n.lessonTitle, learnkitInstructorCurriculum.i18n.newLesson);
		if ( ! title ) return;
		api('POST', 'curriculum/sections/' + sid + '/lessons', { title: title, type: 'text' }).done(function(res){
			if ( res && res.success ) {
				var s = state.find(function(x){ return x.section_id === sid; });
				s.items.push({
					item_id: res.data.item_id,
					lesson_id: res.data.lesson_id,
					lesson_title: res.data.lesson_title,
					lesson_type: res.data.type,
					duration: '',
					sort_order: res.data.sort_order,
					is_free_preview: false
				});
				render();
				msg(learnkitInstructorCurriculum.i18n.lessonAdded, true);
			}
		});
	});

	// Delete item
	$(document).on('click', '.lk-item-delete', function(){
		if ( ! confirm(learnkitInstructorCurriculum.i18n.removeThisItemFrom) ) return;
		var $li = $(this).closest('.lk-curr-item');
		var iid = $li.data('item-id');
		api('DELETE', 'curriculum/items/' + iid).done(function(){
			state.forEach(function(sec){ sec.items = sec.items.filter(function(i){ return i.item_id !== iid; }); });
			render();
		});
	});

	// Add quiz to section — create quiz row, then attach via curriculum endpoint
	$(document).on('click', '.lk-sec-add-quiz', function(){
		var $sec = $(this).closest('.lk-curr-sec');
		var sid = $sec.data('section-id');
		var title = prompt(learnkitInstructorCurriculum.i18n.quizTitle, learnkitInstructorCurriculum.i18n.newQuiz);
		if ( ! title ) return;
		api('POST', 'courses/' + COURSE_ID + '/quizzes', { title: title, status: 'draft', pass_percent: 60 }).done(function(quiz){
			if ( ! quiz || ! quiz.id ) { msg(learnkitInstructorCurriculum.i18n.couldNotCreateQuiz, false); return; }
			api('POST', 'curriculum/sections/' + sid + '/lessons', { lesson_id: quiz.id, title: title, type: 'quiz' }).done(function(res){
				if ( res && res.success ) {
					var s = state.find(function(x){ return x.section_id === sid; });
					s.items.push({
						item_id: res.data.item_id,
						lesson_id: quiz.id,
						lesson_title: title,
						lesson_type: 'quiz',
						duration: '',
						sort_order: res.data.sort_order,
						is_free_preview: false
					});
					render();
					// Jump straight into the quiz editor
					window.location.href = learnkitInstructorCurriculum.quizEditUrl + '&course=' + COURSE_ID + '&quiz=' + quiz.id;
				}
			});
		}).fail(function(xhr){ msg(xhr.responseJSON && xhr.responseJSON.message || learnkitInstructorCurriculum.i18n.errorCreatingQuiz, false); });
	});

	// Add assignment to section — create assignment row, then attach via curriculum endpoint
	$(document).on('click', '.lk-sec-add-assignment', function(){
		var $sec = $(this).closest('.lk-curr-sec');
		var sid = $sec.data('section-id');
		var title = prompt(learnkitInstructorCurriculum.i18n.assignmentTitle, learnkitInstructorCurriculum.i18n.newAssignment);
		if ( ! title ) return;
		api('POST', 'assignments', { title: title, course_id: COURSE_ID, status: 'draft' }).done(function(res){
			var aid = res && res.id ? res.id : 0;
			if ( ! aid ) { msg(learnkitInstructorCurriculum.i18n.couldNotCreateAssignment, false); return; }
			api('POST', 'curriculum/sections/' + sid + '/lessons', { lesson_id: aid, title: title, type: 'assignment' }).done(function(r2){
				if ( r2 && r2.success ) {
					var s = state.find(function(x){ return x.section_id === sid; });
					s.items.push({
						item_id: r2.data.item_id,
						lesson_id: aid,
						lesson_title: title,
						lesson_type: 'assignment',
						duration: '',
						sort_order: r2.data.sort_order,
						is_free_preview: false
					});
					render();
					window.location.href = learnkitInstructorCurriculum.assignmentEditUrl + '&course=' + COURSE_ID + '&assignment=' + aid;
				}
			});
		}).fail(function(xhr){ msg(xhr.responseJSON && xhr.responseJSON.message || learnkitInstructorCurriculum.i18n.errorCreatingAssignment, false); });
	});

	// Edit lesson / quiz / assignment
	$(document).on('click', '.lk-item-edit', function(){
		var $li = $(this).closest('.lk-curr-item');
		var lid = $li.data('lesson-id');
		var ltype = $li.data('lesson-type');
		if ( ltype === 'quiz' ) {
			window.location.href = learnkitInstructorCurriculum.quizEditUrl + '&course=' + COURSE_ID + '&quiz=' + lid;
			return;
		}
		if ( ltype === 'assignment' ) {
			window.location.href = learnkitInstructorCurriculum.assignmentEditUrl + '&course=' + COURSE_ID + '&assignment=' + lid;
			return;
		}
		api('GET', 'curriculum/lessons/' + lid).done(function(res){
			if ( res && res.success ) {
				$('#lk-lesson-id').val(res.data.lesson_id);
				$('#lk-lesson-title').val(res.data.title);
				$('#lk-lesson-type').val(res.data.type || 'text');
				$('#lk-lesson-duration').val(res.data.duration || '');
				$('#lk-lesson-video').val(res.data.video_url || '');
				$('#lk-lesson-content').val(res.data.content || '');
				$('#lk-lesson-modal').css('display','flex');
			}
		});
	});

	$('#lk-lesson-cancel').on('click', function(){ $('#lk-lesson-modal').hide(); });

	$('#lk-lesson-save').on('click', function(){
		var lid = $('#lk-lesson-id').val();
		var payload = {
			title:     $('#lk-lesson-title').val(),
			type:      $('#lk-lesson-type').val(),
			duration:  $('#lk-lesson-duration').val(),
			video_url: $('#lk-lesson-video').val(),
			content:   $('#lk-lesson-content').val()
		};
		api('PUT', 'curriculum/lessons/' + lid, payload).done(function(res){
			if ( res && res.success ) {
				// Update local state
				state.forEach(function(sec){
					sec.items.forEach(function(i){
						if ( i.lesson_id == lid && 'quiz' !== i.lesson_type && 'assignment' !== i.lesson_type ) {
							i.lesson_title = payload.title;
							i.lesson_type  = payload.type;
							i.duration     = payload.duration;
						}
					});
				});
				$('#lk-lesson-modal').hide();
				render();
				msg(learnkitInstructorCurriculum.i18n.lessonSaved, true);
			}
		}).fail(function(xhr){ msg(xhr.responseJSON && xhr.responseJSON.message || learnkitInstructorCurriculum.i18n.saveFailed, false); });
	});

	// Defer initial render until DOM-ready so the footer-enqueued Sortable
	// library is loaded before Sortable.create() runs inside render().
	$(function(){ render(); });
})(jQuery);
