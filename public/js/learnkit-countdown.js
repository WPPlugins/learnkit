/**
 * LearnKit — Countdown block: tick every .lk-countdown-block once per second.
 */
( function () {
	function start( el ) {
		var target = parseInt( el.dataset.target, 10 );
		var expire = el.dataset.expire;
		function tick() {
			var diff = target - Date.now();
			if ( diff <= 0 ) { el.innerHTML = '<p>' + expire + '</p>'; return; }
			var d = Math.floor( diff / 86400000 );
			var h = Math.floor( ( diff % 86400000 ) / 3600000 );
			var m = Math.floor( ( diff % 3600000 ) / 60000 );
			var s = Math.floor( ( diff % 60000 ) / 1000 );
			function pad( n ) { return String( n ).padStart( 2, '0' ); }
			el.querySelector( '.lk-cd-days'    ).textContent = pad( d );
			el.querySelector( '.lk-cd-hours'   ).textContent = pad( h );
			el.querySelector( '.lk-cd-minutes' ).textContent = pad( m );
			el.querySelector( '.lk-cd-seconds' ).textContent = pad( s );
		}
		tick();
		setInterval( tick, 1000 );
	}
	document.querySelectorAll( '.lk-countdown-block[data-target]' ).forEach( start );
} )();
