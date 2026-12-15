<?php
/**
 * Dashboard tab — Instructor: Quizzes.
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

global $wpdb;

$user_id    = get_current_user_id();
$course_ids = class_exists( '\LearnKit\Modules\InstructorManager' )
	? \LearnKit\Modules\InstructorManager::get_instructor_courses( $user_id )
	: [];

$quizzes = [];
if ( $course_ids ) {
	// One %d placeholder per course; newest first across all chunks.
	foreach ( \LearnKit\Core\Sql::chunks( $course_ids ) as $learnkit_chunk ) {
		$quizzes = array_merge(
			$quizzes,
			(array) $wpdb->get_results( $wpdb->prepare(
				"SELECT q.*, p.post_title AS course_title,
				        (SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_questions WHERE quiz_id = q.id) AS question_count,
				        (SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_attempts  WHERE quiz_id = q.id) AS attempt_count
				 FROM {$wpdb->prefix}learnkit_quizzes q
				 LEFT JOIN {$wpdb->posts} p ON p.ID = q.course_id
				 WHERE q.course_id IN (" . implode( ', ', array_fill( 0, count( $learnkit_chunk ), '%d' ) ) . ')
				 ORDER BY q.created_at DESC',
				$learnkit_chunk
			) )
		);
	}
	usort( $quizzes, static fn( $a, $b ) => strcmp( (string) $b->created_at, (string) $a->created_at ) );
}
?>
<div class="lk-dash-tab" id="lk-tab-quizzes">
	<div class="lk-dash-hero">
		<div>
			<h2><?php esc_html_e( 'Quizzes', 'learnkit' ); ?></h2>
			<p><?php esc_html_e( 'Quizzes across courses you teach. Create quizzes from each course’s Curriculum page.', 'learnkit' ); ?></p>
		</div>
		<a href="<?php echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'teaching' ) ); ?>" class="lk-btn lk-btn-ghost lk-btn-sm">
			<?php esc_html_e( '← Your Courses', 'learnkit' ); ?>
		</a>
	</div>

	<?php if ( empty( $quizzes ) ) : ?>
		<div class="lk-empty-state" style="padding:32px;text-align:center;border:1px dashed #d1d5db;border-radius:8px;color:#6b7280;">
			<p><?php esc_html_e( 'No quizzes yet. Open a course, go to Curriculum, and click “+ Quiz” inside any section.', 'learnkit' ); ?></p>
		</div>
	<?php else : ?>
		<table class="lk-table" style="width:100%;border-collapse:collapse;font-size:13px;background:#fff;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;">
			<thead style="background:#f9fafb;">
				<tr>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Quiz', 'learnkit' ); ?></th>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Course', 'learnkit' ); ?></th>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Questions', 'learnkit' ); ?></th>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Attempts', 'learnkit' ); ?></th>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
					<th style="padding:10px 12px;"></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $quizzes as $quiz ) :
				$edit_url = \LearnKit\Modules\StudentDashboard::tab_url(
					'quiz-edit',
					[ 'course' => (int) $quiz->course_id, 'quiz' => (int) $quiz->id ]
				);
			?>
				<tr style="border-top:1px solid #f3f4f6;">
					<td style="padding:10px 12px;font-weight:500;"><?php echo esc_html( $quiz->title ); ?></td>
					<td style="padding:10px 12px;color:#6b7280;"><?php echo esc_html( $quiz->course_title ?: '—' ); ?></td>
					<td style="padding:10px 12px;"><?php echo (int) $quiz->question_count; ?></td>
					<td style="padding:10px 12px;"><?php echo (int) $quiz->attempt_count; ?></td>
					<td style="padding:10px 12px;">
						<span class="lk-pill lk-pill--<?php echo esc_attr( $quiz->status ); ?>"><?php echo esc_html( ucfirst( $quiz->status ) ); ?></span>
					</td>
					<td style="padding:10px 12px;text-align:right;">
						<a href="<?php echo esc_url( $edit_url ); ?>" class="lk-btn lk-btn-ghost lk-btn-sm"><?php esc_html_e( 'Edit', 'learnkit' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
