/**
 * LearnKit — Submitted assignments: search, filters, grading panel.
 */
/* global learnkitSubmittedAssignments */
(function(){

	// ── Search ────────────────────────────────────────────────────────────────
	var searchInput = document.getElementById('lk-submission-search');
	if (searchInput) {
		var searchTimer;
		searchInput.addEventListener('keyup', function(){
			clearTimeout(searchTimer);
			var val = this.value;
			searchTimer = setTimeout(function(){
				var url = new URL(location.href);
				if (val) { url.searchParams.set('s', val); } else { url.searchParams.delete('s'); }
				url.searchParams.set('paged', '1');
				url.searchParams.set('_lknonce', (window.learnkitScreens || {})['learnkit-submitted-assignments'] || '');
				location.href = url.toString();
			}, 500);
		});
	}

	// ── Assignment filter ─────────────────────────────────────────────────────
	window.learnkitFilterSubmit = function() {
		var sel = document.getElementById('lk-assignment-filter');
		if (!sel) return;
		var url = new URL(location.href);
		if (sel.value) { url.searchParams.set('assignment_id', sel.value); } else { url.searchParams.delete('assignment_id'); }
		url.searchParams.set('paged', '1');
		url.searchParams.set('_lknonce', (window.learnkitScreens || {})['learnkit-submitted-assignments'] || '');
		location.href = url.toString();
	};

	// ── Select all ────────────────────────────────────────────────────────────
	var selAll = document.getElementById('lk-select-all');
	if (selAll) {
		selAll.addEventListener('change', function(){
			document.querySelectorAll('.lk-row-check').forEach(function(c){ c.checked = selAll.checked; });
		});
	}

	// ── Dots menu ─────────────────────────────────────────────────────────────
	document.addEventListener('click', function(e){
		if (e.target.closest('.lk-dots-btn')) {
			var wrap  = e.target.closest('.lk-dots-wrap');
			var menu  = wrap.querySelector('.lk-dots-menu');
			var isOpen = menu.style.display === 'block';
			document.querySelectorAll('.lk-dots-menu').forEach(function(m){ m.style.display = 'none'; });
			menu.style.display = isOpen ? 'none' : 'block';
			e.stopPropagation();
			return;
		}
		document.querySelectorAll('.lk-dots-menu').forEach(function(m){ m.style.display = 'none'; });
	});

	// ── Inline Grade panel ────────────────────────────────────────────────────
	var panel   = document.getElementById('lk-grade-panel');
	var overlay = document.getElementById('lk-grade-overlay');

	function openGradePanel(subId) {
		document.getElementById('lk-grade-sub-id').value  = subId;
		document.getElementById('lk-grade-value').value   = '';
		document.getElementById('lk-grade-feedback').value = '';
		document.getElementById('lk-grade-msg').textContent = '';
		panel.style.display   = 'block';
		overlay.style.display = 'block';
	}
	function closeGradePanel() {
		panel.style.display   = 'none';
		overlay.style.display = 'none';
	}

	document.getElementById('lk-grade-panel-close').addEventListener('click', closeGradePanel);
	overlay.addEventListener('click', closeGradePanel);

	document.addEventListener('click', function(e){
		var btn = e.target.closest('.lk-grade-inline');
		if (!btn) return;
		e.preventDefault();
		openGradePanel(btn.dataset.id);
	});

	// Grade form submit
	var gradeForm = document.getElementById('lk-grade-form');
	if (gradeForm) {
		gradeForm.addEventListener('submit', function(e){
			e.preventDefault();
			var fd = new FormData(gradeForm);
			fd.append('action', 'learnkit_grade_submission_ajax');
			var msg = document.getElementById('lk-grade-msg');
			msg.textContent = learnkitSubmittedAssignments.i18n.saving;
			fetch(learnkitSubmittedAssignments.ajaxUrl, { method: 'POST', body: fd })
				.then(function(r){ return r.json(); })
				.then(function(res){
					if (res.success) {
						msg.style.color = '#00b894';
						msg.textContent = learnkitSubmittedAssignments.i18n.gradeSaved;
						setTimeout(function(){ location.reload(); }, 900);
					} else {
						msg.style.color = '#ef4444';
						msg.textContent = res.data || learnkitSubmittedAssignments.i18n.errorSavingGrade;
					}
				});
		});
	}

	// ── Return to student ─────────────────────────────────────────────────────
	document.addEventListener('click', function(e){
		var btn = e.target.closest('.lk-return-submission');
		if (!btn) return;
		e.preventDefault();
		if (!confirm(learnkitSubmittedAssignments.i18n.returnThisSubmissionTo)) return;
		var fd = new FormData();
		fd.append('action',        'learnkit_return_submission');
		fd.append('submission_id', btn.dataset.id);
		fd.append('nonce',         btn.dataset.nonce);
		fetch(learnkitSubmittedAssignments.ajaxUrl, { method: 'POST', body: fd })
			.then(function(r){ return r.json(); })
			.then(function(res){
				if (res.success) { location.reload(); }
				else { alert(res.data || learnkitSubmittedAssignments.i18n.failed); }
			});
	});

	// ── Delete submission ─────────────────────────────────────────────────────
	document.addEventListener('click', function(e){
		var btn = e.target.closest('.lk-delete-submission');
		if (!btn) return;
		e.preventDefault();
		if (!confirm(learnkitSubmittedAssignments.i18n.deleteThisSubmissionThis)) return;
		var fd = new FormData();
		fd.append('action',        'learnkit_delete_submission');
		fd.append('submission_id', btn.dataset.id);
		fd.append('nonce',         btn.dataset.nonce);
		fetch(learnkitSubmittedAssignments.ajaxUrl, { method: 'POST', body: fd })
			.then(function(r){ return r.json(); })
			.then(function(res){
				if (res.success) {
					var row = btn.closest('tr');
					if (row) row.remove();
				} else {
					alert(res.data || learnkitSubmittedAssignments.i18n.deleteFailed);
				}
			});
	});

})();
