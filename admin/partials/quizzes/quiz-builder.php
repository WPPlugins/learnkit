<?php
/**
 * Admin — Quiz Builder (Create / Edit).
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-quizzes' );
$quiz_id       = (int) $learnkit_args['quiz_id'];
$quiz    = $quiz_id ? \LearnKit\Modules\QuizManager::get( $quiz_id ) : null;
$is_new  = ! $quiz;
// Only a quiz of a course the user manages (its questions carry the answer key).
if ( $quiz && ! \LearnKit\Core\Access::can_manage_quiz( $quiz_id ) ) {
	wp_die( esc_html__( 'You cannot edit this quiz.', 'learnkit' ), '', [ 'response' => 403 ] );
}

// ── Field values ──────────────────────────────────────────────────────────
$course_id    = $quiz ? (int) $quiz->course_id    : 0;
$lesson_id    = $quiz ? (int) $quiz->lesson_id    : 0;
$title        = $quiz ? $quiz->title              : '';
$description  = $quiz ? $quiz->description        : '';
$time_min     = $quiz ? (int) round( $quiz->time_limit / 60 ) : 0;
$pass_pct     = $quiz ? (float) $quiz->pass_percent    : 60;
$retake_limit = $quiz ? (int) $quiz->retake_limit      : 0;
$cooldown     = $quiz ? (int) $quiz->retake_cooldown   : 0;
$shuffle_q    = $quiz ? (bool) $quiz->shuffle_questions : false;
$shuffle_a    = $quiz ? (bool) $quiz->shuffle_answers   : false;
$show_results = $quiz ? $quiz->show_results       : 'immediately';
$review_mode  = $quiz ? (bool) $quiz->review_mode : false;
$status       = $quiz ? $quiz->status             : 'draft';

$courses   = get_posts( [ 'post_type' => 'learnkit_course', 'posts_per_page' => -1, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ] );
$questions = $quiz_id ? \LearnKit\Modules\QuizManager::get_questions( $quiz_id ) : [];
$banks     = \LearnKit\Core\Access::own_rows( (array) \LearnKit\Modules\QuestionBank::list_banks() );

$back_url   = admin_url( 'admin.php?page=learnkit-quizzes' );
$page_title = $is_new ? __( 'Add New Quiz', 'learnkit' ) : __( 'Edit Quiz', 'learnkit' );
?>
<div class="wrap learnkit-page">

	<?php if ( $learnkit_args['saved'] ) : ?>
	<div class="lk-flash-notice lk-flash-notice--success" role="alert">
		<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
		<span><?php esc_html_e( 'Quiz saved successfully.', 'learnkit' ); ?></span>
		<button type="button" class="lk-flash-notice__close" aria-label="<?php esc_attr_e( 'Dismiss', 'learnkit' ); ?>">
			<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
		</button>
	</div>
	<?php endif; ?>

	<form method="post" id="lk-quiz-form">
		<?php wp_nonce_field( 'learnkit_save_quiz', 'learnkit_quiz_nonce' ); ?>
		<input type="hidden" name="quiz_id" value="<?php echo (int) $quiz_id; ?>">

		<!-- Sticky topbar -->
		<div class="lk-editor-topbar">
			<div class="lk-editor-topbar-left">
				<a href="<?php echo esc_url( $back_url ); ?>" style="color:var(--lk-text-muted);text-decoration:none;">LearnKit</a>
				<span style="color:#d1d5db;margin:0 4px;">›</span>
				<a href="<?php echo esc_url( $back_url ); ?>" style="color:var(--lk-text-muted);text-decoration:none;"><?php esc_html_e( 'Quizzes', 'learnkit' ); ?></a>
				<span style="color:#d1d5db;margin:0 4px;">›</span>
				<span><?php echo esc_html( $page_title ); ?></span>
			</div>
			<div class="lk-editor-topbar-right">
				<select name="quiz_status" class="lk-select" style="font-size:13px;padding:5px 28px 5px 10px;">
					<option value="draft"     <?php selected( $status, 'draft' ); ?>><?php esc_html_e( 'Draft', 'learnkit' ); ?></option>
					<option value="published" <?php selected( $status, 'published' ); ?>><?php esc_html_e( 'Published', 'learnkit' ); ?></option>
				</select>
				<button type="submit" class="lk-btn lk-btn-primary">
					<?php echo $is_new ? esc_html__( 'Create Quiz', 'learnkit' ) : esc_html__( 'Update Quiz', 'learnkit' ); ?>
				</button>
			</div>
		</div>

		<div class="lk-editor-body" style="margin-top:20px;">

			<!-- Main column -->
			<div class="lk-editor-main">

				<!-- Basic Info -->
				<div class="lk-card" style="margin-bottom:16px;">
					<div class="lk-card-head"><h3><?php esc_html_e( 'Quiz Details', 'learnkit' ); ?></h3></div>
					<div class="lk-card-body">
						<div class="lk-field" style="margin-bottom:14px;">
							<label class="lk-label"><?php esc_html_e( 'Quiz Title', 'learnkit' ); ?> <span style="color:red;">*</span></label>
							<input type="text" name="quiz_title" class="lk-input" value="<?php echo esc_attr( $title ); ?>" required placeholder="<?php esc_attr_e( 'e.g. Unit 1 Assessment', 'learnkit' ); ?>">
						</div>
						<div class="lk-field">
							<label class="lk-label"><?php esc_html_e( 'Description (optional)', 'learnkit' ); ?></label>
							<textarea name="quiz_description" class="lk-input" rows="3"><?php echo esc_textarea( $description ); ?></textarea>
						</div>
					</div>
				</div>

				<!-- Settings -->
				<div class="lk-card" style="margin-bottom:16px;">
					<div class="lk-card-head"><h3><?php esc_html_e( 'Quiz Settings', 'learnkit' ); ?></h3></div>
					<div class="lk-card-body">
						<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;margin-bottom:16px;">
							<div class="lk-field">
								<label class="lk-label"><?php esc_html_e( 'Time Limit (minutes)', 'learnkit' ); ?></label>
								<input type="number" name="time_limit_min" class="lk-input" value="<?php echo (int) $time_min; ?>" min="0">
								<span style="font-size:12px;color:var(--lk-text-muted);margin-top:4px;display:block;"><?php esc_html_e( '0 = no limit', 'learnkit' ); ?></span>
							</div>
							<div class="lk-field">
								<label class="lk-label"><?php esc_html_e( 'Pass Percentage', 'learnkit' ); ?></label>
								<input type="number" name="pass_percent" class="lk-input" value="<?php echo (float) $pass_pct; ?>" min="0" max="100" step="1">
							</div>
							<div class="lk-field">
								<label class="lk-label"><?php esc_html_e( 'Show Results', 'learnkit' ); ?></label>
								<select name="show_results" class="lk-select">
									<option value="immediately" <?php selected( $show_results, 'immediately' ); ?>><?php esc_html_e( 'Immediately', 'learnkit' ); ?></option>
									<option value="after_all"  <?php selected( $show_results, 'after_all' ); ?>><?php esc_html_e( 'After All Submit', 'learnkit' ); ?></option>
									<option value="never"      <?php selected( $show_results, 'never' ); ?>><?php esc_html_e( 'Never', 'learnkit' ); ?></option>
								</select>
							</div>
						</div>
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px;">
							<div class="lk-field">
								<label class="lk-label"><?php esc_html_e( 'Retake Limit', 'learnkit' ); ?></label>
								<input type="number" name="retake_limit" class="lk-input" value="<?php echo (int) $retake_limit; ?>" min="0">
								<span style="font-size:12px;color:var(--lk-text-muted);margin-top:4px;display:block;"><?php esc_html_e( '0 = unlimited', 'learnkit' ); ?></span>
							</div>
							<div class="lk-field">
								<label class="lk-label"><?php esc_html_e( 'Retake Cooldown (hours)', 'learnkit' ); ?></label>
								<input type="number" name="retake_cooldown" class="lk-input" value="<?php echo (int) $cooldown; ?>" min="0">
							</div>
						</div>
						<div style="display:flex;gap:24px;flex-wrap:wrap;">
							<label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer;">
								<input type="checkbox" name="shuffle_questions" value="1" <?php checked( $shuffle_q ); ?>>
								<?php esc_html_e( 'Shuffle Questions', 'learnkit' ); ?>
							</label>
							<label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer;">
								<input type="checkbox" name="shuffle_answers" value="1" <?php checked( $shuffle_a ); ?>>
								<?php esc_html_e( 'Shuffle Answer Choices', 'learnkit' ); ?>
							</label>
							<label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer;">
								<input type="checkbox" name="review_mode" value="1" <?php checked( $review_mode ); ?>>
								<?php esc_html_e( 'Enable Review Mode (show correct answers after)', 'learnkit' ); ?>
							</label>
						</div>
					</div>
				</div>

				<!-- Questions Panel (only for saved quizzes) -->
				<?php if ( ! $is_new ) : ?>
				<div class="lk-card" id="lk-quiz-questions-card">
					<div class="lk-card-head" style="justify-content:space-between;">
						<h3><?php esc_html_e( 'Questions', 'learnkit' ); ?> <span style="font-weight:400;font-size:13px;color:var(--lk-text-muted);">(<?php echo count( $questions ); ?>)</span></h3>
						<div style="display:flex;gap:8px;">
							<button type="button" class="lk-btn lk-btn-sm" id="lk-add-from-bank"><?php esc_html_e( 'Add from Bank', 'learnkit' ); ?></button>
							<button type="button" class="lk-btn lk-btn-primary lk-btn-sm" id="lk-add-new-question"><?php esc_html_e( '+ New Question', 'learnkit' ); ?></button>
						</div>
					</div>

					<!-- Question list -->
					<div id="lk-question-list" style="padding:0;">
						<?php if ( $questions ) : foreach ( $questions as $i => $q ) :
							$q_types = [
								'mcq'             => __( 'MCQ', 'learnkit' ),
								'multiple_select' => __( 'Multiple Select', 'learnkit' ),
								'true_false'      => __( 'True / False', 'learnkit' ),
								'fill_blank'      => __( 'Fill in the Blank', 'learnkit' ),
								'image_choice'    => __( 'Image Choice', 'learnkit' ),
								'hotspot'         => __( 'Hotspot', 'learnkit' ),
							];
						?>
						<div class="lk-question-row" data-question-id="<?php echo (int) $q->id; ?>" style="display:flex;align-items:flex-start;gap:10px;padding:14px 20px;border-bottom:1px solid var(--lk-border);">
							<span class="dashicons dashicons-move lk-drag-handle" style="color:var(--lk-text-muted);cursor:grab;margin-top:2px;"></span>
							<div style="flex:1;min-width:0;">
								<div style="font-size:13px;font-weight:600;color:var(--lk-text);margin-bottom:2px;"><?php echo esc_html( wp_strip_all_tags( $q->question_text ) ); ?></div>
								<div style="font-size:12px;color:var(--lk-text-muted);">
									<span><?php echo esc_html( $q_types[ $q->type ] ?? $q->type ); ?></span>
									<span style="margin:0 6px;">·</span>
									<span><?php
										/* translators: %s: value */
										echo esc_html( sprintf( __( '%s pts', 'learnkit' ), esc_html( number_format( (float) $q->quiz_points, 1 ) ) ) );
										?></span>
									<?php if ( $q->topic_tag ) : ?>
									<span style="margin:0 6px;">·</span>
									<span><?php echo esc_html( $q->topic_tag ); ?></span>
									<?php endif; ?>
								</div>
							</div>
							<button type="button" class="lk-btn lk-btn-sm lk-btn-ghost lk-edit-question" data-id="<?php echo (int) $q->id; ?>"><?php esc_html_e( 'Edit', 'learnkit' ); ?></button>
							<button type="button" class="lk-btn lk-btn-sm lk-btn-ghost lk-remove-question" data-id="<?php echo (int) $q->id; ?>" style="color:#ef4444;" title="<?php esc_attr_e( 'Remove from quiz', 'learnkit' ); ?>">×</button>
						</div>
						<?php endforeach; else : ?>
						<div style="padding:32px;text-align:center;color:var(--lk-text-muted);font-size:13px;" id="lk-no-questions">
							<?php esc_html_e( 'No questions yet. Add a new question or pick from the bank.', 'learnkit' ); ?>
						</div>
						<?php endif; ?>
					</div>
				</div>
				<?php else : ?>
				<div class="lk-card" style="padding:20px;text-align:center;color:var(--lk-text-muted);font-size:13px;">
					<?php esc_html_e( 'Save the quiz first, then you can add questions.', 'learnkit' ); ?>
				</div>
				<?php endif; ?>

			</div><!-- .lk-editor-main -->

			<!-- Sidebar -->
			<div class="lk-editor-sidebar">

				<!-- Course & Lesson -->
				<div class="lk-card" style="margin-bottom:16px;">
					<div class="lk-card-head"><h3><?php esc_html_e( 'Assignment', 'learnkit' ); ?></h3></div>
					<div class="lk-card-body">
						<div class="lk-field" style="margin-bottom:14px;">
							<label class="lk-label"><?php esc_html_e( 'Course', 'learnkit' ); ?></label>
							<select name="course_id" class="lk-select" id="lk-quiz-course-select">
								<option value=""><?php esc_html_e( 'Select Course…', 'learnkit' ); ?></option>
								<?php foreach ( $courses as $c ) : ?>
								<option value="<?php echo (int) $c->ID; ?>" <?php selected( $course_id, $c->ID ); ?>><?php echo esc_html( $c->post_title ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="lk-field">
							<label class="lk-label"><?php esc_html_e( 'Lesson (optional)', 'learnkit' ); ?></label>
							<select name="lesson_id" class="lk-select" id="lk-quiz-lesson-select">
								<option value="0"><?php esc_html_e( 'Course-level quiz', 'learnkit' ); ?></option>
								<?php if ( $lesson_id ) :
									$lesson = get_post( $lesson_id );
									if ( $lesson ) : ?>
								<option value="<?php echo (int) $lesson_id; ?>" selected><?php echo esc_html( $lesson->post_title ); ?></option>
								<?php endif; endif; ?>
							</select>
							<span style="font-size:12px;color:var(--lk-text-muted);margin-top:4px;display:block;"><?php esc_html_e( 'Lessons load after selecting a course.', 'learnkit' ); ?></span>
						</div>
					</div>
				</div>

			</div><!-- .lk-editor-sidebar -->

		</div><!-- .lk-editor-body -->
	</form>
</div>

<!-- Question Editor Modal -->
<div id="lk-question-modal" style="display:none;position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.5);align-items:center;justify-content:center;">
	<div style="background:#fff;border-radius:12px;width:min(700px,96vw);max-height:90vh;overflow-y:auto;padding:0;box-shadow:0 20px 60px rgba(0,0,0,.2);">
		<div style="display:flex;align-items:center;justify-content:space-between;padding:16px 20px;border-bottom:1px solid var(--lk-border);">
			<h3 style="margin:0;font-size:15px;" id="lk-modal-title"><?php esc_html_e( 'Add Question', 'learnkit' ); ?></h3>
			<button type="button" id="lk-modal-close" style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--lk-text-muted);">×</button>
		</div>
		<div style="padding:20px;" id="lk-modal-body">
			<!-- Populated via JS -->
		</div>
	</div>
</div>

<!-- Add from Bank Modal -->
<div id="lk-bank-modal" style="display:none;position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.5);align-items:center;justify-content:center;">
	<div style="background:#fff;border-radius:12px;width:min(760px,96vw);max-height:90vh;overflow-y:auto;padding:0;box-shadow:0 20px 60px rgba(0,0,0,.2);">
		<div style="display:flex;align-items:center;justify-content:space-between;padding:16px 20px;border-bottom:1px solid var(--lk-border);">
			<h3 style="margin:0;font-size:15px;"><?php esc_html_e( 'Add from Question Bank', 'learnkit' ); ?></h3>
			<button type="button" id="lk-bank-modal-close" style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--lk-text-muted);">×</button>
		</div>
		<div style="padding:16px 20px;border-bottom:1px solid var(--lk-border);display:flex;gap:10px;flex-wrap:wrap;">
			<select id="lk-bank-filter-bank" class="lk-select" style="font-size:13px;padding:6px 28px 6px 10px;">
				<option value=""><?php esc_html_e( 'All Banks', 'learnkit' ); ?></option>
				<?php foreach ( $banks as $bank ) : ?>
				<option value="<?php echo (int) $bank->id; ?>"><?php echo esc_html( $bank->name ); ?></option>
				<?php endforeach; ?>
			</select>
			<select id="lk-bank-filter-type" class="lk-select" style="font-size:13px;padding:6px 28px 6px 10px;">
				<option value=""><?php esc_html_e( 'All Types', 'learnkit' ); ?></option>
				<?php foreach ( [ 'mcq' => 'MCQ', 'multiple_select' => 'Multiple Select', 'true_false' => 'True/False', 'fill_blank' => 'Fill Blank' ] as $val => $lbl ) : ?>
				<option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $lbl ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="search" id="lk-bank-search" class="lk-input" placeholder="<?php esc_attr_e( 'Search questions…', 'learnkit' ); ?>" style="flex:1;min-width:180px;font-size:13px;padding:6px 10px;">
		</div>
		<div id="lk-bank-question-list" style="padding:0;max-height:400px;overflow-y:auto;">
			<div style="padding:20px;text-align:center;color:var(--lk-text-muted);font-size:13px;"><?php esc_html_e( 'Loading…', 'learnkit' ); ?></div>
		</div>
	</div>
</div>

<?php
wp_add_inline_script(
	'learnkit-quiz-builder',
	'var learnkitQuizBuilderData = ' . wp_json_encode(
		[
			'quizId'       => $quiz_id ? (int) $quiz_id : null,
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'lessonsNonce' => wp_create_nonce( 'learnkit_get_lessons' ),
			'restUrl'      => rest_url( 'learnkit/v1' ),
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'bankUrl'      => \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [ 'action' => 'question-bank' ] ),
		]
	) . ';',
	'before'
);
wp_enqueue_script( 'learnkit-quiz-builder' );
