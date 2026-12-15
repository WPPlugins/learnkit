<?php
/**
 * Dashboard tab — Instructor: All Lessons.
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$user_id    = get_current_user_id();
$course_ids = class_exists( '\LearnKit\Modules\InstructorManager' )
	? \LearnKit\Modules\InstructorManager::get_instructor_courses( $user_id )
	: [];

$lessons = [];
if ( $course_ids ) {
	$lessons = get_posts( [
		'post_type'      => 'learnkit_lesson',
		'posts_per_page' => -1,
		'post_status'    => [ 'publish', 'draft', 'private' ],
		'meta_query'     => [
			[
				'key'     => '_learnkit_course_id',
				'value'   => $course_ids,
				'compare' => 'IN',
			],
		],
		'orderby' => 'title',
		'order'   => 'ASC',
	] );
}
?>
<div class="lk-dash-tab" id="lk-tab-lessons">
	<div class="lk-dash-hero">
		<div>
			<h2><?php esc_html_e( 'All Lessons', 'learnkit' ); ?></h2>
			<p><?php esc_html_e( 'Every lesson across the courses you teach.', 'learnkit' ); ?></p>
		</div>
		<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=learnkit_lesson' ) ); ?>" class="lk-btn lk-btn-primary">
			<?php esc_html_e( '+ New Lesson', 'learnkit' ); ?>
		</a>
	</div>

	<?php if ( empty( $lessons ) ) : ?>
		<div class="lk-empty-state" style="padding:32px;text-align:center;border:1px dashed #d1d5db;border-radius:8px;color:#6b7280;">
			<p><?php esc_html_e( 'No lessons yet. Create a course first and add lessons to it.', 'learnkit' ); ?></p>
		</div>
	<?php else : ?>
		<table class="lk-table" style="width:100%;border-collapse:collapse;font-size:13px;background:#fff;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;">
			<thead style="background:#f9fafb;">
				<tr>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Lesson', 'learnkit' ); ?></th>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Course', 'learnkit' ); ?></th>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
					<th style="padding:10px 12px;"></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $lessons as $lesson ) :
				$course_id    = (int) get_post_meta( $lesson->ID, '_learnkit_course_id', true );
				$course_title = $course_id ? get_the_title( $course_id ) : '—';
			?>
				<tr style="border-top:1px solid #f3f4f6;">
					<td style="padding:10px 12px;font-weight:500;"><?php echo esc_html( $lesson->post_title ); ?></td>
					<td style="padding:10px 12px;color:#6b7280;"><?php echo esc_html( $course_title ); ?></td>
					<td style="padding:10px 12px;"><span style="font-size:11px;padding:2px 8px;border-radius:20px;background:#f3f4f6;color:#374151;"><?php echo esc_html( ucfirst( $lesson->post_status ) ); ?></span></td>
					<td style="padding:10px 12px;text-align:right;">
						<a href="<?php echo esc_url( get_edit_post_link( $lesson->ID ) ); ?>" class="lk-btn lk-btn-sm"><?php esc_html_e( 'Edit', 'learnkit' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
