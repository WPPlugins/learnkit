<?php
/**
 * Dashboard tab — My Notes.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Only notes on lessons and courses the student can still open (public fields only).
$notes = array_map( static fn( $item ) => (object) $item, \LearnKit\Modules\StudentDashboard::visible_items( 'notes' ) );
?>
<div class="lk-dash-tab" id="lk-tab-notes">

	<div class="lk-dash-tab-header">
		<h2><?php esc_html_e( 'My Notes', 'learnkit' ); ?></h2>
		<span class="lk-dash-count"><?php echo count( $notes ); ?></span>
	</div>

	<?php if ( empty( $notes ) ) : ?>
		<div class="lk-dash-empty">
			<span class="dashicons dashicons-edit"></span>
			<p><?php esc_html_e( 'You have no notes yet. Add notes while watching lessons.', 'learnkit' ); ?></p>
		</div>
	<?php else : ?>
		<div class="lk-notes-list">
			<?php foreach ( $notes as $note ) :
				$lesson_url = get_permalink( (int) $note->lesson_id );
				$course_title = $note->course_id ? get_the_title( (int) $note->course_id ) : '';
			?>
			<div class="lk-note-item" data-lesson-id="<?php echo (int) $note->lesson_id; ?>">
				<div class="lk-note-meta">
					<?php if ( $course_title ) : ?>
						<span class="lk-note-course"><?php echo esc_html( $course_title ); ?></span>
						<span class="lk-note-sep">›</span>
					<?php endif; ?>
					<a href="<?php echo esc_url( $lesson_url ); ?>" class="lk-note-lesson">
						<?php echo esc_html( $note->lesson_title ); ?>
					</a>
					<span class="lk-note-date"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $note->updated_at ) ) ); ?></span>
				</div>
				<div class="lk-note-body"><?php echo nl2br( esc_html( $note->note ) ); ?></div>
				<div class="lk-note-actions">
					<a href="<?php echo esc_url( $lesson_url ); ?>" class="lk-btn lk-btn-outline lk-btn-xs">
						<?php esc_html_e( 'Go to Lesson', 'learnkit' ); ?>
					</a>
					<button type="button" class="lk-btn lk-btn-danger-outline lk-btn-xs lk-delete-note"
					        data-lesson-id="<?php echo (int) $note->lesson_id; ?>">
						<?php esc_html_e( 'Delete', 'learnkit' ); ?>
					</button>
				</div>
			</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

</div>

<?php
wp_enqueue_script( 'learnkit-dashboard-notes' );
wp_add_inline_script(
	'learnkit-dashboard-notes',
	'var learnkitDashboardNotes = ' . wp_json_encode(
		[
			'i18n' => [
				'deleteThisNote' => __( 'Delete this note?', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
