<?php
/**
 * Dashboard tab — Instructor: Curriculum Builder (sections + lessons).
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$user_id   = get_current_user_id();
$learnkit_args = \LearnKit\Core\ViewRequest::args( [ 'course' => 'int' ], 'dashboard-curriculum', 'detail', \LearnKit\Modules\StudentDashboard::tab_url( 'teaching' ) );
$course_id = (int) $learnkit_args['course'];
$course    = $course_id ? get_post( $course_id ) : null;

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

$curriculum = class_exists( '\LearnKit\Modules\CurriculumBuilder' )
	? \LearnKit\Modules\CurriculumBuilder::get_curriculum( $course_id )
	: [];

$back_url = \LearnKit\Modules\StudentDashboard::tab_url( 'course-edit', [ 'id' => $course_id ] );
$rest_root = esc_url_raw( rest_url( 'learnkit/v1/' ) );
$rest_nonce = wp_create_nonce( 'wp_rest' );
?>
<div class="lk-dash-tab" id="lk-tab-curriculum">
	<div class="lk-dash-hero">
		<div>
			<h2><?php esc_html_e( 'Curriculum', 'learnkit' ); ?></h2>
			<p><?php echo esc_html( $course->post_title ); ?></p>
		</div>
		<a href="<?php echo esc_url( $back_url ); ?>" class="lk-btn lk-btn-ghost lk-btn-sm"><?php esc_html_e( '← Back to Course', 'learnkit' ); ?></a>
	</div>

	<div id="lk-curr-root" data-course-id="<?php echo (int) $course_id; ?>" style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:18px;max-width:900px;">
		<div id="lk-curr-sections"></div>

		<div style="display:flex;gap:8px;align-items:center;margin-top:14px;padding-top:14px;border-top:1px solid #f3f4f6;">
			<input type="text" id="lk-new-section-title" placeholder="<?php esc_attr_e( 'New section title', 'learnkit' ); ?>" style="flex:1;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			<button type="button" class="lk-btn lk-btn-primary" id="lk-add-section"><?php esc_html_e( '+ Add Section', 'learnkit' ); ?></button>
		</div>
		<p id="lk-curr-msg" style="margin:10px 0 0;font-size:12px;color:#6b7280;"></p>
	</div>

	<!-- Lesson editor modal -->
	<div id="lk-lesson-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:99999;align-items:center;justify-content:center;">
		<div style="background:#fff;border-radius:10px;width:min(640px,92vw);max-height:90vh;overflow:auto;padding:22px;">
			<h3 style="margin:0 0 14px;font-size:16px;"><?php esc_html_e( 'Edit Lesson', 'learnkit' ); ?></h3>
			<input type="hidden" id="lk-lesson-id">
			<div style="display:grid;gap:12px;">
				<div>
					<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Title', 'learnkit' ); ?></label>
					<input type="text" id="lk-lesson-title" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
				</div>
				<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
					<div>
						<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Type', 'learnkit' ); ?></label>
						<select id="lk-lesson-type" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
							<option value="text"><?php esc_html_e( 'Text', 'learnkit' ); ?></option>
							<option value="video"><?php esc_html_e( 'Video', 'learnkit' ); ?></option>
							<option value="audio"><?php esc_html_e( 'Audio', 'learnkit' ); ?></option>
							<option value="pdf"><?php esc_html_e( 'PDF', 'learnkit' ); ?></option>
							<option value="iframe"><?php esc_html_e( 'Iframe', 'learnkit' ); ?></option>
							<option value="embed"><?php esc_html_e( 'Embed', 'learnkit' ); ?></option>
						</select>
					</div>
					<div>
						<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Duration', 'learnkit' ); ?></label>
						<input type="text" id="lk-lesson-duration" placeholder="e.g. 12:30" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
					</div>
				</div>
				<div>
					<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Video / Media URL', 'learnkit' ); ?></label>
					<input type="url" id="lk-lesson-video" placeholder="https://..." style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
					<p class="lk-media-hint" style="margin:4px 0 0;font-size:11px;color:#6b7280;"><?php echo esc_html( \LearnKit\Modules\MediaEmbed::hint() ); ?> <?php esc_html_e( 'PDF lessons: a PDF from the Media Library.', 'learnkit' ); ?></p>
				</div>
				<div>
					<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Content', 'learnkit' ); ?></label>
					<textarea id="lk-lesson-content" rows="6" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;resize:vertical;"></textarea>
				</div>
			</div>
			<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px;">
				<button type="button" class="lk-btn lk-btn-ghost" id="lk-lesson-cancel"><?php esc_html_e( 'Cancel', 'learnkit' ); ?></button>
				<button type="button" class="lk-btn lk-btn-primary" id="lk-lesson-save"><?php esc_html_e( 'Save Lesson', 'learnkit' ); ?></button>
			</div>
		</div>
	</div>
</div>

<?php wp_enqueue_script( 'learnkit-sortablejs', LEARNKIT_PLUGIN_URL . 'admin/js/sortable.min.js', [], '1.15.7', true ); ?>
<?php
wp_enqueue_script( 'learnkit-instructor-curriculum' );
wp_add_inline_script(
	'learnkit-instructor-curriculum',
	'var learnkitInstructorCurriculum = ' . wp_json_encode(
		[
			'restRoot'          => $rest_root,
			'restNonce'         => $rest_nonce,
			'courseId'          => (int) $course_id,
			'curriculum'        => $curriculum,
			// Edit screens with their ViewRequest nonce; the script appends &course=…&quiz=… / &assignment=….
			'quizEditUrl'       => add_query_arg( \LearnKit\Core\ViewRequest::FIELD, wp_create_nonce( \LearnKit\Core\ViewRequest::nonce_action( 'dashboard-quiz-edit' ) ), \LearnKit\Modules\StudentDashboard::tab_url( 'quiz-edit' ) ),
			'assignmentEditUrl' => add_query_arg( \LearnKit\Core\ViewRequest::FIELD, wp_create_nonce( \LearnKit\Core\ViewRequest::nonce_action( 'dashboard-assignment-edit' ) ), \LearnKit\Modules\StudentDashboard::tab_url( 'assignment-edit' ) ),
			'i18n'              => [
				'noSectionsYetAdd'         => __( 'No sections yet. Add your first section below.', 'learnkit' ),
				'lesson'                   => __( 'Lesson', 'learnkit' ),
				'quiz'                     => __( 'Quiz', 'learnkit' ),
				'assignment'               => __( 'Assignment', 'learnkit' ),
				'edit'                     => __( 'Edit', 'learnkit' ),
				'orderSaved'               => __( 'Order saved.', 'learnkit' ),
				'sectionAdded'             => __( 'Section added.', 'learnkit' ),
				'error'                    => __( 'Error.', 'learnkit' ),
				'sectionRenamed'           => __( 'Section renamed.', 'learnkit' ),
				'deleteThisSectionAnd'     => __( 'Delete this section and all its lessons?', 'learnkit' ),
				'sectionDeleted'           => __( 'Section deleted.', 'learnkit' ),
				'lessonTitle'              => __( 'Lesson title:', 'learnkit' ),
				'newLesson'                => __( 'New Lesson', 'learnkit' ),
				'lessonAdded'              => __( 'Lesson added.', 'learnkit' ),
				'removeThisItemFrom'       => __( 'Remove this item from the curriculum?', 'learnkit' ),
				'quizTitle'                => __( 'Quiz title:', 'learnkit' ),
				'newQuiz'                  => __( 'New Quiz', 'learnkit' ),
				'couldNotCreateQuiz'       => __( 'Could not create quiz.', 'learnkit' ),
				'errorCreatingQuiz'        => __( 'Error creating quiz.', 'learnkit' ),
				'assignmentTitle'          => __( 'Assignment title:', 'learnkit' ),
				'newAssignment'            => __( 'New Assignment', 'learnkit' ),
				'couldNotCreateAssignment' => __( 'Could not create assignment.', 'learnkit' ),
				'errorCreatingAssignment'  => __( 'Error creating assignment.', 'learnkit' ),
				'lessonSaved'              => __( 'Lesson saved.', 'learnkit' ),
				'saveFailed'               => __( 'Save failed.', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
