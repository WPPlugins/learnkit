/**
 * LearnKit — Lessons: create / edit modal, bulk actions, attach to course.
 */
/* global learnkitLessonList */
(function($){
	'use strict';

	var mediaFrame    = null;
	var htmlMode      = false;
	var savedSelection = null;

	// ─── Open / Close ────────────────────────────────────────────────────────

	function openModal() {
		$('#lk-lesson-modal-overlay').fadeIn(180);
		$('body').addClass('lk-modal-open');
		$('#lk_lesson_title').focus();
	}

	function closeModal() {
		$('#lk-lesson-modal-overlay').fadeOut(160);
		$('body').removeClass('lk-modal-open');
		resetForm();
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
	$( document ).on( 'input', '#lk_video_url', function () { clearMediaError( $( '#lk_video_url' ), $( '#lk_video_url_error' ) ); } );

	function resetForm() {
		clearMediaError( $( '#lk_video_url' ), $( '#lk_video_url_error' ) );
		$('#lk-add-lesson-form')[0].reset();
		$('#lk_lesson_id').val('0');
		$('#lk_lesson_slug').val('');
		$('#lk_lesson_content').val('');
		$('#lk_lesson_content_editor').empty();
		$('#lk_video_url').val('');
		$('#lk-video-url-wrap').hide();
		$('#lk_lesson_content_html').val('').hide();
		htmlMode = false;
		$('#lk_feature_image_id').val('0');
		$('#lk-feature-preview').hide();
		$('#lk-feature-img').attr('src','');
		$('#lk-feature-placeholder').show();
		$(document).trigger('learnkit:lesson-form:reset', ['lessons']);
		$('#lk-lesson-save-msg').hide();
		$('#lk-modal-save').prop('disabled', false).text(learnkitLessonList.i18n.addLesson);
		$('#lk-modal-title').html('<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px;vertical-align:middle;opacity:.7"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>' + learnkitLessonList.i18n.addNewLesson);
	}

	$(document).on('click', '#lk-open-add-lesson, #lk-open-add-lesson-empty', function(){
		resetForm();
		openModal();
	});
	$(document).on('click', '#lk-modal-close, #lk-modal-cancel', closeModal);

	// Close on overlay backdrop click
	$('#lk-lesson-modal-overlay').on('click', function(e){
		if ( $(e.target).is('#lk-lesson-modal-overlay') ) closeModal();
	});

	// Fullscreen toggle
	$('#lk-modal-fullscreen').on('click', function(){
		$('#lk-lesson-modal').toggleClass('lk-lesson-modal--fullscreen');
		$(this).attr('title', $('#lk-lesson-modal').hasClass('lk-lesson-modal--fullscreen')
			? learnkitLessonList.i18n.collapse
			: learnkitLessonList.i18n.expand
		);
	});

	// ESC key closes
	$(document).on('keydown', function(e){
		if ( e.key === 'Escape' && $('#lk-lesson-modal-overlay').is(':visible') ) closeModal();
	});

	// ─── WP media uploader: freeze/restore overlay ───────────────────────────
	var mediaCheckInterval = null;

	function freezeOverlay() {
		$('#lk-lesson-modal-overlay').css('pointer-events', 'none');
		// Poll every 150ms — restore as soon as media modal is gone
		mediaCheckInterval = setInterval(function(){
			if ( ! $('.media-modal:visible').length ) {
				restoreOverlay();
			}
		}, 150);
	}

	function restoreOverlay() {
		clearInterval( mediaCheckInterval );
		mediaCheckInterval = null;
		$('#lk-lesson-modal-overlay').css('pointer-events', '');
	}

	function openMediaFrame( frame ) {
		frame.on( 'open',   freezeOverlay );
		frame.on( 'close',  restoreOverlay );
		frame.on( 'escape', restoreOverlay );
		frame.open();
	}
	// Shared with scripts that add fields to this modal.
	learnkitLessonList.openMediaFrame = openMediaFrame;

	// ─── Video source → show/hide URL input ─────────────────────────────────

	function toggleVideoUrl() {
		var src = $('#lk_video_source').val();
		if ( src ) {
			var placeholders = {
				youtube:  learnkitLessonList.i18n.pasteYoutubeUrl,
				vimeo:    learnkitLessonList.i18n.pasteVimeoUrl,
				bunnycdn: learnkitLessonList.i18n.pasteBunnycdnUrl,
				self:     learnkitLessonList.i18n.pasteSelfHostedVideo,
				external: learnkitLessonList.i18n.pasteExternalUrl,
				embed:    learnkitLessonList.i18n.pasteEmbedIframeCode
			};
			$('#lk_video_url').attr('placeholder', placeholders[src] || learnkitLessonList.i18n.pasteVideoUrl);
			$('#lk-video-url-wrap').css('display', 'flex');
		} else {
			$('#lk-video-url-wrap').css('display', 'none');
		}
	}

	$('#lk_video_source').on('change', toggleVideoUrl);

	// ─── Auto-generate slug from title ──────────────────────────────────────

	$('#lk_lesson_title').on('input', function(){
		if ( ! $('#lk_lesson_slug').data('manual') ) {
			var slug = $(this).val()
				.toLowerCase()
				.replace(/[^\w\s-]/g,'')
				.replace(/\s+/g,'-')
				.replace(/-+/g,'-');
			$('#lk_lesson_slug').val(slug);
		}
	});

	$('#lk_lesson_slug').on('input', function(){
		$(this).data('manual', this.value !== '');
	});

	// ─── Rich-text editor (contenteditable) ─────────────────────────────────

	var editor = document.getElementById('lk_lesson_content_editor');

	// Toolbar button commands
	$(document).on('click', '.lk-editor-btn[data-cmd]', function(e){
		e.preventDefault();
		var cmd = $(this).data('cmd');
		var val = $(this).data('val') || null;
		editor.focus();
		document.execCommand(cmd, false, val);
		editor.focus();
	});

	// Select dropdowns (formatBlock, fontName)
	$(document).on('change', '.lk-editor-select[data-cmd]', function(){
		var cmd = $(this).data('cmd');
		var val = $(this).val();
		editor.focus();
		document.execCommand(cmd, false, val);
		editor.focus();
	});

	// Foreground color
	$('#lk-btn-forecolor').on('click', function(e){
		if ( ! $(e.target).is('input') ) {
			$('#lk-forecolor-pick').click();
		}
	});
	$('#lk-forecolor-pick').on('input change', function(){
		editor.focus();
		document.execCommand('foreColor', false, this.value);
	});

	// Highlight color
	$('#lk-btn-hilite').on('click', function(e){
		if ( ! $(e.target).is('input') ) {
			$('#lk-hilite-pick').click();
		}
	});
	$('#lk-hilite-pick').on('input change', function(){
		editor.focus();
		document.execCommand('hiliteColor', false, this.value);
	});

	// Insert link
	$('#lk-insert-link').on('click', function(){
		var url = prompt(learnkitLessonList.i18n.enterUrl, 'https://');
		if ( url ) {
			editor.focus();
			document.execCommand('createLink', false, url);
		}
	});

	// Insert image via WP media
	$('#lk-insert-image').on('click', function(){
		if ( ! window.wp || ! wp.media ) return;
		var frame = wp.media({ title: learnkitLessonList.i18n.insertImage, button: { text: learnkitLessonList.i18n.insert }, multiple: false });
		frame.on('select', function(){
			var att = frame.state().get('selection').first().toJSON();
			editor.focus();
			var img = document.createElement('img');
			img.src = att.url;
			img.alt = att.alt || '';
			img.style.maxWidth = '100%';
			document.execCommand('insertHTML', false, img.outerHTML);
		});
		openMediaFrame( frame );
	});

	// HTML source toggle
	$('#lk-toggle-html').on('click', function(){
		if ( ! htmlMode ) {
			$('#lk_lesson_content_html').val( $(editor).html() ).show();
			$(editor).hide();
			htmlMode = true;
			$(this).addClass('lk-editor-btn--active');
		} else {
			$(editor).html( $('#lk_lesson_content_html').val() ).show();
			$('#lk_lesson_content_html').hide();
			htmlMode = false;
			$(this).removeClass('lk-editor-btn--active');
		}
	});

	// PDF / Audio — open WP media picker
	$('#lk-insert-pdf').on('click', function(){
		if ( ! window.wp || ! wp.media ) return;
		var frame = wp.media({ title: learnkitLessonList.i18n.selectPdf, library: { type: 'application/pdf' }, button: { text: learnkitLessonList.i18n.insert }, multiple: false });
		frame.on('select', function(){
			var att = frame.state().get('selection').first().toJSON();
			editor.focus();
			var link = document.createElement('a');
			link.href = att.url;
			link.target = '_blank';
			link.rel = 'noopener';
			link.className = 'lk-pdf-link';
			link.textContent = att.filename || att.url;
			document.execCommand('insertHTML', false, link.outerHTML);
		});
		openMediaFrame( frame );
	});

	$('#lk-insert-audio').on('click', function(){
		if ( ! window.wp || ! wp.media ) return;
		var frame = wp.media({ title: learnkitLessonList.i18n.selectAudio, library: { type: 'audio' }, button: { text: learnkitLessonList.i18n.insert }, multiple: false });
		frame.on('select', function(){
			var att = frame.state().get('selection').first().toJSON();
			editor.focus();
			var audio = document.createElement('audio');
			audio.controls = true;
			audio.src = att.url;
			document.execCommand('insertHTML', false, audio.outerHTML);
		});
		openMediaFrame( frame );
	});

	// ─── Feature Image upload ────────────────────────────────────────────────

	$('#lk-upload-feature-btn, #lk-feature-image-zone').on('click', function(e){
		if ( ! window.wp || ! wp.media ) return;
		if ( mediaFrame ) { openMediaFrame( mediaFrame ); return; }
		mediaFrame = wp.media({
			title   : learnkitLessonList.i18n.selectFeatureImage,
			button  : { text: learnkitLessonList.i18n.useAsFeatureImage },
			library : { type: 'image' },
			multiple: false
		});
		mediaFrame.on('select', function(){
			var att = mediaFrame.state().get('selection').first().toJSON();
			$('#lk_feature_image_id').val( att.id );
			$('#lk-feature-img').attr('src', att.sizes && att.sizes.medium ? att.sizes.medium.url : att.url);
			$('#lk-feature-preview').show();
			$('#lk-feature-placeholder').hide();
		});
		openMediaFrame( mediaFrame );
	});

	$('#lk-remove-feature-image').on('click', function(e){
		e.stopPropagation();
		$('#lk_feature_image_id').val('0');
		$('#lk-feature-preview').hide();
		$('#lk-feature-img').attr('src','');
		$('#lk-feature-placeholder').show();
		mediaFrame = null;
	});

	// ─── Save lesson via AJAX ────────────────────────────────────────────────

	// ─── Edit lesson button — load into modal ───────────────────────────────
	$(document).on('click', '.lk-lesson-edit-btn', function(e){
		e.preventDefault();
		var lid = $(this).data('lesson-id');
		if ( ! lid ) return;

		// Show modal in loading state
		$('#lk-modal-title').html(learnkitLessonList.i18n.loading);
		$('#lk-modal-save').prop('disabled', true).text(learnkitLessonList.i18n.loading);
		openModal();

		$.post(
			learnkitLessonList.ajaxUrl,
			{
				action:     'learnkit_load_lesson',
				lesson_id:  lid,
				nonce:      $('#lk-add-lesson-form [name="learnkit_lesson_nonce"]').val()
			},
			function(resp){
				if ( ! resp.success ) {
					showMsg( resp.data || learnkitLessonList.i18n.failedToLoadLesson, 'error' );
					return;
				}
				var d = resp.data;
				$('#lk_lesson_id').val( d.lesson_id );
				$('#lk_lesson_title').val( d.title );
				$('#lk_lesson_slug').val( d.slug ).data('manual', true);
				$('#lk_lesson_content_editor').html( d.content );
				$('#lk_lesson_content').val( d.content );
				$('#lk_preview_lesson').prop('checked', d.preview_lesson );
				$('#lk_video_source').val( d.video_source || '' ).trigger('change');
				$('#lk_video_url').val( d.video_url || '' );

				// Duration
				var dur = (d.duration || '00:00:00').split(':');
				$('#lk_duration_h').val( parseInt(dur[0]) || 0 );
				$('#lk_duration_m').val( parseInt(dur[1]) || 0 );
				$('#lk_duration_s').val( parseInt(dur[2]) || 0 );

				// Feature image
				if ( d.feature_image_id && d.feature_image_url ) {
					$('#lk_feature_image_id').val( d.feature_image_id );
					$('#lk-feature-img').attr('src', d.feature_image_url);
					$('#lk-feature-preview').show();
					$('#lk-feature-placeholder').hide();
				}

				$(document).trigger('learnkit:lesson-form:loaded', ['lessons', d]);

				$('#lk-modal-title').html('<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px;vertical-align:middle;opacity:.7"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>' + learnkitLessonList.i18n.editLesson);
				$('#lk-modal-save').prop('disabled', false).text(learnkitLessonList.i18n.updateLesson);
			}
		).fail(function(){
			showMsg(learnkitLessonList.i18n.requestFailed, 'error');
		});
	});

	$('#lk-modal-save').on('click', function(){
		var title = $.trim( $('#lk_lesson_title').val() );
		if ( ! title ) {
			$('#lk_lesson_title').addClass('lk-input-error').focus();
			return;
		}
		$('#lk_lesson_title').removeClass('lk-input-error');

		// Sync editor content
		if ( htmlMode ) {
			$(editor).html( $('#lk_lesson_content_html').val() );
			htmlMode = false;
		}
		$('#lk_lesson_content').val( $(editor).html() );

		var isEdit = parseInt( $('#lk_lesson_id').val() ) > 0;
		var $btn = $(this).prop('disabled', true).text(learnkitLessonList.i18n.saving);
		$('#lk-lesson-save-msg').hide();

		$.post(
			learnkitLessonList.ajaxUrl,
			$('#lk-add-lesson-form').serialize() + '&action=learnkit_save_lesson',
			function(resp){
				if ( resp.success ) {
					var successMsg = isEdit
						? learnkitLessonList.i18n.lessonUpdatedSuccessfully
						: learnkitLessonList.i18n.lessonAddedSuccessfully;
					showMsg( successMsg, 'success');
					if ( isEdit ) {
						updateRow( resp.data );
					} else {
						appendRow( resp.data );
					}
					setTimeout(closeModal, 1200);
				} else {
					showMsg( mediaError( $( '#lk_video_url' ), $( '#lk_video_url_error' ), resp.data ) || learnkitLessonList.i18n.somethingWentWrong, 'error');
					var btnText = isEdit
						? learnkitLessonList.i18n.updateLesson
						: learnkitLessonList.i18n.addLesson;
					$btn.prop('disabled', false).text( btnText );
				}
			}
		).fail(function(){
			showMsg(learnkitLessonList.i18n.requestFailedPleaseTry, 'error');
			var btnText = isEdit
				? learnkitLessonList.i18n.updateLesson
				: learnkitLessonList.i18n.addLesson;
			$btn.prop('disabled', false).text( btnText );
		});
	});

	function showMsg(msg, type) {
		$('#lk-lesson-save-msg')
			.removeClass('lk-msg-success lk-msg-error')
			.addClass('lk-msg-' + type)
			.text(msg)
			.show();
	}

	function buildRow(data) {
		var statusCls   = data.status === 'publish' ? 'lk-status-pill--published' : 'lk-status-pill--draft';
		var statusLabel = data.status === 'publish'
			? learnkitLessonList.i18n.published
			: learnkitLessonList.i18n.draft;
		return '<tr data-lesson-row="' + data.lesson_id + '">' +
			'<td><input type="checkbox" class="lk-row-check" value="' + data.lesson_id + '"></td>' +
			'<td class="lk-cell-title">' +
				'<a href="#" class="lk-lesson-edit-btn" data-lesson-id="' + data.lesson_id + '">' + $('<span>').text(data.title).html() + '</a>' +
				'<div class="lk-cell-meta"><span>ID: ' + data.lesson_id + '</span></div>' +
			'</td>' +
			'<td style="color:var(--lk-text-muted,#6b7280);font-size:12px;">' + data.date + '</td>' +
			'<td style="font-size:13px;">' + $('<span>').text(data.author).html() + '</td>' +
			'<td style="font-size:13px;color:var(--lk-text-muted,#6b7280);">—</td>' +
			'<td><button class="lk-status-pill ' + statusCls + '" type="button">' + statusLabel + ' <span class="lk-caret">&#9662;</span></button></td>' +
			'<td><div class="lk-action-cell">' +
				'<button type="button" class="lk-action-icon-btn lk-lesson-edit-btn" data-lesson-id="' + data.lesson_id + '"><span class="dashicons dashicons-edit"></span></button>' +
			'</div></td>' +
		'</tr>';
	}

	function appendRow(data) {
		var emptyRow = $('#lk-lessons-table .lk-empty-table');
		if ( emptyRow.length ) emptyRow.remove();
		$('#lk-lessons-tbody').prepend( buildRow(data) );
	}

	function updateRow(data) {
		var $row = $('#lk-lessons-tbody').find('[data-lesson-row="' + data.lesson_id + '"]');
		if ( $row.length ) {
			$row.replaceWith( buildRow(data) );
		} else {
			appendRow(data);
		}
	}


	// ─── Bulk actions ────────────────────────────────────────────────────────────

	var bulkNonce  = learnkitLessonList.lessonBulkNonce;
	var atcCourses = null; // cached after first load

	function getSelected() {
		return $('.lk-row-check:checked').map( function() { return parseInt( this.value, 10 ); } ).get();
	}

	function updateBulkBar() {
		var ids = getSelected();
		if ( ids.length ) {
			$('#lk-bulk-count').text( ids.length + ' ' + ( ids.length === 1
				? learnkitLessonList.i18n.lessonSelected
				: learnkitLessonList.i18n.lessonsSelected
			) );
			$('#lk-bulk-bar').css( 'display', 'flex' );
		} else {
			$('#lk-bulk-bar').hide();
			$('#lk-bulk-action').val('');
		}
		var total   = $('.lk-row-check').length;
		var checked = ids.length;
		$('#lk-select-all')
			.prop( 'checked', checked > 0 && checked === total )
			.prop( 'indeterminate', checked > 0 && checked < total );
	}

	$('#lk-select-all').on( 'change', function() {
		$('.lk-row-check').prop( 'checked', this.checked );
		updateBulkBar();
	});

	$(document).on( 'change', '.lk-row-check', function() {
		updateBulkBar();
	});

	$('#lk-bulk-deselect').on( 'click', function() {
		$('.lk-row-check, #lk-select-all').prop( 'checked', false );
		updateBulkBar();
	});

	$('#lk-bulk-apply').on( 'click', function() {
		var action = $('#lk-bulk-action').val();
		var ids    = getSelected();
		if ( ! action ) {
			if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'warning', title: learnkitLessonList.i18n.pleaseSelectABulk });
			return;
		}
		if ( ! ids.length ) {
			if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'warning', title: learnkitLessonList.i18n.pleaseSelectAtLeast });
			return;
		}
		if ( 'delete' === action ) {
			doBulkDelete( ids );
		} else if ( 'add_to_course' === action ) {
			openAtcModal( ids );
		}
	});

	// ─── Bulk delete ─────────────────────────────────────────────────────────────

	async function doBulkDelete( ids ) {
		var ok = window.learnkitUI ? await window.learnkitUI.confirm({
			title:   learnkitLessonList.i18n.moveToTrash,
			message: learnkitLessonList.i18n.theSelectedLessonS,
			okLabel: learnkitLessonList.i18n.moveToTrash2,
			danger:  true,
		}) : true;
		if ( ! ok ) {
			return;
		}
		var $btn = $('#lk-bulk-apply').prop( 'disabled', true ).text( learnkitLessonList.i18n.deleting );
		$.post(
			learnkitLessonList.ajaxUrl,
			{ action: 'learnkit_bulk_delete_lessons', ids: ids, nonce: bulkNonce },
			function( resp ) {
				$btn.prop( 'disabled', false ).text( learnkitLessonList.i18n.apply );
				if ( resp.success ) {
					$.each( resp.data.deleted, function( i, id ) {
						$('[data-lesson-row="' + id + '"]').fadeOut( 300, function() { $(this).remove(); });
					});
					$('.lk-row-check:checked').prop( 'checked', false );
					updateBulkBar();
					showBulkNotice( resp.data.deleted.length + ' ' + learnkitLessonList.i18n.lessonSMovedTo, 'success' );
				} else {
					showBulkNotice( resp.data || learnkitLessonList.i18n.deleteFailed, 'error' );
				}
			}
		).fail( function() {
			$btn.prop( 'disabled', false ).text( learnkitLessonList.i18n.apply );
			showBulkNotice( learnkitLessonList.i18n.requestFailed, 'error' );
		});
	}

	// ─── Add-to-Course modal ──────────────────────────────────────────────────────

	function openAtcModal( ids ) {
		$('#lk-atc-count').text( ids.length );
		$('#lk-atc-confirm').data( 'ids', ids ).prop( 'disabled', true );
		$('#lk-atc-error').hide();
		$('#lk-atc-search').val('');
		$('input[name="lk_atc_course"]').prop( 'checked', false );

		if ( atcCourses === null ) {
			$('#lk-atc-list').html( '<p style="padding:16px;text-align:center;margin:0;font-size:13px;color:var(--lk-text-muted,#6b7280);">' + learnkitLessonList.i18n.loadingCourses + '</p>' );
			$.post(
				learnkitLessonList.ajaxUrl,
				{ action: 'learnkit_get_courses_for_selector', nonce: bulkNonce },
				function( resp ) {
					if ( resp.success ) {
						atcCourses = resp.data;
						renderAtcList( atcCourses );
					} else {
						$('#lk-atc-list').html( '<p style="padding:16px;text-align:center;margin:0;font-size:13px;color:var(--lk-text-muted,#6b7280);">' + learnkitLessonList.i18n.couldNotLoadCourses + '</p>' );
					}
				}
			).fail( function() {
				$('#lk-atc-list').html( '<p style="padding:16px;text-align:center;margin:0;font-size:13px;color:var(--lk-text-muted,#6b7280);">' + learnkitLessonList.i18n.requestFailed + '</p>' );
			});
		} else {
			renderAtcList( atcCourses );
		}

		$('#lk-atc-overlay').fadeIn( 180 );
		$('body').addClass('lk-modal-open');
	}

	function renderAtcList( courses ) {
		var q        = $.trim( $('#lk-atc-search').val() ).toLowerCase();
		var filtered = q
			? courses.filter( function( c ) { return c.title.toLowerCase().indexOf(q) !== -1; } )
			: courses;

		if ( ! filtered.length ) {
			$('#lk-atc-list').html( '<p style="padding:16px;text-align:center;margin:0;font-size:13px;color:var(--lk-text-muted,#6b7280);">' + learnkitLessonList.i18n.noCoursesFound + '</p>' );
			return;
		}

		var html = '';
		$.each( filtered, function( i, course ) {
			html += '<label style="display:flex;align-items:center;gap:10px;padding:9px 14px;cursor:pointer;font-size:13px;' + ( i < filtered.length - 1 ? 'border-bottom:1px solid var(--lk-border,#e5e7eb);' : '' ) + '">' +
				'<input type="radio" name="lk_atc_course" value="' + parseInt( course.id, 10 ) + '" style="margin:0;flex-shrink:0;">' +
				'<span>' + $('<span>').text( course.title ).html() + '</span>' +
				'</label>';
		});
		$('#lk-atc-list').html( html );
	}

	$('#lk-atc-search').on( 'input', function() {
		if ( atcCourses ) renderAtcList( atcCourses );
	});

	$(document).on( 'change', 'input[name="lk_atc_course"]', function() {
		$('#lk-atc-confirm').prop( 'disabled', false );
		$('#lk-atc-error').hide();
	});

	function closeAtcModal() {
		$('#lk-atc-overlay').fadeOut( 160 );
		$('body').removeClass('lk-modal-open');
	}

	$('#lk-atc-overlay').on( 'click', function( e ) {
		if ( $(e.target).is('#lk-atc-overlay') ) closeAtcModal();
	});

	$(document).on( 'click', '#lk-atc-close, #lk-atc-cancel', closeAtcModal );

	$(document).on( 'keydown', function( e ) {
		if ( e.key === 'Escape' && $('#lk-atc-overlay').is(':visible') ) closeAtcModal();
	});

	$('#lk-atc-confirm').on( 'click', function() {
		var courseId = parseInt( $('input[name="lk_atc_course"]:checked').val(), 10 );
		var ids      = $(this).data('ids');

		if ( ! courseId ) {
			$('#lk-atc-error').text( learnkitLessonList.i18n.pleaseSelectACourse ).show();
			return;
		}

		$('#lk-atc-error').hide();
		var $btn = $(this).prop( 'disabled', true ).text( learnkitLessonList.i18n.adding );

		$.post(
			learnkitLessonList.ajaxUrl,
			{ action: 'learnkit_bulk_add_to_course', ids: ids, course_id: courseId, nonce: bulkNonce },
			function( resp ) {
				$btn.prop( 'disabled', false ).text( learnkitLessonList.i18n.addToCourse );
				if ( resp.success ) {
					closeAtcModal();
					$('.lk-row-check:checked').prop( 'checked', false );
					updateBulkBar();
					showBulkNotice( resp.data.added + ' ' + learnkitLessonList.i18n.lessonSAddedTo, 'success' );
				} else {
					$('#lk-atc-error').text( resp.data || learnkitLessonList.i18n.failedToAddLessons ).show();
				}
			}
		).fail( function() {
			$btn.prop( 'disabled', false ).text( learnkitLessonList.i18n.addToCourse );
			$('#lk-atc-error').text( learnkitLessonList.i18n.requestFailed ).show();
		});
	});

	// ─── Inline notice (bulk feedback) ───────────────────────────────────────────

	function showBulkNotice( msg, type ) {
		var cls = 'success' === type ? 'notice-success' : 'notice-error';
		var $n  = $('<div class="notice ' + cls + ' is-dismissible" style="margin:10px 0"><p></p></div>');
		$n.find('p').text( msg );
		$('.lk-main-card:first').before( $n );
		setTimeout( function() { $n.fadeOut( 400, function() { $(this).remove(); }); }, 4000 );
	}

}(jQuery));
