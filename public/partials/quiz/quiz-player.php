<?php
/**
 * Frontend — Quiz Player.
 *
 * Loaded via [learnkit_quiz] shortcode or from the course-quiz.php template.
 * Expects $quiz (object) in scope.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! isset( $quiz ) ) return;

// This quiz's page without query args: the /quiz/{id}/ route, or the page holding the [learnkit_quiz] shortcode.
// (On the route the global post is not the quiz, so get_permalink() alone would point elsewhere.)
$learnkit_quiz_page_url = get_query_var( 'learnkit_quiz_id' )
	? learnkit_item_url( [ 'lesson_type' => 'quiz', 'lesson_id' => (int) $quiz->id ], absint( get_query_var( 'learnkit_course_id' ) ) )
	: get_permalink();

if ( ! is_user_logged_in() ) {
	/* translators: %s: URL */
	$learnkit_login_msg = __( 'Please <a href="%s">log in</a> to take this quiz.', 'learnkit' );
	echo '<div class="lk-quiz-login">' .
		'<div class="lk-quiz-login__icon"><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></div>' .
		'<p>' . sprintf(
			wp_kses( $learnkit_login_msg, [ 'a' => [ 'href' => [] ] ] ),
			esc_url( wp_login_url( (string) $learnkit_quiz_page_url ) )
		) . '</p>' .
		'</div>';
	return;
}

$user_id       = get_current_user_id();
$past_attempts = \LearnKit\Modules\QuizAttempt::get_user_attempts( $quiz->id, $user_id );
$in_progress   = null;
foreach ( $past_attempts as $att ) {
	if ( 'in_progress' === $att->status ) { $in_progress = $att; break; }
}

// Check retake eligibility
$can_retake = true;
$block_msg  = '';
if ( $quiz->retake_limit > 0 && count( $past_attempts ) >= $quiz->retake_limit && ! $in_progress ) {
	$can_retake = false;
	/* translators: %d: attempt number */
	$block_msg  = sprintf( esc_html__( 'You have used all %d attempt(s) for this quiz.', 'learnkit' ),
		(int) $quiz->retake_limit
	);
}
// review_mode = 0 (default) → show results only, no retake button
// review_mode = 1 (retry)   → allow retake
$allow_retake = (bool) intval( $quiz->review_mode );

$time_limit = (int) $quiz->time_limit;

// ── Result screen: ?quiz_result=1&attempt_id=N (with the quiz-attempt nonce, added by quiz-player.js) ──
$learnkit_result_args = \LearnKit\Core\ViewRequest::args(
	[
		'quiz_result' => 'bool',
		'attempt_id'  => 'int',
	],
	'quiz-attempt',
	'detail',
	(string) $learnkit_quiz_page_url
);
$show_result = $learnkit_result_args['quiz_result'] && $learnkit_result_args['attempt_id'];

if ( $show_result ) {
	global $wpdb;
	$attempt_id = (int) $learnkit_result_args['attempt_id'];
	// Only the current user's own attempt.
	$attempt    = $wpdb->get_row( $wpdb->prepare(
		"SELECT * FROM {$wpdb->prefix}learnkit_quiz_attempts WHERE id = %d AND user_id = %d LIMIT 1",
		$attempt_id, $user_id
	) );

	if ( $attempt ) :
		$passed    = 'passed' === $attempt->status;
		$score     = (float) $attempt->score_pct;
		$total_q   = $attempt->question_ids ? count( (array) json_decode( $attempt->question_ids ) ) : 0;
		$correct_q = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_answers WHERE attempt_id = %d AND is_correct = 1",
			$attempt_id
		) );
	?>
	<div class="lk-quiz-result">
		<div class="lk-qr-icon <?php echo $passed ? 'lk-qr-icon--pass' : 'lk-qr-icon--fail'; ?>">
			<?php if ( $passed ) : ?>
			<svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
			<?php else : ?>
			<svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
			<?php endif; ?>
		</div>

		<div class="lk-qr-score <?php echo $passed ? 'lk-qr-score--pass' : 'lk-qr-score--fail'; ?>">
			<?php echo number_format( $score, 0 ); ?>%
		</div>

		<h2 class="lk-qr-title">
			<?php echo $passed ? esc_html__( 'Congratulations! You Passed', 'learnkit' ) : esc_html__( 'Not Quite — You Failed', 'learnkit' ); ?>
		</h2>
		<p class="lk-qr-subtitle">
			<?php
			/* translators: %s: percentage */
			echo esc_html( sprintf( __( 'Required pass score: %s%%', 'learnkit' ), number_format( (float) $quiz->pass_percent, 0 ) ) );
			?>
		</p>

		<div class="lk-qr-stats">
			<div class="lk-qr-stat">
				<span class="lk-qr-stat__num"><?php echo number_format( $score, 0 ); ?>%</span>
				<span class="lk-qr-stat__label"><?php esc_html_e( 'Your Score', 'learnkit' ); ?></span>
			</div>
			<?php if ( $correct_q || $total_q ) : ?>
			<div class="lk-qr-stat">
				<span class="lk-qr-stat__num"><?php echo (int) $correct_q; ?>/<?php echo (int) $total_q; ?></span>
				<span class="lk-qr-stat__label"><?php esc_html_e( 'Correct Answers', 'learnkit' ); ?></span>
			</div>
			<?php endif; ?>
			<div class="lk-qr-stat">
				<span class="lk-qr-stat__num"><?php echo count( $past_attempts ); ?></span>
				<span class="lk-qr-stat__label"><?php esc_html_e( 'Total Attempts', 'learnkit' ); ?></span>
			</div>
		</div>

		<div class="lk-qr-actions">
			<?php if ( ! $passed && $allow_retake && $can_retake ) : ?>
			<?php
			// Retake = this quiz's page without query args.
			$retake_url = $learnkit_quiz_page_url;
			?>
			<a href="<?php echo esc_url( $retake_url ); ?>" class="lk-qr-btn lk-qr-btn--primary">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 .49-4"/></svg>
				<?php esc_html_e( 'Retake Quiz', 'learnkit' ); ?>
			</a>
			<?php endif; ?>
			<?php
			// Prefer the $course_id already resolved by the parent template (course-quiz.php),
			// which applies the curriculum fallback. Fall back to $quiz->course_id for
			// standalone / shortcode use.
			$_result_course_id = ( isset( $course_id ) && $course_id ) ? (int) $course_id : (int) ( $quiz->course_id ?? 0 );
			$course_url        = $_result_course_id ? get_permalink( $_result_course_id ) : learnkit_courses_url();
			?>
			<a href="<?php echo esc_url( $course_url ); ?>" class="lk-qr-btn lk-qr-btn--ghost">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
				<?php esc_html_e( 'Back to Course', 'learnkit' ); ?>
			</a>
		</div>
	</div>

	<?php wp_enqueue_script( 'learnkit-quiz-player' ); ?>
	<?php return; ?>
	<?php endif; // attempt found ?>
<?php } // show_result ?>

<div class="lk-quiz-wrap" id="lk-quiz-<?php echo (int) $quiz->id; ?>" data-quiz-id="<?php echo (int) $quiz->id; ?>">

	<!-- Quiz Header -->
	<div class="lk-quiz-header">
		<div class="lk-quiz-meta">
			<h2 class="lk-quiz-title"><?php echo esc_html( $quiz->title ); ?></h2>
			<div class="lk-quiz-info">
				<?php if ( $quiz->time_limit > 0 ) : ?>
				<span>
					<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
					<?php
					/* translators: %d: count */
					echo esc_html( sprintf( __( '%d min', 'learnkit' ), (int) round( $quiz->time_limit / 60 ) ) );
					?>
				</span>
				<?php endif; ?>
				<span>
					<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
					<?php
					/* translators: %d: number of questions */
					echo esc_html( sprintf( __( '%d questions', 'learnkit' ), count( \LearnKit\Modules\QuizManager::get_questions( $quiz->id ) ) ) );
					?>
				</span>
				<span>
					<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
					<?php
					/* translators: %s: percentage */
					echo esc_html( sprintf( __( 'Pass: %s%%', 'learnkit' ), number_format( (float) $quiz->pass_percent, 0 ) ) );
					?>
				</span>
				<?php if ( $quiz->retake_limit > 0 ) : ?>
				<span>
					<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 .49-4"/></svg>
					<?php
					/* translators: 1: attempts taken so far, 2: maximum attempts allowed */
					printf( esc_html__( 'Attempt %1$d of %2$d', 'learnkit' ),
						count( $past_attempts ),
						(int) $quiz->retake_limit
					); ?>
				</span>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( $time_limit > 0 ) : ?>
		<div class="lk-quiz-timer" id="lk-quiz-timer" data-seconds="<?php echo (int) $time_limit; ?>">
			<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
			<span id="lk-timer-display">--:--</span>
		</div>
		<?php endif; ?>
	</div>

	<?php if ( $quiz->description ) : ?>
	<div class="lk-quiz-description"><?php echo wp_kses_post( $quiz->description ); ?></div>
	<?php endif; ?>

	<!-- Start / blocked screen -->
	<?php if ( ! $in_progress ) : ?>
	<div class="lk-quiz-start-screen" id="lk-quiz-start">
		<?php if ( ! $can_retake ) : ?>
		<div class="lk-quiz-blocked">
			<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
			<p><?php echo esc_html( $block_msg ); ?></p>
		</div>
		<?php else : ?>

		<?php if ( ! empty( $past_attempts ) ) : ?>
		<div class="lk-quiz-past-attempts">
			<h4><?php esc_html_e( 'Previous Attempts', 'learnkit' ); ?></h4>
			<table>
				<thead><tr>
					<th><?php esc_html_e( 'Date', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Score', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Result', 'learnkit' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $past_attempts as $att ) : if ( 'in_progress' === $att->status ) continue; ?>
				<tr>
					<td><?php echo $att->submitted_at ? esc_html( date_i18n( get_option( 'date_format' ), strtotime( $att->submitted_at ) ) ) : '—'; ?></td>
					<td><?php echo number_format( (float) $att->score_pct, 0 ); ?>%</td>
					<td>
						<?php if ( 'passed' === $att->status ) : ?>
						<span class="lk-quiz-att-pass"><?php esc_html_e( 'Passed', 'learnkit' ); ?></span>
						<?php elseif ( 'failed' === $att->status ) : ?>
						<span class="lk-quiz-att-fail"><?php esc_html_e( 'Failed', 'learnkit' ); ?></span>
						<?php else : ?>
						<span class="lk-quiz-att-pending"><?php esc_html_e( 'Pending', 'learnkit' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php endif; ?>

		<div class="lk-quiz-start-action">
			<?php $is_retake = ! empty( $past_attempts ); ?>
			<?php if ( $is_retake && ! $allow_retake ) : ?>
			<div class="lk-quiz-no-retake">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
				<?php esc_html_e( 'You have completed this quiz. Retakes are not enabled for this quiz.', 'learnkit' ); ?>
			</div>
			<?php else : ?>
			<button type="button" class="lk-qr-btn lk-qr-btn--primary lk-qr-btn--lg" id="lk-start-quiz"
			        data-quiz-id="<?php echo (int) $quiz->id; ?>"
			        data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
			        data-rest="<?php echo esc_attr( rest_url( 'learnkit/v1' ) ); ?>">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="5 3 19 12 5 21 5 3"/></svg>
				<?php $is_retake ? esc_html_e( 'Retake Quiz', 'learnkit' ) : esc_html_e( 'Start Quiz', 'learnkit' ); ?>
			</button>
			<?php endif; ?>
		</div>

		<?php endif; ?>
	</div>

	<?php else : /* Resume in-progress attempt */ ?>
	<div class="lk-quiz-resume-notice" id="lk-quiz-resume">
		<div class="lk-quiz-resume-notice__icon">
			<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
		</div>
		<div class="lk-quiz-resume-notice__text">
			<strong><?php esc_html_e( 'Quiz In Progress', 'learnkit' ); ?></strong>
			<span><?php esc_html_e( 'You have an unfinished attempt. Continue where you left off.', 'learnkit' ); ?></span>
		</div>
		<button type="button" class="lk-qr-btn lk-qr-btn--primary" id="lk-resume-quiz"
		        data-attempt-id="<?php echo (int) $in_progress->id; ?>"
		        data-quiz-id="<?php echo (int) $quiz->id; ?>"
		        data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
		        data-rest="<?php echo esc_attr( rest_url( 'learnkit/v1' ) ); ?>">
			<?php esc_html_e( 'Continue Quiz', 'learnkit' ); ?>
		</button>
	</div>
	<?php endif; ?>

	<!-- Quiz body (populated by quiz-player.js after start/resume) -->
	<div id="lk-quiz-body" style="display:none;"></div>

</div>

<?php
// The result link quiz-player.js opens after submitting carries the quiz-attempt nonce.
wp_add_inline_script(
	'learnkit-quiz-player',
	'var learnkitQuizView = ' . wp_json_encode( [ 'resultNonce' => wp_create_nonce( \LearnKit\Core\ViewRequest::nonce_action( 'quiz-attempt' ) ), 'confirmSubmit' => __( 'Submit quiz? You cannot change answers after submitting.', 'learnkit' ) ] ) . ';',
	'before'
);
wp_enqueue_script( 'learnkit-quiz-player' );
