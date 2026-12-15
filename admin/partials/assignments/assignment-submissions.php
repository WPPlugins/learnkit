<?php
/**
 * Admin — Assignment Submissions & Grading view.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-assignments' );
$assignment_id = $learnkit_args['id'];
$assignment    = $assignment_id ? \LearnKit\Modules\AssignmentManager::get( $assignment_id ) : null;

if ( ! $assignment ) {
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Assignment not found.', 'learnkit' ) . '</p></div>';
	return;
}
// Only an assignment of a course the user manages.
if ( ! \LearnKit\Core\Access::can_manage_assignment( $assignment_id ) ) {
	wp_die( esc_html__( 'You cannot view these submissions.', 'learnkit' ), '', [ 'response' => 403 ] );
}

// The grade form is processed on admin_init (admin/class-admin.php), which redirects back with `graded`.

// ── Route to single grading view ────────────────────────────────────────────────
$view_sub_id = $learnkit_args['sub_id'];

// ── Filters ────────────────────────────────────────────────────────────────────
$status_filter = $learnkit_args['sub_status'];
$current_page  = max( 1, $learnkit_args['paged'] );

$learnkit_base_args = [
	'action'     => 'submissions',
	'id'         => $assignment_id,
	'sub_status' => 'all' !== $status_filter ? $status_filter : '',
];

$result      = \LearnKit\Modules\AssignmentManager::get_submissions( $assignment_id, [
	'status'   => $status_filter,
	'per_page' => 20,
	'page'     => $current_page,
] );
$submissions = $result['submissions'];
$total       = $result['total'];
$total_pages = (int) ceil( $total / 20 );

$course_title = $assignment->course_id ? get_the_title( $assignment->course_id ) : '';

// Status tab counts
global $wpdb;
$status_counts = [ 'all' => 0 ];
$raw = $wpdb->get_results( $wpdb->prepare(
	"SELECT status, COUNT(*) AS cnt FROM {$wpdb->prefix}learnkit_assignment_submissions WHERE assignment_id = %d GROUP BY status",
	$assignment_id
) );
foreach ( $raw as $r ) {
	$status_counts[ $r->status ] = (int) $r->cnt;
	$status_counts['all'] += (int) $r->cnt;
}
?>
<div class="wrap learnkit-page">

<div class="lk-page-header">
	<div>
		<nav style="font-size:13px;color:var(--lk-text-muted);margin-bottom:6px;">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-assignments' ) ); ?>"><?php esc_html_e( 'Assignments', 'learnkit' ); ?></a>
			<span>&rsaquo;</span>
			<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-assignments', [ 'action' => 'submissions', 'id' => $assignment_id ] ) ); ?>"><?php echo esc_html( $assignment->title ); ?></a>
			<span>&rsaquo;</span>
			<span><?php esc_html_e( 'Submissions', 'learnkit' ); ?></span>
		</nav>
		<h1 class="lk-page-title">
			<?php echo esc_html( $assignment->title ); ?>
			<span style="font-size:14px;font-weight:400;color:var(--lk-text-muted);margin-left:8px;"><?php esc_html_e( 'Submissions', 'learnkit' ); ?></span>
		</h1>
		<?php if ( $course_title ) : ?>
		<p class="lk-page-subtitle"><?php echo esc_html( $course_title ); ?></p>
		<?php endif; ?>
	</div>
	<div style="text-align:right;">
		<div style="font-size:24px;font-weight:700;color:var(--lk-primary);"><?php echo (int) $total; ?></div>
		<div style="font-size:12px;color:var(--lk-text-muted);"><?php esc_html_e( 'Total Submissions', 'learnkit' ); ?></div>
	</div>
</div>

<?php if ( $learnkit_args['graded'] ) : ?>
<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Grade saved.', 'learnkit' ); ?></p></div>
<?php endif; ?>

<!-- Grade single submission modal area -->
<?php if ( $view_sub_id ) :
	$sub = $wpdb->get_row( $wpdb->prepare(
		"SELECT s.*, u.display_name, u.user_email FROM {$wpdb->prefix}learnkit_assignment_submissions s
		 LEFT JOIN {$wpdb->users} u ON u.ID = s.user_id
		 WHERE s.id = %d AND s.assignment_id = %d",
		$view_sub_id,
		$assignment_id
	) );
	if ( $sub ) :
		$sub->file_urls = json_decode( $sub->file_urls, true ) ?: [];
?>
<div class="lk-card" style="margin-bottom:20px;border:2px solid var(--lk-primary);">
	<div class="lk-card-head" style="display:flex;align-items:center;justify-content:space-between;">
		<h3 style="margin:0;">
			<?php
			/* translators: %s: value */
			echo esc_html( sprintf( __( 'Grading: %s', 'learnkit' ), esc_html( $sub->display_name ) ) );
			?>
			<span style="font-size:12px;font-weight:400;color:var(--lk-text-muted);margin-left:8px;">
				<?php
				/* translators: %d: attempt number */
				echo esc_html( sprintf( __( 'Attempt #%d', 'learnkit' ), (int) $sub->attempt_number ) );
				?>
				&middot;
				<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $sub->submitted_at ) ) ); ?>
				<?php if ( 'late' === $sub->status ) : ?>
				<span style="color:#ef4444;font-weight:600;"><?php esc_html_e( 'LATE', 'learnkit' ); ?></span>
				<?php endif; ?>
			</span>
		</h3>
		<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-assignments', $learnkit_base_args ) ); ?>" class="lk-btn lk-btn-sm lk-btn-outline">
			&larr; <?php esc_html_e( 'Back to List', 'learnkit' ); ?>
		</a>
	</div>
	<div class="lk-card-body">
		<div style="display:grid;grid-template-columns:1fr 320px;gap:24px;">

			<!-- Student submission -->
			<div>
				<?php if ( $sub->note ) : ?>
				<div style="margin-bottom:16px;">
					<h4 style="margin:0 0 8px;font-size:13px;"><?php esc_html_e( 'Student Note', 'learnkit' ); ?></h4>
					<div style="background:var(--lk-bg);border:1px solid var(--lk-border);border-radius:8px;padding:14px;font-size:14px;line-height:1.65;">
						<?php echo wp_kses_post( nl2br( $sub->note ) ); ?>
					</div>
				</div>
				<?php endif; ?>
				<?php if ( $sub->file_urls ) : ?>
				<div>
					<h4 style="margin:0 0 8px;font-size:13px;"><?php esc_html_e( 'Submitted Files', 'learnkit' ); ?></h4>
					<ul style="margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:8px;">
						<?php foreach ( $sub->file_urls as $url ) :
							$fname = basename( $url );
							$ext   = strtolower( pathinfo( $fname, PATHINFO_EXTENSION ) );
							$icon  = in_array( $ext, [ 'pdf' ], true ) ? 'dashicons-pdf' : ( in_array( $ext, [ 'doc', 'docx' ], true ) ? 'dashicons-media-document' : 'dashicons-media-default' );
						?>
						<li style="display:flex;align-items:center;gap:10px;padding:10px 14px;border:1px solid var(--lk-border);border-radius:8px;background:var(--lk-bg);">
							<span class="dashicons <?php echo esc_attr( $icon ); ?>" style="color:var(--lk-primary);font-size:20px;width:20px;height:20px;"></span>
							<a href="<?php echo esc_url( $url ); ?>" target="_blank" style="flex:1;font-size:13px;word-break:break-all;"><?php echo esc_html( $fname ); ?></a>
							<a href="<?php echo esc_url( $url ); ?>" download class="lk-btn lk-btn-outline lk-btn-xs">
								<span class="dashicons dashicons-download" style="font-size:13px;width:13px;height:13px;"></span>
							</a>
						</li>
						<?php endforeach; ?>
					</ul>
				</div>
				<?php endif; ?>
				<?php if ( ! $sub->note && empty( $sub->file_urls ) ) : ?>
				<p style="color:var(--lk-text-muted);"><?php esc_html_e( 'No content submitted.', 'learnkit' ); ?></p>
				<?php endif; ?>
			</div>

			<!-- Grade form -->
			<div>
				<form method="post" style="background:var(--lk-bg);border:1px solid var(--lk-border);border-radius:10px;padding:16px;">
					<?php wp_nonce_field( 'learnkit_grade_submission', 'learnkit_grade_nonce' ); ?>
					<input type="hidden" name="lk_grade_submission" value="1">
					<input type="hidden" name="submission_id" value="<?php echo (int) $sub->id; ?>">
					<h4 style="margin:0 0 14px;font-size:14px;"><?php esc_html_e( 'Grade Submission', 'learnkit' ); ?></h4>
					<div class="lk-field" style="margin-bottom:12px;">
						<label style="font-size:12px;"><?php
							/* translators: %s: value */
							echo esc_html( sprintf( __( 'Points (out of %s)', 'learnkit' ), number_format( (float) $assignment->total_points, 0 ) ) );
							?></label>
						<input type="number" name="grade" class="lk-input" value="<?php echo esc_attr( $sub->grade ?? '' ); ?>"
						       min="0" max="<?php echo esc_attr( $assignment->total_points ); ?>" step="0.5" required>
						<span class="lk-field-hint"><?php
							/* translators: %s: value */
							echo esc_html( sprintf( __( 'Passing: %s pts', 'learnkit' ), number_format( (float) $assignment->passing_points, 0 ) ) );
							?></span>
					</div>
					<div class="lk-field" style="margin-bottom:12px;">
						<label style="font-size:12px;"><?php esc_html_e( 'Feedback for Student', 'learnkit' ); ?></label>
						<textarea name="feedback" class="lk-input" rows="4" placeholder="<?php esc_attr_e( 'Optional feedback, comments, or corrections...', 'learnkit' ); ?>"><?php echo esc_textarea( $sub->feedback ?? '' ); ?></textarea>
					</div>
					<div class="lk-field" style="margin-bottom:14px;">
						<label style="font-size:12px;"><?php esc_html_e( 'Result', 'learnkit' ); ?></label>
						<select name="grade_status" class="lk-select">
							<option value="graded"   <?php selected( $sub->status, 'graded' ); ?>><?php esc_html_e( 'Graded', 'learnkit' ); ?></option>
							<option value="rejected" <?php selected( $sub->status, 'rejected' ); ?>><?php esc_html_e( 'Rejected / Redo', 'learnkit' ); ?></option>
						</select>
					</div>
					<button type="submit" class="lk-btn lk-btn-primary" style="width:100%;justify-content:center;"><?php esc_html_e( 'Save Grade', 'learnkit' ); ?></button>
				</form>
			</div>

		</div>
	</div>
</div>
<?php endif; ?>
<?php endif; // view_sub_id ?>

<!-- Status tabs -->
<div class="lk-tabs" style="margin-bottom:16px;">
	<?php foreach ( [
		'all'      => __( 'All', 'learnkit' ),
		'pending'  => __( 'Pending', 'learnkit' ),
		'late'     => __( 'Late', 'learnkit' ),
		'graded'   => __( 'Graded', 'learnkit' ),
		'rejected' => __( 'Rejected', 'learnkit' ),
	] as $slug => $label ) :
		if ( 'all' !== $slug && empty( $status_counts[ $slug ] ) ) continue;
	?>
	<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-assignments', [ 'action' => 'submissions', 'id' => $assignment_id, 'sub_status' => $slug, 'paged' => 1 ] ) ); ?>"
	   class="lk-tab <?php echo $status_filter === $slug ? 'active' : ''; ?>">
		<?php echo esc_html( $label ); ?>
		<span class="lk-tab-count"><?php echo (int) ( $status_counts[ $slug ] ?? 0 ); ?></span>
	</a>
	<?php endforeach; ?>
</div>

<!-- Submissions table -->
<div class="lk-card">
<table class="lk-table">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Student', 'learnkit' ); ?></th>
			<th><?php esc_html_e( 'Submitted', 'learnkit' ); ?></th>
			<th><?php esc_html_e( 'Attempt', 'learnkit' ); ?></th>
			<th><?php esc_html_e( 'Files', 'learnkit' ); ?></th>
			<th><?php esc_html_e( 'Grade', 'learnkit' ); ?></th>
			<th><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
			<th><?php esc_html_e( 'Actions', 'learnkit' ); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $submissions ) ) : ?>
	<tr><td colspan="7" style="text-align:center;padding:32px;color:var(--lk-text-muted);">
		<?php esc_html_e( 'No submissions found.', 'learnkit' ); ?>
	</td></tr>
	<?php else : ?>
	<?php foreach ( $submissions as $sub ) :
		$status_map = [
			'pending'  => [ 'label' => __( 'Pending',  'learnkit' ), 'color' => '#f59e0b' ],
			'late'     => [ 'label' => __( 'Late',     'learnkit' ), 'color' => '#ef4444' ],
			'graded'   => [ 'label' => __( 'Graded',   'learnkit' ), 'color' => '#10b981' ],
			'rejected' => [ 'label' => __( 'Rejected', 'learnkit' ), 'color' => '#6b7280' ],
		];
		$s_meta   = $status_map[ $sub->status ] ?? [ 'label' => $sub->status, 'color' => '#6b7280' ];
		$file_cnt = is_array( $sub->file_urls ) ? count( $sub->file_urls ) : 0;
		$grade_str = ( $sub->grade !== null ) ? number_format( (float) $sub->grade, 1 ) . ' / ' . number_format( (float) $assignment->total_points, 0 ) : '';
	?>
	<tr>
		<td>
			<div style="display:flex;align-items:center;gap:10px;">
				<?php echo get_avatar( $sub->user_id, 28, '', '', [ 'style' => 'border-radius:50%;' ] ); ?>
				<div>
					<div style="font-weight:600;font-size:13px;"><?php echo esc_html( $sub->display_name ); ?></div>
					<div style="font-size:11px;color:var(--lk-text-muted);"><?php echo esc_html( $sub->user_email ); ?></div>
				</div>
			</div>
		</td>
		<td style="font-size:13px;"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $sub->submitted_at ) ) ); ?></td>
		<td style="text-align:center;">#<?php echo (int) $sub->attempt_number; ?></td>
		<td style="text-align:center;">
			<?php if ( $file_cnt ) : ?>
			<span title="<?php echo (int) $file_cnt; ?> file(s)"><?php echo (int) $file_cnt; ?> <span class="dashicons dashicons-media-default" style="font-size:14px;width:14px;height:14px;vertical-align:middle;"></span></span>
			<?php else : ?>
			<span style="color:var(--lk-text-muted);"><?php esc_html_e( 'None', 'learnkit' ); ?></span>
			<?php endif; ?>
		</td>
		<td>
			<?php if ( $grade_str ) : ?>
			<span style="font-weight:600;"><?php echo esc_html( $grade_str ); ?></span>
			<?php if ( (float) $sub->grade >= (float) $assignment->passing_points ) : ?>
			<span style="color:#10b981;font-size:11px;margin-left:4px;"><?php esc_html_e( 'Pass', 'learnkit' ); ?></span>
			<?php else : ?>
			<span style="color:#ef4444;font-size:11px;margin-left:4px;"><?php esc_html_e( 'Fail', 'learnkit' ); ?></span>
			<?php endif; ?>
			<?php else : ?>
			<span style="color:var(--lk-text-muted);">-</span>
			<?php endif; ?>
		</td>
		<td>
			<span style="display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:600;color:<?php echo esc_attr( $s_meta['color'] ); ?>;">
				<span style="width:7px;height:7px;border-radius:50%;background:currentColor;display:inline-block;"></span>
				<?php echo esc_html( $s_meta['label'] ); ?>
			</span>
		</td>
		<td>
			<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-assignments', array_merge( $learnkit_base_args, [ 'paged' => $current_page > 1 ? $current_page : '', 'sub_id' => $sub->id ] ) ) ); ?>" class="lk-btn lk-btn-outline lk-btn-xs">
				<?php 'graded' === $sub->status ? esc_html_e( 'Review', 'learnkit' ) : esc_html_e( 'Grade', 'learnkit' ); ?>
			</a>
		</td>
	</tr>
	<?php endforeach; ?>
	<?php endif; ?>
	</tbody>
</table>
</div>

<?php if ( $total_pages > 1 ) : ?>
<div class="lk-pagination" style="margin-top:16px;display:flex;gap:6px;">
	<?php for ( $p = 1; $p <= $total_pages; $p++ ) : ?>
	<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-assignments', array_merge( $learnkit_base_args, [ 'paged' => $p ] ) ) ); ?>"
	   class="lk-btn lk-btn-sm <?php echo $p === $current_page ? 'lk-btn-primary' : 'lk-btn-outline'; ?>"><?php echo (int) $p; ?></a>
	<?php endfor; ?>
</div>
<?php endif; ?>

</div>
