<?php
/**
 * Dashboard tab — Bookmarks.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Only bookmarks on lessons and courses the student can still open (public fields only).
$bookmarks = array_map( static fn( $item ) => (object) $item, \LearnKit\Modules\StudentDashboard::visible_items( 'bookmarks' ) );
?>
<div class="lk-dash-tab" id="lk-tab-bookmarks">

	<div class="lk-dash-tab-header">
		<h2><?php esc_html_e( 'Bookmarks', 'learnkit' ); ?></h2>
		<span class="lk-dash-count"><?php echo count( $bookmarks ); ?></span>
	</div>

	<?php if ( empty( $bookmarks ) ) : ?>
		<div class="lk-dash-empty">
			<span class="dashicons dashicons-bookmark"></span>
			<p><?php esc_html_e( 'No bookmarks yet. Bookmark lessons to find them quickly later.', 'learnkit' ); ?></p>
		</div>
	<?php else : ?>
		<ul class="lk-bookmark-list">
			<?php foreach ( $bookmarks as $bm ) :
				$lesson_url   = get_permalink( (int) $bm->lesson_id );
				$course_title = $bm->course_id ? get_the_title( (int) $bm->course_id ) : '';
				$thumb        = get_the_post_thumbnail_url( (int) $bm->course_id, 'thumbnail' );
			?>
			<li class="lk-bookmark-item" data-lesson-id="<?php echo (int) $bm->lesson_id; ?>">
				<?php if ( $thumb ) : ?>
					<img src="<?php echo esc_url( $thumb ); ?>" alt="" class="lk-bookmark-thumb">
				<?php else : ?>
					<div class="lk-bookmark-thumb lk-thumb-placeholder">
						<span class="dashicons dashicons-welcome-learn-more"></span>
					</div>
				<?php endif; ?>
				<div class="lk-bookmark-info">
					<?php if ( $course_title ) : ?>
						<span class="lk-bookmark-course"><?php echo esc_html( $course_title ); ?></span>
					<?php endif; ?>
					<a href="<?php echo esc_url( $lesson_url ); ?>" class="lk-bookmark-title">
						<?php echo esc_html( $bm->lesson_title ); ?>
					</a>
					<span class="lk-bookmark-date">
						<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $bm->created_at ) ) ); ?>
					</span>
				</div>
				<div class="lk-bookmark-actions">
					<a href="<?php echo esc_url( $lesson_url ); ?>" class="lk-btn lk-btn-primary lk-btn-xs">
						<?php esc_html_e( 'Go to Lesson', 'learnkit' ); ?>
					</a>
					<button type="button" class="lk-btn lk-btn-danger-outline lk-btn-xs lk-remove-bookmark"
					        data-lesson-id="<?php echo (int) $bm->lesson_id; ?>">
						<?php esc_html_e( 'Remove', 'learnkit' ); ?>
					</button>
				</div>
			</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

</div>

<?php wp_enqueue_script( 'learnkit-dashboard-bookmarks' ); ?>
