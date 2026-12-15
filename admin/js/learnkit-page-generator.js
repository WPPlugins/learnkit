/**
 * LearnKit — Auto-Generate Pages (Admin Settings)
 * Fires an AJAX request to create all missing plugin pages.
 */
/* global learnkitPageGen */
( function ( $ ) {
	'use strict';

	$( function () {
		var $btn    = $( '#lk-gen-pages-btn' );
		var $status = $( '#lk-gen-status' );

		if ( ! $btn.length ) return;

		$btn.on( 'click', function () {
			$btn.prop( 'disabled', true ).text( learnkitPageGen.i18n.generating );
			$status.css( 'color', '' ).text( '' );

			$.post( learnkitPageGen.ajaxUrl, {
				action     : 'learnkit_generate_pages',
				_ajax_nonce: learnkitPageGen.nonce,
			} )
			.done( function ( res ) {
				$btn.prop( 'disabled', false ).text( learnkitPageGen.i18n.generate );

				if ( res.success ) {
					var d = res.data;
					var html = '<span style="color:#155724;font-weight:600">✓ ' + ( d.message || learnkitPageGen.i18n.done ) + '</span>';

					if ( d.created && d.created.length ) {
						html += '<ul class="lk-gen-list lk-gen-created">';
						$.each( d.created, function ( i, title ) {
							html += '<li>✅ ' + $( '<span>' ).text( title ).html() + ' — ' + learnkitPageGen.i18n.created + '</li>';
						} );
						html += '</ul>';
					}
					if ( d.existing && d.existing.length ) {
						html += '<ul class="lk-gen-list lk-gen-existing">';
						$.each( d.existing, function ( i, title ) {
							html += '<li>☑ ' + $( '<span>' ).text( title ).html() + ' — ' + learnkitPageGen.i18n.alreadySet + '</li>';
						} );
						html += '</ul>';
					}

					$status.html( html );

					// Reload after short delay so dropdowns reflect new pages
					setTimeout( function () { location.reload(); }, 2000 );
				} else {
					$status.html( '<span style="color:#b91c1c">' + ( res.data || learnkitPageGen.i18n.error ) + '</span>' );
				}
			} )
			.fail( function () {
				$btn.prop( 'disabled', false ).text( learnkitPageGen.i18n.generate );
				$status.html( '<span style="color:#b91c1c">' + learnkitPageGen.i18n.error + '</span>' );
			} );
		} );
	} );

} )( jQuery );
