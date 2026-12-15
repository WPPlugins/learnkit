<?php
/**
 * Admin — Quiz Attempts page.
 *
 * Lists all quiz attempts with Quiz Info, Course, Questions, Answers, Marks, Result, Action.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'learnkit_manage_lms' ) && ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'Insufficient permissions.', 'learnkit' ) );
}

global $wpdb;

// ── Filters ────────────────────────────────────────────────────────────────────
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-quiz-attempts' );
$search    = $learnkit_args['s'];
$quiz_f    = (int) $learnkit_args['quiz_id'];
$status_f  = $learnkit_args['status'];
$paged     = max( 1, (int) $learnkit_args['paged'] );
$per_page  = (int) $learnkit_args['per_page'];
$per_page  = in_array( $per_page, [ 10, 25, 50, 100 ], true ) ? $per_page : 10;

// Current filters, carried into export / pagination / per-page links.
$learnkit_filters  = [
	's'        => $search,
	'quiz_id'  => $quiz_f,
	'status'   => $status_f,
	'per_page' => 10 === $per_page ? '' : $per_page,
];
$learnkit_page_url = static function ( $n ) use ( $learnkit_filters ) {
	return \LearnKit\Admin\Screens::url( 'learnkit-quiz-attempts', array_merge( $learnkit_filters, [ 'paged' => (int) $n ] ) );
};
$offset    = ( $paged - 1 ) * $per_page;

// Optional filters are written as "( %d = 0 OR … )": a 0 switches a filter off.
$like            = '%' . $wpdb->esc_like( (string) $search ) . '%';
$learnkit_values = [ $quiz_f, $quiz_f, $status_f ? 1 : 0, (string) $status_f, $search ? 1 : 0, $like, $like, $like ];

$total     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_attempts a LEFT JOIN {$wpdb->prefix}learnkit_quizzes q ON q.id = a.quiz_id LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE ( %d = 0 OR a.quiz_id = %d ) AND ( %d = 0 OR a.status = %s ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_login LIKE %s OR q.title LIKE %s )", $learnkit_values[0], $learnkit_values[1], $learnkit_values[2], $learnkit_values[3], $learnkit_values[4], $learnkit_values[5], $learnkit_values[6], $learnkit_values[7] ) );
$num_pages = $total > 0 ? (int) ceil( $total / $per_page ) : 1;

// Fetch rows (the CSV export fetches up to 9999 rows from the start).
$is_csv_export = 'csv' === $learnkit_args['export'];
$row_params    = array_merge( $learnkit_values, $is_csv_export ? [ 9999, 0 ] : [ $per_page, $offset ] );
$attempts      = $wpdb->get_results( $wpdb->prepare( "
	SELECT
		a.id           AS attempt_id,
		a.quiz_id,
		a.user_id,
		a.status,
		a.score,
		a.max_score,
		a.score_pct,
		a.started_at,
		a.submitted_at,
		a.question_ids,
		q.title        AS quiz_title,
		q.pass_percent,
		q.course_id,
		cp.post_title  AS course_title,
		u.display_name AS student_name,
		u.user_login   AS student_login,
		u.user_email   AS student_email
	FROM {$wpdb->prefix}learnkit_quiz_attempts a
	LEFT JOIN {$wpdb->prefix}learnkit_quizzes q ON q.id = a.quiz_id
	LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id
	LEFT JOIN {$wpdb->posts} cp ON cp.ID = q.course_id
	WHERE ( %d = 0 OR a.quiz_id = %d ) AND ( %d = 0 OR a.status = %s ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_login LIKE %s OR q.title LIKE %s )
	ORDER BY a.started_at DESC
	LIMIT %d OFFSET %d
", $row_params[0], $row_params[1], $row_params[2], $row_params[3], $row_params[4], $row_params[5], $row_params[6], $row_params[7], $row_params[8], $row_params[9] ) );

// Per attempt: answered count, correct count, incorrect count
$attempt_stats = [];
foreach ( \LearnKit\Core\Sql::chunks( wp_list_pluck( (array) $attempts, 'attempt_id' ) ) as $learnkit_chunk ) {
	$stats_rows = $wpdb->get_results( $wpdb->prepare( "SELECT attempt_id, COUNT(*) AS answered, SUM(is_correct=1) AS correct, SUM(is_correct=0) AS incorrect FROM {$wpdb->prefix}learnkit_quiz_answers WHERE attempt_id IN (" . implode( ', ', array_fill( 0, count( $learnkit_chunk ), '%d' ) ) . ') GROUP BY attempt_id', $learnkit_chunk ) );
	foreach ( $stats_rows as $s ) {
		$attempt_stats[ $s->attempt_id ] = $s;
	}
}

// Status counts
$s_counts = [ '' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_attempts" ) ];
foreach ( [ 'passed', 'failed', 'in_progress' ] as $s ) {
	$s_counts[ $s ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_attempts WHERE status = %s", $s ) );
}

// All quizzes for filter dropdown
$all_quizzes = $wpdb->get_results( "SELECT id, title FROM {$wpdb->prefix}learnkit_quizzes ORDER BY title ASC" );

// Result pill map
$result_map = [
	'passed'      => [ 'label' => __( 'Passed', 'learnkit' ),      'cls' => 'lk-result-passed' ],
	'failed'      => [ 'label' => __( 'Failed', 'learnkit' ),       'cls' => 'lk-result-failed' ],
	'in_progress' => [ 'label' => __( 'Pending', 'learnkit' ),      'cls' => 'lk-result-pending' ],
	'submitted'   => [ 'label' => __( 'Pending', 'learnkit' ),      'cls' => 'lk-result-pending' ],
];

// ── CSV Export ─────────────────────────────────────────────────────────────────
if ( $is_csv_export ) {
	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename="quiz-attempts-' . gmdate( 'Y-m-d' ) . '.csv"' );
	echo "\xEF\xBB\xBF"; // UTF-8 BOM
	$csv_rows = $attempts;
	echo "Attempt ID,Quiz,Course,Student,Student Email,Score,Max Score,Score %,Status,Started\n";
	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file download (text/csv), not HTML; text fields have their quotes doubled.
	foreach ( $csv_rows as $row ) {
		printf( "%d,\"%s\",\"%s\",\"%s\",\"%s\",%.1f,%.1f,%.1f%%,%s,%s\n",
			$row->attempt_id,
			str_replace( '"', '""', $row->quiz_title ),
			str_replace( '"', '""', $row->course_title ?? '' ),
			str_replace( '"', '""', $row->student_name ),
			str_replace( '"', '""', $row->student_email ),
			$row->score, $row->max_score, $row->score_pct,
			$row->status,
			$row->started_at
		);
	}
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}
?>
<div class="wrap learnkit-page">
<?php echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-quiz-attempts' ) ); ?>
<div class="lk-main-card">

	<!-- Header -->
	<div class="lk-card-page-header">
		<div class="lk-card-page-header-main">
			<h1 class="lk-page-title"><?php esc_html_e( 'Quiz Attempts', 'learnkit' ); ?></h1>
			<div class="lk-page-actions">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-quizzes' ) ); ?>" class="lk-btn lk-btn-outline">
					<?php esc_html_e( 'View / Add Quiz', 'learnkit' ); ?>
				</a>
			</div>
		</div>
	</div>

	<!-- Toolbar -->
	<div class="lk-card-toolbar" style="justify-content:flex-end;">
		<div class="lk-toolbar-right" style="gap:8px;">
			<div class="lk-search-box">
				<span class="dashicons dashicons-search"></span>
				<input type="search" id="lk-attempt-search" value="<?php echo esc_attr( $search ); ?>"
				       placeholder="<?php esc_attr_e( 'Search Quiz Attempts', 'learnkit' ); ?>">
			</div>
			<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-quiz-attempts', array_merge( $learnkit_filters, [ 'export' => 'csv' ] ) ) ); ?>" class="lk-btn lk-btn-outline">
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
	<table class="lk-data-table lk-attempts-table">
		<thead>
			<tr>
				<th><input type="checkbox" id="lk-select-all"></th>
				<th><?php esc_html_e( 'Quiz Info', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Student', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Course', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Questions', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Answers', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Marks', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Result', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Action', 'learnkit' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( $attempts ) : foreach ( $attempts as $attempt ) :
			$stats    = $attempt_stats[ $attempt->attempt_id ] ?? null;
			$q_ids    = $attempt->question_ids ? json_decode( $attempt->question_ids, true ) : [];
			$total_q  = is_array( $q_ids ) ? count( $q_ids ) : 0;
			$answered = $stats ? (int) $stats->answered : 0;
			$correct  = $stats ? (int) $stats->correct  : 0;
			$incorrect= $stats ? (int) $stats->incorrect: 0;

			// Determine result
			$raw_status = $attempt->status;
			if ( 'submitted' === $raw_status || ( 'in_progress' !== $raw_status && $attempt->max_score > 0 ) ) {
				if ( $attempt->score_pct >= (float) $attempt->pass_percent ) {
					$raw_status = 'passed';
				} elseif ( 'in_progress' !== $raw_status ) {
					$raw_status = 'failed';
				}
			}
			$result_info = $result_map[ $raw_status ] ?? $result_map['in_progress'];
			$date_label  = $attempt->started_at ? wp_date( 'Y-m-d', strtotime( $attempt->started_at ) ) : '—';
		?>
		<tr>
			<td><input type="checkbox" class="lk-row-check" value="<?php echo (int) $attempt->attempt_id; ?>"></td>
			<td>
				<div style="font-size:11px;color:var(--lk-text-muted,#6b7280);margin-bottom:3px;"><?php echo esc_html( $date_label ); ?></div>
				<div class="lk-cell-title">
					<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [ 'action' => 'edit', 'quiz_id' => $attempt->quiz_id ] ) ); ?>">
						<?php echo esc_html( wp_trim_words( $attempt->quiz_title, 5, '…' ) ); ?>
					</a>
				</div>
			</td>
			<td>
				<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-students', [ 'action' => 'view', 'student_id' => $attempt->user_id ] ) ); ?>"
				   style="font-weight:600;font-size:13px;color:var(--lk-primary,#6c5ce7);text-decoration:none;display:block;margin-bottom:2px;">
					<?php echo esc_html( $attempt->student_name ); ?>
				</a>
				<div style="font-size:12px;color:var(--lk-text-muted,#6b7280);">
					<?php echo esc_html( $attempt->student_email ); ?>
				</div>
			</td>
			<td>
				<?php if ( $attempt->course_title ) : ?>
				<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-courses', [ 'action' => 'edit', 'course_id' => $attempt->course_id ] ) ); ?>"
				   style="color:var(--lk-primary,#6c5ce7);font-size:13px;text-decoration:none;">
					<?php echo esc_html( $attempt->course_title ); ?>
				</a>
				<?php else : ?>
				<span style="color:#b5b5c3">—</span>
				<?php endif; ?>
			</td>
			<td style="font-size:12px;line-height:1.7;">
				<div><?php
					/* translators: %d: count */
					echo esc_html( sprintf( __( 'Total: %d', 'learnkit' ), $total_q ) );
					?></div>
				<div><?php
					/* translators: %d: number of questions the student answered */
					echo esc_html( sprintf( __( 'Answered: %d', 'learnkit' ), $answered ) );
					?></div>
			</td>
			<td style="font-size:12px;line-height:1.7;">
				<div style="color:var(--lk-success,#00b894);"><?php
					/* translators: %d: count */
					echo esc_html( sprintf( __( 'Correct: %d', 'learnkit' ), $correct ) );
					?></div>
				<div style="color:var(--lk-danger,#e74c3c);"><?php
					/* translators: %d: number of questions answered incorrectly */
					echo esc_html( sprintf( __( 'Incorrect: %d', 'learnkit' ), $incorrect ) );
					?></div>
			</td>
			<td style="font-size:12px;line-height:1.7;">
				<div><?php
					/* translators: %d: count */
					echo esc_html( sprintf( __( 'Total: %d', 'learnkit' ), (int) $attempt->max_score ) );
					?></div>
				<div><?php
					/* translators: %d: points earned */
					echo esc_html( sprintf( __( 'Earned: %d', 'learnkit' ), (int) $attempt->score ) );
					?></div>
			</td>
			<td>
				<span class="lk-result-pill <?php echo esc_attr( $result_info['cls'] ); ?>">
					<?php echo esc_html( $result_info['label'] ); ?>
				</span>
			</td>
			<td>
				<div class="lk-dots-wrap">
					<button type="button" class="lk-dots-btn" aria-label="<?php esc_attr_e( 'Actions', 'learnkit' ); ?>">•••</button>
					<div class="lk-dots-menu">
						<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [ 'action' => 'review-attempt', 'attempt_id' => $attempt->attempt_id ] ) ); ?>">
							<span class="dashicons dashicons-visibility"></span>
							<?php esc_html_e( 'Review Attempt', 'learnkit' ); ?>
						</a>
						<a href="#" class="lk-delete-attempt" data-id="<?php echo (int) $attempt->attempt_id; ?>"
						   data-nonce="<?php echo esc_attr( wp_create_nonce( 'learnkit_delete_attempt' ) ); ?>"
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
			<td colspan="9">
				<div class="lk-empty-state">
					<span class="dashicons dashicons-feedback" style="font-size:48px;width:48px;height:48px;color:#d1d5db;"></span>
					<h3><?php esc_html_e( 'No Attempts Found', 'learnkit' ); ?></h3>
					<p><?php esc_html_e( 'Quiz attempts will appear here once students start taking quizzes.', 'learnkit' ); ?></p>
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
			echo esc_html( sprintf( __( 'Showing result %1$d out of %2$d', 'learnkit' ), count( $attempts ), (int) $total ) );
			?>
		</span>
		<div class="lk-table-footer-right">
			<div class="lk-rows-per-page">
				<span><?php esc_html_e( 'Rows per page', 'learnkit' ); ?></span>
				<select onchange="location.href='<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-quiz-attempts', array_merge( $learnkit_filters, [ 'per_page' => '__PP__' ] ) ) ); ?>'.replace('__PP__',this.value)">
					<?php foreach ( [ 10, 25, 50, 100 ] as $pp ) : ?>
					<option value="<?php echo (int) $pp; ?>" <?php selected( $per_page, $pp ); ?>><?php echo (int) $pp; ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<?php if ( $num_pages > 1 ) : ?>
			<div class="lk-pagination">
				<?php if ( $paged > 1 ) : ?>
				<a href="<?php echo esc_url( $learnkit_page_url(1 ) ); ?>">&laquo;</a>
				<a href="<?php echo esc_url( $learnkit_page_url(max(1,$paged-1) ) ); ?>">&lsaquo;</a>
				<?php endif; ?>
				<?php for ( $i = max(1,$paged-2); $i <= min($num_pages,$paged+2); $i++ ) : ?>
				<a href="<?php echo esc_url( $learnkit_page_url($i ) ); ?>" class="<?php echo $i === $paged ? 'lk-page-active' : ''; ?>"><?php echo (int) $i; ?></a>
				<?php endfor; ?>
				<?php if ( $paged < $num_pages ) : ?>
				<a href="<?php echo esc_url( $learnkit_page_url(min($num_pages,$paged+1) ) ); ?>">&rsaquo;</a>
				<a href="<?php echo esc_url( $learnkit_page_url($num_pages ) ); ?>">&raquo;</a>
				<?php endif; ?>
			</div>
			<?php endif; ?>
		</div>
	</div>

</div>
</div>

<?php
wp_enqueue_script( 'learnkit-quiz-attempts' );
wp_add_inline_script(
	'learnkit-quiz-attempts',
	'var learnkitQuizAttempts = ' . wp_json_encode(
		[
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'i18n'    => [
				'deleteThisAttemptThis' => __( 'Delete this attempt? This cannot be undone.', 'learnkit' ),
				'deleteFailed'          => __( 'Delete failed.', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
