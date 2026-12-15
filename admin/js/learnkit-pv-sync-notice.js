/**
 * LearnKit — "Bank list changed" notice: Sync Now button.
 */
/* global learnkitPvSyncNotice */
(function($){
	$(document).on('click', '.lk-pv-sync-now', function(){
		var $btn = $(this).prop('disabled', true).text(learnkitPvSyncNotice.i18n.syncing);
		$.post(ajaxurl, {
			action: 'learnkit_pv_sync_banks',
			nonce:  $btn.data('nonce')
		}).done(function(r){
			if (r && r.success) {
				$btn.closest('.lk-pv-sync-notice').slideUp(200, function(){ $(this).remove(); });
			} else {
				$btn.prop('disabled', false).text(learnkitPvSyncNotice.i18n.syncNow);
				alert((r && r.data) || learnkitPvSyncNotice.i18n.syncFailed);
			}
		}).fail(function(){
			$btn.prop('disabled', false).text(learnkitPvSyncNotice.i18n.syncNow);
		});
	});
})(jQuery);
