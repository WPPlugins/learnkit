<?php
/**
 * Dashboard tab — Courses Teaching (instructor).
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$user_id = get_current_user_id();
$courses = class_exists( '\LearnKit\Modules\InstructorManager' )
	? \LearnKit\Modules\InstructorManager::get_instructor_courses( $user_id )
	: [];

global $wpdb;
?>
<div class="lk-dash-tab" id="lk-tab-teaching">

	<div class="lk-dash-tab-header">
		<h2><?php esc_html_e( 'Courses You Teach', 'learnkit' ); ?></h2>
		<a href="<?php echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'course-edit' ) ); ?>" class="lk-btn lk-btn-primary lk-btn-sm">
			<?php esc_html_e( '+ New Course', 'learnkit' ); ?>
		</a>
	</div>

	<?php if ( empty( $courses ) ) : ?>
		<div class="lk-dash-empty">
			<span class="dashicons dashicons-welcome-write-blog"></span>
			<p><?php esc_html_e( "You haven't published any courses yet.", 'learnkit' ); ?></p>
		</div>
	<?php else : ?>
		<div class="lk-dash-table-wrap">
			<table class="lk-dash-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Course', 'learnkit' ); ?></th>
						<th><?php esc_html_e( 'Students', 'learnkit' ); ?></th>
						<th><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'learnkit' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $courses as $cid ) :
					$course = get_post( $cid );
					if ( ! $course ) continue;

					$enrolled = (int) $wpdb->get_var( $wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d AND status = 'active'",
						$cid
					) );
					$status_label = 'publish' === $course->post_status
						? __( 'Published', 'learnkit' )
						: ucfirst( $course->post_status );
				?>
					<tr>
						<td>
							<a href="<?php echo esc_url( get_permalink( $cid ) ); ?>"><?php echo esc_html( $course->post_title ); ?></a>
						</td>
						<td><?php echo esc_html( $enrolled ); ?></td>
						<td><span class="lk-pill lk-pill--<?php echo esc_attr( $course->post_status ); ?>"><?php echo esc_html( $status_label ); ?></span></td>
						<td>
							<a href="<?php echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'course-edit', [ 'id' => $cid ] ) ); ?>" class="lk-btn lk-btn-ghost lk-btn-sm">
								<?php esc_html_e( 'Edit', 'learnkit' ); ?>
							</a>
							<a href="<?php echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'curriculum', [ 'course' => $cid ] ) ); ?>" class="lk-btn lk-btn-ghost lk-btn-sm">
								<?php esc_html_e( 'Curriculum', 'learnkit' ); ?>
							</a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>

</div>
