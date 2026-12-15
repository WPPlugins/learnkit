/**
 * LearnKit: add query arguments to a REST URL.
 *
 * rest_url() is "…/wp-json/learnkit/v1/…" with pretty permalinks but
 * "…/index.php?rest_route=/learnkit/v1/…" with plain permalinks, so a query
 * string must start with "&" when the URL already has a "?". Shared by the
 * admin screens and the front-end templates (handle learnkit-rest-url).
 *
 *   learnkitRestUrl( base + '/courses/5/reviews', { per_page: 5 } )
 *
 * Empty, null and undefined values are left out.
 */
( function ( w ) {
	'use strict';

	w.learnkitRestUrl = function ( url, args ) {
		var hash  = '';
		var parts = [];
		var key;

		url = String( url || '' );
		if ( url.indexOf( '#' ) !== -1 ) {
			hash = url.slice( url.indexOf( '#' ) );
			url  = url.slice( 0, url.indexOf( '#' ) );
		}
		for ( key in args || {} ) {
			if ( Object.prototype.hasOwnProperty.call( args, key ) && args[ key ] !== '' && args[ key ] !== null && args[ key ] !== undefined ) {
				parts.push( encodeURIComponent( key ) + '=' + encodeURIComponent( String( args[ key ] ) ) );
			}
		}
		if ( ! parts.length ) {
			return url + hash;
		}
		return url + ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + parts.join( '&' ) + hash;
	};
}( window ) );
