<?php
/**
 * Dashboard tab — My Students (instructor).
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$user_id = get_current_user_id();
$base    = get_permalink();
$courses = class_exists( '\LearnKit\Modules\InstructorManager' )
	? \LearnKit\Modules\InstructorManager::get_instructor_courses( $user_id )
	: [];

$learnkit_args = \LearnKit\Core\ViewRequest::args(
	[
		'course' => 'int',
		'q'      => 'text',
	],
	'dashboard-students'
);
$filter_course = (int) $learnkit_args['course'];
$search        = (string) $learnkit_args['q'];
if ( $filter_course && ! in_array( $filter_course, array_map( 'intval', $courses ), true ) ) {
	$filter_course = 0;
}

global $wpdb;
$students = [];
if ( $courses ) {
	// One %d placeholder per course; the search is optional (flag 0 switches it off).
	$like = '%' . $wpdb->esc_like( $search ) . '%';
	foreach ( \LearnKit\Core\Sql::chunks( $filter_course ? [ $filter_course ] : $courses ) as $learnkit_chunk ) {
		$students = array_merge( $students, (array) $wpdb->get_results( $wpdb->prepare( "SELECT e.user_id, e.course_id, e.enrolled_at, u.display_name, u.user_email, p.post_title AS course_title FROM {$wpdb->prefix}learnkit_enrollments e JOIN {$wpdb->users} u ON u.ID = e.user_id JOIN {$wpdb->posts} p ON p.ID = e.course_id WHERE e.course_id IN (" . implode( ', ', array_fill( 0, count( $learnkit_chunk ), '%d' ) ) . ") AND e.status = 'active' AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s ) ORDER BY e.enrolled_at DESC LIMIT 200", array_merge( $learnkit_chunk, [ '' !== $search ? 1 : 0, $like, $like ] ) ) ) );
	}
	// The newest 200 across all chunks.
	usort( $students, static fn( $a, $b ) => strcmp( (string) $b->enrolled_at, (string) $a->enrolled_at ) );
	$students = array_slice( $students, 0, 200 );
}

$progress_for = function ( $uid, $cid ) {
	if ( class_exists( '\LearnKit\Modules\ProgressTracker' ) ) {
		return (float) \LearnKit\Modules\ProgressTracker::get_course_progress( $uid, $cid );
	}
	return 0.0;
};
?>
<div class="lk-dash-tab" id="lk-tab-students">

	<div class="lk-dash-tab-header">
		<h2><?php esc_html_e( 'My Students', 'learnkit' ); ?></h2>
		<span class="lk-dash-count"><?php echo (int) count( $students ); ?></span>
	</div>

	<?php echo wp_kses_post( \LearnKit\Core\ViewRequest::notice( 'dashboard-students' ) ); ?>

	<form method="get" action="<?php echo esc_url( $base ); ?>" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px;">
		<?php echo wp_kses( \LearnKit\Core\ViewRequest::form_fields( 'dashboard-students', [ 'learnkit_tab' => 'students' ] ), [ 'input' => [ 'type' => [], 'name' => [], 'value' => [] ] ] ); ?>
		<select name="course" style="padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			<option value="0"><?php esc_html_e( 'All Courses', 'learnkit' ); ?></option>
			<?php foreach ( $courses as $cid ) : ?>
				<option value="<?php echo (int) $cid; ?>" <?php selected( $filter_course, (int) $cid ); ?>>
					<?php echo esc_html( get_the_title( (int) $cid ) ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<input type="search" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search name or email…', 'learnkit' ); ?>" style="flex:1;min-width:200px;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
		<button type="submit" class="lk-btn lk-btn-primary lk-btn-sm"><?php esc_html_e( 'Filter', 'learnkit' ); ?></button>
		<?php if ( $filter_course || $search ) : ?>
			<a class="lk-btn lk-btn-ghost lk-btn-sm" href="<?php echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'students' ) ); ?>"><?php esc_html_e( 'Clear', 'learnkit' ); ?></a>
		<?php endif; ?>
	</form>

	<?php if ( empty( $students ) ) : ?>
		<div class="lk-dash-empty">
			<span class="dashicons dashicons-groups"></span>
			<p><?php esc_html_e( 'No students match.', 'learnkit' ); ?></p>
		</div>
	<?php else : ?>
		<div class="lk-dash-table-wrap">
			<table class="lk-dash-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Student', 'learnkit' ); ?></th>
						<th><?php esc_html_e( 'Course', 'learnkit' ); ?></th>
						<th><?php esc_html_e( 'Progress', 'learnkit' ); ?></th>
						<th><?php esc_html_e( 'Enrolled', 'learnkit' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $students as $s ) :
					$progress = $progress_for( (int) $s->user_id, (int) $s->course_id );
				?>
					<tr>
						<td>
							<div class="lk-dash-student-cell">
								<img src="<?php echo esc_url( get_avatar_url( $s->user_id, [ 'size' => 32 ] ) ); ?>" alt="">
								<div>
									<strong><?php echo esc_html( $s->display_name ); ?></strong>
									<span><?php echo esc_html( $s->user_email ); ?></span>
								</div>
							</div>
						</td>
						<td><?php echo esc_html( $s->course_title ); ?></td>
						<td>
							<div style="display:flex;align-items:center;gap:8px;min-width:140px;">
								<div style="flex:1;height:6px;background:#f3f4f6;border-radius:3px;overflow:hidden;">
									<div style="height:100%;width:<?php echo esc_attr( $progress ); ?>%;background:#2563eb;"></div>
								</div>
								<span style="font-size:12px;color:#6b7280;min-width:36px;text-align:right;"><?php echo esc_html( number_format( $progress, 0 ) ); ?>%</span>
							</div>
						</td>
						<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $s->enrolled_at ) ) ); ?></td>
						<td style="text-align:right;">
							<a href="mailto:<?php echo esc_attr( $s->user_email ); ?>" class="lk-btn lk-btn-ghost lk-btn-sm" title="<?php esc_attr_e( 'Email student', 'learnkit' ); ?>">
								<span class="dashicons dashicons-email-alt"></span>
							</a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>

</div>
