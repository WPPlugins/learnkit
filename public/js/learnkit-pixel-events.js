/**
 * LearnKit — send the Meta Pixel events queued during the request
 * (ViewContent, Lead, Purchase).
 */
/* global learnkitPixelEvents, fbq */
( function () {
	if ( typeof fbq === 'undefined' ) return;
	learnkitPixelEvents.forEach( function ( ev ) {
		fbq( 'track', ev.name, ev.params );
	} );
} )();
