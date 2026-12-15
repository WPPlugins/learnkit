<?php
/**
 * Admin — Course Progress Report page.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

global $wpdb;

$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-courses' );
$course_id     = (int) $learnkit_args['course_id'];
$course    = $course_id ? get_post( $course_id ) : null;

if ( ! $course || 'learnkit_course' !== $course->post_type ) {
	wp_die( esc_html__( 'Course not found.', 'learnkit' ) );
}
// Only for a course the user manages (author, co-instructor, LMS manager).
if ( ! \LearnKit\Core\Access::can_manage_course( (int) $course_id ) ) {
	wp_die( esc_html__( 'You cannot view this course report.', 'learnkit' ), '', [ 'response' => 403 ] );
}

$back_url = admin_url( 'admin.php?page=learnkit-courses' );
$edit_url = \LearnKit\Admin\Screens::url( 'learnkit-courses', [ 'action' => 'edit', 'course_id' => $course_id ] );

// ── Fetch enrollments for this course ──────────────────────────────────────
$rows = $wpdb->get_results( $wpdb->prepare(
	"SELECT e.user_id, e.status, e.enrolled_at, e.completed_at, u.display_name, u.user_email
	 FROM {$wpdb->prefix}learnkit_enrollments e
	 JOIN {$wpdb->users} u ON u.ID = e.user_id
	 WHERE e.course_id = %d
	 ORDER BY e.enrolled_at DESC",
	$course_id
) );

$students = [];
foreach ( $rows as $r ) {
	$progress = class_exists( '\LearnKit\Modules\ProgressTracker' )
		? (float) \LearnKit\Modules\ProgressTracker::get_course_progress( $r->user_id, $course_id )
		: 0.0;
	$last_active = null;
	if ( class_exists( '\LearnKit\Modules\ProgressTracker' ) ) {
		$last_active = $wpdb->get_var( $wpdb->prepare(
			"SELECT MAX(completed_at) FROM {$wpdb->prefix}learnkit_progress WHERE user_id = %d AND course_id = %d",
			$r->user_id, $course_id
		) );
	}
	$r->progress_percent = $progress;
	$r->last_active      = $last_active;
	$students[]          = $r;
}

$total_students  = count( $students );
$sum_progress    = 0;
$completed_count = 0;
foreach ( $students as $s ) {
	$sum_progress += (float) $s->progress_percent;
	if ( (float) $s->progress_percent >= 100 ) $completed_count++;
}
$avg_progress = $total_students > 0 ? round( $sum_progress / $total_students, 1 ) : 0;

$buckets = [ '0–24%' => 0, '25–49%' => 0, '50–74%' => 0, '75–99%' => 0, '100%' => 0 ];
foreach ( $students as $s ) {
	$p = (float) $s->progress_percent;
	if ( $p >= 100 )     { $buckets['100%']++;   }
	elseif ( $p >= 75 )  { $buckets['75–99%']++; }
	elseif ( $p >= 50 )  { $buckets['50–74%']++; }
	elseif ( $p >= 25 )  { $buckets['25–49%']++; }
	else                 { $buckets['0–24%']++;   }
}
$not_started = $buckets['0–24%'];
?>
<div class="wrap learnkit-page">

	<div class="lk-main-card">

		<div class="lk-card-page-header">
			<div class="lk-card-page-header-main">
				<h1 class="lk-page-title">
					<?php esc_html_e( 'Course Progress', 'learnkit' ); ?>
					<span style="font-size:14px;font-weight:400;color:var(--lk-text-muted);margin-left:8px;"><?php echo esc_html( $course->post_title ); ?></span>
				</h1>
				<div class="lk-page-actions">
					<a href="<?php echo esc_url( $edit_url ); ?>" class="lk-btn"><?php esc_html_e( 'Edit Course', 'learnkit' ); ?></a>
					<a href="<?php echo esc_url( $back_url ); ?>" class="lk-btn"><?php esc_html_e( 'Back to Courses', 'learnkit' ); ?></a>
				</div>
			</div>
		</div>

		<!-- Summary Stats -->
		<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:0;border-bottom:1px solid var(--lk-border);">
			<?php
			$stats = [
				[ 'label' => __( 'Total Students', 'learnkit' ), 'value' => $total_students,          'icon' => 'dashicons-groups',       'color' => '#6c5ce7' ],
				[ 'label' => __( 'Avg. Progress',   'learnkit' ), 'value' => $avg_progress . '%',     'icon' => 'dashicons-chart-line',    'color' => '#0ea5e9' ],
				[ 'label' => __( 'Completed',        'learnkit' ), 'value' => $completed_count,        'icon' => 'dashicons-yes-alt',       'color' => '#10b981' ],
				[ 'label' => __( 'Not Started',      'learnkit' ), 'value' => $not_started,            'icon' => 'dashicons-clock',         'color' => '#f59e0b' ],
			];
			foreach ( $stats as $i => $stat ) :
				$border = $i < count( $stats ) - 1 ? 'border-right:1px solid var(--lk-border);' : '';
			?>
			<div style="padding:20px 24px;<?php echo esc_attr( $border ); ?>">
				<div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
					<span class="dashicons <?php echo esc_attr( $stat['icon'] ); ?>" style="color:<?php echo esc_attr( $stat['color'] ); ?>;font-size:20px;"></span>
					<span style="font-size:12px;color:var(--lk-text-muted);text-transform:uppercase;letter-spacing:.04em;"><?php echo esc_html( $stat['label'] ); ?></span>
				</div>
				<div style="font-size:28px;font-weight:700;color:var(--lk-text);"><?php echo esc_html( $stat['value'] ); ?></div>
			</div>
			<?php endforeach; ?>
		</div>

		<!-- Progress Distribution -->
		<?php if ( $total_students > 0 ) : ?>
		<div style="padding:20px 24px;border-bottom:1px solid var(--lk-border);">
			<h3 style="margin:0 0 12px;font-size:14px;font-weight:600;"><?php esc_html_e( 'Progress Distribution', 'learnkit' ); ?></h3>
			<div style="display:flex;height:28px;border-radius:6px;overflow:hidden;gap:2px;">
				<?php
				$colors = [ '0–24%' => '#f87171', '25–49%' => '#fb923c', '50–74%' => '#facc15', '75–99%' => '#34d399', '100%' => '#6c5ce7' ];
				foreach ( $buckets as $label => $count ) :
					$pct = $total_students > 0 ? round( $count / $total_students * 100 ) : 0;
					if ( $pct < 1 ) continue;
				?>
				<div title="<?php echo esc_attr( $label . ': ' . $count ); ?>"
				     style="flex:<?php echo (int) $pct; ?>;background:<?php echo esc_attr( $colors[ $label ] ); ?>;display:flex;align-items:center;justify-content:center;">
					<?php if ( $pct >= 10 ) : ?>
					<span style="font-size:11px;font-weight:600;color:#fff;"><?php echo (int) $count; ?></span>
					<?php endif; ?>
				</div>
				<?php endforeach; ?>
			</div>
			<div style="display:flex;gap:16px;margin-top:8px;flex-wrap:wrap;">
				<?php foreach ( $colors as $label => $color ) : if ( ! isset( $buckets[ $label ] ) ) continue; ?>
				<div style="display:flex;align-items:center;gap:5px;font-size:12px;color:var(--lk-text-muted);">
					<span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:<?php echo esc_attr( $color ); ?>;"></span>
					<?php echo esc_html( $label ); ?> (<?php echo (int) $buckets[ $label ]; ?>)
				</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php endif; ?>

		<div class="lk-card-toolbar">
			<span style="font-size:13px;font-weight:600;"><?php esc_html_e( 'Student Progress', 'learnkit' ); ?></span>
		</div>

		<table class="lk-data-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Student', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Progress', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Enrolled', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Last Active', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( $students ) : foreach ( $students as $s ) :
				$user = get_userdata( $s->user_id );
				if ( ! $user ) continue;
				$progress    = round( (float) $s->progress_percent );
				$avatar      = get_avatar_url( $user->ID, [ 'size' => 32 ] );
				$enrolled    = $s->enrolled_at ? date_i18n( get_option( 'date_format' ), strtotime( $s->enrolled_at ) ) : '—';
				$last_active = $s->last_active ? date_i18n( get_option( 'date_format' ), strtotime( $s->last_active ) ) : '—';

				if ( $progress >= 100 ) {
					$status_label = __( 'Completed', 'learnkit' );
					$status_cls   = 'lk-status-pill--published';
				} elseif ( $progress > 0 ) {
					$status_label = __( 'In Progress', 'learnkit' );
					$status_cls   = 'lk-status-pill--draft';
				} else {
					$status_label = __( 'Not Started', 'learnkit' );
					$status_cls   = 'lk-status-pill--private';
				}
			?>
				<tr>
					<td>
						<div style="display:flex;align-items:center;gap:8px;">
							<img src="<?php echo esc_url( $avatar ); ?>" alt="" style="width:32px;height:32px;border-radius:50%;object-fit:cover;">
							<div>
								<div class="lk-cell-title" style="font-size:13px;"><?php echo esc_html( $user->display_name ); ?></div>
								<div class="lk-cell-meta"><?php echo esc_html( $user->user_email ); ?></div>
							</div>
						</div>
					</td>
					<td style="min-width:160px;">
						<div style="display:flex;align-items:center;gap:8px;">
							<div style="flex:1;background:#e5e7eb;border-radius:4px;height:6px;overflow:hidden;">
								<div style="width:<?php echo (int) $progress; ?>%;background:var(--lk-primary);height:100%;border-radius:4px;"></div>
							</div>
							<span style="font-size:12px;font-weight:600;color:var(--lk-text);min-width:36px;text-align:right;"><?php echo (int) $progress; ?>%</span>
						</div>
					</td>
					<td style="font-size:13px;color:var(--lk-text-muted);"><?php echo esc_html( $enrolled ); ?></td>
					<td style="font-size:13px;color:var(--lk-text-muted);"><?php echo esc_html( $last_active ); ?></td>
					<td><span class="lk-status-pill <?php echo esc_attr( $status_cls ); ?>"><?php echo esc_html( $status_label ); ?></span></td>
				</tr>
			<?php endforeach; else : ?>
				<tr class="lk-empty-table"><td colspan="5">
					<div class="lk-empty-state">
						<span class="dashicons dashicons-chart-bar"></span>
						<h3><?php esc_html_e( 'No Enrollments Yet', 'learnkit' ); ?></h3>
						<p><?php esc_html_e( 'Progress data will appear once students enroll in this course.', 'learnkit' ); ?></p>
					</div>
				</td></tr>
			<?php endif; ?>
			</tbody>
		</table>

		<div class="lk-table-footer">
			<span><?php
			/* translators: %d: number of students */
			$learnkit_students_label = _n( '%d student', '%d students', $total_students, 'learnkit' );
			printf( esc_html( $learnkit_students_label ), (int) $total_students );
			?></span>
		</div>

	</div>
</div>
