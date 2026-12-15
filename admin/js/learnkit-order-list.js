/**
 * LearnKit — Orders: Add Payment modal.
 */
/* global learnkitOrderList */
(function($){
	function openModal(){ $('#lk-add-payment-modal').css('display','flex'); }
	function closeModal(){
		$('#lk-add-payment-modal').hide();
		$('#lk-add-payment-form')[0].reset();
		$('#lk-add-payment-msg').text('');
	}
	$(document).on('click','#lk-add-payment-btn', openModal);
	$(document).on('click','#lk-add-payment-modal .lk-modal-close', closeModal);
	$(document).on('click','#lk-add-payment-modal', function(e){ if (e.target === this) closeModal(); });

	$('#lk-add-payment-form').on('submit', function(e){
		e.preventDefault();
		var $f = $(this);
		var data = {
			action   : 'learnkit_add_manual_payment',
			nonce    : $f.find('[name="_nonce"]').val(),
			user_id  : $f.find('[name="user_id"]').val(),
			course_id: $f.find('[name="course_id"]').val(),
			total    : $f.find('[name="total"]').val(),
			gateway  : $f.find('[name="gateway"]').val(),
			status   : $f.find('[name="status"]').val(),
		};
		var $btn = $f.find('button[type=submit]').prop('disabled', true).text(learnkitOrderList.i18n.saving);
		$.post(ajaxurl, data, function(res){
			if (res && res.success) {
				window.location.reload();
			} else {
				$('#lk-add-payment-msg').text( (res && res.data) || learnkitOrderList.i18n.couldNotSavePayment );
				$btn.prop('disabled', false).text(learnkitOrderList.i18n.savePayment);
			}
		}).fail(function(){
			$('#lk-add-payment-msg').text(learnkitOrderList.i18n.serverError);
			$btn.prop('disabled', false).text(learnkitOrderList.i18n.savePayment);
		});
	});
})(jQuery);
