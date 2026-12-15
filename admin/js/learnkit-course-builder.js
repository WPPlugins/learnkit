/**
 * LearnKit — Course builder: Add Content popup and lesson modal.
 */
/* global learnkitCourseBuilder */
(function($){
'use strict';

// ── Add Content popup ─────────────────────────────────────────────────────
var $popup = $('#lk-add-content-popup');

// Tab switching
$popup.on('click', '.lk-popup-tab', function(){
	$popup.find('.lk-popup-tab').css({'color':'#999','border-bottom-color':'transparent'});
	$(this).css({'color':'#333','border-bottom-color':'#6c5ecf'});
	var tab = $(this).data('popup-tab');
	$('#lk-popup-tab-scratch, #lk-popup-tab-existing').hide();
	$('#lk-popup-tab-' + tab).show();
});

// Card hover
$('.lk-content-type-card').on('mouseenter', function(){
	$(this).css({'border-color':'#6c5ecf','box-shadow':'0 0 0 3px rgba(108,94,207,.12)'});
}).on('mouseleave', function(){
	$(this).css({'border-color':'#e5e7eb','box-shadow':'none'});
});

// Open popup (triggered from curriculum JS via custom event)
$(document).on('learnkit:open-add-content', function(e, sectionId){
	window.learnkitActiveSectionId = sectionId;
	$popup.css('display','flex');
	// Reset to scratch tab
	$popup.find('.lk-popup-tab').eq(0).trigger('click');
});

// Close popup
$('#lk-add-content-close, #lk-add-content-backdrop').on('click', function(){
	$popup.hide();
});

// Content type card click — trigger custom events so any script block can handle modal opening
$('.lk-content-type-card').on('click', function(){
	var type = $(this).data('content-type');
	$popup.hide();
	$(document).trigger('learnkit:open-content-modal', [ type ]);
});

// ── Build from Existing — search ─────────────────────────────────────────
var lkSearchTimer = null;
var lkActiveFilter = 'all';
var lkExistingNonce = $('#lk-cb-lesson-form [name="learnkit_cb_lesson_nonce"]').val();

$('#lk-existing-filter').on('click', '.lk-ex-filter', function(){
	$('.lk-ex-filter').css({'background':'#fff','color':'#555','border-color':'#e5e7eb'});
	$(this).css({'background':'#6c5ecf','color':'#fff','border-color':'#6c5ecf'});
	lkActiveFilter = $(this).data('type');
	lkDoSearch();
});

$('#lk-existing-search').on('input', function(){
	clearTimeout(lkSearchTimer);
	lkSearchTimer = setTimeout(lkDoSearch, 300);
});

function lkDoSearch() {
	var kw = $('#lk-existing-search').val().trim();
	var $results = $('#lk-existing-results');
	if (!kw && lkActiveFilter === 'all') {
		$results.html('<p id="lk-existing-placeholder" style="margin:0;padding:20px;text-align:center;font-size:13px;color:#9ca3af;">' + learnkitCourseBuilder.i18n.startTypingToSearch + '</p>');
		return;
	}
	$results.html('<p style="margin:0;padding:16px;text-align:center;font-size:13px;color:#9ca3af;">' + learnkitCourseBuilder.i18n.searching + '</p>');
	$.post(learnkitAdmin.ajaxUrl, {
		action                  : 'learnkit_cb_search_content',
		learnkit_cb_lesson_nonce: lkExistingNonce,
		keyword                 : kw,
	})
	.done(function(resp){
		if (!resp.success || !resp.data.length) {
			$results.html('<p style="margin:0;padding:20px;text-align:center;font-size:13px;color:#9ca3af;">' + learnkitCourseBuilder.i18n.noResultsFound + '</p>');
			return;
		}
		var typeIcons = {
			text:'📄', video:'🎬', audio:'🔊', pdf:'📋', quiz:'📝', assignment:'📌',
		};
		var items = resp.data.filter(function(r){
			if (lkActiveFilter === 'all') return true;
			return r.lesson_type === lkActiveFilter || r.post_type === 'learnkit_' + lkActiveFilter;
		});
		if (!items.length) {
			$results.html('<p style="margin:0;padding:20px;text-align:center;font-size:13px;color:#9ca3af;">' + learnkitCourseBuilder.i18n.noResultsFound + '</p>');
			return;
		}
		var html = '';
		items.forEach(function(r){
			var icon = typeIcons[r.lesson_type] || '📄';
			var badge = r.lesson_type.charAt(0).toUpperCase() + r.lesson_type.slice(1);
			html += '<div class="lk-ex-result" data-item=\'' + JSON.stringify(r).replace(/'/g,"&#39;") + '\'' +
				' style="display:flex;align-items:center;gap:10px;padding:10px 14px;cursor:pointer;border-bottom:1px solid #f3f4f6;transition:background .12s;">' +
				'<span style="font-size:16px;flex-shrink:0;">' + icon + '</span>' +
				'<span style="flex:1;font-size:13px;color:#1f2937;font-weight:500;">' + $('<span>').text(r.lesson_title).html() + '</span>' +
				'<span style="font-size:11px;background:#f3f4f6;color:#6b7280;padding:2px 8px;border-radius:10px;flex-shrink:0;">' + badge + '</span>' +
				'</div>';
		});
		$results.html(html);
		$results.find('.lk-ex-result').on('mouseenter', function(){ $(this).css('background','#f9fafb'); })
			.on('mouseleave', function(){ $(this).css('background',''); })
			.on('click', function(){
				var item = $(this).data('item');
				if (!item) { try { item = JSON.parse($(this).attr('data-item')); } catch(e){} }
				$popup.hide();
				$(document).trigger('learnkit:lesson:created', [item]);
			});
	})
	.fail(function(){
		$results.html('<p style="margin:0;padding:16px;text-align:center;font-size:13px;color:#991b1b;">' + learnkitCourseBuilder.i18n.searchFailed + '</p>');
	});
}

// Reset search when popup opens
$(document).on('learnkit:open-add-content', function(){
	$('#lk-existing-search').val('');
	$('#lk-existing-results').html('<p style="margin:0;padding:20px;text-align:center;font-size:13px;color:#9ca3af;">' + learnkitCourseBuilder.i18n.startTypingToSearch + '</p>');
	lkActiveFilter = 'all';
	$('.lk-ex-filter').css({'background':'#fff','color':'#555','border-color':'#e5e7eb'});
	$('.lk-ex-filter[data-type="all"]').css({'background':'#6c5ecf','color':'#fff','border-color':'#6c5ecf'});
});

// ── Curriculum Builder Lesson Modal ───────────────────────────────────────
var $cbOverlay = $('#lk-cb-lesson-overlay');
var cbHtmlMode = false;

function openCbLessonModal() {
	resetCbForm();
	$cbOverlay.fadeIn(180);
	$('body').addClass('lk-modal-open');
	$('#lk_cb_lesson_title').focus();
}
window.learnkitOpenLessonModal = openCbLessonModal; // expose for cross-IIFE access

function closeCbLessonModal() {
	$cbOverlay.fadeOut(160);
	$('body').removeClass('lk-modal-open');
}


// Inline media URL error from the save response ({ message, field }); other fields stay as typed.
function mediaError( $input, $box, err ) {
	var msg = ( err && typeof err === 'object' ) ? err.message : err;
	if ( err && typeof err === 'object' && 'video_url' === err.field ) {
		$box.text( msg ).show();
		$input.attr( 'aria-invalid', 'true' ).trigger( 'focus' );
	}
	return msg;
}
function clearMediaError( $input, $box ) {
	$box.text( '' ).hide();
	$input.removeAttr( 'aria-invalid' );
}
$( document ).on( 'input', '#lk_cb_video_url', function () { clearMediaError( $( '#lk_cb_video_url' ), $( '#lk_cb_video_url_error' ) ); } );

function resetCbForm() {
	clearMediaError( $( '#lk_cb_video_url' ), $( '#lk_cb_video_url_error' ) );
	$('#lk-cb-lesson-form')[0].reset();
	$('#lk_cb_lesson_id').val('0');
	$('#lk_cb_content').val('');
	$('#lk_cb_content_editor').empty();
	$('#lk_cb_content_html').val('').hide();
	$('#lk_cb_video_url').val('');
	$('#lk-cb-video-url-wrap').hide();
	$(document).trigger('learnkit:lesson-form:reset', ['builder']);
	cbHtmlMode = false;
	$('#lk-cb-modal-save').text(learnkitCourseBuilder.i18n.addLesson);
	$('#lk-cb-save-msg').hide();
	// Dim the save button until the user changes something
	if ( window.learnkitModalDirty ) {
		window.learnkitModalDirty( document.getElementById('lk-cb-modal-save'), document.getElementById('lk-cb-lesson-form') );
	}
}

$('#lk-cb-modal-close, #lk-cb-modal-cancel').on('click', closeCbLessonModal);
$cbOverlay.on('click', function(e){
	if ($(e.target).is('#lk-cb-lesson-overlay')) closeCbLessonModal();
});
$('#lk-cb-modal-fullscreen').on('click', function(){
	$('#lk-cb-lesson-modal').toggleClass('lk-lesson-modal--fullscreen');
});

// Rich text editor (simplified toolbar for course context)
$('#lk-cb-editor-container').on('click', '.lk-editor-btn', function(){
	var cmd = $(this).data('cmd');
	var val = $(this).data('val') || null;
	$('#lk_cb_content_editor').focus();
	document.execCommand(cmd, false, val);
});
$('#lk-cb-editor-container').on('change', '.lk-editor-select', function(){
	$('#lk_cb_content_editor').focus();
	document.execCommand($(this).data('cmd'), false, $(this).val());
});
$('#lk-cb-toggle-html').on('click', function(){
	cbHtmlMode = ! cbHtmlMode;
	if (cbHtmlMode) {
		$('#lk_cb_content_html').val($('#lk_cb_content_editor').html()).show();
		$('#lk_cb_content_editor').hide();
	} else {
		$('#lk_cb_content_editor').html($('#lk_cb_content_html').val()).show();
		$('#lk_cb_content_html').hide();
	}
});

// Video source toggle
$('#lk_cb_video_source').on('change', function(){
	$('#lk-cb-video-url-wrap').css('display', $(this).val() ? 'flex' : 'none');
});

// Auto-slug from title
$('#lk_cb_lesson_title').on('input', function(){
	var slug = $(this).val().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
	$('#lk_cb_lesson_slug').val(slug);
});

// Save lesson (create OR update)
$('#lk-cb-modal-save').on('click', function(){
	var title    = $('#lk_cb_lesson_title').val().trim();
	if (!title) { $('#lk_cb_lesson_title').focus(); return; }

	var lessonId = parseInt( $('#lk_cb_lesson_id').val(), 10 ) || 0;
	var isEdit   = lessonId > 0;

	// Sync editor content
	if (cbHtmlMode) {
		$('#lk_cb_content_editor').html($('#lk_cb_content_html').val());
	}
	$('#lk_cb_content').val($('#lk_cb_content_editor').html());

	var $btn = $(this).prop('disabled', true).text(learnkitCourseBuilder.i18n.saving);
	$('#lk-cb-save-msg').hide();

	var postData = {
		action                : 'learnkit_save_lesson',
		learnkit_lesson_nonce : $('#lk-cb-lesson-form [name="learnkit_cb_lesson_nonce"]').val(),
		lesson_id             : lessonId,
		title                 : title,
		slug                  : $('#lk_cb_lesson_slug').val(),
		content               : $('#lk_cb_content').val(),
		preview_lesson        : $('#lk_cb_preview').is(':checked') ? 1 : 0,
		video_source          : $('#lk_cb_video_source').val(),
		video_url             : $('#lk_cb_video_url').val(),
		duration_h            : $('#lk_cb_duration_h').val(),
		duration_m            : $('#lk_cb_duration_m').val(),
		duration_s            : $('#lk_cb_duration_s').val(),
		status                : $('#lk_cb_status').val(),
	};
	// Scripts that add fields to this modal append them to the payload.
	$(document).trigger('learnkit:lesson-form:data', ['builder', postData]);

	$.post(learnkitAdmin.ajaxUrl, postData)
	.done(function(resp){
		if (!resp.success) {
			$('#lk-cb-save-msg').text(mediaError( $('#lk_cb_video_url'), $('#lk_cb_video_url_error'), resp.data ) || learnkitCourseBuilder.i18n.errorSavingLesson).show();
			$btn.prop('disabled', false).text( isEdit
				? learnkitCourseBuilder.i18n.updateLesson
				: learnkitCourseBuilder.i18n.addLesson
			);
			return;
		}
		if (isEdit) {
			// Let per-item settings scripts save for this curriculum item
			$(document).trigger('learnkit:curriculum-item:saved', ['lesson']);
			// Update the title in the curriculum row without re-adding the item
			$(document).trigger('learnkit:lesson:updated', [{ lesson_id: resp.data.lesson_id, lesson_title: resp.data.title }]);
		} else {
			// Fire event so curriculum JS can add the new item to the active section
			$(document).trigger('learnkit:lesson:created', [{
				lesson_id      : resp.data.lesson_id,
				lesson_title   : resp.data.title,
				lesson_type    : 'text',
				edit_url       : '',
				duration       : '',
				is_free_preview: false,
			}]);
		}
		closeCbLessonModal();
	})
	.fail(function(){
		$('#lk-cb-save-msg').text(learnkitCourseBuilder.i18n.requestFailedPleaseTry).show();
		$btn.prop('disabled', false).text( isEdit
			? learnkitCourseBuilder.i18n.updateLesson
			: learnkitCourseBuilder.i18n.addLesson
		);
	});
});

// ── Edit lesson: load data and open modal ─────────────────────────────────
$(document).on('learnkit:edit-lesson', function(e, lessonId, $item){
	resetCbForm();
	$('#lk-cb-modal-save').prop('disabled', true).text(learnkitCourseBuilder.i18n.loading);
	$cbOverlay.fadeIn(180);
	$('body').addClass('lk-modal-open');

	// Scripts that add per-item settings to this modal fill them from the curriculum row.
	$(document).trigger('learnkit:curriculum-item:open', ['lesson', $item]);

	$.post(learnkitAdmin.ajaxUrl, {
		action    : 'learnkit_load_lesson',
		nonce     : $('#lk-cb-lesson-form [name="learnkit_cb_lesson_nonce"]').val(),
		lesson_id : lessonId,
	})
	.done(function(resp){
		if (!resp.success) {
			$('#lk-cb-save-msg').text(resp.data || learnkitCourseBuilder.i18n.couldNotLoadLesson).show();
			$('#lk-cb-modal-save').prop('disabled', false).text(learnkitCourseBuilder.i18n.updateLesson);
			return;
		}
		var d = resp.data;
		$('#lk_cb_lesson_id').val(d.lesson_id);
		$('#lk_cb_lesson_title').val(d.title).focus();
		$('#lk_cb_lesson_slug').val(d.slug);
		$('#lk_cb_content_editor').html(d.content || '');
		$('#lk_cb_content').val(d.content || '');
		$('#lk_cb_preview').prop('checked', !! d.preview_lesson);
		$('#lk_cb_video_source').val(d.video_source || '').trigger('change');
		$('#lk_cb_video_url').val(d.video_url || '');
		$('#lk_cb_status').val(d.status || 'publish');

		$(document).trigger('learnkit:lesson-form:loaded', ['builder', d]);

		// Duration HH:MM:SS
		var parts = (d.duration || '00:00:00').split(':');
		$('#lk_cb_duration_h').val(parseInt(parts[0], 10) || 0);
		$('#lk_cb_duration_m').val(parseInt(parts[1], 10) || 0);
		$('#lk_cb_duration_s').val(parseInt(parts[2], 10) || 0);

		// Data is loaded — set button label then re-apply dirty tracking so button
		// stays dim until the user actually modifies something.
		$('#lk-cb-modal-save').text(learnkitCourseBuilder.i18n.updateLesson);
		if ( window.learnkitModalDirty ) {
			window.learnkitModalDirty( document.getElementById('lk-cb-modal-save'), document.getElementById('lk-cb-lesson-form') );
		}
	})
	.fail(function(){
		$('#lk-cb-save-msg').text(learnkitCourseBuilder.i18n.requestFailed).show();
		$('#lk-cb-modal-save').prop('disabled', false).text(learnkitCourseBuilder.i18n.updateLesson);
	});
});

})(jQuery);
