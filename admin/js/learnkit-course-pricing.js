/**
 * LearnKit — Course editor: pricing tab (regular / sale price, schedule).
 */
/* global learnkitCoursePricing */
(function(){
	var $          = jQuery;
	var $regular   = $('input[name="learnkit_price"]');
	var $sale      = $('#lk-sale-price');
	var $saleErr   = $('#lk-sale-price-error');
	var $scheduleRow = $('#lk-sale-schedule-row');
	var $modal     = $('#lk-sale-schedule-modal');
	var $startHid  = $('#lk-sale-start-date');
	var $endHid    = $('#lk-sale-end-date');
	var $startInp  = $('#lk-sale-start-date-input');
	var $endInp    = $('#lk-sale-end-date-input');
	var $label     = $('#lk-sale-schedule-label');
	var $summary   = $('#lk-sale-schedule-summary');
	var $dateErr   = $('#lk-sale-date-error');

	function validateSalePrice() {
		var reg  = parseFloat($regular.val()) || 0;
		var sale = parseFloat($sale.val()) || 0;
		var invalid = sale > 0 && reg > 0 && sale >= reg;
		$saleErr.toggle(invalid);
		// Toggle the scoped .is-invalid class on the wrapper so the
		// focus ring + border use the danger colour without mutating
		// inline styles (which would defeat the :focus-within rules).
		$('#lk-sale-price-wrap').toggleClass('is-invalid', invalid);
		$scheduleRow.toggle( sale > 0 && !invalid );
		var saveBtn = document.getElementById('lk-course-save-btn');
		if (saveBtn) saveBtn.disabled = invalid;
		return !invalid;
	}
	$regular.add($sale).on('input change', validateSalePrice);
	validateSalePrice();

	function updateSummary() {
		var s = $startHid.val(), e = $endHid.val();
		if (!s && !e) {
			$summary.text('');
			$label.text(learnkitCoursePricing.i18n.scheduleSaleDates);
		} else {
			$summary.text((s || learnkitCoursePricing.i18n.any) + ' → ' + (e || learnkitCoursePricing.i18n.any));
			$label.text(learnkitCoursePricing.i18n.editSaleSchedule);
		}
	}

	function openModal() {
		$startInp.val($startHid.val());
		$endInp.val($endHid.val());
		$dateErr.hide().text('');
		$modal.css('display','flex');
	}
	function closeModal() { $modal.hide(); }

	$('#lk-sale-schedule-btn').on('click', openModal);
	$('.lk-sale-modal-close').on('click', closeModal);
	$modal.on('click', function(e){ if (e.target === this) closeModal(); });

	$('#lk-sale-schedule-save').on('click', function(){
		var s = $startInp.val(), e = $endInp.val();
		if (s && e && e < s) {
			$dateErr.text(learnkitCoursePricing.i18n.endDateMustBe).show();
			return;
		}
		$startHid.val(s).trigger('change');
		$endHid.val(e).trigger('change');
		updateSummary();
		closeModal();
	});

	$('#lk-sale-schedule-clear').on('click', function(){
		$startInp.val(''); $endInp.val('');
		$startHid.val('').trigger('change');
		$endHid.val('').trigger('change');
		updateSummary();
		closeModal();
	});
})();
