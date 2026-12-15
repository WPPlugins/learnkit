/**
 * LearnKit — send the GA4 events queued during the request (enrollment,
 * purchase, course completion, video play).
 */
/* global learnkitGaEvents, gtag */
( function () {
	if ( typeof gtag === 'undefined' ) return;
	learnkitGaEvents.forEach( function ( ev ) {
		gtag( 'event', ev.name, ev.params );
	} );
} )();
