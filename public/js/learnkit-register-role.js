/**
 * LearnKit — Register page: student / instructor field groups.
 */
(function(){
	var form = document.getElementById('lk-register-form');
	if (!form) return;
	var radios = form.querySelectorAll('input[name="role"]');
	var stuBlock = form.querySelector('.lk-role-fields--student');
	var insBlock = form.querySelector('.lk-role-fields--instructor');

	function toggleFields() {
		var val = (form.querySelector('input[name="role"]:checked') || {}).value || 'learnkit_student';
		var isInstructor = val === 'learnkit_instructor';
		if (stuBlock) {
			stuBlock.style.display = isInstructor ? 'none' : '';
			stuBlock.querySelectorAll('input, select, textarea').forEach(function(el){ el.disabled = isInstructor; });
		}
		if (insBlock) {
			insBlock.style.display = isInstructor ? '' : 'none';
			insBlock.querySelectorAll('input, select, textarea').forEach(function(el){ el.disabled = !isInstructor; });
		}
	}
	radios.forEach(function(r){ r.addEventListener('change', toggleFields); });
	toggleFields();
})();
