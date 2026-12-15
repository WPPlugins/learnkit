/* ==========================================================================
   LearnKit Admin — Main JS
   ========================================================================== */

/* ── Admin-notice relocator ─────────────────────────────────────────────────
   The LearnKit global header is `position: fixed` and 56px tall. WordPress
   core renders admin notices as direct children of `#wpbody-content`, placed
   *before* the page's `<div class="wrap">` — which means third-party plugin
   banners (Wpmet sales banner, update nags, etc.) get hidden behind the fixed
   header and visually bleed into the start of our content card.

   This IIFE runs as early as possible (no jQuery dependency) and moves every
   notice that is a sibling of `.wrap.learnkit-page` *into* the wrap, inside a
   contained `.lk-admin-notices` block. We don't suppress, dismiss, or alter
   the notice markup — the DOM nodes are simply repositioned, so WordPress's
   `is-dismissible` JS, screen-reader announcements, and plugin-specific
   click handlers (delegated on `.notice`) all keep working.

   Runs only on LearnKit admin pages (gated on `body.learnkit-admin-page`). */
( function () {
	function relocate() {
		if ( ! document.body.classList.contains( 'learnkit-admin-page' ) ) return;

		// The page's content container: every one of these is padded below the fixed
		// #lk-global-header. Screens without a .wrap.learnkit-page (the LearnKit
		// Dashboard, Add-ons) left their notices under the header, where it covered
		// the dismiss button.
		var body = document.getElementById( 'wpbody-content' );
		var wrap = document.querySelector( '#wpbody-content .wrap.learnkit-page' )
			|| document.querySelector( '#wpbody-content .learnkit-dashboard' )
			|| document.querySelector( '#wpbody-content .learnkit-addons-page' )
			|| document.querySelector( '#wpbody-content > .wrap:not(#lk-global-header)' );
		if ( ! body || ! wrap ) return;

		// Selector covers core notices, classic admin error/updated divs,
		// update-nag, and any plugin extending those conventions.
		var sel = '.notice, div.updated, div.error, .update-nag, .notice-info, .notice-success, .notice-warning, .notice-error';
		var siblings = [];
		Array.prototype.forEach.call( body.children, function ( n ) {
			if ( n !== wrap && n.matches && n.matches( sel ) ) {
				siblings.push( n );
			}
		} );
		if ( ! siblings.length ) return;

		var holder = document.createElement( 'div' );
		holder.className = 'lk-admin-notices';
		siblings.forEach( function ( node ) { holder.appendChild( node ); } );
		wrap.insertBefore( holder, wrap.firstChild );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', relocate );
	} else {
		relocate();
	}
} )();

( function ($) {
	'use strict';

	// ── Chart.js dashboard chart ─────────────────────────────────────────────
	var lkChart = null;

	var chartColors = {
		enrollments: { line: '#6366f1', fill: 'rgba(99,102,241,.08)' },
		earnings:    { line: '#22c55e', fill: 'rgba(34,197,94,.08)'  },
		refunds:     { line: '#f43f5e', fill: 'rgba(244,63,94,.08)'  },
	};

	var chartSubtitles = {
		enrollments: 'Student enrolment graph for last 30 days',
		earnings:    'Total earnings graph for last 30 days',
		refunds:     'Total refunds graph for last 30 days',
	};

	function buildDataset( type ) {
		var data   = window.learnkitDashboard;
		var values = data[ type ] || [];
		var color  = chartColors[ type ];

		return {
			label:                type.charAt(0).toUpperCase() + type.slice(1),
			data:                 values,
			borderColor:          color.line,
			backgroundColor:      color.fill,
			borderWidth:          2,
			pointRadius:          3,
			pointBackgroundColor: color.line,
			fill:                 true,
			tension:              0.4,
		};
	}

	function initChart( type ) {
		var canvas = document.getElementById( 'lk-main-chart' );
		if ( ! canvas || ! window.Chart ) return;

		var data = window.learnkitDashboard;
		var isCurrency = ( type === 'earnings' || type === 'refunds' );

		if ( lkChart ) {
			lkChart.destroy();
		}

		lkChart = new Chart( canvas, {
			type: 'line',
			data: {
				labels:   data.labels || [],
				datasets: [ buildDataset( type ) ],
			},
			options: {
				responsive:          true,
				maintainAspectRatio: false,
				interaction: {
					mode:      'index',
					intersect: false,
				},
				plugins: {
					legend: { display: false },
					tooltip: {
						backgroundColor: '#1f2937',
						titleColor:      '#f9fafb',
						bodyColor:       '#d1d5db',
						padding:         10,
						cornerRadius:    8,
						callbacks: {
							label: function ( ctx ) {
								var val = ctx.parsed.y;
								if ( isCurrency ) {
									return ' ' + ( data.currency || '$' ) + val.toFixed(2);
								}
								return ' ' + val;
							},
						},
					},
				},
				scales: {
					x: {
						grid:    { display: false },
						ticks:   {
							color:    '#9ca3af',
							font:     { size: 11 },
							maxTicksLimit: 10,
						},
						border:  { display: false },
					},
					y: {
						beginAtZero: true,
						grid:        { color: '#f3f4f6', drawBorder: false },
						ticks: {
							color:    '#9ca3af',
							font:     { size: 11 },
							padding:  8,
							callback: function ( val ) {
								if ( isCurrency ) return ( data.currency || '$' ) + val;
								return val;
							},
						},
						border: { display: false },
					},
				},
			},
		} );
	}

	// ── Chart tabs ───────────────────────────────────────────────────────────
	function initChartTabs() {
		var $tabs = $( '#lk-chart-tabs .lk-tab' );
		if ( ! $tabs.length ) return;

		// Initial render
		initChart( 'enrollments' );

		$tabs.on( 'click', function () {
			var type = $( this ).data( 'chart' );

			$tabs.removeClass( 'lk-tab--active' );
			$( this ).addClass( 'lk-tab--active' );

			var subtitle = chartSubtitles[ type ] || '';
			$( '.lk-chart-subtitle' ).text( subtitle );

			initChart( type );
		} );
	}

	// ── Table tabs ───────────────────────────────────────────────────────────
	function initTableTabs() {
		var $tabs = $( '#lk-table-tabs .lk-tab' );
		if ( ! $tabs.length ) return;

		$tabs.on( 'click', function () {
			var target = $( this ).data( 'table' );

			$tabs.removeClass( 'lk-tab--active' );
			$( this ).addClass( 'lk-tab--active' );

			$( '.lk-table-panel' ).removeClass( 'lk-table-panel--active' );
			$( '#lk-panel-' + target ).addClass( 'lk-table-panel--active' );
		} );
	}

	// ── Three-dot dropdown menus ────────────────────────────────────────────
	function initDotsMenus() {
		// Toggle open on button click — use position:fixed to escape overflow:hidden parents
		$( document ).on( 'click', '.lk-dots-btn', function ( e ) {
			e.stopPropagation();
			var $btn  = $( this );
			var $menu = $btn.siblings( '.lk-dots-menu' );
			var isOpen = $menu.hasClass( 'open' );

			// Close all open menus first
			$( '.lk-dots-menu.open' ).removeClass( 'open' ).css( { position: '', top: '', right: '', left: '', bottom: '' } );

			if ( ! isOpen ) {
				// Position fixed relative to viewport so overflow:hidden doesn't clip it
				var rect         = this.getBoundingClientRect();
				var menuWidth    = 160;
				var spaceRight   = window.innerWidth - rect.right;
				var spaceBelow   = window.innerHeight - rect.bottom;
				var menuHeight   = 140; // estimated

				$menu.css( {
					position : 'fixed',
					top      : spaceBelow > menuHeight ? ( rect.bottom + 4 ) + 'px' : ( rect.top - menuHeight - 4 ) + 'px',
					right    : spaceRight < menuWidth  ? ( window.innerWidth - rect.right ) + 'px' : 'auto',
					left     : spaceRight >= menuWidth ? ( rect.right - menuWidth ) + 'px' : 'auto',
					bottom   : 'auto',
					zIndex   : 99999,
				} ).addClass( 'open' );
			}
		} );

		// Close when clicking outside
		$( document ).on( 'click', function () {
			$( '.lk-dots-menu.open' ).removeClass( 'open' ).css( { position: '', top: '', right: '', left: '', bottom: '' } );
		} );

		// Prevent closing when clicking inside the menu
		$( document ).on( 'click', '.lk-dots-menu', function ( e ) {
			e.stopPropagation();
		} );

		// Reposition on scroll
		$( window ).on( 'scroll resize', function () {
			$( '.lk-dots-menu.open' ).removeClass( 'open' ).css( { position: '', top: '', right: '', left: '', bottom: '' } );
		} );

		// Confirm before trash/delete — routed through learnkitUI per the
		// lms-notifications skill (no native confirm()).
		$( document ).on( 'click', '.lk-confirm-delete', async function ( e ) {
			if ( this.dataset.lkConfirmed === '1' ) return;
			e.preventDefault();
			var ok = window.learnkitUI ? await window.learnkitUI.confirm({
				title:   'Move to trash?',
				message: 'You can restore it from the trash later.',
				okLabel: 'Move to trash',
				danger:  true,
			}) : true;
			if ( ! ok ) return;
			this.dataset.lkConfirmed = '1';
			// Re-trigger the click without our handler short-circuiting.
			this.click();
		} );

		// Duplicate course with curriculum (AJAX)
		$( document ).on( 'click', '.lk-dup-curriculum', async function ( e ) {
			e.preventDefault();
			$( '.lk-dots-menu.open' ).removeClass( 'open' );
			var courseId = $( this ).data( 'id' );
			var nonce    = $( this ).data( 'nonce' );
			var $row     = $( this ).closest( 'tr' );

			var ok = window.learnkitUI ? await window.learnkitUI.confirm({
				title:   'Duplicate course?',
				message: 'All sections and lessons will be duplicated into a new draft course.',
				okLabel: 'Duplicate',
			}) : true;
			if ( ! ok ) return;

			var $link = $( this ).text( 'Duplicating…' ).css( 'pointer-events', 'none' );
			var progress = window.learnkitUI && window.learnkitUI.toast({ type: 'processing', title: 'Duplicating course…' });

			$.post(
				window.learnkitAdmin ? window.learnkitAdmin.ajaxUrl : ajaxurl,
				{ action: 'learnkit_duplicate_course_curriculum', nonce: nonce, course_id: courseId },
				function ( resp ) {
					if ( progress ) progress.dismiss();
					$link.text( 'Duplicate With Curriculum' ).css( 'pointer-events', '' );
					if ( resp.success ) {
						var $newRow = $row.clone();
						$newRow.find( '.lk-cell-title a' ).first().text( resp.data.title ).attr( 'href', resp.data.edit_url );
						$newRow.find( '.lk-status-pill' ).text( 'Draft ' ).append( '<span class="lk-caret">&#9662;</span>' )
							.removeClass( 'lk-status-pill--published lk-status-pill--pending lk-status-pill--private' )
							.addClass( 'lk-status-pill--draft' );
						$row.before( $newRow );
						if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'success', title: 'Course duplicated' });
					} else {
						if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'error', title: 'Duplication failed', message: ( resp.data ) || '' });
					}
				}
			).fail( function () {
				if ( progress ) progress.dismiss();
				$link.text( 'Duplicate With Curriculum' ).css( 'pointer-events', '' );
				if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'error', title: 'Network error' });
			} );
		} );
	}

	// ── Status pill inline dropdown ──────────────────────────────────────────
	var $statusDropdown = null;

	var lkStatusMeta = {
		publish   : { label: 'Published', cls: 'lk-status-pill--published' },
		published : { label: 'Published', cls: 'lk-status-pill--published' },
		draft     : { label: 'Draft',     cls: 'lk-status-pill--draft'     },
		pending   : { label: 'Pending',   cls: 'lk-status-pill--pending'   },
		private   : { label: 'Private',   cls: 'lk-status-pill--private'   },
		trash     : { label: 'Trash',     cls: 'lk-status-pill--trash'     },
	};

	function buildStatusDropdown() {
		if ( $statusDropdown ) return;
		$statusDropdown = $( '<div id="lk-status-dropdown">' +
			'<button data-status="publish"><span class="lk-dd-dot lk-dd-dot--published"></span>Published</button>' +
			'<button data-status="private"><span class="lk-dd-dot lk-dd-dot--private"></span>Private</button>' +
			'<button data-status="draft"><span class="lk-dd-dot lk-dd-dot--draft"></span>Draft</button>' +
			'<button data-status="pending"><span class="lk-dd-dot lk-dd-dot--pending"></span>Pending</button>' +
			'<hr style="margin:4px 0;border:none;border-top:1px solid #f0f0f0;">' +
			'<button data-status="trash" class="lk-status-dd--danger"><span class="dashicons dashicons-trash" style="font-size:13px;width:13px;height:13px;vertical-align:middle;margin-right:6px;"></span>Trash</button>' +
		'</div>' ).appendTo( 'body' );
	}

	function initStatusPills() {
		buildStatusDropdown();

		// Open dropdown on pill click
		$( document ).on( 'click', '.lk-status-pill', function ( e ) {
			e.stopPropagation();
			var $pill  = $( this );
			var $row   = $pill.closest( 'tr' );
			var rect   = this.getBoundingClientRect();
			var isOpen = $statusDropdown.hasClass( 'open' ) && $statusDropdown.data( 'pill' ) && $statusDropdown.data( 'pill' ).is( $pill );

			$statusDropdown.removeClass( 'open' );
			if ( ! isOpen ) {
				$statusDropdown.data( 'pill', $pill ).data( 'row', $row );
				$statusDropdown.css( { top: ( rect.bottom + 4 ) + 'px', left: rect.left + 'px' } ).addClass( 'open' );
			}
		} );

		// Pick a status
		$( document ).on( 'click', '#lk-status-dropdown button', async function ( e ) {
			e.stopPropagation();
			var newStatus = $( this ).data( 'status' );
			if ( ! newStatus ) return;

			var $pill  = $statusDropdown.data( 'pill' );
			var $row   = $statusDropdown.data( 'row' );
			var type   = $row.data( 'type' ) || 'course';
			var itemId = $row.find( 'input.lk-row-check' ).val();
			var nonce  = window.learnkitAdmin ? window.learnkitAdmin.nonce : '';
			var ajax   = window.learnkitAdmin ? window.learnkitAdmin.ajaxUrl : ajaxurl;
			var actionMap = { course: 'learnkit_update_course_status', quiz: 'learnkit_update_quiz_status', lesson: 'learnkit_update_lesson_status' };

			$statusDropdown.removeClass( 'open' );

			if ( newStatus === 'trash' ) {
				var ok = window.learnkitUI ? await window.learnkitUI.confirm({
					title:   'Move to trash?',
					message: 'You can restore it from the trash later.',
					okLabel: 'Move to trash',
					danger:  true,
				}) : true;
				if ( ! ok ) return;
			}

			$.post( ajax, { action: actionMap[ type ] || actionMap.course, nonce: nonce, item_id: itemId, status: newStatus },
				function ( resp ) {
					if ( resp.success ) {
						if ( newStatus === 'trash' ) {
							$row.fadeOut( 300, function () { $( this ).remove(); } );
						} else {
							var meta = lkStatusMeta[ newStatus ] || lkStatusMeta.draft;
							$pill.html( meta.label + ' <span class="lk-caret">&#9662;</span>' )
								 .removeClass( Object.values( lkStatusMeta ).map( function(m){ return m.cls; } ).join(' ') )
								 .addClass( meta.cls );
						}
					}
				}
			);
		} );

		// Close on outside click / scroll
		$( document ).on( 'click', function () { if ( $statusDropdown ) $statusDropdown.removeClass( 'open' ); } );
		$( window ).on( 'scroll resize', function () { if ( $statusDropdown ) $statusDropdown.removeClass( 'open' ); } );
	}

	// ── Status tabs (course list, lesson list) ───────────────────────────────
	function initStatusTabs() {
		// Status tabs use native anchor links with ?status= param — no JS needed.
		// Highlight the active tab based on current URL param.
		var params = new URLSearchParams( window.location.search );
		var status  = params.get( 'status' ) || 'all';
		$( '.lk-tab-link[data-status="' + status + '"]' ).addClass( 'active' );
	}

	// ── Select-all checkbox ──────────────────────────────────────────────────
	function initSelectAll() {
		$( document ).on( 'change', '#lk-select-all', function () {
			$( '.lk-row-check' ).prop( 'checked', $( this ).prop( 'checked' ) );
		} );
	}

	// ── Init on DOM ready ────────────────────────────────────────────────────
	$( function () {
		if ( $( '.learnkit-dashboard' ).length ) {
			initChartTabs();
			initTableTabs();
		}

		// Global — runs on all LearnKit admin pages
		initDotsMenus();
		initStatusPills();
		initSelectAll();
		initSPA();
	} );

	// ── Global header position sync ──────────────────────────────────────────
	// Sets #lk-global-header left to exactly match the WP sidebar width,
	// handling all states: expanded (160px), collapsed (36px), auto-fold, custom.
	function lkSyncHeaderPos() {
		var menuWrap = document.getElementById( 'adminmenuwrap' );
		var header   = document.getElementById( 'lk-global-header' );
		if ( ! header ) return;
		var w = menuWrap ? menuWrap.offsetWidth : 0;
		header.style.left = w + 'px';
	}

	// Run immediately and on sidebar toggle / window resize
	lkSyncHeaderPos();
	$( '#collapse-button' ).on( 'click', function () {
		// WP animates the sidebar over ~200ms; re-measure after animation completes
		setTimeout( lkSyncHeaderPos, 250 );
	} );
	$( window ).on( 'resize', lkSyncHeaderPos );

	// ── SPA Router — partial content reload ──────────────────────────────────
	var lkSpaLoading = false;

	function initSPA() {
		// Push initial state so popstate works on first back-click
		if ( window.history && window.history.replaceState ) {
			history.replaceState( { lk: true }, document.title, location.href );
		}

		// Intercept clicks on LearnKit admin anchor tags
		$( document ).on( 'click', 'a[href]', function ( e ) {
			var href = $( this ).attr( 'href' );

			// Skip: external, target=_blank, hash-only, non-learnkit pages, excluded classes
			if ( ! href || href.charAt(0) === '#' ) return;
			if ( $( this ).attr( 'target' ) === '_blank' ) return;
			if ( $( this ).hasClass( 'lk-no-spa' ) ) return;
			if ( href.indexOf( 'page=learnkit' ) === -1 ) return;
			// Skip links that trigger server-side actions (delete, duplicate via GET)
			if ( href.indexOf( 'action=delete' ) !== -1 ) return;
			if ( href.indexOf( 'action=duplicate' ) !== -1 ) return;
			if ( href.indexOf( 'export=csv' ) !== -1 ) return;
			// Skip pages that need page-specific enqueued scripts the SPA cannot re-inject.
			if ( href.indexOf( 'page=learnkit-course-new' ) !== -1 ) return;
			if ( href.indexOf( 'page=learnkit-courses' ) !== -1 && href.indexOf( 'action=edit' ) !== -1 ) return;
			if ( href.indexOf( 'page=learnkit-addons' ) !== -1 ) return;
			if ( href.indexOf( 'page=learnkit-quizzes' ) !== -1 ) return;
			if ( href.indexOf( 'page=learnkit-cert-templates' ) !== -1 ) return;
			if ( href.indexOf( 'page=learnkit-lessons' ) !== -1 ) return;
			if ( href.indexOf( 'page=learnkit-settings' ) !== -1 ) return;

			e.preventDefault();
			lkNavigate( href );
		} );

		// Browser back/forward
		$( window ).on( 'popstate', function ( e ) {
			var state = e.originalEvent ? e.originalEvent.state : null;
			if ( state && state.lk ) {
				var dest = location.href;
				// Pages with page-specific scripts must do a full reload (same reason as link clicks above)
				if ( dest.indexOf( 'page=learnkit-course-new' ) !== -1 ||
				     ( dest.indexOf( 'page=learnkit-courses' ) !== -1 && dest.indexOf( 'action=edit' ) !== -1 ) ||
				     dest.indexOf( 'page=learnkit-addons' ) !== -1 ||
				     dest.indexOf( 'page=learnkit-quizzes' ) !== -1 ||
				     dest.indexOf( 'page=learnkit-cert-templates' ) !== -1 ||
				     dest.indexOf( 'page=learnkit-lessons' ) !== -1 ||
				     dest.indexOf( 'page=learnkit-settings' ) !== -1 ) {
					window.location.href = dest;
					return;
				}
				lkNavigate( dest, false );
			}
		} );
	}

	// Inject SPA progress bar once
	var $lkBar = $( '<div id="lk-spa-bar"></div>' ).appendTo( 'body' );

	// Returns the best content wrapper on the current page, broadest-first fallback.
	// Explicitly excludes #lk-global-header which is a fixed sibling rendered before page content.
	function lkGetCurrentWrap() {
		var $w = $( '#wpbody-content .wrap.learnkit-page' );
		if ( $w.length ) return $w;
		$w = $( '#wpbody-content .learnkit-dashboard' );
		if ( $w.length ) return $w;
		$w = $( '#wpbody-content .learnkit-addons-page' );
		if ( $w.length ) return $w;
		$w = $( '#wpbody-content > .wrap:not(#lk-global-header)' ).first();
		if ( $w.length ) return $w;
		return $( '#wpwrap' ); // last-resort outer shell
	}

	function lkNavigate( url, pushState ) {
		if ( lkSpaLoading ) return;
		if ( typeof pushState === 'undefined' ) pushState = true;

		lkSpaLoading = true;
		var $wrap = lkGetCurrentWrap();

		// Dim content + animate progress bar
		$wrap.css( { opacity: 0.5, 'pointer-events': 'none' } );
		$lkBar.stop( true ).css( { width: '0%', opacity: 1, display: 'block' } ).animate( { width: '70%' }, 500 );

		$.ajax( {
			url     : url,
			method  : 'GET',
			success : function ( html ) {
				// Use DOMParser for reliable full-document parsing ($.parseHTML strips structural tags)
				var parser = new DOMParser();
				var doc    = parser.parseFromString( html, 'text/html' );

				// Try progressively broader selectors to find the incoming content
				var newEl = doc.querySelector( '.wrap.learnkit-page' ) ||
				            doc.querySelector( '.learnkit-dashboard' ) ||
				            doc.querySelector( '#wpbody-content > .wrap' ) ||
				            doc.querySelector( '#wpbody-content' );

				if ( ! newEl ) {
					// Nothing usable found — hard navigate
					window.location.href = url;
					return;
				}

				// A page that loads a script the current page does not have (screen scripts enqueued while the
				// page renders: Setup Wizard, Offline Payments, …) needs a full load: replacing the HTML alone
				// would leave its buttons without their handlers.
				var lkHave = {};
				Array.prototype.forEach.call( document.querySelectorAll( 'script[src]' ), function ( s ) {
					lkHave[ String( s.src ).split( '?' )[ 0 ] ] = true;
				} );
				var lkNeedsFullLoad = Array.prototype.some.call( doc.querySelectorAll( 'script[src]' ), function ( s ) {
					var a = document.createElement( 'a' );
					a.href = s.getAttribute( 'src' ) || '';
					return a.href && ! lkHave[ a.href.split( '?' )[ 0 ] ];
				} );
				if ( lkNeedsFullLoad ) {
					window.location.href = url;
					return;
				}

				var $new = $( newEl.outerHTML );

				// Replace the current wrapper with the incoming one
				$wrap.replaceWith( $new );

				// Update the fixed global header: label + active nav link
				var newHeaderEl = doc.getElementById( 'lk-global-header' );
				if ( newHeaderEl ) {
					var newLabel = newHeaderEl.querySelector( '.lk-global-header__label' );
					if ( newLabel ) {
						$( '.lk-global-header__label' ).text( newLabel.textContent );
					}
					$( '.lk-global-header__nav-link' ).removeClass( 'active' );
					var activeLink = newHeaderEl.querySelector( '.lk-global-header__nav-link.active' );
					if ( activeLink ) {
						$( '.lk-global-header__nav-link[href="' + activeLink.getAttribute( 'href' ) + '"]' ).addClass( 'active' );
					}
				}

				if ( pushState ) {
					var pageTitle = doc.title || document.title;
					history.pushState( { lk: true }, pageTitle, url );
					document.title = pageTitle;
				}

				// Sync WP sidebar active item
				var page = ( url.match( /[?&]page=([^&]+)/ ) || [] )[ 1 ] || '';
				$( '#adminmenu li' ).removeClass( 'current' );
				$( '#adminmenu a[href*="page=' + page + '"]' ).closest( 'li' ).addClass( 'current' );

				// Close any open dropdowns
				$( '.lk-dots-menu.open' ).removeClass( 'open' );
				if ( $statusDropdown ) { $statusDropdown.removeClass( 'open' ); }

				// Re-sync header position (sidebar state may have changed)
				lkSyncHeaderPos();

				// Let page-specific scripts know content changed
				$( document ).trigger( 'learnkit:page-loaded', [ url ] );

				// Complete bar
				$lkBar.stop( true ).animate( { width: '100%' }, 200, function () {
					$lkBar.fadeOut( 200 );
				} );
			},
			error : function () {
				window.location.href = url;
				$lkBar.hide();
			},
			complete : function () {
				lkSpaLoading = false;
				// Re-enable whichever wrapper now exists
				lkGetCurrentWrap().css( { opacity: '', 'pointer-events': '' } );
			},
		} );
	}

	// ── Custom select dropdown ───────────────────────────────────────────────
	$( document ).on( 'click', '.lk-custom-select__trigger', function ( e ) {
		e.stopPropagation();
		var $wrap = $( this ).closest( '.lk-custom-select' );
		var isOpen = $wrap.hasClass( 'is-open' );
		// Close all others first
		$( '.lk-custom-select' ).removeClass( 'is-open' );
		$( '.lk-custom-select__trigger' ).attr( 'aria-expanded', 'false' );
		if ( ! isOpen ) {
			$wrap.addClass( 'is-open' );
			$( this ).attr( 'aria-expanded', 'true' );
		}
	} );

	$( document ).on( 'click', '.lk-custom-select__option', function () {
		var $option = $( this );
		var $wrap   = $option.closest( '.lk-custom-select' );
		var val     = $option.data( 'value' );
		var label   = $option.text().trim();

		// Update hidden input + fire native events so dirty trackers notice.
		var $hidden = $wrap.find( 'input[type="hidden"]' );
		$hidden.val( val );
		if ( $hidden[ 0 ] ) {
			$hidden[ 0 ].dispatchEvent( new Event( 'input',  { bubbles: true } ) );
			$hidden[ 0 ].dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
		// Update trigger label
		$wrap.find( '.lk-custom-select__label' ).text( label );
		// Update selected state
		$wrap.find( '.lk-custom-select__option' )
			.removeClass( 'is-selected' )
			.attr( 'aria-selected', 'false' );
		$option.addClass( 'is-selected' ).attr( 'aria-selected', 'true' );
		// Close
		$wrap.removeClass( 'is-open' );
		$wrap.find( '.lk-custom-select__trigger' ).attr( 'aria-expanded', 'false' );
	} );

	// Close on outside click (ignore clicks inside the dropdown itself)
	$( document ).on( 'click', function ( e ) {
		if ( $( e.target ).closest( '.lk-custom-select' ).length ) return;
		$( '.lk-custom-select' ).removeClass( 'is-open' );
		$( '.lk-custom-select__trigger' ).attr( 'aria-expanded', 'false' );
	} );

	// ── Flash notice dismiss ─────────────────────────────────────────────────
	$( document ).on( 'click', '.lk-flash-notice__close', function () {
		$( this ).closest( '.lk-flash-notice' ).fadeOut( 200, function () {
			$( this ).remove();
		} );
	} );

})(jQuery);

/* ==========================================================================
   LearnKit — Dirty-state tracker
   Dims the save button until the user actually changes something on the page.
   Works on: settings page (#lk-settings-save-btn / #lk-settings-form)
             course edit  (#lk-course-save-btn   / #lk-course-form)
   Add data-lk-save-btn="<btn-id>" + data-lk-watch-form="<form-id>" to any
   save button to opt in automatically.
   ========================================================================== */

   (function () {
	'use strict';

	// Serialise a form's current values into a plain string for comparison.
	function snapshot( form ) {
		if ( ! form ) return '';
		var parts = [];
		form.querySelectorAll( 'input, select, textarea' ).forEach( function ( el ) {
			if ( el.name && el.type !== 'file' ) {
				if ( el.type === 'checkbox' || el.type === 'radio' ) {
					parts.push( el.name + '=' + ( el.checked ? '1' : '0' ) );
				} else {
					parts.push( el.name + '=' + el.value );
				}
			}
		} );
		return parts.join( '&' );
	}

	/**
	 * @param {Element} btn
	 * @param {Element} form
	 * @param {number}  [delayMs=0]  Optional delay before taking the initial
	 *   clean snapshot.  Use ~800 ms on pages that run wp_editor() so TinyMCE
	 *   has time to finish its async initialisation before we record the baseline
	 *   (otherwise TinyMCE's internal SetContent fires a native change event that
	 *   immediately marks the form as dirty and re-enables the save button).
	 */
	function initDirtyTracker( btn, form, delayMs ) {
		if ( ! btn || ! form ) return;

		// Disable the button immediately regardless of the delay.
		btn.disabled      = true;
		btn.style.opacity = '0.5';
		btn.style.cursor  = 'not-allowed';

		function setup() {
			var clean = snapshot( form );

			function refresh() {
				var dirty = snapshot( form ) !== clean;
				btn.disabled = ! dirty;
				btn.style.opacity = dirty ? '1' : '0.5';
				btn.style.cursor  = dirty ? ''  : 'not-allowed';
			}

			// Watch all field changes
			form.addEventListener( 'input',  refresh );
			form.addEventListener( 'change', refresh );

			// Re-enable after a successful save so the button dims again
			btn.addEventListener( 'learnkit:saved', function () {
				clean = snapshot( form );
				refresh();
			} );
		}

		if ( delayMs ) {
			setTimeout( setup, delayMs );
		} else {
			setup();
		}
	}

	// Use jQuery ready — works reliably whether script runs in head or footer.
	// jQuery fires the callback immediately if DOM is already ready (footer scripts),
	// or queues it for DOMContentLoaded if the DOM isn't ready yet.
	jQuery( function () {
		// Settings page
		initDirtyTracker(
			document.getElementById( 'lk-settings-save-btn' ),
			document.getElementById( 'lk-settings-form' )
		);

		// Course edit page — 800 ms delay lets TinyMCE finish its async init so
		// its internal SetContent does not immediately mark the form as dirty.
		initDirtyTracker(
			document.getElementById( 'lk-course-save-btn' ),
			document.getElementById( 'lk-course-form' ),
			800
		);

		// Bridge TinyMCE → course form: fire a native `input` event on the
		// underlying textarea whenever the rich editor content changes, so the
		// dirty tracker (which listens to input/change on the form) picks it up.
		// Runs after TinyMCE's async init has completed.
		var courseForm = document.getElementById( 'lk-course-form' );
		if ( courseForm && window.tinymce ) {
			var bindTinymce = function () {
				if ( ! window.tinymce || ! window.tinymce.editors ) return;
				window.tinymce.editors.forEach( function ( ed ) {
					if ( ed._lkDirtyBound ) return;
					ed._lkDirtyBound = true;
					var fire = function () {
						var ta = document.getElementById( ed.id );
						if ( ta ) {
							ta.value = ed.getContent();
							ta.dispatchEvent( new Event( 'input', { bubbles: true } ) );
						}
					};
					ed.on( 'change keyup SetContent', fire );
				} );
			};
			setTimeout( bindTinymce, 900 );
			// Also bind when new editors register (e.g. Gutenberg blocks, media upload)
			if ( window.tinymce && window.tinymce.on ) {
				window.tinymce.on( 'AddEditor', bindTinymce );
			}
		}

		// Bridge Curriculum Builder → course form: curriculum operations update
		// data via REST and don't touch any form input, so the snapshot-based
		// dirty tracker cannot detect the change. Force-enable the Save button
		// directly, and hide the "No curriculum" empty-state notice.
		jQuery( document ).on( 'learnkit:curriculum-changed', function () {
			var saveBtn = document.getElementById( 'lk-course-save-btn' );
			if ( saveBtn ) {
				saveBtn.disabled      = false;
				saveBtn.style.opacity = '1';
				saveBtn.style.cursor  = '';
			}
			// Hide the empty-state notice once any curriculum item exists.
			var $builder = jQuery( '#lk-curriculum-builder' );
			if ( $builder.children().length > 0 ) {
				$builder.siblings( '.lk-curriculum-empty-notice' ).hide();
				// Legacy fallback: hide by message content if no class exists.
				jQuery( '#lk-curriculum-card .lk-card-body > div' ).filter( function () {
					return /No curriculum sections found/i.test( jQuery( this ).text() );
				} ).hide();
			}
		} );

		// Generic: any button with data-lk-dirty-btn + data-lk-dirty-form
		document.querySelectorAll( '[data-lk-dirty-btn]' ).forEach( function ( btn ) {
			var formId = btn.dataset.lkDirtyForm;
			var form   = formId ? document.getElementById( formId ) : null;
			initDirtyTracker( btn, form );
		} );
	} );
} )();

/* ==========================================================================
   LearnKit — Modal Dirty-state helper
   Dims a modal's save button when the modal opens (called from modal reset/open
   functions), then re-enables it as soon as the user changes any field.

   Usage:
     window.learnkitModalDirty( saveBtn, watchForm );
       saveBtn  — DOM element or CSS selector for the save button
       watchForm — DOM element or CSS selector for the form to watch

   The save button is immediately disabled (opacity 0.5). Any input/change
   event inside watchForm re-enables it.
   ========================================================================== */
window.learnkitModalDirty = function ( saveBtn, watchForm ) {
	var btn  = typeof saveBtn   === 'string' ? document.querySelector( saveBtn )   : saveBtn;
	var form = typeof watchForm === 'string' ? document.querySelector( watchForm ) : watchForm;
	if ( ! btn || ! form ) return;

	btn.disabled      = true;
	btn.style.opacity = '0.5';
	btn.style.cursor  = 'not-allowed';

	var observer = null;

	function enable() {
		btn.disabled      = false;
		btn.style.opacity = '';
		btn.style.cursor  = '';
		form.removeEventListener( 'input',  enable );
		form.removeEventListener( 'change', enable );
		if ( observer ) { observer.disconnect(); observer = null; }
	}

	form.addEventListener( 'input',  enable );
	form.addEventListener( 'change', enable );

	// Also watch for DOM mutations inside the form (e.g. questions added
	// programmatically by the quiz builder don't fire input/change events).
	if ( window.MutationObserver ) {
		observer = new MutationObserver( enable );
		observer.observe( form, { childList: true, subtree: true } );
	}
};
