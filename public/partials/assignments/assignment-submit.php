<?php
/**
 * Frontend — Assignment submission form.
 *
 * Expects $assignment (object) in scope.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! isset( $assignment ) ) return;

if ( ! is_user_logged_in() ) {
	echo '<div class="lk-assignment-wrap"><p>' . sprintf(
		wp_kses( /* translators: %s: URL */ __( 'Please <a href="%s">log in</a> to submit this assignment.', 'learnkit' ), [ 'a' => [ 'href' => [] ] ] ),
		// On the /assignment/{id}/ route the global post is not the assignment: link the assignment route itself.
		esc_url( wp_login_url( get_query_var( 'learnkit_assignment_id' ) ? learnkit_item_url( [ 'lesson_type' => 'assignment', 'lesson_id' => (int) $assignment->id ], absint( get_query_var( 'learnkit_course_id' ) ) ) : (string) get_permalink() ) )
	) . '</p></div>';
	return;
}

$user_id    = get_current_user_id();
$submission = \LearnKit\Modules\AssignmentManager::get_user_submission( $assignment->id, $user_id );

// Check if past attempts exhausted
$attempts_used = 0;
if ( $submission ) {
	global $wpdb;
	$attempts_used = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions WHERE assignment_id = %d AND user_id = %d",
		$assignment->id,
		$user_id
	) );
}
$limit_reached = $assignment->max_attempts > 0 && $attempts_used >= $assignment->max_attempts;

// Already submitted and not rejected — student cannot submit again.
$already_submitted = $submission && 'rejected' !== $submission->status;

// Due date
$due_timestamp = $assignment->due_date ? strtotime( $assignment->due_date ) : 0;
$is_past_due   = $due_timestamp && $due_timestamp < time();
$can_submit    = ! $limit_reached && ! $already_submitted && ( ! $is_past_due || $assignment->allow_late_submission );

$allowed_types_arr = array_map( 'trim', explode( ',', $assignment->allowed_file_types ) );
?>
<div class="lk-assignment-wrap">

	<!-- Assignment header -->
	<div class="lk-assignment-header" style="margin-bottom:20px;">
		<h2 style="margin:0 0 8px;font-size:20px;"><?php echo esc_html( $assignment->title ); ?></h2>
		<?php if ( $assignment->description ) : ?>
		<p style="color:var(--lk-text-muted);margin:0 0 12px;"><?php echo wp_kses_post( nl2br( $assignment->description ) ); ?></p>
		<?php endif; ?>
		<div style="display:flex;gap:16px;flex-wrap:wrap;font-size:13px;">
			<span>
				<span class="dashicons dashicons-star-filled" style="color:var(--lk-primary);font-size:14px;width:14px;height:14px;vertical-align:middle;"></span>
				<?php
				/* translators: %s: value */
				echo esc_html( sprintf( __( '%s points', 'learnkit' ), number_format( (float) $assignment->total_points, 0 ) ) );
				?>
				<span style="color:var(--lk-text-muted);">(<?php
					/* translators: %s: passing points */
					echo esc_html( sprintf( __( 'pass: %s', 'learnkit' ), number_format( (float) $assignment->passing_points, 0 ) ) );
					?>)</span>
			</span>
			<?php if ( $due_timestamp ) : ?>
			<span style="<?php echo $is_past_due ? 'color:#ef4444;' : ''; ?>">
				<span class="dashicons dashicons-calendar-alt" style="font-size:14px;width:14px;height:14px;vertical-align:middle;"></span>
				<?php
				printf(
					/* translators: %s: value */ esc_html__( 'Due: %s', 'learnkit' ),
					esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $due_timestamp ) )
				);
				if ( $is_past_due ) echo ' <strong>' . esc_html__( '(Past due)', 'learnkit' ) . '</strong>';
				?>
			</span>
			<?php endif; ?>
			<?php if ( $assignment->max_attempts > 0 ) : ?>
			<span>
				<span class="dashicons dashicons-controls-repeat" style="font-size:14px;width:14px;height:14px;vertical-align:middle;"></span>
				<?php
				/* translators: 1: attempts used so far, 2: maximum attempts allowed */
				echo esc_html( sprintf( __( 'Attempt %1$d of %2$d', 'learnkit' ), $attempts_used, (int) $assignment->max_attempts ) );
				?>
			</span>
			<?php endif; ?>
		</div>
	</div>

	<!-- Instructions -->
	<?php if ( $assignment->instructions ) : ?>
	<div class="lk-assignment-instructions" style="background:var(--lk-bg);border:1px solid var(--lk-border);border-radius:10px;padding:18px 20px;margin-bottom:20px;">
		<h3 style="margin:0 0 12px;font-size:14px;font-weight:600;">
			<span class="dashicons dashicons-list-view" style="vertical-align:middle;margin-right:6px;color:var(--lk-primary);"></span>
			<?php esc_html_e( 'Instructions', 'learnkit' ); ?>
		</h3>
		<div style="font-size:14px;line-height:1.7;"><?php echo wp_kses_post( nl2br( $assignment->instructions ) ); ?></div>
	</div>
	<?php endif; ?>

	<!-- Previous submission result -->
	<?php if ( $submission && 'graded' === $submission->status ) :
		$passed = $submission->grade >= $assignment->passing_points;
	?>
	<div class="lk-assignment-result" style="border:1px solid <?php echo $passed ? '#10b981' : '#ef4444'; ?>;border-radius:10px;padding:18px 20px;margin-bottom:20px;background:<?php echo $passed ? '#f0fdf4' : '#fef2f2'; ?>;">
		<h3 style="margin:0 0 10px;color:<?php echo $passed ? '#065f46' : '#991b1b'; ?>;font-size:15px;">
			<span class="dashicons <?php echo $passed ? 'dashicons-yes-alt' : 'dashicons-dismiss'; ?>" style="vertical-align:middle;margin-right:6px;"></span>
			<?php echo $passed ? esc_html__( 'Assignment Passed!', 'learnkit' ) : esc_html__( 'Needs Improvement', 'learnkit' ); ?>
		</h3>
		<div style="font-size:14px;color:<?php echo $passed ? '#065f46' : '#991b1b'; ?>;">
			<?php
			printf(
				/* translators: 1: grade, 2: max grade */ esc_html__( 'Grade: %1$s / %2$s', 'learnkit' ),
				esc_html( number_format( (float) $submission->grade, 1 ) ),
				esc_html( number_format( (float) $assignment->total_points, 0 ) )
			);
			?>
			&middot;
			<?php
			/* translators: %s: value */
			echo esc_html( sprintf( __( 'Graded on %s', 'learnkit' ), esc_html( date_i18n( get_option( 'date_format' ), strtotime( $submission->graded_at ) ) ) ) );
			?>
		</div>
		<?php if ( $submission->feedback ) : ?>
		<div style="margin-top:12px;padding:12px 16px;background:#fff;border-radius:8px;font-size:14px;line-height:1.65;">
			<strong><?php esc_html_e( 'Instructor Feedback:', 'learnkit' ); ?></strong><br>
			<?php echo wp_kses_post( nl2br( $submission->feedback ) ); ?>
		</div>
		<?php endif; ?>
	</div>
	<?php elseif ( $submission && in_array( $submission->status, [ 'pending', 'late' ], true ) ) : ?>
	<div class="lk-assignment-pending" style="border:1px solid #fde68a;border-radius:10px;padding:16px 20px;background:#fef3c7;margin-bottom:20px;">
		<span class="dashicons dashicons-hourglass" style="color:#d97706;vertical-align:middle;margin-right:8px;"></span>
		<strong><?php esc_html_e( 'Submitted - Awaiting Grading', 'learnkit' ); ?></strong>
		<span style="font-size:13px;color:#92400e;margin-left:8px;">
			<?php
			printf(
				/* translators: 1: date, 2: attempt number */ esc_html__( 'Submitted on %1$s (Attempt #%2$d)', 'learnkit' ),
				esc_html( date_i18n( get_option( 'date_format' ), strtotime( $submission->submitted_at ) ) ),
				(int) $submission->attempt_number
			);
			?>
		</span>
	</div>
	<?php elseif ( $submission && 'rejected' === $submission->status ) : ?>
	<div class="lk-assignment-rejected" style="border:1px solid #fecaca;border-radius:10px;padding:16px 20px;background:#fef2f2;margin-bottom:20px;">
		<span class="dashicons dashicons-dismiss" style="color:#dc2626;vertical-align:middle;margin-right:8px;"></span>
		<strong style="color:#991b1b;"><?php esc_html_e( 'Submission Rejected - Please Resubmit', 'learnkit' ); ?></strong>
		<?php if ( $submission->feedback ) : ?>
		<div style="margin-top:10px;font-size:13px;color:#991b1b;"><?php echo wp_kses_post( nl2br( $submission->feedback ) ); ?></div>
		<?php endif; ?>
	</div>
	<?php endif; ?>

	<!-- Submission form -->
	<?php if ( $can_submit ) : ?>
	<div class="lk-assignment-form-wrap" style="border:1px solid var(--lk-border);border-radius:10px;overflow:hidden;">
		<div style="background:var(--lk-bg);padding:14px 20px;border-bottom:1px solid var(--lk-border);">
			<h3 style="margin:0;font-size:14px;font-weight:600;">
				<span class="dashicons dashicons-upload" style="vertical-align:middle;margin-right:6px;color:var(--lk-primary);"></span>
				<?php $submission ? esc_html_e( 'Resubmit Assignment', 'learnkit' ) : esc_html_e( 'Submit Assignment', 'learnkit' ); ?>
			</h3>
		</div>
		<div style="padding:20px;">
			<form id="lk-assignment-form" enctype="multipart/form-data">
				<input type="hidden" name="action" value="learnkit_submit_assignment">
				<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'learnkit_submit_assignment' ) ); ?>">
				<input type="hidden" name="assignment_id" value="<?php echo (int) $assignment->id; ?>">

				<!-- File upload -->
				<div class="lk-field" style="margin-bottom:16px;">
					<label style="font-size:13px;font-weight:600;display:block;margin-bottom:8px;">
						<?php esc_html_e( 'Upload Files', 'learnkit' ); ?>
						<span style="color:#ef4444;margin-left:2px;" aria-label="<?php esc_attr_e( 'required', 'learnkit' ); ?>">*</span>
					</label>
					<div id="lk-drop-zone" style="border:2px dashed var(--lk-border);border-radius:10px;padding:32px 24px;text-align:center;cursor:pointer;transition:border-color .2s;"
					     onclick="document.getElementById('lk-file-input').click();"
					     ondragover="event.preventDefault();this.style.borderColor='var(--lk-primary)';"
					     ondragleave="this.style.borderColor='';"
					     ondrop="learnkitHandleDrop(event);">
						<span class="dashicons dashicons-cloud-upload" style="font-size:36px;width:36px;height:36px;color:var(--lk-primary);display:block;margin:0 auto 10px;"></span>
						<p style="margin:0 0 6px;font-weight:600;"><?php esc_html_e( 'Drag & drop files here or click to browse', 'learnkit' ); ?></p>
						<p style="margin:0;font-size:12px;color:var(--lk-text-muted);">
							<?php
							printf(
								/* translators: 1: comma-separated allowed file types, 2: maximum file size in megabytes, 3: maximum number of files */ esc_html__( 'Allowed: %1$s &middot; Max size: %2$sMB &middot; Up to %3$d files', 'learnkit' ),
								esc_html( implode( ', ', $allowed_types_arr ) ),
								(int) $assignment->max_file_size,
								(int) $assignment->max_files
							);
							?>
						</p>
					</div>
					<input type="file" id="lk-file-input" name="assignment_files[]" multiple
					       accept="<?php echo esc_attr( '.' . implode(',.', $allowed_types_arr ) ); ?>"
					       style="display:none;" onchange="learnkitShowFiles(this.files)">
					<div id="lk-file-list" style="margin-top:12px;display:flex;flex-direction:column;gap:6px;"></div>
				</div>

				<!-- Note -->
				<div class="lk-field" style="margin-bottom:20px;">
					<label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;"><?php esc_html_e( 'Additional Note (optional)', 'learnkit' ); ?></label>
					<textarea name="note" class="lk-input" rows="4"
					          placeholder="<?php esc_attr_e( 'Add any comments or notes for your instructor...', 'learnkit' ); ?>"></textarea>
				</div>

				<div id="lk-asgn-message" style="display:none;margin-bottom:14px;"></div>

				<button type="submit" id="lk-asgn-submit" class="lk-btn lk-btn-primary lk-btn-lg">
					<?php esc_html_e( 'Submit Assignment', 'learnkit' ); ?>
				</button>
			</form>
		</div>
	</div>
	<?php elseif ( $limit_reached ) : ?>
	<div class="lk-assignment-blocked" style="text-align:center;padding:32px;border:1px solid var(--lk-border);border-radius:10px;">
		<span class="dashicons dashicons-lock" style="font-size:40px;width:40px;height:40px;color:var(--lk-text-muted);display:block;margin:0 auto 12px;"></span>
		<p style="color:var(--lk-text-muted);margin:0;"><?php esc_html_e( 'You have used all allowed attempts for this assignment.', 'learnkit' ); ?></p>
	</div>
	<?php elseif ( $is_past_due ) : ?>
	<div class="lk-assignment-blocked" style="text-align:center;padding:32px;border:1px solid var(--lk-border);border-radius:10px;">
		<span class="dashicons dashicons-calendar-alt" style="font-size:40px;width:40px;height:40px;color:#ef4444;display:block;margin:0 auto 12px;"></span>
		<p style="color:#ef4444;margin:0;font-weight:600;"><?php esc_html_e( 'The submission deadline has passed and late submissions are not accepted.', 'learnkit' ); ?></p>
	</div>
	<?php endif; ?>

</div>

<?php
wp_enqueue_script( 'learnkit-assignment-submit' );
wp_add_inline_script(
	'learnkit-assignment-submit',
	'var learnkitAssignmentSubmit = ' . wp_json_encode(
		[
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'maxFiles' => (int) $assignment->max_files,
			'i18n'     => [
				'pleaseAttachAtLeast'       => __( 'Please attach at least one file before submitting.', 'learnkit' ),
				'submitting'                => __( 'Submitting...', 'learnkit' ),
				'submissionFailedPleaseTry' => __( 'Submission failed. Please try again.', 'learnkit' ),
				'submitAssignment'          => __( 'Submit Assignment', 'learnkit' ),
				'networkErrorPleaseTry'     => __( 'Network error. Please try again.', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
