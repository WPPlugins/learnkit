/**
 * LearnKit — Setup Wizard script.
 *
 * Localized via `learnkitSetupWizard`:
 *   ajaxUrl, wizardNonce, createNonce, redirectUrl, i18n
 *
 * @package LearnKit
 */
( function ( $ ) {
	'use strict';

	$( function () {
		var cfg = window.learnkitSetupWizard || {};
		var i18n = cfg.i18n || {};

		// Currency code → default symbol map. User can still override manually.
		var CURRENCY_SYMBOLS = {
			USD:'$', EUR:'€', GBP:'£', JPY:'¥', CNY:'¥', HKD:'HK$', SGD:'S$',
			AUD:'A$', NZD:'NZ$', CAD:'C$', CHF:'Fr', SEK:'kr', NOK:'kr', DKK:'kr',
			PLN:'zł', CZK:'Kč', HUF:'Ft', RON:'lei', BGN:'лв', RUB:'₽', UAH:'₴',
			TRY:'₺', ILS:'₪', AED:'د.إ', SAR:'﷼', QAR:'ر.ق', KWD:'د.ك', BHD:'.د.ب',
			OMR:'ر.ع.', EGP:'E£', ZAR:'R', NGN:'₦', KES:'KSh', GHS:'₵', MAD:'د.م.',
			INR:'₹', PKR:'₨', BDT:'৳', LKR:'Rs', NPR:'Rs', IDR:'Rp', MYR:'RM',
			THB:'฿', VND:'₫', PHP:'₱', KRW:'₩', TWD:'NT$', BRL:'R$', MXN:'$',
			ARS:'$', CLP:'$', COP:'$', PEN:'S/', ISK:'kr'
		};

		$( '#lk-wiz-currency' ).on( 'change', function () {
			var code = $( this ).val();
			if ( CURRENCY_SYMBOLS[ code ] ) {
				$( '#lk-wiz-symbol' ).val( CURRENCY_SYMBOLS[ code ] );
			}
		} );

		function showStep( n ) {
			$( '.lk-wizard-pane' ).hide();
			$( '.lk-wizard-pane[data-pane="' + n + '"]' ).show();
			$( '.lk-wizard-step' ).each( function () {
				var s = parseInt( $( this ).data( 'step' ), 10 );
				$( this )
					.toggleClass( 'lk-wizard-step--active', s === n )
					.toggleClass( 'lk-wizard-step--done',   s < n );
			} );
		}

		function saveStep( step, data, cb ) {
			data.action = 'learnkit_setup_wizard_save';
			data.nonce  = cfg.wizardNonce;
			data.step   = step;
			$.post( cfg.ajaxUrl, data, function ( res ) {
				if ( res && res.success ) {
					cb( true );
				} else {
					if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'error', title: i18n.saveFailed || 'Save failed.', message: ( res && res.data && res.data.message ) || '' });
					cb( false );
				}
			} ).fail( function () {
				if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'error', title: i18n.networkError || 'Network error.' });
				cb( false );
			} );
		}

		$( document ).on( 'click', '.lk-wiz-next', function () {
			var from = parseInt( $( this ).data( 'from' ), 10 );
			if ( from === 1 ) {
				var payload1 = {
					institute_name: $( '#lk-wiz-institute' ).val().trim(),
					admin_email:    $( '#lk-wiz-email' ).val().trim()
				};
				if ( ! payload1.institute_name ) {
					if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'warning', title: i18n.instituteRequired || 'Institute name is required.' });
					return;
				}
				saveStep( 1, payload1, function ( ok ) { if ( ok ) { showStep( 2 ); } } );
			} else if ( from === 2 ) {
				var payload2 = {
					currency:           $( '#lk-wiz-currency' ).val(),
					currency_symbol:    $( '#lk-wiz-symbol' ).val(),
					currency_position:  $( '#lk-wiz-position' ).val(),
					users_can_register: $( '#lk-wiz-reg' ).is( ':checked' ) ? 1 : 0
				};
				saveStep( 2, payload2, function ( ok ) { if ( ok ) { showStep( 3 ); } } );
			}
		} );

		$( document ).on( 'click', '.lk-wiz-back', function () {
			var from = parseInt( $( this ).data( 'from' ), 10 );
			showStep( from - 1 );
		} );

		$( document ).on( 'click', '.lk-wiz-create-btn', function () {
			var $btn = $( this );
			var $row = $btn.closest( '.lk-page-modal-row' );
			var opt  = $row.data( 'opt' );

			$btn.prop( 'disabled', true ).text( i18n.creating || 'Creating…' );

			$.post( cfg.ajaxUrl, {
				action:     'learnkit_create_page',
				nonce:      cfg.createNonce,
				option_key: opt
			}, function ( res ) {
				if ( res && res.success ) {
					$row.addClass( 'lk-page-modal-row--done' );
					var $badge = $( '<span class="lk-wiz-done-badge">✓ ' + ( i18n.created || 'Created' ) + '</span>' );
					var $link  = $( '<a target="_blank" class="lk-page-modal-link">' + ( i18n.edit || 'Edit' ) + '</a>' ).attr( 'href', res.data.edit );
					$btn.replaceWith( $badge );
					$badge.after( ' ' ).after( $link );
				} else {
					$btn.prop( 'disabled', false ).text( i18n.createPage || 'Create Page' );
					if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'error', title: i18n.createFailed || 'Failed to create page.', message: ( res && res.data && res.data.message ) || '' });
				}
			} ).fail( function () {
				$btn.prop( 'disabled', false ).text( i18n.createPage || 'Create Page' );
				if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'error', title: i18n.networkError || 'Network error.' });
			} );
		} );

		// Bulk page creation — one by one so we can show inline progress.
		$( document ).on( 'click', '.lk-wiz-create-all', function () {
			var $btn      = $( this );
			var $progress = $( '#lk-wiz-create-progress' );
			var $fill     = $( '#lk-wiz-prog-fill' );
			var $track    = $( '#lk-wiz-prog-track' );
			var $label    = $( '#lk-wiz-prog-label' );
			var $count    = $( '#lk-wiz-prog-count' );

			var $pending = $( '.lk-page-modal-row:not(.lk-page-modal-row--done)' );
			var total    = $pending.length;

			if ( total === 0 ) {
				$progress.removeAttr( 'hidden' );
				$fill.addClass( 'is-done' ).css( 'width', '100%' );
				$track.attr( 'aria-valuenow', 100 );
				$label.text( i18n.allAlreadyCreated || 'All pages are already created.' );
				$count.text( '' );
				return;
			}

			$btn.prop( 'disabled', true )
				.html( '<span class="dashicons dashicons-update spin" aria-hidden="true"></span> ' + ( i18n.creating || 'Creating…' ) );

			var done   = 0;
			var failed = 0;

			$progress.removeAttr( 'hidden' );
			$fill.removeClass( 'is-done' ).css( 'width', '0%' );
			$track.attr( 'aria-valuenow', 0 );
			$label.text( i18n.creatingPages || 'Creating pages…' );
			$count.text( '0 / ' + total );

			function updateBar() {
				var processed = done + failed;
				var pct = Math.round( processed / total * 100 );
				$fill.css( 'width', pct + '%' );
				$track.attr( 'aria-valuenow', pct );
				$count.text( processed + ' / ' + total );
			}

			function onAllDone() {
				$fill.addClass( 'is-done' ).css( 'width', '100%' );
				$track.attr( 'aria-valuenow', 100 );
				if ( failed === 0 ) {
					$label.text(
						done === 1
							? ( i18n.onePageCreated || '1 page created successfully.' )
							: done + ' ' + ( i18n.pagesCreated || 'pages created successfully.' )
					);
				} else {
					$label.text(
						done + ' ' + ( i18n.createdComma || 'created,' ) + ' ' +
						failed + ' ' + ( i18n.failedRetry || 'failed — use individual "Create Page" buttons to retry.' )
					);
				}
				$count.text( done + ' / ' + total );
				$btn.prop( 'disabled', false )
					.html( '<span class="dashicons dashicons-yes" aria-hidden="true"></span> ' + ( i18n.done || 'Done' ) );
			}

			function createNext( index ) {
				if ( index >= total ) { onAllDone(); return; }

				var $row    = $( $pending[ index ] );
				var opt     = $row.data( 'opt' );
				var $rowBtn = $row.find( '.lk-wiz-create-btn' );

				$label.text( ( i18n.creating || 'Creating…' ) + ' (' + ( index + 1 ) + ' / ' + total + ')' );
				$rowBtn.prop( 'disabled', true ).text( i18n.creating || 'Creating…' );

				$.post( cfg.ajaxUrl, {
					action:     'learnkit_create_page',
					nonce:      cfg.createNonce,
					option_key: opt
				} )
					.done( function ( res ) {
						if ( res && res.success ) {
							done++;
							$row.addClass( 'lk-page-modal-row--done' );
							var $badge = $( '<span class="lk-wiz-done-badge">✓ ' + ( i18n.created || 'Created' ) + '</span>' );
							var $link  = $( '<a target="_blank" class="lk-page-modal-link">' + ( i18n.edit || 'Edit' ) + '</a>' ).attr( 'href', ( res.data && res.data.edit ) || '' );
							$rowBtn.replaceWith( $badge );
							$badge.after( ' ' ).after( $link );
						} else {
							failed++;
							$rowBtn.prop( 'disabled', false ).text( i18n.retry || 'Retry' );
						}
						updateBar();
						createNext( index + 1 );
					} )
					.fail( function () {
						failed++;
						$rowBtn.prop( 'disabled', false ).text( i18n.retry || 'Retry' );
						updateBar();
						createNext( index + 1 );
					} );
			}

			createNext( 0 );
		} );

		function finishWizard( $btn ) {
			var origLabel = $btn.text();
			$btn.prop( 'disabled', true ).text( i18n.finishing || 'Finishing…' );
			saveStep( 3, {}, function ( ok ) {
				if ( ok ) {
					window.location.href = cfg.redirectUrl;
				} else {
					$btn.prop( 'disabled', false ).text( origLabel );
				}
			} );
		}

		$( document ).on( 'click', '.lk-wiz-finish', function () {
			finishWizard( $( this ) );
		} );

		// CSS already hides panes 2/3 by default, so step 1 paints correctly
		// even before this script runs. Re-asserting via JS keeps the active
		// stepper indicator in sync with the visible pane.
		showStep( 1 );
	} );
}( jQuery ) );
