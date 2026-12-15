/**
 * LearnKit — Offline Payment Settings JS
 * Handles: multi-bank dynamic table, QR code media upload, verification page AJAX.
 */
/* global learnkitOfflineSettings, wp */
( function ( $ ) {
	'use strict';

	// ── Row template ──────────────────────────────────────────────────────

	function newBankRow() {
		return $(
			'<tr class="lk-bank-row">' +
				'<td style="padding:6px;border:1px solid #e5e7eb;"><input type="text" class="lk-bank-field lk-input" style="width:100%;min-width:120px;" data-field="bank_name"       placeholder="' + learnkitOfflineSettings.i18n.bankName      + '" required></td>' +
				'<td style="padding:6px;border:1px solid #e5e7eb;"><input type="text" class="lk-bank-field lk-input" style="width:100%;min-width:120px;" data-field="account_title"  placeholder="' + learnkitOfflineSettings.i18n.accountTitle   + '" required></td>' +
				'<td style="padding:6px;border:1px solid #e5e7eb;"><input type="text" class="lk-bank-field lk-input" style="width:100%;min-width:130px;" data-field="account_number" placeholder="' + learnkitOfflineSettings.i18n.required       + '" required></td>' +
				'<td style="padding:6px;border:1px solid #e5e7eb;"><input type="text" class="lk-bank-field lk-input" style="width:100%;min-width:100px;" data-field="swift"          placeholder="XXXXXX"></td>' +
				'<td style="padding:6px;border:1px solid #e5e7eb;"><input type="text" class="lk-bank-field lk-input" style="width:100%;min-width:100px;" data-field="iban"           placeholder="XX00…"></td>' +
				'<td class="lk-bank-qr-cell" style="padding:6px;border:1px solid #e5e7eb;text-align:center;min-width:100px;">' +
					'<input type="hidden" class="lk-bank-field" data-field="qr_code_url" value="">' +
					'<input type="hidden" class="lk-bank-field" data-field="qr_code_id"  value="0">' +
					'<img class="lk-bank-qr-thumb" src="" alt="" style="display:none;width:48px;height:48px;object-fit:contain;margin:0 auto 4px;">' +
					'<div class="lk-bank-qr-btns" style="display:flex;flex-direction:column;gap:4px;align-items:center;">' +
						'<button type="button" class="button button-small lk-bank-qr-upload">'  + learnkitOfflineSettings.i18n.upload  + '</button>' +
						'<button type="button" class="button button-small lk-bank-qr-remove hidden">' + learnkitOfflineSettings.i18n.remove + '</button>' +
					'</div>' +
				'</td>' +
				'<td style="padding:6px;border:1px solid #e5e7eb;text-align:center;"><button type="button" class="button button-small lk-bank-delete-row" title="' + learnkitOfflineSettings.i18n.deleteRow + '">&#x2715;</button></td>' +
			'</tr>'
		);
	}

	// ── Serialise table → hidden JSON input ────────────────────────────────

	function serialiseBanks() {
		var banks = [];
		$( '#lk-banks-tbody .lk-bank-row' ).each( function () {
			var $row = $( this );
			var row  = {};
			$row.find( '.lk-bank-field' ).each( function () {
				row[ $( this ).data( 'field' ) ] = $( this ).val() || '';
			} );
			banks.push( row );
		} );
		$( '#lk-banks-json' ).val( JSON.stringify( banks ) );
	}

	// ── QR media uploader ──────────────────────────────────────────────────

	function openMediaUploader( $row ) {
		var frame = wp.media( {
			title  : learnkitOfflineSettings.i18n.selectQr,
			button : { text: learnkitOfflineSettings.i18n.useImage },
			multiple: false,
			library : { type: 'image' },
		} );

		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first().toJSON();
			var url = attachment.url;
			var id  = attachment.id;
			$row.find( '.lk-bank-field[data-field="qr_code_url"]' ).val( url );
			$row.find( '.lk-bank-field[data-field="qr_code_id"]'  ).val( id  );
			$row.find( '.lk-bank-qr-thumb' ).attr( 'src', url ).show();
			$row.find( '.lk-bank-qr-remove' ).removeClass( 'hidden' );
			serialiseBanks();
		} );

		frame.open();
	}

	// ── Init ──────────────────────────────────────────────────────────────

	$( function () {

		var $tbody  = $( '#lk-banks-tbody' );
		var $addBtn = $( '#lk-banks-add-row' );

		if ( ! $tbody.length ) return;

		// Show/hide delete buttons: first row never gets one
		function refreshDeleteBtns() {
			var $rows = $tbody.find( '.lk-bank-row' );
			$rows.each( function ( i ) {
				$( this ).find( '.lk-bank-delete-row' ).toggle( i > 0 );
			} );
		}

		// Run on init
		refreshDeleteBtns();

		// Serialise on any field change
		$( document ).on( 'change input', '#lk-banks-tbody .lk-bank-field', serialiseBanks );

		// Add row
		$addBtn.on( 'click', function () {
			var $row = newBankRow();
			$tbody.append( $row );
			refreshDeleteBtns();
		} );

		// Delete row
		$( document ).on( 'click', '.lk-bank-delete-row', function () {
			$( this ).closest( '.lk-bank-row' ).remove();
			serialiseBanks();
			refreshDeleteBtns();
		} );

		// QR upload button
		$( document ).on( 'click', '.lk-bank-qr-upload', function () {
			openMediaUploader( $( this ).closest( '.lk-bank-row' ) );
		} );

		// QR remove button
		$( document ).on( 'click', '.lk-bank-qr-remove', function () {
			var $row = $( this ).closest( '.lk-bank-row' );
			$row.find( '.lk-bank-field[data-field="qr_code_url"]' ).val( '' );
			$row.find( '.lk-bank-field[data-field="qr_code_id"]'  ).val( '0' );
			$row.find( '.lk-bank-qr-thumb' ).attr( 'src', '' ).hide();
			$( this ).addClass( 'hidden' );
			serialiseBanks();
		} );

		// ── Generate Verification Page ────────────────────────────────────
		$( document ).on( 'click', '#lk-pv-create-page', function () {
			var $btn = $( this );
			var $msg = $( '#lk-pv-create-msg' );
			$btn.prop( 'disabled', true ).text( learnkitOfflineSettings.i18n.creating );
			$msg.text( '' );

			$.post( learnkitOfflineSettings.ajaxUrl, {
				action : 'learnkit_pv_create_page',
				_ajax_nonce: learnkitOfflineSettings.nonce,
			} )
			.done( function ( res ) {
				if ( res.success ) {
					$msg.css( 'color', 'green' ).text( res.data.message || learnkitOfflineSettings.i18n.created );
					setTimeout( function () { location.reload(); }, 1200 );
				} else {
					$btn.prop( 'disabled', false ).text( learnkitOfflineSettings.i18n.generatePage );
					$msg.css( 'color', 'red' ).text( res.data || learnkitOfflineSettings.i18n.error );
				}
			} )
			.fail( function () {
				$btn.prop( 'disabled', false ).text( learnkitOfflineSettings.i18n.generatePage );
				$msg.css( 'color', 'red' ).text( learnkitOfflineSettings.i18n.error );
			} );
		} );

		// ── Sync Banks to Page ────────────────────────────────────────────
		$( document ).on( 'click', '#lk-pv-sync-banks', function () {
			var $btn = $( this );
			var $msg = $( '#lk-pv-sync-msg' );
			$btn.prop( 'disabled', true ).text( learnkitOfflineSettings.i18n.syncing );
			$msg.text( '' );

			$.post( learnkitOfflineSettings.ajaxUrl, {
				action : 'learnkit_pv_sync_banks',
				_ajax_nonce: learnkitOfflineSettings.nonce,
			} )
			.done( function ( res ) {
				$btn.prop( 'disabled', false ).text( learnkitOfflineSettings.i18n.syncBanks );
				if ( res.success ) {
					$msg.css( 'color', 'green' ).text( res.data || learnkitOfflineSettings.i18n.synced );
				} else {
					$msg.css( 'color', 'red' ).text( res.data || learnkitOfflineSettings.i18n.error );
				}
			} )
			.fail( function () {
				$btn.prop( 'disabled', false ).text( learnkitOfflineSettings.i18n.syncBanks );
				$msg.css( 'color', 'red' ).text( learnkitOfflineSettings.i18n.error );
			} );
		} );

	} );

} )( jQuery );
