/**
 * LearnKit — Lesson player: video, progress, mark complete, notes, Q&A.
 */
/* global learnkitCoursePlayer */
(function ($) {
	var $player   = $( '#lk-player' );
	var lessonId  = $player.data( 'lesson-id' );
	var courseId  = $player.data( 'course-id' );
	var nonce     = $player.data( 'nonce' );
	var apiBase   = $player.data( 'api' );
	var savedPos  = parseInt( $player.data( 'saved-pos' ), 10 ) || 0;
	var completed = $player.data( 'completed' ) === 1;

	function api( method, path, data ) {
		return $.ajax({
			url        : apiBase + path,
			method     : method,
			contentType: 'application/json',
			data       : data ? JSON.stringify( data ) : undefined,
			beforeSend : function ( xhr ) { xhr.setRequestHeader( 'X-WP-Nonce', nonce ); },
		});
	}

	// ── Video resume position ─────────────────────────────────────────────
	var $video = $( '#lk-video-player' );
	if ( $video.is( 'video, audio' ) && savedPos > 0 ) {
		$video[0].currentTime = savedPos;
	}

	// Save position every 10s
	if ( $video.is( 'video, audio' ) ) {
		setInterval( function () {
			var pos = Math.floor( $video[0].currentTime );
			if ( pos > 0 ) {
				api( 'POST', '/lessons/' + lessonId + '/save-position', { position: pos } );
			}
		}, 10000 );

		// Auto-complete when 90% watched (gated on the "Auto Complete Topic" setting)
		if ( learnkitCoursePlayer.autoCompleteTopic ) {
		$video.on( 'timeupdate', function () {
			if ( completed ) return;
			var pct = this.currentTime / this.duration;
			if ( pct >= 0.9 ) {
				markComplete();
			}
		});
		}
	}

	// ── Mark complete ─────────────────────────────────────────────────────
	// Updates the UI in-place (no full page reload) from the rich response
	// shape returned by /lessons/{id}/complete. See \LearnKit\Modules\LessonManager::
	// compute_next_item_info for the data contract.
	function markComplete() {
		if ( completed ) return;
		completed = true;
		api( 'POST', '/lessons/' + lessonId + '/complete' ).done( function ( res ) {
			if ( ! res || ! res.success ) return;
			var d = res.data || {};

			// a) Mark the current lesson row complete in the sidebar.
			$( '.lk-ps-item--active' )
				.addClass( 'lk-ps-item--done lk-lesson-completed' );
			$( '.lk-ps-item--active .lk-ps-check' )
				.removeClass( 'dashicons-marker' )
				.addClass( 'dashicons-yes-alt lk-ps-check--done' );

			// Topbar button → completed pill
			$( '#lk-mark-complete' )
				.removeClass( 'lk-btn--success' )
				.addClass( 'lk-btn--completed' )
				.html( '<span class="dashicons dashicons-yes-alt"></span> ' + learnkitCoursePlayer.i18n.completed )
				.prop( 'disabled', true );

			// e) Progress bar — server returns `progress_percent`. Falls back
			// to legacy `progress_pct` for compatibility with older builds.
			var pct = ( d.progress_percent !== undefined ) ? d.progress_percent : d.progress_pct;
			if ( typeof pct === 'number' ) {
				$( '.lk-player__progress-fill' ).css( 'width', pct + '%' );
				$( '.lk-player__progress-label' ).text( pct + '%' );
				$( '.lk-player__sidebar-progress' ).text( pct + '% ' + learnkitCoursePlayer.i18n.complete );
			}

			// b/c/d) Next lesson state.
			if ( d.next_lesson_id ) {
				// By item key: lesson post N, quiz N and assignment N share the number.
				var $next = d.next_item_key
					? $( '.lk-ps-item' ).filter( function () { return $( this ).attr( 'data-item-key' ) === d.next_item_key; } )
					: $( '.lk-ps-item[data-lesson-id="' + d.next_lesson_id + '"]' );
				if ( 'unlocked' === d.next_lesson_status ) {
					$next.removeClass( 'lk-ps-item--locked' );
					$next.find( '.lk-ps-item-title--locked' )
						.removeClass( 'lk-ps-item-title--locked' );
					$next.find( '.dashicons-lock' ).remove();
					$next.find( '.lk-ps-lock-note' ).remove();

					// Make the row clickable if it was previously a span.
					var $title = $next.find( '.lk-ps-item-title' );
					if ( $title.is( 'span' ) && d.next_lesson_url ) {
						var $link = $( '<a class="lk-ps-item-title"></a>' ).attr( 'href', d.next_lesson_url );
						$link.append( $title.find( '.lk-ps-type-icon' ).clone() );
						$link.append( document.createTextNode( $title.clone().children().remove().end().text() ) );
						$title.replaceWith( $link );
					}

					// c) Auto-navigate after 1.5s — gives the student time to
					// see the ✓ tick and progress-bar animation before moving.
					// Gated on the "Auto Load Next Lesson" setting.
					if ( d.next_lesson_url && learnkitCoursePlayer.autoLoadNextLesson ) {
						setTimeout( function () {
							window.location.href = d.next_lesson_url;
						}, 1500 );
					}
				} else if ( 'locked' === d.next_lesson_status ) {
					$next.addClass( 'lk-ps-item--locked' );
					if ( d.unlock_condition_text ) {
						var $note = $next.find( '.lk-ps-lock-note' );
						if ( ! $note.length ) {
							$next.append( '<div class="lk-ps-lock-note" data-locked="1"></div>' );
							$note = $next.find( '.lk-ps-lock-note' );
						}
						$note.text( d.unlock_condition_text );
					}
				}
			}
		});
	}

	$( '#lk-mark-complete' ).on( 'click', markComplete );

	// ── Content tabs ──────────────────────────────────────────────────────
	$( '.lk-player__tab' ).on( 'click', function () {
		var tab = $( this ).data( 'tab' );
		$( '.lk-player__tab' ).removeClass( 'lk-player__tab--active' );
		$( this ).addClass( 'lk-player__tab--active' );
		$( '.lk-player__tab-panel' ).attr( 'hidden', '' );
		$( '#lk-tab-' + tab ).removeAttr( 'hidden' );
	});

	// ── Sidebar accordion ─────────────────────────────────────────────────
	$( '.lk-ps-section-header' ).on( 'click', function () {
		$( this ).parent().toggleClass( 'lk-ps-section--open' );
	});

	$( '#lk-sidebar-toggle' ).on( 'click', function () {
		$( '#lk-player-sidebar' ).toggleClass( 'lk-player__sidebar--hidden' );
		$( '#lk-player' ).toggleClass( 'lk-player--sidebar-hidden' );
	});

	// ── Notes (REST-backed) ───────────────────────────────────────────────
	if ( learnkitCoursePlayer.notesEnabled ) {
	var notesRest = learnkitCoursePlayer.notesRestUrl;
	var notesNonce = learnkitCoursePlayer.restNonce;
	var $editor    = $( '#lk-notes-editor' );
	var $status    = $( '#lk-notes-status' );
	var $saveBtn   = $( '#lk-notes-save' );
	var $delBtn    = $( '#lk-notes-delete' );
	var saveTimer;
	var lastSaved  = '';

	function setStatus( text, isError ) {
		$status.text( text ).css( 'color', isError ? '#b91c1c' : '#6b7280' );
	}

	function saveNote( manual ) {
		var note = $editor.val();
		if ( note === lastSaved ) {
			if ( manual ) setStatus( learnkitCoursePlayer.i18n.noChanges );
			return;
		}
		setStatus( learnkitCoursePlayer.i18n.saving );
		$.ajax({
			url: notesRest,
			method: 'POST',
			headers: { 'X-WP-Nonce': notesNonce },
			data: { note: note }
		}).done(function () {
			lastSaved = note;
			$delBtn.toggle( !! note );
			setStatus( learnkitCoursePlayer.i18n.saved );
			setTimeout(function(){ setStatus( '' ); }, 1800);
		}).fail(function () {
			setStatus( learnkitCoursePlayer.i18n.couldNotSaveTry, true );
		});
	}

	// Initial load
	$.ajax({
		url: notesRest,
		method: 'GET',
		headers: { 'X-WP-Nonce': notesNonce }
	}).done(function ( row ) {
		var val = ( row && row.note ) ? row.note : '';
		$editor.val( val );
		lastSaved = val;
		$delBtn.toggle( !! val );
	});

	// Debounced autosave
	$editor.on( 'input', function () {
		clearTimeout( saveTimer );
		setStatus( learnkitCoursePlayer.i18n.editing );
		saveTimer = setTimeout( function () { saveNote( false ); }, 1200 );
	});

	// Explicit save
	$saveBtn.on( 'click', function () { clearTimeout( saveTimer ); saveNote( true ); });

	// Delete
	$delBtn.on( 'click', function () {
		if ( ! confirm( learnkitCoursePlayer.i18n.deleteNotesForThis ) ) return;
		$.ajax({
			url: notesRest,
			method: 'DELETE',
			headers: { 'X-WP-Nonce': notesNonce }
		}).done(function () {
			$editor.val( '' );
			lastSaved = '';
			$delBtn.hide();
			setStatus( learnkitCoursePlayer.i18n.deleted );
			setTimeout(function(){ setStatus( '' ); }, 1800);
		});
	});
	}

	if ( learnkitCoursePlayer.qaEnabled ) {
	// -------- Q&A --------
	var qaBase       = learnkitCoursePlayer.qaRestUrl;
	var qaLessonBase = qaBase + '/lesson/' + learnkitCoursePlayer.lessonId;
	var qaNonce      = learnkitCoursePlayer.restNonce;
	var qaCanManage  = learnkitCoursePlayer.canManage;
	var $qaWrap      = $( '.lk-qa-wrap' );
	var $qaList      = $qaWrap.find( '.lk-qa-list' );

	function qaEsc( s ) { return $('<div/>').text( String( s == null ? '' : s ) ).html(); }

	function qaAuthRm( row ) {
		return qaCanManage || !! row.is_mine;
	}

	function qaRender( threads ) {
		if ( ! threads || ! threads.length ) {
			$qaList.html( '<p style="color:#6b7280;font-size:13px;">' + learnkitCoursePlayer.i18n.noQuestionsYetBe + '</p>' );
			return;
		}
		var html = '';
		threads.forEach( function ( q ) {
			var badge = parseInt( q.is_instructor, 10 ) ? ' <span class="lk-qa-badge" style="background:#dbeafe;color:#1e3a8a;font-size:10px;padding:1px 6px;border-radius:10px;margin-left:6px;">' + learnkitCoursePlayer.i18n.instructor + '</span>' : '';
			var resolved = ( q.status === 'resolved' );
			html += '<div class="lk-qa-thread" data-id="' + parseInt( q.id, 10 ) + '" style="border:1px solid #e5e7eb;border-radius:8px;padding:12px 14px;margin-bottom:10px;background:#fff;' + ( resolved ? 'opacity:.75;' : '' ) + '">';
			html += '<div style="display:flex;justify-content:space-between;gap:10px;margin-bottom:6px;">';
			html += '<strong style="font-size:13px;">' + qaEsc( q.author_name || learnkitCoursePlayer.i18n.student ) + badge + '</strong>';
			html += '<span style="font-size:11px;color:#9ca3af;">' + qaEsc( q.created_at ) + '</span>';
			html += '</div>';
			html += '<div style="font-size:13.5px;color:#1f2937;white-space:pre-wrap;">' + qaEsc( q.content ) + '</div>';

			html += '<div style="margin-top:8px;display:flex;gap:10px;font-size:12px;">';
			html += '<a href="#" class="lk-qa-reply-toggle" style="color:#2563eb;">' + learnkitCoursePlayer.i18n.reply + '</a>';
			if ( qaAuthRm( q ) ) {
				html += '<a href="#" class="lk-qa-resolve" style="color:#059669;">' + ( resolved ? learnkitCoursePlayer.i18n.reopen : learnkitCoursePlayer.i18n.markResolved ) + '</a>';
				html += '<a href="#" class="lk-qa-delete" style="color:#dc2626;">' + learnkitCoursePlayer.i18n.delete + '</a>';
			}
			html += '</div>';

			if ( q.replies && q.replies.length ) {
				html += '<div class="lk-qa-replies" style="margin-top:10px;padding-left:14px;border-left:2px solid #f3f4f6;">';
				q.replies.forEach( function ( r ) {
					var rbadge = parseInt( r.is_instructor, 10 ) ? ' <span style="background:#dbeafe;color:#1e3a8a;font-size:10px;padding:1px 6px;border-radius:10px;margin-left:6px;">' + learnkitCoursePlayer.i18n.instructor + '</span>' : '';
					html += '<div class="lk-qa-reply" data-id="' + parseInt( r.id, 10 ) + '" style="margin-top:8px;">';
					html += '<div style="display:flex;justify-content:space-between;gap:10px;">';
					html += '<strong style="font-size:12.5px;">' + qaEsc( r.author_name || '' ) + rbadge + '</strong>';
					html += '<span style="font-size:11px;color:#9ca3af;">' + qaEsc( r.created_at ) + '</span>';
					html += '</div>';
					html += '<div style="font-size:13px;color:#1f2937;white-space:pre-wrap;">' + qaEsc( r.content ) + '</div>';
					if ( qaAuthRm( r ) ) {
						html += '<div style="margin-top:4px;"><a href="#" class="lk-qa-delete" style="color:#dc2626;font-size:12px;">' + learnkitCoursePlayer.i18n.delete + '</a></div>';
					}
					html += '</div>';
				});
				html += '</div>';
			}

			html += '<form class="lk-qa-reply-form" style="display:none;margin-top:8px;">';
			html += '<textarea class="lk-input lk-w-full" rows="2" placeholder="' + learnkitCoursePlayer.i18n.writeAReply + '"></textarea>';
			html += '<div style="display:flex;justify-content:flex-end;margin-top:4px;"><button type="submit" class="lk-btn lk-btn--primary lk-btn--sm">' + learnkitCoursePlayer.i18n.reply + '</button></div>';
			html += '</form>';

			html += '</div>';
		});
		$qaList.html( html );
	}

	function qaLoad() {
		$.ajax({
			url: qaLessonBase,
			method: 'GET',
			headers: { 'X-WP-Nonce': qaNonce }
		}).done( qaRender ).fail(function(){
			$qaList.html( '<p style="color:#dc2626;font-size:13px;">' + learnkitCoursePlayer.i18n.failedToLoadQuestions + '</p>' );
		});
	}

	$qaWrap.on( 'submit', '.lk-qa-ask', function ( e ) {
		e.preventDefault();
		var $ta = $(this).find( 'textarea' );
		var content = $.trim( $ta.val() );
		if ( ! content ) return;
		$.ajax({
			url: qaLessonBase,
			method: 'POST',
			headers: { 'X-WP-Nonce': qaNonce },
			data: { content: content }
		}).done(function(){ $ta.val( '' ); qaLoad(); });
	});

	$qaWrap.on( 'click', '.lk-qa-reply-toggle', function ( e ) {
		e.preventDefault();
		$(this).closest( '.lk-qa-thread' ).find( '.lk-qa-reply-form' ).toggle().find( 'textarea' ).focus();
	});

	$qaWrap.on( 'submit', '.lk-qa-reply-form', function ( e ) {
		e.preventDefault();
		var $form = $(this);
		var $thread = $form.closest( '.lk-qa-thread' );
		var id = parseInt( $thread.data( 'id' ), 10 );
		var content = $.trim( $form.find( 'textarea' ).val() );
		if ( ! content ) return;
		$.ajax({
			url: qaBase + '/' + id + '/reply',
			method: 'POST',
			headers: { 'X-WP-Nonce': qaNonce },
			data: { content: content }
		}).done(function(){ qaLoad(); });
	});

	$qaWrap.on( 'click', '.lk-qa-delete', function ( e ) {
		e.preventDefault();
		if ( ! confirm( learnkitCoursePlayer.i18n.deleteThis ) ) return;
		var $el = $(this).closest( '.lk-qa-reply, .lk-qa-thread' );
		var id  = parseInt( $el.data( 'id' ), 10 );
		$.ajax({
			url: qaBase + '/' + id,
			method: 'DELETE',
			headers: { 'X-WP-Nonce': qaNonce }
		}).done( qaLoad );
	});

	$qaWrap.on( 'click', '.lk-qa-resolve', function ( e ) {
		e.preventDefault();
		var id = parseInt( $(this).closest( '.lk-qa-thread' ).data( 'id' ), 10 );
		$.ajax({
			url: qaBase + '/' + id + '/resolve',
			method: 'POST',
			headers: { 'X-WP-Nonce': qaNonce }
		}).done( qaLoad );
	});

	qaLoad();
	}

})(jQuery);
