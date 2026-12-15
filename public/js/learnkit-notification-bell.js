/**
 * LearnKit — notification bell in the toolbar: loads the latest notifications on first click,
 * marks one or all as read. Text is inserted with .text(), never as HTML.
 */
/* global learnkitNotificationBell */
( function ( $ ) {
	'use strict';

	var cfg  = window.learnkitNotificationBell || {};
	var i18n = cfg.i18n || {};

	function render( rows ) {
		var $panel = $( '#lk-notif-panel-content' ).empty();
		if ( ! rows.length ) {
			$panel.append( $( '<div class="lk-notif-empty"></div>' ).text( i18n.empty || '' ) );
			return;
		}
		rows.forEach( function ( n ) {
			var unread = '0' === String( n.is_read );
			var $item  = $( '<div class="lk-notif-item"></div>' )
				.toggleClass( 'unread', unread )
				.attr( 'data-id', String( n.id ) )
				.attr( 'data-url', String( n.action_url || '' ) );
			var $body = $( '<div></div>' )
				.append( $( '<p class="lk-notif-title"></p>' ).text( String( n.title || '' ) ) )
				.append( $( '<p class="lk-notif-msg"></p>' ).text( String( n.message || '' ) ) );
			$item.append( $( '<div></div>' ).addClass( unread ? 'lk-notif-dot' : 'lk-notif-dot-spacer' ) ).append( $body );
			$panel.append( $item );
		} );
		$panel.append(
			$( '<div class="lk-notif-footer"></div>' ).append( $( '<a href="#" class="lk-mark-all-read"></a>' ).text( i18n.markAll || '' ) )
		);
	}

	$( function () {
		var loaded = false;

		$( document ).on( 'click', '#wp-admin-bar-lk-notifications', function ( e ) {
			e.preventDefault();
			if ( loaded ) {
				return;
			}
			loaded = true;
			$.post( cfg.ajaxUrl, { action: 'learnkit_get_notifications', nonce: cfg.nonce }, function ( res ) {
				if ( res && res.success && res.data ) {
					render( res.data.rows || [] );
				}
			} );
		} );

		$( document ).on( 'click', '.lk-notif-item', function () {
			var $item = $( this );
			var url   = String( $item.attr( 'data-url' ) || '' );
			$item.removeClass( 'unread' ).find( '.lk-notif-dot' ).css( 'background', 'transparent' );
			$.post( cfg.ajaxUrl, { action: 'learnkit_mark_notification', id: $item.attr( 'data-id' ), nonce: cfg.nonce } );
			if ( /^(https?:\/\/|\/(?!\/))/i.test( url ) ) {
				window.location = url;
			}
		} );

		$( document ).on( 'click', '.lk-mark-all-read', function ( e ) {
			e.preventDefault();
			$.post( cfg.ajaxUrl, { action: 'learnkit_mark_all_notifs', nonce: cfg.nonce } );
			$( '.lk-notif-item' ).removeClass( 'unread' );
			$( '.lk-notif-dot' ).css( 'background', 'transparent' );
			$( '.lk-notif-count' ).remove();
		} );
	} );
}( jQuery ) );
