/* ==========================================================================
   LearnKit — Add-ons Page JS
   ========================================================================== */
(function ($) {
	'use strict';

	if ( ! $( '.learnkit-addons-page' ).length ) return;

	var cfg = window.learnkitAddons || {};

	// ── Toast ────────────────────────────────────────────────────────────────
	var $toast = null;

	function toast( msg, type ) {
		if ( ! $toast ) {
			$toast = $( '<div class="lk-toast"></div>' ).appendTo( 'body' );
		}
		$toast
			.removeClass( 'lk-toast--success lk-toast--error lk-toast--visible' )
			.text( msg )
			.addClass( 'lk-toast--' + ( type || 'success' ) );

		setTimeout( function () { $toast.addClass( 'lk-toast--visible' ); }, 10 );
		setTimeout( function () { $toast.removeClass( 'lk-toast--visible' ); }, 3000 );
	}

	// ── Toggle module ────────────────────────────────────────────────────────
	$( document ).on( 'change', '.lk-module-toggle', function () {
		var $input  = $( this );
		var id      = $input.data( 'id' );
		var enabled = $input.is( ':checked' );
		var $card   = $input.closest( '.lk-addon-card' );

		$card.addClass( 'lk-addon-card--saving' );

		$.post( cfg.ajaxUrl, {
			action:   'learnkit_toggle_module',
			nonce:    cfg.nonce,
			module:   id,
			enabled:  enabled ? 1 : 0,
		}, function ( res ) {
			$card.removeClass( 'lk-addon-card--saving' );

			if ( res.success ) {
				$card
					.data( 'active', enabled ? '1' : '0' )
					.toggleClass( 'lk-addon-card--active', enabled );

				// Show / hide action buttons group (settings + manage).
				var $actions    = $card.find( '.lk-addon-actions' );
				var settingsUrl = cfg.settingsUrl && cfg.settingsUrl[ id ];
				var manageUrl   = cfg.manageUrl   && cfg.manageUrl[ id ];

				if ( enabled ) {
					// Build the actions group if it doesn't exist yet.
					if ( ! $actions.length ) {
						$actions = $( '<div class="lk-addon-actions"></div>' );
						// Insert before the toggle label.
						$card.find( '.lk-toggle' ).before( $actions );
					}
					$actions.empty();
					if ( settingsUrl ) {
						$actions.append(
							$( '<a>' )
								.addClass( 'lk-addon-action-btn lk-addon-action-btn--settings' )
								.attr( { href: settingsUrl, title: cfg.i18n.settingsTip } )
								.html( '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>' )
						);
					}
					if ( manageUrl ) {
						$actions.append(
							$( '<a>' )
								.addClass( 'lk-addon-action-btn lk-addon-action-btn--manage' )
								.attr( { href: manageUrl, title: cfg.i18n.manageTip } )
								.html( '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>' )
						);
					}
					$actions.show();
				} else {
					// Hide the actions group when module is disabled.
					$actions.hide();
				}

				toast( enabled ? cfg.i18n.enabled : cfg.i18n.disabled, 'success' );
				updateSectionCounters();
				applyCurrentFilter();

				// On enable: show "create page" popup if this module has
				// pages that need to be created, then reload the admin
				// page so the WP sidebar menu reflects the new module.
				// On disable: also reload (menu items may have been removed).
				var pending = res.data && res.data.pendingPages;
				if ( enabled && pending && pending.length ) {
					showPagePrompt( pending, res.data.createPageNonce );
				} else {
					scheduleReload();
				}
			} else {
				// Revert toggle.
				$input.prop( 'checked', ! enabled );
				toast( res.data || cfg.i18n.error, 'error' );
			}
		} ).fail( function () {
			$card.removeClass( 'lk-addon-card--saving' );
			$input.prop( 'checked', ! enabled );
			toast( cfg.i18n.error, 'error' );
		} );
	} );

	// ── Category tabs ────────────────────────────────────────────────────────
	$( '#lk-addon-cats' ).on( 'click', '.lk-cat-tab', function () {
		var cat = $( this ).data( 'cat' );

		$( '#lk-addon-cats .lk-cat-tab' ).removeClass( 'lk-cat-tab--active' );
		$( this ).addClass( 'lk-cat-tab--active' );

		$( '.lk-addon-section' ).each( function () {
			var section = $( this ).data( 'section' );
			$( this ).toggle( cat === 'all' || cat === section );
		} );

		applyCurrentFilter();
	} );

	// ── Active/Inactive filter ───────────────────────────────────────────────
	$( '.lk-filter-btn' ).on( 'click', function () {
		$( '.lk-filter-btn' ).removeClass( 'lk-filter-btn--active' );
		$( this ).addClass( 'lk-filter-btn--active' );
		applyCurrentFilter();
	} );

	function applyCurrentFilter() {
		var filter  = $( '.lk-filter-btn--active' ).data( 'filter' ) || 'all';
		var search  = $( '#lk-addon-search' ).val().toLowerCase().trim();
		var visible = 0;

		$( '.lk-addon-card' ).each( function () {
			var $card     = $( this );
			var isActive  = $card.data( 'active' ) === '1' || $card.data( 'active' ) === 1;
			var name      = $card.data( 'name' ) || '';
			var inSection = $card.closest( '.lk-addon-section' ).is( ':visible' );

			var matchFilter = filter === 'all'
				|| ( filter === 'active' && isActive )
				|| ( filter === 'inactive' && ! isActive );

			var matchSearch = ! search || name.indexOf( search ) !== -1;

			var show = matchFilter && matchSearch && inSection;
			$card.toggleClass( 'lk-addon-card--hidden', ! show );
			if ( show ) visible++;
		} );

		$( '.lk-addon-no-results' ).toggle( visible === 0 );
	}

	// ── Search ───────────────────────────────────────────────────────────────
	var searchTimer = null;
	$( '#lk-addon-search' ).on( 'input', function () {
		clearTimeout( searchTimer );
		searchTimer = setTimeout( applyCurrentFilter, 200 );
	} );

	// ── Section counter ───────────────────────────────────────────────────────
	function updateSectionCounters() {
		$( '.lk-addon-section' ).each( function () {
			var $section = $( this );
			var total    = $section.find( '.lk-addon-card' ).length;
			var active   = $section.find( '.lk-addon-card--active' ).length;
			$section.find( '.lk-addon-section__meta' ).text( active + '/' + total + ' Active' );
		} );
	}

	// ── Reload helper (debounced) ───────────────────────────────────────────
	var reloadTimer = null;
	function scheduleReload() {
		if ( reloadTimer ) return;
		reloadTimer = setTimeout( function () { window.location.reload(); }, 900 );
	}

	// ── Page-creation prompt modal ──────────────────────────────────────────
	function showPagePrompt( pages, nonce ) {
		// Remove any existing modal
		$( '.lk-page-modal-backdrop' ).remove();

		var $rows = $( '<div class="lk-page-modal-rows"></div>' );
		pages.forEach( function ( p ) {
			var $row = $(
				'<div class="lk-page-modal-row" data-opt="' + p.option_key + '">' +
					'<div class="lk-page-modal-icon">' + ( p.icon || '📄' ) + '</div>' +
					'<div class="lk-page-modal-meta">' +
						'<div class="lk-page-modal-title"></div>' +
						'<div class="lk-page-modal-desc"></div>' +
					'</div>' +
					'<button type="button" class="button button-primary lk-page-create-btn">' +
						( cfg.i18n.createPage || 'Create Page' ) +
					'</button>' +
				'</div>'
			);
			$row.find( '.lk-page-modal-title' ).text( p.title );
			$row.find( '.lk-page-modal-desc' ).text( p.desc || '' );
			$rows.append( $row );
		} );

		var $modal = $(
			'<div class="lk-page-modal-backdrop">' +
				'<div class="lk-page-modal">' +
					'<div class="lk-page-modal-header">' +
						'<h2></h2>' +
						'<button type="button" class="lk-page-modal-close" aria-label="Close">&times;</button>' +
					'</div>' +
					'<p class="lk-page-modal-lead"></p>' +
					'<div class="lk-page-modal-body"></div>' +
					'<div class="lk-page-modal-footer">' +
						'<button type="button" class="button lk-page-modal-skip"></button>' +
					'</div>' +
				'</div>' +
			'</div>'
		);
		$modal.find( '.lk-page-modal-header h2' ).text( cfg.i18n.pagePromptTitle || 'Create pages for this module' );
		$modal.find( '.lk-page-modal-lead' ).text( cfg.i18n.pagePromptLead || 'This module needs the following page(s) to work. Create them now?' );
		$modal.find( '.lk-page-modal-skip' ).text( cfg.i18n.later || 'Later' );
		$modal.find( '.lk-page-modal-body' ).append( $rows );
		$( 'body' ).append( $modal );

		function closeModal() {
			$modal.remove();
			scheduleReload();
		}

		$modal.on( 'click', '.lk-page-modal-close, .lk-page-modal-skip', closeModal );
		$modal.on( 'click', function ( e ) {
			if ( e.target === $modal[ 0 ] ) closeModal();
		} );

		$modal.on( 'click', '.lk-page-create-btn', function () {
			var $btn = $( this );
			var $row = $btn.closest( '.lk-page-modal-row' );
			var opt  = $row.data( 'opt' );

			$btn.prop( 'disabled', true ).text( cfg.i18n.creating || 'Creating…' );

			$.post( cfg.ajaxUrl, {
				action:     'learnkit_create_page',
				nonce:      nonce,
				option_key: opt,
			}, function ( res ) {
				if ( res && res.success ) {
					$row.addClass( 'lk-page-modal-row--done' );
					$btn.replaceWith(
						$( '<a target="_blank" class="lk-page-modal-link">' )
							.attr( 'href', res.data.edit )
							.text( cfg.i18n.edit || 'Edit' )
					);
					toast(
						( res.data.created ? ( cfg.i18n.pageCreated || 'Page created' ) : ( cfg.i18n.pageLinked || 'Page linked' ) ) +
							': ' + res.data.title,
						'success'
					);

					// Auto-close the modal once every page is done.
					var total = $modal.find( '.lk-page-modal-row' ).length;
					var done  = $modal.find( '.lk-page-modal-row--done' ).length;
					if ( total > 0 && total === done ) {
						setTimeout( closeModal, 600 );
					}
				} else {
					$btn.prop( 'disabled', false ).text( cfg.i18n.createPage || 'Create Page' );
					toast( ( res && res.data && res.data.message ) || cfg.i18n.error, 'error' );
				}
			} ).fail( function () {
				$btn.prop( 'disabled', false ).text( cfg.i18n.createPage || 'Create Page' );
				toast( cfg.i18n.error, 'error' );
			} );
		} );
	}

})(jQuery);
