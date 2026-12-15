<?php
/**
 * Admin — Submitted Assignments page.
 *
 * Lists all assignment submissions with Assignment Info, Student, Course,
 * Files, Grade, Status, and Action columns. Mirrors the Quiz Attempts layout.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'learnkit_grade_assignments' ) && ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'Insufficient permissions.', 'learnkit' ) );
}

global $wpdb;

// ── Filters ────────────────────────────────────────────────────────────────────
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-submitted-assignments' );
$search        = $learnkit_args['s'];
$status_f      = $learnkit_args['status'];
$assignment_f  = $learnkit_args['assignment_id'];
$course_f      = $learnkit_args['course_id'];
$paged         = max( 1, $learnkit_args['paged'] );
$per_page      = $learnkit_args['per_page'];
$per_page      = in_array( $per_page, [ 10, 25, 50, 100 ], true ) ? $per_page : 10;
$offset        = ( $paged - 1 ) * $per_page;

// Current filters, carried into tab, pagination, per-page and export links.
$learnkit_filters  = [
	's'             => $search,
	'status'        => $status_f,
	'assignment_id' => $assignment_f,
	'course_id'     => $course_f,
	'per_page'      => 10 !== $per_page ? $per_page : '',
];
$learnkit_page_url = static function ( $n ) use ( $learnkit_filters ) {
	return \LearnKit\Admin\Screens::url( 'learnkit-submitted-assignments', array_merge( $learnkit_filters, [ 'paged' => $n ] ) );
};

// Instructors see the submissions to the assignments of the courses they manage and to their own
// unattached assignments, nothing else (also when they manage no course). LMS managers: null = all.
$learnkit_scope = \LearnKit\Modules\AssignmentManager::scope_for();

// Optional filters are written as "( %d = 0 OR column = … )": a 0 switches a filter off.
$like                = '%' . $wpdb->esc_like( (string) $search ) . '%';
$learnkit_sql_values = [ $status_f ? 1 : 0, (string) $status_f, (int) $assignment_f, (int) $assignment_f, (int) $course_f, (int) $course_f, $search ? 1 : 0, $like, $like, $like ];
$learnkit_limit      = 'csv' === $learnkit_args['export'] ? [ 9999, 0 ] : [ $per_page, $offset ]; // The CSV export fetches up to 9999 rows from the start.

if ( null === $learnkit_scope ) {
	$total       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions s LEFT JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id LEFT JOIN {$wpdb->users} u ON u.ID = s.user_id WHERE ( %d = 0 OR s.status = %s ) AND ( %d = 0 OR s.assignment_id = %d ) AND ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_login LIKE %s OR a.title LIKE %s )", $learnkit_sql_values[0], $learnkit_sql_values[1], $learnkit_sql_values[2], $learnkit_sql_values[3], $learnkit_sql_values[4], $learnkit_sql_values[5], $learnkit_sql_values[6], $learnkit_sql_values[7], $learnkit_sql_values[8], $learnkit_sql_values[9] ) );
	$submissions = $wpdb->get_results( $wpdb->prepare( "
		SELECT
			s.id            AS submission_id,
			s.assignment_id,
			s.user_id,
			s.file_urls,
			s.note,
			s.submitted_at,
			s.grade,
			s.feedback,
			s.status,
			s.graded_by,
			s.graded_at,
			s.attempt_number,
			a.title         AS assignment_title,
			a.total_points,
			a.passing_points,
			a.course_id,
			a.due_date,
			cp.post_title   AS course_title,
			u.display_name  AS student_name,
			u.user_login    AS student_login,
			u.user_email    AS student_email
		FROM {$wpdb->prefix}learnkit_assignment_submissions s
		LEFT JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id
		LEFT JOIN {$wpdb->users} u ON u.ID = s.user_id
		LEFT JOIN {$wpdb->posts} cp ON cp.ID = a.course_id
		WHERE ( %d = 0 OR s.status = %s ) AND ( %d = 0 OR s.assignment_id = %d ) AND ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_login LIKE %s OR a.title LIKE %s )
		ORDER BY s.submitted_at DESC
		LIMIT %d OFFSET %d
	", $learnkit_sql_values[0], $learnkit_sql_values[1], $learnkit_sql_values[2], $learnkit_sql_values[3], $learnkit_sql_values[4], $learnkit_sql_values[5], $learnkit_sql_values[6], $learnkit_sql_values[7], $learnkit_sql_values[8], $learnkit_sql_values[9], $learnkit_limit[0], $learnkit_limit[1] ) );
} elseif ( $learnkit_scope['courses'] ) {
	$learnkit_in = array_merge( $learnkit_scope['courses'], [ $learnkit_scope['owner'] ] );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- staff list count, read live.
	$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions s LEFT JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id LEFT JOIN {$wpdb->users} u ON u.ID = s.user_id WHERE ( %d = 0 OR s.status = %s ) AND ( %d = 0 OR s.assignment_id = %d ) AND ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_login LIKE %s OR a.title LIKE %s ) AND ( a.course_id IN (" . implode( ', ', array_fill( 0, count( $learnkit_scope['courses'] ), '%d' ) ) . ') OR ( a.course_id = 0 AND a.created_by = %d ) )', array_merge( $learnkit_sql_values, $learnkit_in ) ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- staff list, read live.
	$submissions = $wpdb->get_results( $wpdb->prepare( "SELECT s.id AS submission_id, s.assignment_id, s.user_id, s.file_urls, s.note, s.submitted_at, s.grade, s.feedback, s.status, s.graded_by, s.graded_at, s.attempt_number, a.title AS assignment_title, a.total_points, a.passing_points, a.course_id, a.due_date, cp.post_title AS course_title, u.display_name AS student_name, u.user_login AS student_login, u.user_email AS student_email FROM {$wpdb->prefix}learnkit_assignment_submissions s LEFT JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id LEFT JOIN {$wpdb->users} u ON u.ID = s.user_id LEFT JOIN {$wpdb->posts} cp ON cp.ID = a.course_id WHERE ( %d = 0 OR s.status = %s ) AND ( %d = 0 OR s.assignment_id = %d ) AND ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_login LIKE %s OR a.title LIKE %s ) AND ( a.course_id IN (" . implode( ', ', array_fill( 0, count( $learnkit_scope['courses'] ), '%d' ) ) . ') OR ( a.course_id = 0 AND a.created_by = %d ) ) ORDER BY s.submitted_at DESC LIMIT %d OFFSET %d', array_merge( $learnkit_sql_values, $learnkit_in, $learnkit_limit ) ) );
} else {
	// No managed course: submissions to the user's own unattached assignments only.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- staff list count, read live.
	$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions s LEFT JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id LEFT JOIN {$wpdb->users} u ON u.ID = s.user_id WHERE ( %d = 0 OR s.status = %s ) AND ( %d = 0 OR s.assignment_id = %d ) AND ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_login LIKE %s OR a.title LIKE %s ) AND a.course_id = 0 AND a.created_by = %d", $learnkit_sql_values[0], $learnkit_sql_values[1], $learnkit_sql_values[2], $learnkit_sql_values[3], $learnkit_sql_values[4], $learnkit_sql_values[5], $learnkit_sql_values[6], $learnkit_sql_values[7], $learnkit_sql_values[8], $learnkit_sql_values[9], $learnkit_scope['owner'] ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- staff list, read live.
	$submissions = $wpdb->get_results( $wpdb->prepare( "SELECT s.id AS submission_id, s.assignment_id, s.user_id, s.file_urls, s.note, s.submitted_at, s.grade, s.feedback, s.status, s.graded_by, s.graded_at, s.attempt_number, a.title AS assignment_title, a.total_points, a.passing_points, a.course_id, a.due_date, cp.post_title AS course_title, u.display_name AS student_name, u.user_login AS student_login, u.user_email AS student_email FROM {$wpdb->prefix}learnkit_assignment_submissions s LEFT JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id LEFT JOIN {$wpdb->users} u ON u.ID = s.user_id LEFT JOIN {$wpdb->posts} cp ON cp.ID = a.course_id WHERE ( %d = 0 OR s.status = %s ) AND ( %d = 0 OR s.assignment_id = %d ) AND ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_login LIKE %s OR a.title LIKE %s ) AND a.course_id = 0 AND a.created_by = %d ORDER BY s.submitted_at DESC LIMIT %d OFFSET %d", $learnkit_sql_values[0], $learnkit_sql_values[1], $learnkit_sql_values[2], $learnkit_sql_values[3], $learnkit_sql_values[4], $learnkit_sql_values[5], $learnkit_sql_values[6], $learnkit_sql_values[7], $learnkit_sql_values[8], $learnkit_sql_values[9], $learnkit_scope['owner'], $learnkit_limit[0], $learnkit_limit[1] ) );
}

$num_pages     = $total > 0 ? (int) ceil( $total / $per_page ) : 1;
$is_csv_export = 'csv' === $learnkit_args['export'];

// Status counts and the assignment filter (the same scope).
$s_counts        = \LearnKit\Modules\AssignmentManager::submission_status_counts( $learnkit_scope );
$all_assignments = \LearnKit\Modules\AssignmentManager::assignment_options( $learnkit_scope );

// All courses for the filter dropdown (an instructor's own courses only; none when they manage none).
$all_courses = ( null === $learnkit_scope || $learnkit_scope['courses'] ) ? get_posts( [
	'post_type'      => 'learnkit_course',
	'post__in'       => null === $learnkit_scope ? [] : $learnkit_scope['courses'],
	'posts_per_page' => -1,
	'post_status'    => 'publish',
	'orderby'        => 'title',
	'order'          => 'ASC',
	'fields'         => 'ids',
] ) : [];

// Status pill map
$status_map = [
	'pending'  => [ 'label' => __( 'Pending',  'learnkit' ), 'cls' => 'lk-result-pending' ],
	'graded'   => [ 'label' => __( 'Graded',   'learnkit' ), 'cls' => 'lk-result-passed'  ],
	'returned' => [ 'label' => __( 'Returned', 'learnkit' ), 'cls' => 'lk-result-failed'  ],
];

// ── CSV Export ─────────────────────────────────────────────────────────────────
if ( $is_csv_export ) {
	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="submitted-assignments-' . gmdate( 'Y-m-d' ) . '.csv"' );
	echo "\xEF\xBB\xBF"; // UTF-8 BOM
	$csv_rows = $submissions;
	echo "ID,Assignment,Course,Student,Student Email,Grade,Total Points,Status,Submitted,Attempt\n";
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file download (text/csv), not HTML; text fields have their quotes doubled.
	foreach ( $csv_rows as $row ) {
		printf( "%d,\"%s\",\"%s\",\"%s\",\"%s\",%.1f,%.1f,%s,%s,%d\n",
			$row->submission_id,
			str_replace( '"', '""', $row->assignment_title ?? '' ),
			str_replace( '"', '""', $row->course_title ?? '' ),
			str_replace( '"', '""', $row->student_name ),
			str_replace( '"', '""', $row->student_email ),
			(float) $row->grade,
			(float) $row->total_points,
			$row->status,
			$row->submitted_at,
			(int) $row->attempt_number
		);
	}
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}
?>
<div class="wrap learnkit-page">
<div class="lk-main-card">

	<!-- Header -->
	<div class="lk-card-page-header">
		<div class="lk-card-page-header-main">
			<h1 class="lk-page-title"><?php esc_html_e( 'Submitted Assignments', 'learnkit' ); ?></h1>
			<div class="lk-page-actions">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-assignments' ) ); ?>" class="lk-btn lk-btn-outline">
					<?php esc_html_e( 'View / Add Assignment', 'learnkit' ); ?>
				</a>
			</div>
		</div>
	</div>

	<?php echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-submitted-assignments' ) ); ?>

	<!-- Status tabs -->
	<div class="lk-status-tabs" style="padding:0 24px;border-bottom:1px solid #f1f5f9;display:flex;gap:0;">
		<?php
		$tab_labels = [
			''         => __( 'All',      'learnkit' ),
			'pending'  => __( 'Pending',  'learnkit' ),
			'graded'   => __( 'Graded',   'learnkit' ),
			'returned' => __( 'Returned', 'learnkit' ),
		];
		foreach ( $tab_labels as $tab_key => $tab_label ) :
			$active = ( $status_f === $tab_key );
			$url    = \LearnKit\Admin\Screens::url( 'learnkit-submitted-assignments', array_merge( $learnkit_filters, [ 'status' => $tab_key, 'paged' => $tab_key ? 1 : '' ] ) );
		?>
		<a href="<?php echo esc_url( $url ); ?>"
		   style="padding:10px 16px;font-size:13px;font-weight:<?php echo $active ? '700' : '500'; ?>;color:<?php echo $active ? '#6c5ce7' : '#374151'; ?>;text-decoration:none;border-bottom:2px solid <?php echo $active ? '#6c5ce7' : 'transparent'; ?>;margin-bottom:-1px;display:inline-flex;align-items:center;gap:6px;">
			<?php echo esc_html( $tab_label ); ?>
			<span style="background:#f3f4f6;color:#6b7280;font-size:11px;font-weight:600;padding:1px 7px;border-radius:20px;">
				<?php echo (int) ( $s_counts[ $tab_key ] ?? 0 ); ?>
			</span>
		</a>
		<?php endforeach; ?>
	</div>

	<!-- Toolbar -->
	<div class="lk-card-toolbar" style="justify-content:space-between;">
		<div class="lk-toolbar-left" style="display:flex;gap:8px;align-items:center;">
			<!-- Assignment filter -->
			<select id="lk-assignment-filter" onchange="learnkitFilterSubmit()"
			        style="font-size:13px;padding:6px 10px;border:1px solid #e5e7eb;border-radius:6px;background:#fff;">
				<option value=""><?php esc_html_e( 'All Assignments', 'learnkit' ); ?></option>
				<?php foreach ( $all_assignments as $asgn ) : ?>
				<option value="<?php echo (int) $asgn->id; ?>" <?php selected( $assignment_f, $asgn->id ); ?>>
					<?php echo esc_html( wp_trim_words( $asgn->title, 6, '…' ) ); ?>
				</option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="lk-toolbar-right" style="gap:8px;">
			<div class="lk-search-box">
				<span class="dashicons dashicons-search"></span>
				<input type="search" id="lk-submission-search" value="<?php echo esc_attr( $search ); ?>"
				       placeholder="<?php esc_attr_e( 'Search student or assignment…', 'learnkit' ); ?>">
			</div>
			<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-submitted-assignments', array_merge( $learnkit_filters, [ 'export' => 'csv' ] ) ) ); ?>" class="lk-btn lk-btn-outline">
				<span class="dashicons dashicons-download" style="font-size:15px;width:15px;height:15px;margin-right:4px;vertical-align:middle;"></span>
				<?php esc_html_e( 'Export', 'learnkit' ); ?>
			</a>
			<button type="button" class="lk-columns-btn">
				<span class="dashicons dashicons-menu-alt3"></span>
				<?php esc_html_e( 'Columns', 'learnkit' ); ?>
			</button>
		</div>
	</div>

	<!-- Table -->
	<table class="lk-data-table lk-submissions-table">
		<thead>
			<tr>
				<th><input type="checkbox" id="lk-select-all"></th>
				<th><?php esc_html_e( 'Assignment Info', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Student', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Course', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Files', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Grade', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Action', 'learnkit' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( $submissions ) : foreach ( $submissions as $sub ) :
			$files       = $sub->file_urls ? json_decode( $sub->file_urls, true ) : [];
			$files       = is_array( $files ) ? $files : [];
			$file_count  = count( $files );
			$status_info = $status_map[ $sub->status ] ?? $status_map['pending'];
			$date_label  = $sub->submitted_at ? wp_date( 'Y-m-d', strtotime( $sub->submitted_at ) ) : '—';
			$total_pts   = (float) ( $sub->total_points  ?? 100 );
			$grade_val   = $sub->grade !== null ? (float) $sub->grade : null;

			// Late submission flag
			$is_late = $sub->due_date && $sub->submitted_at && ( strtotime( $sub->submitted_at ) > strtotime( $sub->due_date ) );
		?>
		<tr>
			<td><input type="checkbox" class="lk-row-check" value="<?php echo (int) $sub->submission_id; ?>"></td>
			<td>
				<div style="font-size:11px;color:var(--lk-text-muted,#6b7280);margin-bottom:3px;">
					<?php echo esc_html( $date_label ); ?>
					<?php if ( $is_late ) : ?>
					<span style="background:#fef9c3;color:#854d0e;font-size:10px;font-weight:700;padding:1px 5px;border-radius:10px;margin-left:4px;">
						<?php esc_html_e( 'LATE', 'learnkit' ); ?>
					</span>
					<?php endif; ?>
					<?php if ( (int) $sub->attempt_number > 1 ) : ?>
					<span style="background:#ede9fe;color:#6c5ce7;font-size:10px;font-weight:700;padding:1px 5px;border-radius:10px;margin-left:4px;">
						<?php
						/* translators: %d: attempt number */
						echo esc_html( sprintf( __( 'Attempt #%d', 'learnkit' ), (int) $sub->attempt_number ) );
						?>
					</span>
					<?php endif; ?>
				</div>
				<div class="lk-cell-title">
					<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-assignments', [ 'action' => 'submissions', 'id' => $sub->assignment_id ] ) ); ?>">
						<?php echo esc_html( wp_trim_words( $sub->assignment_title ?? __( '(no title)', 'learnkit' ), 6, '…' ) ); ?>
					</a>
				</div>
				<?php if ( $sub->note ) : ?>
				<div style="font-size:11px;color:#6b7280;margin-top:3px;font-style:italic;">
					<?php echo esc_html( wp_trim_words( $sub->note, 8, '…' ) ); ?>
				</div>
				<?php endif; ?>
			</td>
			<td>
				<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-students', [ 'action' => 'view', 'student_id' => $sub->user_id ] ) ); ?>"
				   style="font-weight:600;font-size:13px;color:var(--lk-primary,#6c5ce7);text-decoration:none;display:block;margin-bottom:2px;">
					<?php echo esc_html( $sub->student_name ); ?>
				</a>
				<div style="font-size:12px;color:var(--lk-text-muted,#6b7280);">
					<?php echo esc_html( $sub->student_email ); ?>
				</div>
			</td>
			<td>
				<?php if ( $sub->course_title ) : ?>
				<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-courses', [ 'action' => 'edit', 'course_id' => $sub->course_id ] ) ); ?>"
				   style="color:var(--lk-primary,#6c5ce7);font-size:13px;text-decoration:none;">
					<?php echo esc_html( $sub->course_title ); ?>
				</a>
				<?php else : ?>
				<span style="color:#b5b5c3">—</span>
				<?php endif; ?>
			</td>
			<td style="font-size:12px;">
				<?php if ( $file_count ) : ?>
				<div style="display:flex;flex-direction:column;gap:4px;">
					<?php foreach ( array_slice( $files, 0, 3 ) as $i => $url ) :
						$filename = basename( wp_parse_url( $url, PHP_URL_PATH ) );
						$ext      = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
						$ext_icons = [ 'pdf' => '📄', 'doc' => '📝', 'docx' => '📝', 'zip' => '🗜', 'png' => '🖼', 'jpg' => '🖼', 'jpeg' => '🖼' ];
						$icon = $ext_icons[ $ext ] ?? '📎';
					?>
					<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"
					   style="color:var(--lk-primary,#6c5ce7);text-decoration:none;display:flex;align-items:center;gap:4px;font-size:12px;max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"
					   title="<?php echo esc_attr( $filename ); ?>">
						<span><?php echo esc_html( $icon ); ?></span>
						<?php echo esc_html( $filename ); ?>
					</a>
					<?php endforeach; ?>
					<?php if ( $file_count > 3 ) : ?>
					<span style="color:#6b7280;font-size:11px;">
						<?php
						/* translators: %d: count */
						echo esc_html( sprintf( __( '+%d more', 'learnkit' ), $file_count - 3 ) );
						?>
					</span>
					<?php endif; ?>
				</div>
				<?php else : ?>
				<span style="color:#b5b5c3">—</span>
				<?php endif; ?>
			</td>
			<td style="font-size:12px;line-height:1.7;">
				<?php if ( $grade_val !== null ) : ?>
				<div style="font-weight:700;font-size:15px;color:<?php echo $grade_val >= (float) $sub->passing_points ? 'var(--lk-success,#00b894)' : 'var(--lk-danger,#e74c3c)'; ?>;">
					<?php echo esc_html( number_format_i18n( $grade_val, 1 ) ); ?>
				</div>
				<div style="color:#9ca3af;">
					<?php
					/* translators: %s: value */
					echo esc_html( sprintf( __( '/ %s pts', 'learnkit' ), esc_html( number_format_i18n( $total_pts, 0 ) ) ) );
					?>
				</div>
				<?php if ( $total_pts > 0 ) : ?>
				<div style="color:#6b7280;font-size:11px;">
					<?php echo esc_html( number_format_i18n( ( $grade_val / $total_pts ) * 100, 1 ) ); ?>%
				</div>
				<?php endif; ?>
				<?php else : ?>
				<span style="color:#b5b5c3">—</span>
				<?php endif; ?>
			</td>
			<td>
				<span class="lk-result-pill <?php echo esc_attr( $status_info['cls'] ); ?>">
					<?php echo esc_html( $status_info['label'] ); ?>
				</span>
			</td>
			<td>
				<div class="lk-dots-wrap">
					<button type="button" class="lk-dots-btn" aria-label="<?php esc_attr_e( 'Actions', 'learnkit' ); ?>">•••</button>
					<div class="lk-dots-menu">
						<?php $learnkit_view_sub_url = \LearnKit\Admin\Screens::url( 'learnkit-assignments', [ 'action' => 'submissions', 'id' => $sub->assignment_id, 'sub_id' => $sub->submission_id ] ); ?>
						<a href="<?php echo esc_url( $learnkit_view_sub_url ); ?>">
							<span class="dashicons dashicons-visibility"></span>
							<?php esc_html_e( 'View Submission', 'learnkit' ); ?>
						</a>
						<a href="<?php echo esc_url( $learnkit_view_sub_url ); ?>"
						   class="lk-grade-inline" data-id="<?php echo (int) $sub->submission_id; ?>">
							<span class="dashicons dashicons-star-filled"></span>
							<?php esc_html_e( 'Grade', 'learnkit' ); ?>
						</a>
						<?php if ( 'graded' === $sub->status ) : ?>
						<a href="#" class="lk-return-submission"
						   data-id="<?php echo (int) $sub->submission_id; ?>"
						   data-nonce="<?php echo esc_attr( wp_create_nonce( 'learnkit_return_submission' ) ); ?>">
							<span class="dashicons dashicons-undo"></span>
							<?php esc_html_e( 'Return to Student', 'learnkit' ); ?>
						</a>
						<?php endif; ?>
						<a href="#" class="lk-delete-submission"
						   data-id="<?php echo (int) $sub->submission_id; ?>"
						   data-nonce="<?php echo esc_attr( wp_create_nonce( 'learnkit_delete_submission' ) ); ?>"
						   style="color:#ef4444;">
							<span class="dashicons dashicons-trash"></span>
							<?php esc_html_e( 'Delete', 'learnkit' ); ?>
						</a>
					</div>
				</div>
			</td>
		</tr>
		<?php endforeach; else : ?>
		<tr class="lk-empty-table">
			<td colspan="8">
				<div class="lk-empty-state">
					<span class="dashicons dashicons-clipboard" style="font-size:48px;width:48px;height:48px;color:#d1d5db;"></span>
					<h3><?php esc_html_e( 'No Submissions Found', 'learnkit' ); ?></h3>
					<p><?php esc_html_e( 'Assignment submissions will appear here once students submit their work.', 'learnkit' ); ?></p>
				</div>
			</td>
		</tr>
		<?php endif; ?>
		</tbody>
	</table>

	<!-- Footer -->
	<div class="lk-table-footer">
		<span>
			<?php
			/* translators: 1: number shown, 2: total */
			echo esc_html( sprintf( __( 'Showing result %1$d out of %2$d', 'learnkit' ), count( $submissions ), (int) $total ) );
			?>
		</span>
		<div class="lk-table-footer-right">
			<div class="lk-rows-per-page">
				<span><?php esc_html_e( 'Rows per page', 'learnkit' ); ?></span>
				<select onchange="location.href=this.value">
					<?php foreach ( [ 10, 25, 50, 100 ] as $pp ) : ?>
					<option value="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-submitted-assignments', array_merge( $learnkit_filters, [ 'per_page' => $pp ] ) ) ); ?>" <?php selected( $per_page, $pp ); ?>><?php echo (int) $pp; ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<?php if ( $num_pages > 1 ) : ?>
			<div class="lk-pagination">
				<?php if ( $paged > 1 ) : ?>
				<a href="<?php echo esc_url( $learnkit_page_url( 1 ) ); ?>">&laquo;</a>
				<a href="<?php echo esc_url( $learnkit_page_url( max( 1, $paged - 1 ) ) ); ?>">&lsaquo;</a>
				<?php endif; ?>
				<?php for ( $i = max(1,$paged-2); $i <= min($num_pages,$paged+2); $i++ ) : ?>
				<a href="<?php echo esc_url( $learnkit_page_url( $i ) ); ?>" class="<?php echo $i === $paged ? 'lk-page-active' : ''; ?>"><?php echo (int) $i; ?></a>
				<?php endfor; ?>
				<?php if ( $paged < $num_pages ) : ?>
				<a href="<?php echo esc_url( $learnkit_page_url( min( $num_pages, $paged + 1 ) ) ); ?>">&rsaquo;</a>
				<a href="<?php echo esc_url( $learnkit_page_url( $num_pages ) ); ?>">&raquo;</a>
				<?php endif; ?>
			</div>
			<?php endif; ?>
		</div>
	</div>

</div>
</div>

<!-- Inline Grade Panel -->
<div id="lk-grade-panel" style="display:none;position:fixed;top:0;right:0;width:400px;height:100vh;background:#fff;box-shadow:-4px 0 24px rgba(0,0,0,.12);z-index:9999;overflow-y:auto;padding:28px 24px;">
	<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;">
		<h2 style="margin:0;font-size:17px;"><?php esc_html_e( 'Grade Submission', 'learnkit' ); ?></h2>
		<button type="button" id="lk-grade-panel-close" style="background:none;border:none;cursor:pointer;font-size:20px;color:#6b7280;">✕</button>
	</div>
	<form id="lk-grade-form">
		<?php wp_nonce_field( 'learnkit_grade_submission_ajax', '_lk_grade_nonce' ); ?>
		<input type="hidden" name="submission_id" id="lk-grade-sub-id" value="">
		<div style="margin-bottom:16px;">
			<label style="display:block;font-size:13px;font-weight:600;margin-bottom:6px;"><?php esc_html_e( 'Grade', 'learnkit' ); ?></label>
			<input type="number" name="grade" id="lk-grade-value" min="0" step="0.5"
			       style="width:100%;padding:8px 12px;border:1px solid #e5e7eb;border-radius:6px;font-size:14px;">
		</div>
		<div style="margin-bottom:16px;">
			<label style="display:block;font-size:13px;font-weight:600;margin-bottom:6px;"><?php esc_html_e( 'Feedback', 'learnkit' ); ?></label>
			<textarea name="feedback" id="lk-grade-feedback" rows="5"
			          style="width:100%;padding:8px 12px;border:1px solid #e5e7eb;border-radius:6px;font-size:13px;resize:vertical;"></textarea>
		</div>
		<div style="margin-bottom:20px;">
			<label style="display:block;font-size:13px;font-weight:600;margin-bottom:6px;"><?php esc_html_e( 'Status', 'learnkit' ); ?></label>
			<select name="grade_status" id="lk-grade-status"
			        style="width:100%;padding:8px 12px;border:1px solid #e5e7eb;border-radius:6px;font-size:13px;">
				<option value="graded"><?php esc_html_e( 'Graded', 'learnkit' ); ?></option>
				<option value="returned"><?php esc_html_e( 'Returned to Student', 'learnkit' ); ?></option>
			</select>
		</div>
		<button type="submit" class="lk-btn lk-btn-primary" style="width:100%;">
			<?php esc_html_e( 'Save Grade', 'learnkit' ); ?>
		</button>
		<div id="lk-grade-msg" style="margin-top:12px;font-size:13px;"></div>
	</form>
</div>
<div id="lk-grade-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.3);z-index:9998;"></div>

<?php
wp_enqueue_script( 'learnkit-submitted-assignments' );
wp_add_inline_script(
	'learnkit-submitted-assignments',
	'var learnkitSubmittedAssignments = ' . wp_json_encode(
		[
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'i18n'    => [
				'saving'                   => __( 'Saving…', 'learnkit' ),
				'gradeSaved'               => __( 'Grade saved!', 'learnkit' ),
				'errorSavingGrade'         => __( 'Error saving grade.', 'learnkit' ),
				'returnThisSubmissionTo'   => __( 'Return this submission to the student?', 'learnkit' ),
				'failed'                   => __( 'Failed.', 'learnkit' ),
				'deleteThisSubmissionThis' => __( 'Delete this submission? This cannot be undone.', 'learnkit' ),
				'deleteFailed'             => __( 'Delete failed.', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
