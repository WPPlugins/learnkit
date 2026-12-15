<?php
/**
 * Dashboard tab — Instructor: Assignments (list + grading entry points).
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

global $wpdb;

$user_id    = get_current_user_id();
$course_ids = class_exists( '\LearnKit\Modules\InstructorManager' )
	? \LearnKit\Modules\InstructorManager::get_instructor_courses( $user_id )
	: [];

$assignments = [];
$pending_count = 0;

if ( $course_ids ) {
	// One %d placeholder per course; newest first across all chunks.
	foreach ( \LearnKit\Core\Sql::chunks( $course_ids ) as $learnkit_chunk ) {
		$assignments = array_merge(
			$assignments,
			(array) $wpdb->get_results( $wpdb->prepare(
				"SELECT a.*, p.post_title AS course_title,
				        (SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions s WHERE s.assignment_id = a.id) AS submission_count,
				        (SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions s WHERE s.assignment_id = a.id AND s.status = 'pending') AS pending_count
				 FROM {$wpdb->prefix}learnkit_assignments a
				 LEFT JOIN {$wpdb->posts} p ON p.ID = a.course_id
				 WHERE a.course_id IN (" . implode( ', ', array_fill( 0, count( $learnkit_chunk ), '%d' ) ) . ')
				 ORDER BY a.created_at DESC',
				$learnkit_chunk
			) )
		);
	}
	usort( $assignments, static fn( $a, $b ) => strcmp( (string) $b->created_at, (string) $a->created_at ) );

	foreach ( (array) $assignments as $a ) {
		$pending_count += (int) $a->pending_count;
	}
}
?>
<div class="lk-dash-tab" id="lk-tab-instructor-assignments">
	<div class="lk-dash-hero">
		<div>
			<h2><?php esc_html_e( 'Assignments', 'learnkit' ); ?></h2>
			<p>
				<?php
				/* translators: %d pending count */
				printf( esc_html( _n( '%d submission pending review.', '%d submissions pending review.', $pending_count, 'learnkit' ) ),
					(int) $pending_count
				);
				?>
			</p>
		</div>
		<a href="<?php echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'teaching' ) ); ?>" class="lk-btn lk-btn-ghost lk-btn-sm">
			<?php esc_html_e( '← Your Courses', 'learnkit' ); ?>
		</a>
	</div>

	<?php if ( empty( $assignments ) ) : ?>
		<div class="lk-empty-state" style="padding:32px;text-align:center;border:1px dashed #d1d5db;border-radius:8px;color:#6b7280;">
			<p><?php esc_html_e( 'No assignments yet. Open a course, go to Curriculum, and click “+ Assignment” inside any section.', 'learnkit' ); ?></p>
		</div>
	<?php else : ?>
		<table class="lk-table" style="width:100%;border-collapse:collapse;font-size:13px;background:#fff;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;">
			<thead style="background:#f9fafb;">
				<tr>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Assignment', 'learnkit' ); ?></th>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Course', 'learnkit' ); ?></th>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Submissions', 'learnkit' ); ?></th>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Pending', 'learnkit' ); ?></th>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Due', 'learnkit' ); ?></th>
					<th style="text-align:left;padding:10px 12px;"><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
					<th style="padding:10px 12px;"></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $assignments as $a ) :
				$edit_url = \LearnKit\Modules\StudentDashboard::tab_url(
					'assignment-edit',
					[ 'course' => (int) $a->course_id, 'assignment' => (int) $a->id ]
				);
			?>
				<tr style="border-top:1px solid #f3f4f6;">
					<td style="padding:10px 12px;font-weight:500;"><?php echo esc_html( $a->title ); ?></td>
					<td style="padding:10px 12px;color:#6b7280;"><?php echo esc_html( $a->course_title ?: '—' ); ?></td>
					<td style="padding:10px 12px;"><?php echo (int) $a->submission_count; ?></td>
					<td style="padding:10px 12px;"><?php echo (int) $a->pending_count; ?></td>
					<td style="padding:10px 12px;color:#6b7280;"><?php echo $a->due_date ? esc_html( mysql2date( 'M j, Y', $a->due_date ) ) : '—'; ?></td>
					<td style="padding:10px 12px;">
						<span class="lk-pill lk-pill--<?php echo esc_attr( $a->status ); ?>"><?php echo esc_html( ucfirst( $a->status ) ); ?></span>
					</td>
					<td style="padding:10px 12px;text-align:right;">
						<a href="<?php echo esc_url( $edit_url ); ?>" class="lk-btn lk-btn-ghost lk-btn-sm"><?php esc_html_e( 'Manage', 'learnkit' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
