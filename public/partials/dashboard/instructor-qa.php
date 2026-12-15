<?php
/**
 * Dashboard tab — Instructor: Question & Answer moderation.
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! (bool) get_option( 'learnkit_lesson_qa_enabled' ) ) {
	?>
	<div class="lk-dash-tab" id="lk-tab-qa">
		<div class="lk-empty-state" style="padding:32px;text-align:center;border:1px dashed #d1d5db;border-radius:8px;color:#6b7280;">
			<h3 style="margin:0 0 6px;color:#111827;"><?php esc_html_e( 'Q&A is disabled', 'learnkit' ); ?></h3>
			<p><?php esc_html_e( 'Enable "Questions in Lessons" under Settings → General to receive and answer student questions.', 'learnkit' ); ?></p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-settings' ) ); ?>" class="lk-btn lk-btn-primary" style="margin-top:10px;">
				<?php esc_html_e( 'Go to Settings', 'learnkit' ); ?>
			</a>
		</div>
	</div>
	<?php
	return;
}

global $wpdb;

$user_id    = get_current_user_id();
$course_ids = class_exists( '\LearnKit\Modules\InstructorManager' )
	? \LearnKit\Modules\InstructorManager::get_instructor_courses( $user_id )
	: [];

$qa_table   = $wpdb->prefix . 'learnkit_lesson_questions';
$questions  = [];
$open_count = 0;

if ( $course_ids && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $qa_table ) ) ) === $qa_table ) {
	// One %d placeholder per course; the newest 100 questions across all chunks, open questions summed.
	foreach ( \LearnKit\Core\Sql::chunks( $course_ids ) as $learnkit_chunk ) {
		$questions   = array_merge(
			$questions,
			(array) $wpdb->get_results( $wpdb->prepare(
				"SELECT q.*, p.post_title AS lesson_title, u.display_name AS author_name
				 FROM {$wpdb->prefix}learnkit_lesson_questions q
				 LEFT JOIN {$wpdb->posts} p ON p.ID = q.lesson_id
				 LEFT JOIN {$wpdb->users} u ON u.ID = q.user_id
				 WHERE q.course_id IN (" . implode( ', ', array_fill( 0, count( $learnkit_chunk ), '%d' ) ) . ') AND q.parent_id = 0
				 ORDER BY q.created_at DESC
				 LIMIT 100',
				$learnkit_chunk
			) )
		);
		$open_count += (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_lesson_questions WHERE course_id IN (" . implode( ', ', array_fill( 0, count( $learnkit_chunk ), '%d' ) ) . ") AND parent_id = 0 AND status = 'open'",
			$learnkit_chunk
		) );
	}
	usort( $questions, static fn( $a, $b ) => strcmp( (string) $b->created_at, (string) $a->created_at ) );
	$questions = array_slice( $questions, 0, 100 );
}
?>
<div class="lk-dash-tab" id="lk-tab-qa">
	<div class="lk-dash-hero">
		<div>
			<h2><?php esc_html_e( 'Question & Answer', 'learnkit' ); ?></h2>
			<p>
				<?php
				/* translators: %d = open question count */
				printf( esc_html( _n( '%d open question from students.', '%d open questions from students.', $open_count, 'learnkit' ) ),
					(int) $open_count
				);
				?>
			</p>
		</div>
	</div>

	<?php if ( empty( $questions ) ) : ?>
		<div class="lk-empty-state" style="padding:32px;text-align:center;border:1px dashed #d1d5db;border-radius:8px;color:#6b7280;">
			<p><?php esc_html_e( 'No questions yet. When students ask, they will appear here.', 'learnkit' ); ?></p>
		</div>
	<?php else : ?>
		<div style="display:flex;flex-direction:column;gap:10px;">
		<?php foreach ( $questions as $q ) :
			$lesson_url = $q->lesson_id ? get_permalink( (int) $q->lesson_id ) : '';
		?>
			<div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;">
				<div style="display:flex;justify-content:space-between;gap:10px;margin-bottom:6px;">
					<strong style="font-size:13px;"><?php echo esc_html( $q->author_name ?: __( 'Student', 'learnkit' ) ); ?></strong>
					<span style="font-size:11px;color:#9ca3af;"><?php echo esc_html( human_time_diff( strtotime( $q->created_at ), current_time( 'timestamp' ) ) ); ?> <?php esc_html_e( 'ago', 'learnkit' ); ?></span>
				</div>
				<p style="margin:0 0 8px;font-size:13.5px;color:#1f2937;"><?php echo esc_html( $q->content ); ?></p>
				<div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;color:#6b7280;">
					<span><?php esc_html_e( 'In', 'learnkit' ); ?>: <?php echo esc_html( $q->lesson_title ?: '—' ); ?></span>
					<?php if ( $lesson_url ) : ?>
					<a href="<?php echo esc_url( $lesson_url . '#lk-qa-' . (int) $q->id ); ?>" class="lk-btn lk-btn-sm"><?php esc_html_e( 'Reply', 'learnkit' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
