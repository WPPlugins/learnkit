/**
 * LearnKit — Quiz attempts: delete an attempt.
 */
/* global learnkitQuizAttempts */
document.addEventListener('click', function(e) {
	var btn = e.target.closest('.lk-delete-attempt');
	if (!btn) return;
	e.preventDefault();
	if (!confirm(learnkitQuizAttempts.i18n.deleteThisAttemptThis)) return;

	var id    = btn.dataset.id;
	var nonce = btn.dataset.nonce;
	var fd    = new FormData();
	fd.append('action',     'learnkit_delete_attempt');
	fd.append('attempt_id', id);
	fd.append('nonce',      nonce);

	fetch(learnkitQuizAttempts.ajaxUrl, { method: 'POST', body: fd })
		.then(function(r){ return r.json(); })
		.then(function(res){
			if (res.success) {
				var row = btn.closest('tr');
				if (row) row.remove();
			} else {
				alert(res.data && res.data.message ? res.data.message : learnkitQuizAttempts.i18n.deleteFailed);
			}
		});
});
