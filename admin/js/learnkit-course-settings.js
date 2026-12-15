/**
 * LearnKit — Course editor: settings tabs, terms, media, batches.
 */
/* global learnkitCourseSettings */
(function($){
	// ── Inner tabs ──────────────────────────────────────────────────────
	$(document).on('click', '.lk-inner-tab', function(){
		var $tabs = $(this).closest('.lk-inner-tabs');
		var $card = $(this).closest('.lk-card-body');
		var tab   = $(this).data('inner-tab');
		$tabs.find('.lk-inner-tab').removeClass('active');
		$(this).addClass('active');
		$card.find('.lk-inner-tab-panel').removeClass('active');
		$card.find('#lk-itab-' + tab).addClass('active');
	});

	// ── Price type selector ─────────────────────────────────────────────
	$(document).on('click', '.lk-price-type-option', function(){
		$(this).closest('.lk-price-types').find('.lk-price-type-option').removeClass('active');
		$(this).addClass('active');
		var val = $(this).data('value');
		$('#lk-price-fields').toggle(val === 'paid');
	});

	// ── Category search ─────────────────────────────────────────────────
	$('#lk-cat-search').on('input', function(){
		var q = $(this).val().toLowerCase();
		$('#lk-cat-list .lk-cat-item').each(function(){
			$(this).toggle($(this).text().toLowerCase().indexOf(q) > -1);
		});
	});

	// ── Inline "Add New Category" ────────────────────────────────────────
	$('#lk-cat-add-toggle').on('click', function(){
		$(this).hide();
		$('#lk-cat-inline-form').slideDown(150);
		$('#lk-new-cat-name').focus();
	});

	$('#lk-new-cat-cancel').on('click', function(){
		$('#lk-cat-inline-form').slideUp(150);
		$('#lk-cat-add-toggle').show();
		$('#lk-new-cat-name').val('');
		$('#lk-new-cat-parent').val(0);
		$('#lk-new-cat-msg').text('').removeClass('lk-cat-msg-ok lk-cat-msg-err');
	});

	$('#lk-new-cat-submit').on('click', function(){
		var name = $('#lk-new-cat-name').val().trim();
		if (!name) { $('#lk-new-cat-name').focus(); return; }

		var $btn = $(this).prop('disabled', true).text(learnkitCourseSettings.i18n.adding);
		$('#lk-new-cat-msg').text('').removeClass('lk-cat-msg-ok lk-cat-msg-err');

		$.post(learnkitAdmin.ajaxUrl, {
			action   : 'learnkit_save_term',
			nonce    : learnkitCourseSettings.termNonce,
			taxonomy : 'learnkit_course_cat',
			term_id  : 0,
			name     : name,
			parent   : parseInt($('#lk-new-cat-parent').val(), 10) || 0,
		})
		.done(function(res){
			if (!res.success) {
				$('#lk-new-cat-msg').text(res.data || learnkitCourseSettings.i18n.error).addClass('lk-cat-msg-err');
				return;
			}
			var term = res.data;
			// Add to checkbox list and auto-check it
			var $label = $('<label class="lk-cat-item">').append(
				$('<input type="checkbox" name="tax_input[learnkit_course_cat][]">')
					.val(term.term_id).prop('checked', true),
				document.createTextNode(' ' + term.name)
			);
			$('#lk-cat-list').append($label);
			// Add to parent dropdown for future adds
			$('#lk-new-cat-parent').append(
				$('<option>').val(term.term_id).text(term.name)
			);
			$('#lk-new-cat-name').val('');
			$('#lk-new-cat-parent').val(0);
			$('#lk-cat-inline-form').slideUp(150);
			$('#lk-cat-add-toggle').show();
		})
		.fail(function(){
			$('#lk-new-cat-msg').text(learnkitCourseSettings.i18n.requestFailed).addClass('lk-cat-msg-err');
		})
		.always(function(){
			$btn.prop('disabled', false).text(learnkitCourseSettings.i18n.add);
		});
	});

	// Allow pressing Enter in name field to submit
	$('#lk-new-cat-name').on('keydown', function(e){
		if (e.key === 'Enter') { e.preventDefault(); $('#lk-new-cat-submit').trigger('click'); }
	});

	// ── Thumbnail uploader ──────────────────────────────────────────────
	var mediaFrame = null;
	$('#lk-thumb-select').on('click', function(e){
		e.preventDefault();
		if (mediaFrame) { mediaFrame.open(); return; }
		mediaFrame = wp.media({ title: learnkitCourseSettings.i18n.selectCourseThumbnail, button: { text: learnkitCourseSettings.i18n.useThisImage }, multiple: false });
		mediaFrame.on('select', function(){
			var att = mediaFrame.state().get('selection').first().toJSON();
			mediaFrame.close();
			$('#lk-thumb-id').val(att.id);
			$('#lk-thumb-icon').empty().append( $('<img style="width:100%;height:100%;object-fit:cover;display:block;">').attr('src', att.url) );
			$('#lk-thumb-remove').show();
		});
		mediaFrame.open();
	});
	$('#lk-thumb-remove').on('click', function(){
		$('#lk-thumb-id').val(0);
		$('#lk-thumb-icon').html('<span class="dashicons dashicons-format-image" style="font-size:40px;width:40px;height:40px;color:#c5c9d6;"></span>');
		$(this).hide();
	});

	// ── Tags input ──────────────────────────────────────────────────────
	$('#lk-tags-input').on('input', function(){
		$('#lk-tags-value').val($(this).val());
	});

	// ── Intro video source selector ───────────────────────────────────────
	$('#lk-intro-source').on('change', function(){
		$('#lk-intro-url-wrap').toggle( !! $(this).val() );
	});

})(jQuery);
