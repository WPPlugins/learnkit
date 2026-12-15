<?php
/**
 * Admin — Manual Grading page.
 * Shows pending-review attempts; instructor grades essay/short-answer answers.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-quizzes' );
$quiz_id       = (int) $learnkit_args['quiz_id'];
$attempt_id    = (int) $learnkit_args['attempt_id'];
$back_url      = admin_url( 'admin.php?page=learnkit-quizzes' );
$list_url      = \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [ 'action' => 'manual-grading', 'quiz_id' => $quiz_id ] );

// ── Detail view: grade a single attempt ───────────────────────────────────
if ( $attempt_id ) {
	$attempt = \LearnKit\Modules\QuizAttempt::get_attempt( $attempt_id );
	if ( ! $attempt ) {
		wp_die( esc_html__( 'Attempt not found.', 'learnkit' ) );
	}
	// Only an attempt on a quiz of a course the user manages.
	if ( ! \LearnKit\Core\Access::can_grade_attempt( $attempt_id ) ) {
		wp_die( esc_html__( 'You cannot grade this attempt.', 'learnkit' ), '', [ 'response' => 403 ] );
	}
	$quiz    = \LearnKit\Modules\QuizManager::get( $attempt->quiz_id );
	$answers = \LearnKit\Modules\QuizAttempt::get_answers( $attempt_id );
	$student = get_userdata( $attempt->user_id );

	// Grade submit is handled by handle_quiz_actions() on admin_init.
	?>
	<div class="wrap learnkit-page">
		<div class="lk-main-card">
			<div class="lk-card-page-header">
				<div class="lk-card-page-header-main">
					<h1 class="lk-page-title">
						<?php esc_html_e( 'Grade Attempt', 'learnkit' ); ?>
					</h1>
				</div>
			</div>

			<div style="padding:16px 24px;background:var(--lk-bg);border-bottom:1px solid var(--lk-border);display:flex;gap:24px;flex-wrap:wrap;">
				<div><span style="font-size:12px;color:var(--lk-text-muted);"><?php esc_html_e( 'Student', 'learnkit' ); ?></span><br><strong style="font-size:13px;"><?php echo $student ? esc_html( $student->display_name ) : ''; ?></strong></div>
				<div><span style="font-size:12px;color:var(--lk-text-muted);"><?php esc_html_e( 'Quiz', 'learnkit' ); ?></span><br><strong style="font-size:13px;"><?php echo $quiz ? esc_html( $quiz->title ) : ''; ?></strong></div>
				<div><span style="font-size:12px;color:var(--lk-text-muted);"><?php esc_html_e( 'Submitted', 'learnkit' ); ?></span><br><strong style="font-size:13px;"><?php echo $attempt->submitted_at ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $attempt->submitted_at ) ) ) : ''; ?></strong></div>
			</div>

			<form method="post" style="padding:24px;">
				<?php wp_nonce_field( 'learnkit_grade_' . $attempt_id, 'learnkit_grade_nonce' ); ?>
				<input type="hidden" name="attempt_id" value="<?php echo (int) $attempt_id; ?>">
				<input type="hidden" name="quiz_id" value="<?php echo (int) $quiz_id; ?>">

				<div style="display:flex;flex-direction:column;gap:20px;">
				<?php foreach ( $answers as $ans ) :
					if ( ! in_array( $ans->type, \LearnKit\Modules\QuizGrader::MANUAL_TYPES, true ) ) continue;
					$student_ans = $ans->answer ? json_decode( $ans->answer, true ) : '';
					if ( is_array( $student_ans ) ) $student_ans = implode( "\n", $student_ans );
				?>
				<div style="border:1px solid var(--lk-border);border-radius:8px;overflow:hidden;">
					<div style="padding:14px 18px;background:var(--lk-bg);border-bottom:1px solid var(--lk-border);">
						<div style="font-size:14px;font-weight:600;color:var(--lk-text);"><?php echo wp_kses_post( $ans->question_text ); ?></div>
						<div style="font-size:12px;color:var(--lk-text-muted);margin-top:2px;"><?php echo esc_html( ucfirst( str_replace( '_', ' ', $ans->type ) ) ); ?> · <?php
							/* translators: %s: value */
							echo esc_html( sprintf( __( 'Max: %s pts', 'learnkit' ), esc_html( number_format( (float) $ans->max_points, 1 ) ) ) );
							?></div>
					</div>
					<div style="padding:14px 18px;">
						<div style="margin-bottom:14px;">
							<label class="lk-label" style="margin-bottom:4px;display:block;"><?php esc_html_e( "Student's Answer", 'learnkit' ); ?></label>
							<div style="padding:10px 14px;background:var(--lk-bg);border:1px solid var(--lk-border);border-radius:6px;font-size:13px;white-space:pre-wrap;"><?php echo esc_html( $student_ans ?: esc_html__( 'No answer submitted', 'learnkit' ) ); ?></div>
						</div>
						<div style="display:grid;grid-template-columns:1fr 2fr;gap:14px;">
							<div class="lk-field">
								<label class="lk-label" style="display:block;margin-bottom:4px;"><?php esc_html_e( 'Points Awarded', 'learnkit' ); ?></label>
								<input type="number" name="grade[<?php echo (int) $ans->id; ?>]"
								       class="lk-input" min="0" max="<?php echo (float) $ans->max_points; ?>" step="0.5"
								       value="<?php echo (float) $ans->points_earned; ?>">
							</div>
							<div class="lk-field">
								<label class="lk-label" style="display:block;margin-bottom:4px;"><?php esc_html_e( 'Feedback (optional)', 'learnkit' ); ?></label>
								<textarea name="feedback[<?php echo (int) $ans->id; ?>]" class="lk-input" rows="2"><?php echo esc_textarea( $ans->instructor_notes ?? '' ); ?></textarea>
							</div>
						</div>
					</div>
				</div>
				<?php endforeach; ?>
				</div>

				<div style="margin-top:24px;display:flex;gap:12px;">
					<button type="submit" class="lk-btn lk-btn-primary"><?php esc_html_e( 'Submit Grades', 'learnkit' ); ?></button>
					<a href="<?php echo esc_url( $list_url ); ?>" class="lk-btn"><?php esc_html_e( 'Back', 'learnkit' ); ?></a>
				</div>
			</form>
		</div>
	</div>
	<?php
	return;
}

// ── List view: pending attempts ───────────────────────────────────────────
$paged    = max( 1, (int) $learnkit_args['paged'] );
$per_page = 20;
// Instructors review one quiz they manage at a time (as the REST route does); LMS managers see all.
$data     = ( \LearnKit\Core\Access::is_lms_manager() || ( $quiz_id && \LearnKit\Core\Access::can_manage_quiz( $quiz_id ) ) )
	? \LearnKit\Modules\QuizGrader::get_pending_review( $quiz_id, $per_page, $paged )
	: [ 'attempts' => [], 'total' => 0 ];
$attempts = $data['attempts'];
$total    = $data['total'];
$num_pages = $total > 0 ? (int) ceil( $total / $per_page ) : 1;
?>
<div class="wrap learnkit-page">

	<?php echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-quizzes' ) ); ?>
	<?php if ( $learnkit_args['graded'] ) : ?>
	<div class="notice notice-success is-dismissible" style="margin:10px 0 0"><p><?php esc_html_e( 'Grades saved successfully.', 'learnkit' ); ?></p></div>
	<?php endif; ?>

	<div class="lk-main-card">
		<div class="lk-card-page-header">
			<div class="lk-card-page-header-main">
				<h1 class="lk-page-title"><?php esc_html_e( 'Pending Reviews', 'learnkit' ); ?> <span class="lk-tab-count"><?php echo (int) $total; ?></span></h1>
			</div>
		</div>

		<table class="lk-data-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Student', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Quiz', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Submitted', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Action', 'learnkit' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( $attempts ) : foreach ( $attempts as $att ) :
				$grade_url = \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [ 'action' => 'manual-grading', 'attempt_id' => $att->id ] );
				$submitted = $att->submitted_at
					? date_i18n( get_option( 'date_format' ), strtotime( $att->submitted_at ) )
					: '';
			?>
				<tr>
					<td>
						<div class="lk-cell-title"><?php echo esc_html( $att->display_name ); ?></div>
						<div class="lk-cell-meta"><?php echo esc_html( $att->user_email ); ?></div>
					</td>
					<td style="font-size:13px;"><?php echo esc_html( $att->quiz_title ); ?></td>
					<td style="font-size:13px;color:var(--lk-text-muted);"><?php echo esc_html( $submitted ); ?></td>
					<td>
						<a href="<?php echo esc_url( $grade_url ); ?>" class="lk-btn lk-btn-primary lk-btn-sm"><?php esc_html_e( 'Grade', 'learnkit' ); ?></a>
					</td>
				</tr>
			<?php endforeach; else : ?>
				<tr class="lk-empty-table"><td colspan="4">
					<div class="lk-empty-state">
						<span class="dashicons dashicons-yes-alt"></span>
						<h3><?php esc_html_e( 'All Caught Up!', 'learnkit' ); ?></h3>
						<p><?php esc_html_e( 'No submissions are waiting for manual grading.', 'learnkit' ); ?></p>
					</div>
				</td></tr>
			<?php endif; ?>
			</tbody>
		</table>

		<div class="lk-table-footer">
			<span><?php
			if ( $total > 0 ) {
				/* translators: 1: number shown, 2: total */
				echo esc_html( sprintf( __( 'Showing %1$d of %2$d', 'learnkit' ), count( $attempts ), $total ) );
			} else {
				esc_html_e( 'No results', 'learnkit' );
			}
			?></span>
		</div>
	</div>
</div>
