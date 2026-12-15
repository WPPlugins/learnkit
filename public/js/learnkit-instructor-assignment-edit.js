/**
 * LearnKit — Instructor dashboard: assignment editor.
 */
/* global learnkitInstructorAssignmentEdit */
(function($){
	var REST  = learnkitInstructorAssignmentEdit.restRoot;
	var NONCE = learnkitInstructorAssignmentEdit.restNonce;
	var ASG_ID = learnkitInstructorAssignmentEdit.assignmentId;
	var TOTAL  = learnkitInstructorAssignmentEdit.totalPoints;

	function api( method, path, data ) {
		return $.ajax({
			url: REST + path,
			method: method,
			contentType: 'application/json',
			data: data ? JSON.stringify(data) : undefined,
			beforeSend: function(xhr){ xhr.setRequestHeader('X-WP-Nonce', NONCE); }
		});
	}

	// ── Settings save ──────────────────────────────────────────────────────
	$('#lk-asg-settings').on('submit', function(e){
		e.preventDefault();
		var $f = $(this);
		var due = $f.find('[name=due_date]').val();
		var data = {
			title:                 $f.find('[name=title]').val(),
			description:           $f.find('[name=description]').val(),
			instructions:          $f.find('[name=instructions]').val(),
			allowed_file_types:    $f.find('[name=allowed_file_types]').val(),
			max_file_size:         parseInt($f.find('[name=max_file_size]').val()||10,10),
			max_files:             parseInt($f.find('[name=max_files]').val()||1,10),
			total_points:          parseFloat($f.find('[name=total_points]').val()||0),
			passing_points:        parseFloat($f.find('[name=passing_points]').val()||0),
			due_date:              due ? due.replace('T',' ') + ':00' : '',
			max_attempts:          parseInt($f.find('[name=max_attempts]').val()||0,10),
			status:                $f.find('[name=status]').val(),
			allow_late_submission: $f.find('[name=allow_late_submission]').is(':checked') ? 1 : 0,
			plagiarism_check:      $f.find('[name=plagiarism_check]').is(':checked') ? 1 : 0
		};

		$('#lk-asg-save-msg').css('color','#6b7280').text(learnkitInstructorAssignmentEdit.i18n.saving);
		api('POST', 'assignments/' + ASG_ID, data).done(function(){
			$('#lk-asg-save-msg').css('color','#059669').text(learnkitInstructorAssignmentEdit.i18n.saved);
			setTimeout(function(){ $('#lk-asg-save-msg').text(''); }, 1800);
		}).fail(function(xhr){
			$('#lk-asg-save-msg').css('color','#dc2626').text(xhr.responseJSON && xhr.responseJSON.message || learnkitInstructorAssignmentEdit.i18n.saveFailed);
		});
	});

	// ── Grade modal ────────────────────────────────────────────────────────
	$(document).on('click', '.lk-asg-grade-btn', function(){
		var $btn = $(this);
		var $row = $btn.closest('tr');
		$('#lk-grade-sid').val($row.data('submission-id'));
		var grade = $btn.data('grade');
		$('#lk-grade-points').val( grade === '' || grade === null ? '' : grade ).attr('max', TOTAL);
		$('#lk-grade-feedback').val( $btn.data('feedback') || '' );
		var st = $btn.data('status') || 'graded';
		$('#lk-grade-status').val( st === 'rejected' ? 'rejected' : 'graded' );

		var note = $btn.data('note') || '';
		if ( note ) {
			$('#lk-grade-student-note').text(learnkitInstructorAssignmentEdit.i18n.studentNote + note).show();
		} else {
			$('#lk-grade-student-note').hide();
		}
		$('#lk-grade-modal').css('display','flex');
	});

	$('#lk-grade-cancel').on('click', function(){ $('#lk-grade-modal').hide(); });

	$('#lk-grade-save').on('click', function(){
		var sid = $('#lk-grade-sid').val();
		var payload = {
			grade:    parseFloat($('#lk-grade-points').val()||0),
			feedback: $('#lk-grade-feedback').val(),
			status:   $('#lk-grade-status').val()
		};
		api('POST', 'submissions/' + sid + '/grade', payload).done(function(){
			var $row = $('tr[data-submission-id="'+ sid +'"]');
			$row.find('[data-field=grade]').text(payload.grade);
			$row.find('[data-field=status]').html('<span class="lk-pill lk-pill--'+ payload.status +'">'+ (payload.status.charAt(0).toUpperCase() + payload.status.slice(1)) +'</span>');
			var $btn = $row.find('.lk-asg-grade-btn');
			$btn.data('grade', payload.grade).data('feedback', payload.feedback).data('status', payload.status);
			$('#lk-grade-modal').hide();
			$('#lk-asg-msg').css('color','#059669').text(learnkitInstructorAssignmentEdit.i18n.gradeSaved);
			setTimeout(function(){ $('#lk-asg-msg').text(''); }, 2000);
		}).fail(function(xhr){
			$('#lk-asg-msg').css('color','#dc2626').text(xhr.responseJSON && xhr.responseJSON.message || learnkitInstructorAssignmentEdit.i18n.gradeFailed);
		});
	});
})(jQuery);
