<?php
/**
 * Dashboard tab — Instructor: Edit Assignment (settings + submissions).
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$user_id       = get_current_user_id();
$learnkit_args = \LearnKit\Core\ViewRequest::args(
	[
		'course'     => 'int',
		'assignment' => 'int',
	],
	'dashboard-assignment-edit',
	'detail',
	\LearnKit\Modules\StudentDashboard::tab_url( 'instructor-assignments' )
);
$course_id     = (int) $learnkit_args['course'];
$assignment_id = (int) $learnkit_args['assignment'];

$course = $course_id ? get_post( $course_id ) : null;
$can_edit = $course
	&& 'learnkit_course' === $course->post_type
	&& (
		(int) $course->post_author === $user_id
		|| current_user_can( 'edit_post', $course_id )
	);

if ( ! $can_edit ) {
	echo '<div class="lk-dash-tab"><div class="lk-empty-state" style="padding:32px;text-align:center;border:1px dashed #d1d5db;border-radius:8px;color:#6b7280;"><p>' . esc_html__( 'Course not found or access denied.', 'learnkit' ) . '</p></div></div>';
	return;
}

$assignment = $assignment_id && class_exists( '\LearnKit\Modules\AssignmentManager' )
	? \LearnKit\Modules\AssignmentManager::get( $assignment_id )
	: null;

if ( ! $assignment || (int) $assignment->course_id !== $course_id ) {
	echo '<div class="lk-dash-tab"><div class="lk-empty-state" style="padding:32px;text-align:center;border:1px dashed #d1d5db;border-radius:8px;color:#6b7280;"><p>' . esc_html__( 'Assignment not found.', 'learnkit' ) . '</p></div></div>';
	return;
}

$submissions_data = \LearnKit\Modules\AssignmentManager::get_submissions( $assignment_id, [ 'per_page' => 200 ] );
$submissions      = $submissions_data['submissions'];

$back_url   = \LearnKit\Modules\StudentDashboard::tab_url( 'curriculum', [ 'course' => $course_id ] );
$rest_root  = esc_url_raw( rest_url( 'learnkit/v1/' ) );
$rest_nonce = wp_create_nonce( 'wp_rest' );

$due_value = $assignment->due_date ? mysql2date( 'Y-m-d\TH:i', $assignment->due_date ) : '';
?>
<div class="lk-dash-tab" id="lk-tab-assignment-edit">
	<div class="lk-dash-hero">
		<div>
			<h2><?php esc_html_e( 'Edit Assignment', 'learnkit' ); ?></h2>
			<p><?php echo esc_html( $course->post_title ); ?></p>
		</div>
		<a href="<?php echo esc_url( $back_url ); ?>" class="lk-btn lk-btn-ghost lk-btn-sm"><?php esc_html_e( '← Back to Curriculum', 'learnkit' ); ?></a>
	</div>

	<!-- Settings -->
	<div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:18px;max-width:900px;margin-bottom:18px;">
		<h3 style="margin:0 0 12px;font-size:14px;"><?php esc_html_e( 'Settings', 'learnkit' ); ?></h3>
		<form id="lk-asg-settings" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
			<div style="grid-column:span 2;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Title', 'learnkit' ); ?></label>
				<input type="text" name="title" value="<?php echo esc_attr( $assignment->title ); ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<div style="grid-column:span 2;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Description', 'learnkit' ); ?></label>
				<textarea name="description" rows="3" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;resize:vertical;"><?php echo esc_textarea( $assignment->description ); ?></textarea>
			</div>
			<div style="grid-column:span 2;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Instructions (shown to students)', 'learnkit' ); ?></label>
				<textarea name="instructions" rows="4" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;resize:vertical;"><?php echo esc_textarea( $assignment->instructions ); ?></textarea>
			</div>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Allowed file types', 'learnkit' ); ?></label>
				<input type="text" name="allowed_file_types" value="<?php echo esc_attr( $assignment->allowed_file_types ); ?>" placeholder="pdf,doc,docx,zip" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
				<div>
					<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Max file size (MB)', 'learnkit' ); ?></label>
					<input type="number" min="1" name="max_file_size" value="<?php echo (int) $assignment->max_file_size; ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
				</div>
				<div>
					<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Max files', 'learnkit' ); ?></label>
					<input type="number" min="1" name="max_files" value="<?php echo (int) $assignment->max_files; ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
				</div>
			</div>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Total points', 'learnkit' ); ?></label>
				<input type="number" step="0.5" min="0" name="total_points" value="<?php echo esc_attr( $assignment->total_points ); ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Passing points', 'learnkit' ); ?></label>
				<input type="number" step="0.5" min="0" name="passing_points" value="<?php echo esc_attr( $assignment->passing_points ); ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Due date', 'learnkit' ); ?></label>
				<input type="datetime-local" name="due_date" value="<?php echo esc_attr( $due_value ); ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Max attempts (0 = unlimited)', 'learnkit' ); ?></label>
				<input type="number" min="0" name="max_attempts" value="<?php echo (int) $assignment->max_attempts; ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Status', 'learnkit' ); ?></label>
				<select name="status" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
					<option value="draft" <?php selected( $assignment->status, 'draft' ); ?>><?php esc_html_e( 'Draft', 'learnkit' ); ?></option>
					<option value="publish" <?php selected( $assignment->status, 'publish' ); ?>><?php esc_html_e( 'Published', 'learnkit' ); ?></option>
				</select>
			</div>
			<div style="grid-column:span 2;display:flex;gap:16px;flex-wrap:wrap;font-size:12px;">
				<label><input type="checkbox" name="allow_late_submission" value="1" <?php checked( $assignment->allow_late_submission, 1 ); ?>> <?php esc_html_e( 'Allow late submission', 'learnkit' ); ?></label>
				<label><input type="checkbox" name="plagiarism_check" value="1" <?php checked( $assignment->plagiarism_check, 1 ); ?>> <?php esc_html_e( 'Plagiarism check', 'learnkit' ); ?></label>
			</div>
			<div style="grid-column:span 2;display:flex;justify-content:flex-end;gap:8px;align-items:center;">
				<span id="lk-asg-save-msg" style="font-size:12px;color:#6b7280;"></span>
				<button type="submit" class="lk-btn lk-btn-primary"><?php esc_html_e( 'Save Settings', 'learnkit' ); ?></button>
			</div>
		</form>
	</div>

	<!-- Submissions -->
	<div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:18px;max-width:1000px;">
		<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
			<h3 style="margin:0;font-size:14px;"><?php esc_html_e( 'Submissions', 'learnkit' ); ?></h3>
			<span style="font-size:12px;color:#6b7280;"><?php echo (int) count( $submissions ); ?> <?php esc_html_e( 'total', 'learnkit' ); ?></span>
		</div>

		<?php if ( empty( $submissions ) ) : ?>
			<p style="color:#6b7280;font-size:13px;padding:10px 0;"><?php esc_html_e( 'No submissions yet.', 'learnkit' ); ?></p>
		<?php else : ?>
			<table class="lk-table" style="width:100%;border-collapse:collapse;font-size:13px;">
				<thead style="background:#f9fafb;">
					<tr>
						<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Student', 'learnkit' ); ?></th>
						<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Submitted', 'learnkit' ); ?></th>
						<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Attempt', 'learnkit' ); ?></th>
						<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Files', 'learnkit' ); ?></th>
						<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Grade', 'learnkit' ); ?></th>
						<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
						<th style="padding:10px 12px;"></th>
					</tr>
				</thead>
				<tbody id="lk-asg-submissions">
				<?php foreach ( $submissions as $s ) : ?>
					<tr data-submission-id="<?php echo (int) $s->id; ?>" data-user-id="<?php echo (int) $s->user_id; ?>" style="border-top:1px solid #f3f4f6;">
						<td style="padding:10px 12px;font-weight:500;" data-field="student">
							<?php echo esc_html( $s->display_name ?: '—' ); ?>
							<?php if ( $s->user_email ) : ?><br><span style="font-size:11px;color:#9ca3af;"><?php echo esc_html( $s->user_email ); ?></span><?php endif; ?>
						</td>
						<td style="padding:10px 12px;color:#6b7280;"><?php echo esc_html( mysql2date( 'M j, Y H:i', $s->submitted_at ) ); ?></td>
						<td style="padding:10px 12px;"><?php echo (int) $s->attempt_number; ?></td>
						<td style="padding:10px 12px;">
							<?php if ( ! empty( $s->file_urls ) ) : ?>
								<?php foreach ( $s->file_urls as $url ) : ?>
									<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener" style="font-size:11px;display:block;">📎 <?php echo esc_html( wp_basename( $url ) ); ?></a>
								<?php endforeach; ?>
							<?php else : ?>
								—
							<?php endif; ?>
							<?php if ( $s->note ) : ?>
								<div style="margin-top:4px;font-size:11px;color:#6b7280;font-style:italic;"><?php echo esc_html( wp_trim_words( $s->note, 15 ) ); ?></div>
							<?php endif; ?>
						</td>
						<td style="padding:10px 12px;" data-field="grade"><?php echo null !== $s->grade ? esc_html( $s->grade ) : '—'; ?></td>
						<td style="padding:10px 12px;" data-field="status">
							<span class="lk-pill lk-pill--<?php echo esc_attr( $s->status ); ?>"><?php echo esc_html( ucfirst( $s->status ) ); ?></span>
						</td>
						<td style="padding:10px 12px;text-align:right;">
							<button type="button" class="lk-btn lk-btn-ghost lk-btn-sm lk-asg-grade-btn"
								data-note="<?php echo esc_attr( (string) $s->note ); ?>"
								data-feedback="<?php echo esc_attr( (string) $s->feedback ); ?>"
								data-grade="<?php echo esc_attr( (string) $s->grade ); ?>"
								data-status="<?php echo esc_attr( $s->status ); ?>">
								<?php esc_html_e( 'Grade', 'learnkit' ); ?>
							</button>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<p id="lk-asg-msg" style="margin:10px 0 0;font-size:12px;"></p>
	</div>

	<!-- Grade modal -->
	<div id="lk-grade-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:99999;align-items:center;justify-content:center;">
		<div style="background:#fff;border-radius:10px;width:min(560px,92vw);max-height:90vh;overflow:auto;padding:22px;">
			<h3 style="margin:0 0 12px;font-size:16px;"><?php esc_html_e( 'Grade Submission', 'learnkit' ); ?></h3>
			<input type="hidden" id="lk-grade-sid">
			<div id="lk-grade-student-note" style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:10px 12px;font-size:12px;color:#374151;margin-bottom:12px;display:none;"></div>
			<div style="display:grid;gap:12px;">
				<div>
					<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Points awarded (max', 'learnkit' ); ?> <?php echo esc_html( $assignment->total_points ); ?>)</label>
					<input type="number" id="lk-grade-points" step="0.5" min="0" max="<?php echo esc_attr( $assignment->total_points ); ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
				</div>
				<div>
					<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Feedback', 'learnkit' ); ?></label>
					<textarea id="lk-grade-feedback" rows="4" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;resize:vertical;"></textarea>
				</div>
				<div>
					<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Decision', 'learnkit' ); ?></label>
					<select id="lk-grade-status" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
						<option value="graded"><?php esc_html_e( 'Accept & grade', 'learnkit' ); ?></option>
						<option value="rejected"><?php esc_html_e( 'Reject (student may resubmit)', 'learnkit' ); ?></option>
					</select>
				</div>
			</div>
			<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px;">
				<button type="button" class="lk-btn lk-btn-ghost" id="lk-grade-cancel"><?php esc_html_e( 'Cancel', 'learnkit' ); ?></button>
				<button type="button" class="lk-btn lk-btn-primary" id="lk-grade-save"><?php esc_html_e( 'Save Grade', 'learnkit' ); ?></button>
			</div>
		</div>
	</div>
</div>

<?php
wp_enqueue_script( 'learnkit-instructor-assignment-edit' );
wp_add_inline_script(
	'learnkit-instructor-assignment-edit',
	'var learnkitInstructorAssignmentEdit = ' . wp_json_encode(
		[
			'restRoot'     => $rest_root,
			'restNonce'    => $rest_nonce,
			'assignmentId' => (int) $assignment_id,
			'totalPoints'  => (float) $assignment->total_points,
			'i18n'         => [
				'saving'      => __( 'Saving…', 'learnkit' ),
				'saved'       => __( 'Saved.', 'learnkit' ),
				'saveFailed'  => __( 'Save failed.', 'learnkit' ),
				'studentNote' => __( 'Student note: ', 'learnkit' ),
				'gradeSaved'  => __( 'Grade saved.', 'learnkit' ),
				'gradeFailed' => __( 'Grade failed.', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
