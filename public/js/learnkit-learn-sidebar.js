/**
 * LearnKit — Quiz and assignment views: curriculum sidebar sections and toggle.
 */
(function ($) {
	$('.lk-ps-section-header').on('click', function () {
		$(this).parent().toggleClass('lk-ps-section--open');
	});
	$('#lk-sidebar-toggle').on('click', function () {
		$('#lk-player-sidebar').toggleClass('lk-player__sidebar--hidden');
		$('#lk-player').toggleClass('lk-player--sidebar-hidden');
	});
})(jQuery);
