<?php
/**
 * Dashboard tab — Instructor: Edit Quiz (settings + questions).
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$user_id   = get_current_user_id();
$learnkit_args = \LearnKit\Core\ViewRequest::args(
	[
		'course' => 'int',
		'quiz'   => 'int',
	],
	'dashboard-quiz-edit',
	'detail',
	\LearnKit\Modules\StudentDashboard::tab_url( 'quizzes' )
);
$course_id = (int) $learnkit_args['course'];
$quiz_id   = (int) $learnkit_args['quiz'];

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

$quiz = $quiz_id && class_exists( '\LearnKit\Modules\QuizManager' ) ? \LearnKit\Modules\QuizManager::get( $quiz_id ) : null;
if ( ! $quiz || (int) $quiz->course_id !== $course_id ) {
	echo '<div class="lk-dash-tab"><div class="lk-empty-state" style="padding:32px;text-align:center;border:1px dashed #d1d5db;border-radius:8px;color:#6b7280;"><p>' . esc_html__( 'Quiz not found.', 'learnkit' ) . '</p></div></div>';
	return;
}

$questions = class_exists( '\LearnKit\Modules\QuizManager' ) ? \LearnKit\Modules\QuizManager::get_questions( $quiz_id ) : [];

$back_url   = \LearnKit\Modules\StudentDashboard::tab_url( 'curriculum', [ 'course' => $course_id ] );
$rest_root  = esc_url_raw( rest_url( 'learnkit/v1/' ) );
$rest_nonce = wp_create_nonce( 'wp_rest' );
?>
<div class="lk-dash-tab" id="lk-tab-quiz-edit">
	<div class="lk-dash-hero">
		<div>
			<h2><?php esc_html_e( 'Edit Quiz', 'learnkit' ); ?></h2>
			<p><?php echo esc_html( $course->post_title ); ?></p>
		</div>
		<a href="<?php echo esc_url( $back_url ); ?>" class="lk-btn lk-btn-ghost lk-btn-sm"><?php esc_html_e( '← Back to Curriculum', 'learnkit' ); ?></a>
	</div>

	<!-- Settings -->
	<div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:18px;max-width:900px;margin-bottom:18px;">
		<h3 style="margin:0 0 12px;font-size:14px;"><?php esc_html_e( 'Settings', 'learnkit' ); ?></h3>
		<form id="lk-quiz-settings" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
			<div style="grid-column:span 2;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Title', 'learnkit' ); ?></label>
				<input type="text" name="title" value="<?php echo esc_attr( $quiz->title ); ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<div style="grid-column:span 2;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Description', 'learnkit' ); ?></label>
				<textarea name="description" rows="3" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;resize:vertical;"><?php echo esc_textarea( $quiz->description ); ?></textarea>
			</div>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Time limit (seconds)', 'learnkit' ); ?></label>
				<input type="number" min="0" name="time_limit" value="<?php echo (int) $quiz->time_limit; ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Pass %', 'learnkit' ); ?></label>
				<input type="number" min="0" max="100" step="0.1" name="pass_percent" value="<?php echo esc_attr( $quiz->pass_percent ); ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Retake limit (0 = unlimited)', 'learnkit' ); ?></label>
				<input type="number" min="0" name="retake_limit" value="<?php echo (int) $quiz->retake_limit; ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Retake cooldown (hours)', 'learnkit' ); ?></label>
				<input type="number" min="0" name="retake_cooldown" value="<?php echo (int) $quiz->retake_cooldown; ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Show results', 'learnkit' ); ?></label>
				<select name="show_results" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
					<?php foreach ( [ 'immediately' => __( 'Immediately', 'learnkit' ), 'after_all' => __( 'After all questions', 'learnkit' ), 'never' => __( 'Never', 'learnkit' ) ] as $k => $lbl ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $quiz->show_results, $k ); ?>><?php echo esc_html( $lbl ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Status', 'learnkit' ); ?></label>
				<select name="status" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
					<option value="draft" <?php selected( $quiz->status, 'draft' ); ?>><?php esc_html_e( 'Draft', 'learnkit' ); ?></option>
					<option value="published" <?php selected( $quiz->status, 'published' ); ?>><?php esc_html_e( 'Published', 'learnkit' ); ?></option>
				</select>
			</div>
			<div style="grid-column:span 2;display:flex;gap:16px;flex-wrap:wrap;font-size:12px;">
				<label><input type="checkbox" name="shuffle_questions" value="1" <?php checked( $quiz->shuffle_questions, 1 ); ?>> <?php esc_html_e( 'Shuffle questions', 'learnkit' ); ?></label>
				<label><input type="checkbox" name="shuffle_answers" value="1" <?php checked( $quiz->shuffle_answers, 1 ); ?>> <?php esc_html_e( 'Shuffle answers', 'learnkit' ); ?></label>
				<label><input type="checkbox" name="review_mode" value="1" <?php checked( $quiz->review_mode, 1 ); ?>> <?php esc_html_e( 'Allow review', 'learnkit' ); ?></label>
			</div>
			<div style="grid-column:span 2;display:flex;justify-content:flex-end;gap:8px;align-items:center;">
				<span id="lk-quiz-save-msg" style="font-size:12px;color:#6b7280;"></span>
				<button type="submit" class="lk-btn lk-btn-primary"><?php esc_html_e( 'Save Settings', 'learnkit' ); ?></button>
			</div>
		</form>
	</div>

	<!-- Questions -->
	<div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:18px;max-width:900px;">
		<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
			<h3 style="margin:0;font-size:14px;"><?php esc_html_e( 'Questions', 'learnkit' ); ?></h3>
			<button type="button" class="lk-btn lk-btn-primary lk-btn-sm" id="lk-add-question"><?php esc_html_e( '+ Add Question', 'learnkit' ); ?></button>
		</div>
		<div id="lk-questions-list"></div>
		<p id="lk-q-msg" style="margin:10px 0 0;font-size:12px;"></p>
	</div>

	<!-- Question editor modal -->
	<div id="lk-q-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:99999;align-items:center;justify-content:center;">
		<div style="background:#fff;border-radius:10px;width:min(680px,92vw);max-height:90vh;overflow:auto;padding:22px;">
			<h3 style="margin:0 0 14px;font-size:16px;" id="lk-q-modal-title"><?php esc_html_e( 'Question', 'learnkit' ); ?></h3>
			<input type="hidden" id="lk-q-id">
			<input type="hidden" id="lk-q-item-id">
			<div style="display:grid;gap:12px;">
				<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;">
					<div>
						<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Type', 'learnkit' ); ?></label>
						<select id="lk-q-type" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
							<option value="mcq"><?php esc_html_e( 'Single choice (MCQ)', 'learnkit' ); ?></option>
							<option value="multiple_select"><?php esc_html_e( 'Multiple select', 'learnkit' ); ?></option>
							<option value="true_false"><?php esc_html_e( 'True / False', 'learnkit' ); ?></option>
							<option value="fill_blank"><?php esc_html_e( 'Fill in the blank', 'learnkit' ); ?></option>
							<option value="image_choice"><?php esc_html_e( 'Image choice', 'learnkit' ); ?></option>
						</select>
					</div>
					<div>
						<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Difficulty', 'learnkit' ); ?></label>
						<select id="lk-q-difficulty" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
							<option value="easy"><?php esc_html_e( 'Easy', 'learnkit' ); ?></option>
							<option value="medium" selected><?php esc_html_e( 'Medium', 'learnkit' ); ?></option>
							<option value="hard"><?php esc_html_e( 'Hard', 'learnkit' ); ?></option>
						</select>
					</div>
					<div>
						<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Points', 'learnkit' ); ?></label>
						<input type="number" step="0.5" min="0" id="lk-q-points" value="1" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
					</div>
				</div>
				<div>
					<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Question text', 'learnkit' ); ?></label>
					<textarea id="lk-q-text" rows="3" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;resize:vertical;"></textarea>
				</div>
				<div id="lk-q-choices-wrap">
					<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Choices', 'learnkit' ); ?></label>
					<div id="lk-q-choices"></div>
					<button type="button" class="lk-btn lk-btn-ghost lk-btn-sm" id="lk-q-add-choice" style="margin-top:6px;">+ <?php esc_html_e( 'Add choice', 'learnkit' ); ?></button>
				</div>
				<div>
					<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Explanation (shown after answer)', 'learnkit' ); ?></label>
					<textarea id="lk-q-explanation" rows="2" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;resize:vertical;"></textarea>
				</div>
			</div>
			<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px;">
				<button type="button" class="lk-btn lk-btn-ghost" id="lk-q-cancel"><?php esc_html_e( 'Cancel', 'learnkit' ); ?></button>
				<button type="button" class="lk-btn lk-btn-primary" id="lk-q-save"><?php esc_html_e( 'Save Question', 'learnkit' ); ?></button>
			</div>
		</div>
	</div>
</div>

<?php
wp_enqueue_script( 'learnkit-instructor-quiz-edit' );
wp_add_inline_script(
	'learnkit-instructor-quiz-edit',
	'var learnkitInstructorQuizEdit = ' . wp_json_encode(
		[
			'restRoot'  => $rest_root,
			'restNonce' => $rest_nonce,
			'quizId'    => (int) $quiz_id,
			'questions' => $questions,
			'i18n'      => [
				'saving'              => __( 'Saving…', 'learnkit' ),
				'saved'               => __( 'Saved.', 'learnkit' ),
				'saveFailed'          => __( 'Save failed.', 'learnkit' ),
				'noQuestionsYetClick' => __( 'No questions yet. Click “+ Add Question”.', 'learnkit' ),
				'edit'                => __( 'Edit', 'learnkit' ),
				'choiceText'          => __( 'Choice text', 'learnkit' ),
				'expectedAnswer'      => __( 'Expected answer', 'learnkit' ),
				'newQuestion'         => __( 'New Question', 'learnkit' ),
				'editQuestion'        => __( 'Edit Question', 'learnkit' ),
				'addAtLeastOne'       => __( 'Add at least one choice.', 'learnkit' ),
				'markAtLeastOne'      => __( 'Mark at least one choice as correct.', 'learnkit' ),
				'deleteThisQuestion'  => __( 'Delete this question?', 'learnkit' ),
				'deleted'             => __( 'Deleted.', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
