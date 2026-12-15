/**
 * LearnKit — Course page: sale countdown, enroll, curriculum, reviews.
 */
/* global learnkitSingleCourse */
(function ($) {
	// ── Sale countdown ────────────────────────────────────────────────────
	var $timer = $( '#lk-sale-countdown' );
	if ( $timer.length ) {
		var endMs = parseInt( $timer.attr( 'data-end' ), 10 ) * 1000;
		var pad   = function ( n ) { return ( n < 10 ? '0' : '' ) + n; };
		var $d = $timer.find( '[data-unit="days"]' );
		var $h = $timer.find( '[data-unit="hours"]' );
		var $m = $timer.find( '[data-unit="minutes"]' );
		var $s = $timer.find( '[data-unit="seconds"]' );

		var tick = function () {
			var diff = endMs - Date.now();
			if ( diff <= 0 ) {
				clearInterval( interval );
				$timer.remove();
				var $price = $( '#lk-purchase-price' );
				var html   = $price.attr( 'data-regular-html' );
				if ( $price.length && html ) { $price.html( html ); }
				return;
			}
			var secs = Math.floor( diff / 1000 );
			$d.text( pad( Math.floor( secs / 86400 ) ) );
			$h.text( pad( Math.floor( ( secs % 86400 ) / 3600 ) ) );
			$m.text( pad( Math.floor( ( secs % 3600 ) / 60 ) ) );
			$s.text( pad( secs % 60 ) );
		};
		tick();
		var interval = setInterval( tick, 1000 );
	}

	// ── Pre-launch countdown ──────────────────────────────────────────────
	var $pl = $( '#lk-prelaunch-countdown' );
	if ( $pl.length ) {
		var plEnd  = parseInt( $pl.attr( 'data-end' ), 10 ) * 1000;
		var plPad  = function ( n ) { return ( n < 10 ? '0' : '' ) + n; };
		var plTick = function () {
			var diff = plEnd - Date.now();
			if ( diff <= 0 ) { clearInterval( plInt ); location.reload(); return; }
			var s = Math.floor( diff / 1000 );
			$pl.find( '[data-unit="days"]' ).text( plPad( Math.floor( s / 86400 ) ) );
			$pl.find( '[data-unit="hours"]' ).text( plPad( Math.floor( ( s % 86400 ) / 3600 ) ) );
			$pl.find( '[data-unit="minutes"]' ).text( plPad( Math.floor( ( s % 3600 ) / 60 ) ) );
			$pl.find( '[data-unit="seconds"]' ).text( plPad( s % 60 ) );
		};
		plTick();
		var plInt = setInterval( plTick, 1000 );
	}

	// ── Share: copy link ──────────────────────────────────────────────────
	$( '.lk-course-share__copy' ).on( 'click', function () {
		var url = $( this ).data( 'url' );
		if ( navigator.clipboard ) { navigator.clipboard.writeText( url ); }
		if ( window.learnkitUI && learnkitUI.toast ) {
			learnkitUI.toast( learnkitSingleCourse.i18n.linkCopied, 'success' );
		} else {
			var $b = $( this ).addClass( 'is-copied' );
			setTimeout( function () { $b.removeClass( 'is-copied' ); }, 1500 );
		}
	});

	// ── Curriculum accordion ─────────────────────────────────────────────
	$( '.lk-ca-section-header' ).on( 'click', function () {
		var $btn  = $( this );
		var $body = $btn.next( '.lk-ca-section-body' );
		var open  = $btn.attr( 'aria-expanded' ) === 'true';
		$btn.attr( 'aria-expanded', ! open );
		if ( open ) { $body.attr( 'hidden', '' ); }
		else        { $body.removeAttr( 'hidden' ); }
	});

	// ── Load reviews ──────────────────────────────────────────────────────
	var courseId = $( '#lk-review-list' ).data( 'course-id' );
	if ( courseId ) {
		// learnkitRestUrl(): "&" instead of "?" when restUrl is "…/index.php?rest_route=/…" (plain permalinks).
		$.getJSON( window.learnkitRestUrl( learnkitSingleCourse.restUrl + courseId + '/reviews', { per_page: 5 } ), function ( res ) {
			var $list = $( '#lk-review-list' );
			$list.empty();
			if ( res.success && res.data.reviews.length ) {
				res.data.reviews.forEach( function ( r ) {
					$list.append(
						'<div class="lk-review">' +
							$( '<img class="lk-review-avatar" width="40" alt="">' ).attr( 'src', r.avatar ).prop( 'outerHTML' ) +
							'<div class="lk-review-body">' +
								'<strong>' + $( '<span>' ).text( r.display_name ).html() + '</strong>' +
								'<span class="lk-stars" style="--rating:' + ( parseFloat( r.rating ) || 0 ) + '"></span>' +
								'<p>' + $( '<span>' ).text( r.body ).html() + '</p>' +
								'<small>' + $( '<span>' ).text( r.date_human ).html() + '</small>' +
							'</div>' +
						'</div>'
					);
				});
			} else {
				$list.html( '<p>' + learnkitSingleCourse.i18n.noReviewsYet + '</p>' );
			}
		}).fail( function () {
			$( '#lk-review-list' ).html( '<p>' + learnkitSingleCourse.i18n.couldNotLoadReviews + '</p>' );
		});
	}

	// ── Star picker ───────────────────────────────────────────────────────
	$( '.lk-star-btn' ).on( 'click', function () {
		var val = $( this ).data( 'value' );
		$( '#lk-review-rating' ).val( val );
		$( '.lk-star-btn' ).each( function () {
			$( this ).toggleClass( 'lk-star-btn--active', $( this ).data( 'value' ) <= val );
		});
	});

	// ── Review submit ─────────────────────────────────────────────────────
	$( '#lk-review-form' ).on( 'submit', function ( e ) {
		e.preventDefault();
		var rating = parseInt( $( '#lk-review-rating' ).val(), 10 );
		if ( ! rating ) { alert( learnkitSingleCourse.i18n.pleaseSelectAStar ); return; }
		var $btn = $( '#lk-review-submit' ).prop( 'disabled', true );
		$.ajax({
			url    : learnkitSingleCourse.restUrl + courseId + '/reviews',
			method : 'POST',
			beforeSend: function ( xhr ) { xhr.setRequestHeader( 'X-WP-Nonce', learnkitSingleCourse.restNonce ); },
			contentType: 'application/json',
			data   : JSON.stringify({
				rating : rating,
				title  : $( '#lk-review-title' ).val(),
				body   : $( '#lk-review-body' ).val(),
			}),
		}).done( function ( res ) {
			if ( res.success ) {
				$( '.lk-review-form-wrap' ).html( '<p class="lk-success-msg">' + res.data.message + '</p>' );
			}
		}).fail( function () {
			$btn.prop( 'disabled', false );
			alert( learnkitSingleCourse.i18n.couldNotSubmitReview );
		});
	});
})(jQuery);
