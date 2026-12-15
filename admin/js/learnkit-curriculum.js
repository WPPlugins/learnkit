/* ==========================================================================
   LearnKit — Curriculum Builder JS
   Requires: jQuery, Sortable.js (loaded by admin when on course-edit page)
   Data:     window.learnkitCourseEditor  { courseId, nonce, apiBase, curriculum, i18n }
   ========================================================================== */
(function ($) {
	'use strict';

	var cfg        = window.learnkitCourseEditor || {};
	var courseId   = parseInt( cfg.courseId, 10 ) || 0;  // wp_localize_script sends strings; ensure int
	var apiBase    = cfg.apiBase   || '';
	var nonce      = cfg.nonce     || '';
	var i18n       = cfg.i18n      || {};
	var curriculum = cfg.curriculum || [];

	// Always run even without courseId so the Add Curriculum form shows on new courses.
	// API calls that need courseId are guarded inside their handlers.

	// ── API helpers ──────────────────────────────────────────────────────────

	function api( method, path, data ) {
		return $.ajax({
			url         : apiBase + path,
			method      : method,
			contentType : 'application/json',
			data        : data ? JSON.stringify( data ) : undefined,
			beforeSend  : function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', nonce );
			},
		}).done( function () {
			// Any non-GET request is a mutation — tell the course form it's dirty
			// so the Save button re-enables.
			if ( method && method.toUpperCase() !== 'GET' ) {
				$( document ).trigger( 'learnkit:curriculum-changed' );
			}
		});
	}

	// ── Toast ────────────────────────────────────────────────────────────────

	var $toast = null;
	function toast( msg, type ) {
		if ( ! $toast ) {
			$toast = $( '<div class="lk-toast"></div>' ).appendTo( 'body' );
		}
		$toast.removeClass( 'lk-toast--success lk-toast--error lk-toast--visible' )
		      .text( msg )
		      .addClass( 'lk-toast--' + ( type || 'success' ) );
		setTimeout( function () { $toast.addClass( 'lk-toast--visible' ); }, 10 );
		setTimeout( function () { $toast.removeClass( 'lk-toast--visible' ); }, 3000 );
	}

	// ── Render ───────────────────────────────────────────────────────────────

	var $builder = $( '#lk-curriculum-builder' );

	function lessonTypeIcon( type ) {
		var icons = {
			video      : 'dashicons-video-alt3',
			text       : 'dashicons-text-page',
			audio      : 'dashicons-format-audio',
			pdf        : 'dashicons-media-document',
			iframe     : 'dashicons-embed-generic',
			quiz       : 'dashicons-feedback',
			assignment : 'dashicons-portfolio',
		};
		return icons[ type ] || 'dashicons-text-page';
	}

	function buildItemHtml( item ) {
		var type    = item.lesson_type || 'text';
		var editUrl = item.edit_url    || '';
		return '<div class="lk-ci-item"' +
				' data-item-id="'     + item.item_id    + '"' +
				' data-lesson-id="'   + item.lesson_id  + '"' +
				' data-lesson-type="' + type            + '"' +
				' data-edit-url="'    + editUrl         + '">' +
			'<span class="lk-ci-handle dashicons dashicons-move"></span>' +
			'<span class="dashicons ' + lessonTypeIcon( type ) + ' lk-ci-type-icon"></span>' +
			'<span class="lk-ci-title">' + $( '<span>' ).text( item.lesson_title ).html() + '</span>' +
			( item.duration ? '<span class="lk-ci-duration">' + $( '<span>' ).text( item.duration ).html() + '</span>' : '' ) +
			( item.is_free_preview ? '<span class="lk-ci-free lk-badge lk-badge--green">Free</span>' : '' ) +
			'<div class="lk-ci-actions">' +
				'<label class="lk-ci-free-toggle" title="Free Preview">' +
					'<input type="checkbox" class="lk-ci-free-check" ' + ( item.is_free_preview ? 'checked' : '' ) + '>' +
					'<span>Free</span>' +
				'</label>' +
				'<button type="button" class="lk-icon-btn lk-ci-edit-item" title="Edit">' +
					'<span class="dashicons dashicons-edit"></span>' +
				'</button>' +
				'<button type="button" class="lk-icon-btn lk-icon-btn--danger lk-ci-delete-item" title="Remove">' +
					'<span class="dashicons dashicons-trash"></span>' +
				'</button>' +
			'</div>' +
		'</div>';
	}

	function buildSectionHtml( section ) {
		var items = '';
		( section.items || [] ).forEach( function ( item ) {
			items += buildItemHtml( item );
		});

		var title = $( '<span>' ).text( section.title ).html();

		return '<div class="lk-ci-section" data-section-id="' + section.section_id + '">' +
			'<div class="lk-ci-section-header">' +
				'<span class="lk-ci-handle dashicons dashicons-menu"></span>' +
				'<span class="lk-ci-section-name" contenteditable="true" spellcheck="false">' + title + '</span>' +
				'<div class="lk-ci-section-actions">' +
					'<button type="button" class="lk-ci-section-menu-btn lk-icon-btn" title="Options">' +
						'<span style="font-size:16px;line-height:1;letter-spacing:1px;">&#8943;</span>' +
					'</button>' +
					'<button type="button" class="lk-ci-section-chevron lk-icon-btn lk-ci-toggle-section" title="Collapse">' +
						'<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="18 15 12 9 6 15"/></svg>' +
					'</button>' +
				'</div>' +
			'</div>' +
			'<div class="lk-ci-section-body">' +
				'<div class="lk-ci-items sortable-items">' + items + '</div>' +
				'<div class="lk-ci-add-row">' +
					'<button type="button" class="lk-ci-add-content-btn" data-section-id="' + section.section_id + '">' +
						'<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>' +
						' Add Content' +
					'</button>' +
					'<button type="button" class="lk-ci-delete-section lk-ci-del-link" title="Delete section">' +
						'<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>' +
						' Delete' +
					'</button>' +
				'</div>' +
			'</div>' +
		'</div>';
	}

	function render( data ) {
		$builder.empty();
		if ( data.length ) {
			data.forEach( function ( section ) {
				$builder.append( buildSectionHtml( section ) );
			});
			initSortable();
		}
	}

	// ── Sortable ─────────────────────────────────────────────────────────────

	function initSortable() {
		if ( window.Sortable ) {
			new Sortable( $builder[0], {
				handle    : '.lk-ci-section > .lk-ci-section-header > .lk-ci-handle',
				animation : 150,
				ghostClass: 'lk-ci-ghost',
				onEnd     : persistSectionOrder,
			});

			$builder.find( '.lk-ci-items' ).each( function () {
				new Sortable( this, {
					group     : 'lk-curriculum-items',
					handle    : '.lk-ci-handle',
					animation : 150,
					ghostClass: 'lk-ci-ghost',
					onEnd     : persistItemOrder,
				});
			});
		}
	}

	function initSortableForSection( $section ) {
		if ( window.Sortable ) {
			new Sortable( $section.find( '.lk-ci-items' )[0], {
				group     : 'lk-curriculum-items',
				handle    : '.lk-ci-handle',
				animation : 150,
				ghostClass: 'lk-ci-ghost',
				onEnd     : persistItemOrder,
			});
		}
	}

	function persistSectionOrder() {
		var order = [];
		$builder.find( '.lk-ci-section' ).each( function () {
			order.push( $( this ).data( 'section-id' ) );
		});
		api( 'POST', '/curriculum/sections/reorder', { order: order } )
			.fail( function () { toast( i18n.error, 'error' ); });
	}

	function persistItemOrder() {
		var order = [];
		$builder.find( '.lk-ci-section' ).each( function () {
			var sectionId = $( this ).data( 'section-id' );
			$( this ).find( '.lk-ci-item' ).each( function () {
				order.push({ item_id: $( this ).data( 'item-id' ), section_id: sectionId });
			});
		});
		api( 'POST', '/curriculum/items/reorder', { order: order } )
			.fail( function () { toast( i18n.error, 'error' ); });
	}

	// ── Section collapse / expand ─────────────────────────────────────────

	$builder.on( 'click', '.lk-ci-toggle-section', function () {
		var $section = $( this ).closest( '.lk-ci-section' );
		$section.toggleClass( 'lk-ci-section--collapsed' );
		$section.find( '.lk-ci-section-body' ).slideToggle( 150 );
	});

	// ── Section title inline-edit blur → auto-save ────────────────────────

	$builder.on( 'blur', '.lk-ci-section-name', function () {
		var $el       = $( this );
		var sectionId = $el.closest( '.lk-ci-section' ).data( 'section-id' );
		var title     = $el.text().trim() || i18n.section_default;
		$el.text( title );
		api( 'PUT', '/curriculum/sections/' + sectionId, { title: title } )
			.fail( function () { toast( i18n.error, 'error' ); });
	});

	// Prevent newlines in contenteditable title
	$builder.on( 'keydown', '.lk-ci-section-name', function ( e ) {
		if ( e.key === 'Enter' ) { e.preventDefault(); $( this ).blur(); }
	});

	// ── Delete section ────────────────────────────────────────────────────

	$builder.on( 'click', '.lk-ci-delete-section', async function () {
		var ok = window.learnkitUI
			? await window.learnkitUI.confirm({ title: i18n.confirm_delete || 'Are you sure?', okLabel: 'Delete', danger: true })
			: window.confirm( i18n.confirm_delete );
		if ( ! ok ) return;
		var $section  = $( this ).closest( '.lk-ci-section' );
		var sectionId = $section.data( 'section-id' );
		api( 'DELETE', '/curriculum/sections/' + sectionId )
			.done( function ( res ) {
				if ( res.success ) {
					$section.remove();
					toast( 'Section deleted', 'success' );
				} else {
					toast( res.data || i18n.error, 'error' );
				}
			})
			.fail( function () { toast( i18n.error, 'error' ); });
	});

	// ── "Add Content" button → open popup ────────────────────────────────

	$builder.on( 'click', '.lk-ci-add-content-btn', function () {
		var sectionId = $( this ).data( 'section-id' );
		$( document ).trigger( 'learnkit:open-add-content', [ sectionId ] );
	});

	// ── Lesson created from popup → add to section via REST ───────────────

	$( document ).on( 'learnkit:lesson:created', function ( e, lessonData ) {
		var sectionId = window.learnkitActiveSectionId;
		if ( ! sectionId || ! lessonData || ! lessonData.lesson_id ) {
			toast( 'Lesson created (refresh to see it in curriculum)', 'success' );
			return;
		}

		api( 'POST', '/curriculum/sections/' + sectionId + '/lessons', {
			lesson_id : lessonData.lesson_id,
			title     : lessonData.lesson_title,
			type      : lessonData.lesson_type || 'text',
		}).done( function ( res ) {
			if ( res.success ) {
				var $section = $builder.find( '[data-section-id="' + sectionId + '"]' );
				var itemData = {
					item_id       : res.data.item_id,
					lesson_id     : lessonData.lesson_id,
					lesson_title  : lessonData.lesson_title,
					lesson_type   : lessonData.lesson_type || 'text',
					duration      : lessonData.duration || '',
					is_free_preview: false,
					edit_url      : lessonData.edit_url || '#',
				};
				$section.find( '.lk-ci-items' ).append( buildItemHtml( itemData ) );
				toast( 'Lesson added to curriculum', 'success' );
			} else {
				toast( 'Lesson saved but could not add to curriculum: ' + ( res.data || '' ), 'error' );
			}
		}).fail( function () {
			toast( 'Lesson saved but curriculum link failed. Refresh to see changes.', 'error' );
		});
	});

	// ── Lesson updated from inline modal → refresh title in curriculum row ──

	$( document ).on( 'learnkit:lesson:updated', function ( e, lessonData ) {
		// Same number AND same kind: lesson post N, quiz N and assignment N are different rows.
		var kindOf = function ( t ) { return ( 'quiz' === t || 'assignment' === t ) ? t : 'lesson'; };
		var updKind = kindOf( lessonData.lesson_type || 'text' );
		var $item = $builder.find( '[data-lesson-id="' + lessonData.lesson_id + '"]' ).filter( function () {
			return kindOf( String( $( this ).attr( 'data-lesson-type' ) || 'text' ) ) === updKind;
		} );
		if ( $item.length ) {
			$item.find( '.lk-ci-title' ).text( lessonData.lesson_title );
		}
		toast( 'Lesson updated', 'success' );
	} );

	// ── Remove item from curriculum ───────────────────────────────────────

	$builder.on( 'click', '.lk-ci-delete-item', async function () {
		var ok = window.learnkitUI
			? await window.learnkitUI.confirm({ title: i18n.confirm_delete || 'Are you sure?', okLabel: 'Remove', danger: true })
			: window.confirm( i18n.confirm_delete );
		if ( ! ok ) return;
		var $item  = $( this ).closest( '.lk-ci-item' );
		var itemId = $item.data( 'item-id' );
		api( 'DELETE', '/curriculum/items/' + itemId )
			.done( function ( res ) {
				if ( res.success ) {
					$item.remove();
					toast( 'Item removed', 'success' );
				} else {
					toast( res.data || i18n.error, 'error' );
				}
			})
			.fail( function () { toast( i18n.error, 'error' ); });
	});

	// ── Edit item ─────────────────────────────────────────────────────────

	$builder.on( 'click', '.lk-ci-edit-item', function () {
		var $item     = $( this ).closest( '.lk-ci-item' );
		var lessonId  = parseInt( $item.data( 'lesson-id' ), 10 );
		var type      = $item.data( 'lesson-type' ) || 'text';
		var editUrl   = $item.data( 'edit-url' )    || '';

		if ( type === 'quiz' ) {
			$( document ).trigger( 'learnkit:edit-quiz', [ lessonId, $item ] );
		} else if ( type === 'assignment' ) {
			$( document ).trigger( 'learnkit:edit-assignment', [ lessonId, $item ] );
		} else {
			// Lesson: open the inline lesson modal pre-populated with existing data
			$( document ).trigger( 'learnkit:edit-lesson', [ lessonId, $item ] );
		}
	} );

	// ── Free-preview toggle ───────────────────────────────────────────────

	$builder.on( 'change', '.lk-ci-free-check', function () {
		var $item  = $( this ).closest( '.lk-ci-item' );
		var itemId = $item.data( 'item-id' );
		var isFree = $( this ).is( ':checked' );
		api( 'PUT', '/curriculum/items/' + itemId, { is_free_preview: isFree ? 1 : 0 } )
			.done( function ( res ) {
				if ( res.success ) {
					$item.toggleClass( 'lk-ci-item--free', isFree );
					toast( isFree ? 'Marked as free preview' : 'Free preview removed', 'success' );
				}
			})
			.fail( function () { toast( i18n.error, 'error' ); });
	});


	// ── Inline "Add New Curriculum" form ──────────────────────────────────
	// Use event delegation so handlers work regardless of script execution timing.

	$( document ).on( 'click', '#lk-add-section', function () {
		$( '#lk-new-section-title' ).val( '' );
		$( '#lk-new-section-summary' ).val( '' );
		$( '#lk-section-summary-wrap' ).hide();
		$( '#lk-section-add-summary' ).show();
		$( '#lk-section-error' ).hide();
		$( '#lk-add-section-form' ).slideDown( 150 );
		$( '#lk-add-section' ).hide();
		$( '#lk-new-section-title' ).focus();
	});

	$( document ).on( 'click', '#lk-cancel-section', function () {
		$( '#lk-add-section-form' ).slideUp( 150 );
		$( '#lk-add-section' ).show();
		$( '#lk-section-error' ).hide();
	});

	$( document ).on( 'click', '#lk-section-add-summary', function () {
		$( this ).hide();
		$( '#lk-section-summary-wrap' ).slideDown( 120 );
		$( '#lk-new-section-summary' ).focus();
	});

	$( document ).on( 'click', '#lk-section-summary-remove', function () {
		$( '#lk-section-summary-wrap' ).slideUp( 120 );
		$( '#lk-new-section-summary' ).val( '' );
		$( '#lk-section-add-summary' ).show();
	});

	$( document ).on( 'click', '#lk-submit-section', function () {
		var $errEl = $( '#lk-section-error' );
		$errEl.hide();

		var title = $( '#lk-new-section-title' ).val().trim() || i18n.section_default;
		var $btn  = $( this ).prop( 'disabled', true ).text( 'Adding…' );

		// Defensive reset — guarantees the button re-enables even if a
		// downstream callback (sortable init, theme JS, etc.) throws after
		// the AJAX settles. Belt-and-braces alongside .always().
		function resetAddBtn() {
			$btn.prop( 'disabled', false ).text( 'Add Curriculum' );
			$( '#lk-new-section-title' ).val( '' );
			$( '#lk-new-section-summary' ).val( '' );
		}
		// Hard floor: if .always() somehow doesn't fire (e.g. the browser
		// tab was throttled, an unhandled error in a sibling handler swallowed
		// the chain), this still resets the button after 8 s so the user is
		// never stuck.
		var btnFloor = setTimeout( resetAddBtn, 8000 );

		function doAddSection() {
			api( 'POST', '/curriculum/' + courseId + '/sections', {
				title   : title,
				summary : $( '#lk-new-section-summary' ).val().trim(),
			})
			.done( function ( res ) {
				if ( res && res.success ) {
					try {
						var $html = $( buildSectionHtml( res.data ) );
						$builder.append( $html );
						initSortableForSection( $html );
					} catch ( e ) {
						// Render failed — fall back to a soft reload of the
						// curriculum so the user still sees the new section.
						if ( window.console ) console.error( e );
						window.location.reload();
						return;
					}
					// Hide the empty-state notice immediately on first success.
					$( '.lk-curriculum-empty-notice' ).slideUp( 150, function () { $( this ).remove(); } );
					$( '#lk-add-section-form' ).slideUp( 150 );
					$( '#lk-add-section' ).show();
					toast( 'Curriculum section added', 'success' );
				} else {
					var msg = ( res && res.data && res.data.message ) ? res.data.message : ( ( res && res.message ) || i18n.error );
					$errEl.text( msg ).show();
				}
			})
			.fail( function ( xhr ) {
				var msg = i18n.error;
				try { msg = JSON.parse( xhr.responseText ).message || msg; } catch(e) {}
				$errEl.text( 'Error: ' + msg ).show();
			})
			.always( function () {
				clearTimeout( btnFloor );
				resetAddBtn();
			});
		}

		if ( ! courseId ) {
			// Course hasn't been saved yet — auto-save as draft first to get a course ID.
			if ( ! cfg.ajaxUrl || ! cfg.autosaveNonce ) {
				$errEl.text( i18n.save_first || 'Please save the course first before adding curriculum sections.' ).show();
				clearTimeout( btnFloor );
				resetAddBtn();
				return;
			}

			// The title field of LearnKit's course screen (#lk-course-title, name="post_title"); never
			// assume an element exists before reading it. An empty title asks for one first.
			var courseTitle = String( $( '#lk-course-title' ).val() || $( 'input[name="post_title"]' ).first().val() || '' ).trim();
			if ( ! courseTitle ) {
				clearTimeout( btnFloor );
				$btn.prop( 'disabled', false ).text( 'Add Curriculum' );
				$errEl.text( i18n.title_first || 'Enter a course title first.' ).show();
				$( '#lk-course-title' ).trigger( 'focus' );
				return;
			}

			$.ajax({
				url      : cfg.ajaxUrl,
				type     : 'POST',
				timeout  : 30000,
				dataType : 'json',
				data     : {
					action : 'learnkit_autosave_course',
					nonce  : cfg.autosaveNonce,
					title  : courseTitle,
				},
			})
			.done( function ( res ) {
				if ( res && res.success && res.data && res.data.course_id ) {
					courseId = parseInt( res.data.course_id, 10 );
					// Every script of this screen that was given the course ID at page load (0 for a new
					// course) must use the new draft's ID from now on: a quiz or assignment saved with
					// course ID 0 would not belong to the course its students open it from.
					cfg.courseId = courseId;
					[ 'learnkitCourseQuizModal', 'learnkitCourseAssignmentModal' ].forEach( function ( name ) {
						if ( window[ name ] && typeof window[ name ] === 'object' ) {
							window[ name ].courseId = 'string' === typeof window[ name ].courseId ? String( courseId ) : courseId;
						}
					} );
					$( document ).trigger( 'learnkit:course:draft-created', [ courseId ] );
					// Update form so the main Save button still works correctly.
					$( 'input[name="course_id"]' ).val( courseId );
					$( 'input[name="learnkit_course_nonce"]' ).val( res.data.form_nonce );
					// Update browser URL without a page reload.
					if ( window.history && window.history.pushState && res.data.edit_url ) {
						window.history.pushState( {}, '', res.data.edit_url );
					}
					// Lock the assignment modal course dropdown to this new draft course.
					var $asgnCourse = $( '#lk_asgn_course' );
					if ( $asgnCourse.length && ! $asgnCourse.prop( 'disabled' ) ) {
						$asgnCourse.append( $( '<option>' ).val( courseId ).text( courseTitle + ' (Draft)' ) );
						$asgnCourse.val( courseId )
						           .prop( 'disabled', true )
						           .css({ opacity: '.75', 'pointer-events': 'none', cursor: 'not-allowed' });
						if ( ! $( '#lk-asgn-course-hidden' ).length ) {
							$asgnCourse.after( '<input type="hidden" id="lk-asgn-course-hidden" name="course_id" value="' + courseId + '">' );
							$asgnCourse.removeAttr( 'name' );
						}
					}
					toast( i18n.draft_saved || 'Course saved as a draft.', 'success' );
					doAddSection();
				} else {
					var msg = ( res && res.data && typeof res.data === 'string' ) ? res.data : i18n.error;
					clearTimeout( btnFloor );
					$errEl.text( msg ).show();
					$btn.prop( 'disabled', false ).text( 'Add Curriculum' );
				}
			})
			.fail( function ( xhr, status ) {
				var msg = status === 'timeout'
					? 'Request timed out. Please try again.'
					: i18n.error;
				clearTimeout( btnFloor );
				$errEl.text( msg ).show();
				$btn.prop( 'disabled', false ).text( 'Add Curriculum' );
			});
			return;
		}

		doAddSection();
	});

	// Allow Enter to submit form
	$( '#lk-new-section-title' ).on( 'keydown', function ( e ) {
		if ( e.key === 'Enter' ) { e.preventDefault(); $( '#lk-submit-section' ).trigger( 'click' ); }
	});

	// ── Price type toggle ─────────────────────────────────────────────────

	$( '#lk-price-type' ).on( 'change', function () {
		$( '#lk-price-fields' ).toggle( $( this ).val() === 'paid' );
	});

	// ── Init ──────────────────────────────────────────────────────────────

	// Builder div is always in the DOM (rendered by PHP unconditionally).
	// If localized curriculum data is empty but a courseId exists, fetch via REST
	// to guard against any wp_localize_script timing edge cases.
	if ( $builder.length ) {
		if ( curriculum.length ) {
			render( curriculum );
		} else if ( courseId ) {
			api( 'GET', '/curriculum/' + courseId )
				.done( function ( res ) {
					if ( res.success && res.data && res.data.length ) {
						render( res.data );
					}
				} );
		}
	}

})(jQuery);
