/**
 * LearnKit — Assignment submission: file picker, upload and submit.
 */
/* global learnkitAssignmentSubmit */
(function(){
	var ajaxUrl  = learnkitAssignmentSubmit.ajaxUrl;
	var maxFiles = learnkitAssignmentSubmit.maxFiles;

	function learnkitShowFiles(files) {
		var list = document.getElementById('lk-file-list');
		list.innerHTML = '';
		var count = Math.min(files.length, maxFiles);
		for (var i = 0; i < count; i++) {
			var f    = files[i];
			var div  = document.createElement('div');
			div.style.cssText = 'display:flex;align-items:center;gap:8px;padding:8px 12px;background:var(--lk-bg);border:1px solid var(--lk-border);border-radius:6px;font-size:13px;';
			div.innerHTML = '<span class="dashicons dashicons-media-default" style="color:var(--lk-primary);font-size:16px;width:16px;height:16px;"></span>'
				+ '<span style="flex:1;word-break:break-all;">' + escHtml(f.name) + '</span>'
				+ '<span style="color:var(--lk-text-muted);font-size:11px;">' + (f.size/1024/1024).toFixed(2) + ' MB</span>';
			list.appendChild(div);
		}
	}
	window.learnkitShowFiles = learnkitShowFiles;

	window.learnkitHandleDrop = function(e) {
		e.preventDefault();
		document.getElementById('lk-drop-zone').style.borderColor = '';
		var input = document.getElementById('lk-file-input');
		input.files = e.dataTransfer.files;
		learnkitShowFiles(input.files);
	};

	function escHtml(str) {
		return str.replace(/[&<>"']/g, function(m){
			return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
		});
	}

	function showMsg(msg, type) {
		var el = document.getElementById('lk-asgn-message');
		el.style.display = 'block';
		el.style.cssText = 'display:block;padding:12px 16px;border-radius:8px;font-size:14px;margin-bottom:14px;background:' + (type === 'success' ? '#f0fdf4;border:1px solid #10b981;color:#065f46' : '#fef2f2;border:1px solid #ef4444;color:#991b1b') + ';';
		el.textContent = msg;
	}

	// No form once the attempts are used up (the page then shows the submission instead).
	var form = document.getElementById('lk-assignment-form');
	if (!form) {
		return;
	}
	form.addEventListener('submit', function(e) {
		e.preventDefault();
		var btn = document.getElementById('lk-asgn-submit');

		// Require at least one file before submitting.
		var fileInput = document.getElementById('lk-file-input');
		if ( ! fileInput.files || fileInput.files.length === 0 ) {
			showMsg(learnkitAssignmentSubmit.i18n.pleaseAttachAtLeast, 'error');
			return;
		}

		btn.disabled = true;
		btn.textContent = learnkitAssignmentSubmit.i18n.submitting;

		var fd = new FormData(this);
		fetch(ajaxUrl, { method: 'POST', body: fd })
			.then(function(r){ return r.json(); })
			.then(function(res) {
				if (res.success) {
					showMsg(res.data.message, 'success');
					document.getElementById('lk-assignment-form').reset();
					document.getElementById('lk-file-list').innerHTML = '';
					btn.style.display = 'none';
					setTimeout(function(){ location.reload(); }, 1500);
				} else {
					showMsg(res.data.message || learnkitAssignmentSubmit.i18n.submissionFailedPleaseTry, 'error');
					btn.disabled = false;
					btn.textContent = learnkitAssignmentSubmit.i18n.submitAssignment;
				}
			})
			.catch(function() {
				showMsg(learnkitAssignmentSubmit.i18n.networkErrorPleaseTry, 'error');
				btn.disabled = false;
				btn.textContent = learnkitAssignmentSubmit.i18n.submitAssignment;
			});
	});
})();
