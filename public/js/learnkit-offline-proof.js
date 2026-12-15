/**
 * LearnKit — Offline payment: proof upload and copy buttons.
 */
/* global learnkitOfflineProof */
(function($) {
	var nonce    = learnkitOfflineProof.nonce;
	var orderId  = learnkitOfflineProof.id;
	var dropzone = $('#lk-proof-dropzone');
	var fileInput = $('#lk-proof-file');
	var selectedFile = null;

	dropzone.on('click', function() { fileInput.trigger('click'); });

	dropzone.on('dragover dragenter', function(e) {
		e.preventDefault();
		dropzone.css({ 'border-color': '#3b82f6', 'background': '#eff6ff' });
	});
	dropzone.on('dragleave drop', function(e) {
		e.preventDefault();
		dropzone.css({ 'border-color': '#d0d0d0', 'background': '' });
	});
	dropzone.on('drop', function(e) {
		var files = e.originalEvent.dataTransfer.files;
		if (files.length) setFile(files[0]);
	});
	fileInput.on('change', function() {
		if (this.files.length) setFile(this.files[0]);
	});

	function setFile(file) {
		selectedFile = file;
		$('#lk-proof-name').show().text(file.name + ' (' + (file.size/1048576).toFixed(2) + ' MB)');
		$('#lk-proof-submit').show();
	}

	$('#lk-proof-submit').on('click', function() {
		if (!selectedFile) return;

		var formData = new FormData();
		formData.append('action', 'learnkit_upload_payment_proof');
		formData.append('nonce', nonce);
		formData.append('offline_proof_file', selectedFile);
		// The server attaches the file to this order only if it is the student's own pending offline order.
		formData.append('order_id', orderId);

		$(this).prop('disabled', true).text(learnkitOfflineProof.i18n.uploading);
		$('#lk-proof-progress').show();

		$.ajax({
			url: learnkitOfflineProof.ajaxUrl,
			type: 'POST',
			data: formData,
			processData: false,
			contentType: false,
			xhr: function() {
				var xhr = new XMLHttpRequest();
				xhr.upload.addEventListener('progress', function(e) {
					if (e.lengthComputable) {
						$('#lk-proof-bar').css('width', Math.round((e.loaded/e.total)*100) + '%');
					}
				});
				return xhr;
			},
			success: function(res) {
				$('#lk-proof-progress').hide();
				if (res.success) {
					$('#lk-proof-msg').css('color','#16a34a').text(learnkitOfflineProof.i18n.proofUploadedSuccessfullyWe);
					$('#lk-proof-submit').hide();
					// Show the attached proof (the page lists it once stored on the order).
					setTimeout(function() { window.location.reload(); }, 1200);
				} else {
					$('#lk-proof-msg').css('color','#b91c1c').text(res.data ? res.data.message : learnkitOfflineProof.i18n.uploadFailed);
					$('#lk-proof-submit').prop('disabled', false).text(learnkitOfflineProof.i18n.uploadProof);
				}
			},
			// A refused upload (wrong type, too large, not your order...) answers with a 4xx status and a message.
			error: function(xhr) {
				var r = xhr && xhr.responseJSON;
				$('#lk-proof-progress').hide();
				$('#lk-proof-msg').css('color','#b91c1c').text((r && r.data && r.data.message) ? r.data.message : learnkitOfflineProof.i18n.uploadFailed);
				$('#lk-proof-submit').prop('disabled', false).text(learnkitOfflineProof.i18n.uploadProof);
			}
		});
	});

	// Copy buttons
	$(document).on('click', '.lk-copy-text', function() {
		var text = $(this).data('text');
		var btn  = $(this);
		if (navigator.clipboard) {
			navigator.clipboard.writeText(text);
		} else {
			var ta = document.createElement('textarea');
			ta.value = text;
			document.body.appendChild(ta);
			ta.select();
			document.execCommand('copy');
			document.body.removeChild(ta);
		}
		var orig = btn.text();
		btn.text(learnkitOfflineProof.i18n.copied);
		setTimeout(function() { btn.text(orig); }, 1500);
	});
})(jQuery);
