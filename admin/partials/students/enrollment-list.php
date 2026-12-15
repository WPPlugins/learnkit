<?php

/**
 * Admin page: Enrollment Management
 *
 * Lists rows from `wp_learnkit_enrollments` joined to users + posts via
 * \LearnKit\Modules\EnrollmentManager::get_list(). All mutations (view / edit /
 * suspend / remove) round-trip through the matching AJAX endpoints —
 * see includes/modules/class-enrollment-manager.php.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !\LearnKit\Modules\EnrollmentManager::current_user_can_manage() ) {
    wp_die( esc_html__( 'Insufficient permissions.', 'learnkit' ) );
}
// ── Query params ──────────────────────────────────────────────────────────
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-enrollments' );
$search = $learnkit_args['s'];
$paged = max( 1, $learnkit_args['paged'] );
$per_page = $learnkit_args['per_page'];
$per_page = ( in_array( $per_page, [
    10,
    20,
    50,
    100
], true ) ? $per_page : 20 );
$f_course = $learnkit_args['course_id'];
$f_status = $learnkit_args['status'];
$f_from = $learnkit_args['date_from'];
$f_to = $learnkit_args['date_to'];
// Current filters, carried into per-page and pagination links.
$learnkit_filters = [
    's'         => $search,
    'course_id' => $f_course,
    'status'    => $f_status,
    'date_from' => $f_from,
    'date_to'   => $f_to,
    'per_page'  => ( 20 !== $per_page ? $per_page : '' ),
];
$learnkit_page_url = static function ( $n ) use($learnkit_filters) {
    return \LearnKit\Admin\Screens::url( 'learnkit-enrollments', array_merge( $learnkit_filters, [
        'paged' => $n,
    ] ) );
};
$result = \LearnKit\Modules\EnrollmentManager::get_list( [
    'search'    => $search,
    'course_id' => $f_course,
    'status'    => $f_status,
    'date_from' => $f_from,
    'date_to'   => $f_to,
    'paged'     => $paged,
    'per_page'  => $per_page,
] );
$rows = $result['rows'];
$total = $result['total'];
$num_pages = ( $total > 0 ? (int) ceil( $total / $per_page ) : 1 );
$start_row = ( $total > 0 ? ($paged - 1) * $per_page + 1 : 0 );
$end_row = min( $paged * $per_page, $total );
$nonce = wp_create_nonce( \LearnKit\Modules\EnrollmentManager::NONCE );
$ajax_url = admin_url( 'admin-ajax.php' );
$active_filter = (int) (bool) $f_course + (int) (bool) $f_status + (int) (bool) $f_from + (int) (bool) $f_to;
// Course-context banner — when the user clicked through from the course list.
$course_ctx = ( $f_course ? get_post( $f_course ) : null );
$lk_pi_active = false;
$status_meta = [
    'active'    => [
        'label' => __( 'Active', 'learnkit' ),
        'cls'   => 'lk-en-pill--active',
    ],
    'suspended' => [
        'label' => __( 'Suspended', 'learnkit' ),
        'cls'   => 'lk-en-pill--suspended',
    ],
    'inactive'  => [
        'label' => __( 'Removed', 'learnkit' ),
        'cls'   => 'lk-en-pill--inactive',
    ],
    'pending'   => [
        'label' => __( 'Pending', 'learnkit' ),
        'cls'   => 'lk-en-pill--pending',
    ],
];
?>
<div class="wrap learnkit-page">
	<?php 
echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-enrollments' ) );
?>
	<div class="lk-main-card">

		<div class="lk-card-page-header">
			<div class="lk-card-page-header-main">
				<h1 class="lk-page-title">
					<?php 
esc_html_e( 'Enrollments', 'learnkit' );
?>
					<?php 
if ( $course_ctx ) {
    ?>
						<span style="font-weight:500;color:var(--lk-text-muted);font-size:14px;">
							— <?php 
    echo esc_html( $course_ctx->post_title );
    ?>
							<a href="<?php 
    echo esc_url( admin_url( 'admin.php?page=learnkit-enrollments' ) );
    ?>"
							   style="margin-left:8px;font-size:12px;color:#6366f1;text-decoration:none;">
								<?php 
    esc_html_e( 'Clear filter', 'learnkit' );
    ?>
							</a>
						</span>
					<?php 
}
?>
				</h1>
			</div>
		</div>

		<!-- Toolbar -->
		<div class="lk-card-toolbar">
			<div class="lk-tabs">
				<span class="lk-tab-link active">
					<?php 
esc_html_e( 'All Enrollments', 'learnkit' );
?>
					<span class="lk-tab-count"><?php 
echo (int) $total;
?></span>
				</span>
			</div>
			<div class="lk-toolbar-right">
				<form method="get" action="<?php 
echo esc_url( admin_url( 'admin.php' ) );
?>" class="lk-en-toolbar" id="lk-en-toolbar">
					<?php 
echo wp_kses( \LearnKit\Admin\Screens::form_fields( 'learnkit-enrollments' ), [
    'input' => [
        'type'  => [],
        'name'  => [],
        'value' => [],
    ],
] );
?>
					<?php 
if ( $f_course ) {
    ?>
					<input type="hidden" name="course_id" value="<?php 
    echo (int) $f_course;
    ?>">
					<?php 
}
?>

					<div class="lk-search-box">
						<span class="dashicons dashicons-search"></span>
						<input type="search" name="s" value="<?php 
echo esc_attr( $search );
?>"
						       placeholder="<?php 
esc_attr_e( 'Search by student, email, course or ID…', 'learnkit' );
?>">
					</div>

					<div class="lk-en-filter-wrap">
						<button type="button" class="lk-en-filter-btn <?php 
echo ( $active_filter ? 'is-active' : '' );
?>" id="lk-en-filter-btn" aria-haspopup="true" aria-expanded="false">
							<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M2 3h12l-4.5 5.5V14L6.5 12V8.5L2 3z"/>
							</svg>
							<span><?php 
esc_html_e( 'Filters', 'learnkit' );
?></span>
							<?php 
if ( $active_filter ) {
    ?><span class="lk-en-filter-count"><?php 
    echo (int) $active_filter;
    ?></span><?php 
}
?>
						</button>

						<div class="lk-en-filter-pop" id="lk-en-filter-pop" hidden>
							<div class="lk-en-filter-row">
								<label><?php 
esc_html_e( 'Status', 'learnkit' );
?></label>
								<select name="status">
									<option value=""><?php 
esc_html_e( 'Any', 'learnkit' );
?></option>
									<?php 
foreach ( $status_meta as $k => $m ) {
    ?>
									<option value="<?php 
    echo esc_attr( $k );
    ?>" <?php 
    selected( $f_status, $k );
    ?>><?php 
    echo esc_html( $m['label'] );
    ?></option>
									<?php 
}
?>
								</select>
							</div>

							<div class="lk-en-filter-row">
								<label><?php 
esc_html_e( 'Course', 'learnkit' );
?></label>
								<select name="course_id">
									<option value="0"><?php 
esc_html_e( 'Any course', 'learnkit' );
?></option>
									<?php 
$courses = get_posts( [
    'post_type'      => 'learnkit_course',
    'post_status'    => ['publish', 'draft', 'private'],
    'posts_per_page' => 200,
    'orderby'        => 'title',
    'order'          => 'ASC',
] );
foreach ( $courses as $cp ) {
    ?>
									<option value="<?php 
    echo (int) $cp->ID;
    ?>" <?php 
    selected( $f_course, (int) $cp->ID );
    ?>><?php 
    echo esc_html( $cp->post_title );
    ?></option>
									<?php 
}
?>
								</select>
							</div>

							<div class="lk-en-filter-row">
								<label><?php 
esc_html_e( 'Enrolled between', 'learnkit' );
?></label>
								<div class="lk-en-filter-dates">
									<input type="date" name="date_from" value="<?php 
echo esc_attr( $f_from );
?>">
									<span aria-hidden="true">→</span>
									<input type="date" name="date_to"   value="<?php 
echo esc_attr( $f_to );
?>">
								</div>
							</div>

							<div class="lk-en-filter-actions">
								<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-enrollments' ) );
?>" class="lk-en-filter-reset"><?php 
esc_html_e( 'Reset', 'learnkit' );
?></a>
								<button type="submit" class="lk-btn lk-btn-primary lk-btn-sm"><?php 
esc_html_e( 'Apply', 'learnkit' );
?></button>
							</div>
						</div>
					</div>
				</form>
			</div>
		</div>

		<!-- Table -->
		<table class="lk-data-table lk-en-table">
			<thead>
				<tr>
					<th><?php 
esc_html_e( 'Enrollment ID', 'learnkit' );
?></th>
					<th><?php 
esc_html_e( 'Student', 'learnkit' );
?></th>
					<th><?php 
esc_html_e( 'Registration Date', 'learnkit' );
?></th>
					<th><?php 
esc_html_e( 'Course', 'learnkit' );
?></th>
<?php 
?>
					<th><?php 
esc_html_e( 'Status', 'learnkit' );
?></th>
					<th><?php 
esc_html_e( 'Actions', 'learnkit' );
?></th>
				</tr>
			</thead>
			<tbody>
			<?php 
if ( $rows ) {
    foreach ( $rows as $row ) {
        $avatar = get_avatar_url( (int) $row->user_id, [
            'size' => 36,
        ] );
        $student_view = \LearnKit\Admin\Screens::url( 'learnkit-students', [
            'action'     => 'view',
            'student_id' => (int) $row->user_id,
        ] );
        $course_edit = \LearnKit\Admin\Screens::url( 'learnkit-courses', [
            'action'    => 'edit',
            'course_id' => (int) $row->course_id,
        ] );
        $st = $status_meta[$row->status] ?? [
            'label' => ucfirst( (string) $row->status ),
            'cls'   => 'lk-en-pill--inactive',
        ];
        ?>
				<tr data-en-id="<?php 
        echo (int) $row->id;
        ?>">
					<td><span style="font-family:ui-monospace,monospace;font-size:13px;color:#475569;">#<?php 
        echo (int) $row->id;
        ?></span></td>
					<td>
						<div class="lk-cell-student">
							<img src="<?php 
        echo esc_url( $avatar );
        ?>" alt="" class="lk-student-avatar">
							<div>
								<div class="lk-cell-title">
									<?php 
        if ( $row->display_name ) {
            ?>
										<a href="<?php 
            echo esc_url( $student_view );
            ?>"><?php 
            echo esc_html( $row->display_name );
            ?></a>
									<?php 
        } else {
            ?>
										<em style="color:#94a3b8;"><?php 
            esc_html_e( '(deleted user)', 'learnkit' );
            ?></em>
									<?php 
        }
        ?>
								</div>
								<div class="lk-cell-meta"><?php 
        echo esc_html( ( $row->user_email ?: 'ID ' . (int) $row->user_id ) );
        ?></div>
							</div>
						</div>
					</td>
					<td style="font-size:13px;color:var(--lk-text-muted);">
						<?php 
        $ts = strtotime( (string) $row->enrolled_at );
        echo ( $ts ? esc_html( date_i18n( get_option( 'date_format' ), $ts ) ) : '—' );
        ?>
						<div style="font-size:11.5px;">
							<?php 
        echo ( $ts ? esc_html( date_i18n( get_option( 'time_format' ), $ts ) ) : '' );
        ?>
						</div>
					</td>
					<td>
						<?php 
        if ( $row->course_title ) {
            ?>
							<a href="<?php 
            echo esc_url( $course_edit );
            ?>" style="color:#0f172a;text-decoration:none;font-weight:500;"><?php 
            echo esc_html( $row->course_title );
            ?></a>
						<?php 
        } else {
            ?>
							<em style="color:#94a3b8;"><?php 
            esc_html_e( '(deleted course)', 'learnkit' );
            ?></em>
						<?php 
        }
        ?>
					</td>
<?php 
        ?>
					<td>
						<span class="lk-en-pill <?php 
        echo esc_attr( $st['cls'] );
        ?>"><?php 
        echo esc_html( $st['label'] );
        ?></span>
					</td>
					<td>
						<div class="lk-action-cell">
							<a href="#" class="lk-action-icon-btn lk-en-act" data-act="view" title="<?php 
        esc_attr_e( 'View', 'learnkit' );
        ?>">
								<span class="dashicons dashicons-visibility"></span>
							</a>
							<a href="#" class="lk-action-icon-btn lk-en-act" data-act="edit" title="<?php 
        esc_attr_e( 'Edit', 'learnkit' );
        ?>">
								<span class="dashicons dashicons-edit"></span>
							</a>
							<div class="lk-dots-wrap">
								<button type="button" class="lk-dots-btn" aria-label="<?php 
        esc_attr_e( 'More actions', 'learnkit' );
        ?>">•••</button>
								<div class="lk-dots-menu">
									<a href="#" class="lk-en-act" data-act="view">
										<span class="dashicons dashicons-visibility"></span>
										<?php 
        esc_html_e( 'View', 'learnkit' );
        ?>
									</a>
									<a href="#" class="lk-en-act" data-act="edit">
										<span class="dashicons dashicons-edit"></span>
										<?php 
        esc_html_e( 'Edit', 'learnkit' );
        ?>
									</a>
									<?php 
        if ( 'active' === $row->status ) {
            ?>
									<a href="#" class="lk-en-act" data-act="suspend">
										<span class="dashicons dashicons-pause"></span>
										<?php 
            esc_html_e( 'Suspend', 'learnkit' );
            ?>
									</a>
									<?php 
        } elseif ( 'suspended' === $row->status ) {
            ?>
									<a href="#" class="lk-en-act" data-act="reactivate">
										<span class="dashicons dashicons-controls-play"></span>
										<?php 
            esc_html_e( 'Reactivate', 'learnkit' );
            ?>
									</a>
									<?php 
        }
        ?>
									<?php 
        if ( 'inactive' !== $row->status ) {
            ?>
									<a href="#" class="lk-en-act" data-act="remove" style="color:#991b1b;">
										<span class="dashicons dashicons-trash"></span>
										<?php 
            esc_html_e( 'Remove / Unenroll', 'learnkit' );
            ?>
									</a>
									<?php 
        }
        ?>
								</div>
							</div>
						</div>
					</td>
				</tr>
			<?php 
    }
} else {
    ?>
				<tr class="lk-empty-table">
					<td colspan="<?php 
    echo ( $lk_pi_active ? 7 : 6 );
    ?>">
						<div class="lk-empty-state">
							<span class="dashicons dashicons-groups"></span>
							<h3><?php 
    esc_html_e( 'No enrollments found', 'learnkit' );
    ?></h3>
							<p><?php 
    esc_html_e( 'Try adjusting filters, or enroll a student from the Students screen.', 'learnkit' );
    ?></p>
						</div>
					</td>
				</tr>
			<?php 
}
?>
			</tbody>
		</table>

		<!-- Footer -->
		<div class="lk-table-footer">
			<span>
				<?php 
if ( $total > 0 ) {
    echo esc_html( sprintf(
        /* translators: 1: first row number on this page, 2: last row number on this page, 3: total number of enrollments */
        __( 'Showing %1$d–%2$d out of %3$d', 'learnkit' ),
        $start_row,
        $end_row,
        $total
    ) );
} else {
    esc_html_e( 'No results', 'learnkit' );
}
?>
			</span>
			<div class="lk-table-footer-right">
				<div class="lk-rows-per-page">
					<span><?php 
esc_html_e( 'Rows per page', 'learnkit' );
?></span>
					<select onchange="location.href=this.value">
						<?php 
foreach ( [
    10,
    20,
    50,
    100
] as $pp ) {
    ?>
						<option value="<?php 
    echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-enrollments', array_merge( $learnkit_filters, [
        'per_page' => $pp,
    ] ) ) );
    ?>" <?php 
    selected( $per_page, $pp );
    ?>><?php 
    echo (int) $pp;
    ?></option>
						<?php 
}
?>
					</select>
				</div>
				<?php 
if ( $num_pages > 1 ) {
    ?>
				<div class="lk-pagination">
					<?php 
    if ( $paged > 1 ) {
        ?>
					<a href="<?php 
        echo esc_url( $learnkit_page_url( 1 ) );
        ?>">&laquo;</a>
					<a href="<?php 
        echo esc_url( $learnkit_page_url( $paged - 1 ) );
        ?>">&lsaquo;</a>
					<?php 
    }
    ?>
					<?php 
    $range = 2;
    for ($p = 1; $p <= $num_pages; $p++) {
        if ( $p === 1 || $p === $num_pages || abs( $p - $paged ) <= $range ) {
            ?>
					<a href="<?php 
            echo esc_url( $learnkit_page_url( $p ) );
            ?>"
					   class="<?php 
            echo ( $p === $paged ? 'lk-page-active' : '' );
            ?>"><?php 
            echo (int) $p;
            ?></a>
					<?php 
        } elseif ( abs( $p - $paged ) === $range + 1 ) {
            ?>
					<span class="lk-page-dots">…</span>
					<?php 
        }
    }
    ?>
					<?php 
    if ( $paged < $num_pages ) {
        ?>
					<a href="<?php 
        echo esc_url( $learnkit_page_url( $paged + 1 ) );
        ?>">&rsaquo;</a>
					<a href="<?php 
        echo esc_url( $learnkit_page_url( $num_pages ) );
        ?>">&raquo;</a>
					<?php 
    }
    ?>
				</div>
				<?php 
}
?>
			</div>
		</div>

	</div><!-- .lk-main-card -->
</div><!-- .learnkit-page -->

<!-- ── View / Edit modal ────────────────────────────────────────────────── -->
<div id="lk-en-modal" class="lk-en-modal" hidden role="dialog" aria-modal="true" aria-labelledby="lk-en-modal-title">
	<div class="lk-en-modal__backdrop" data-lk-en-close></div>
	<div class="lk-en-modal__dialog">
		<button type="button" class="lk-en-modal__close" data-lk-en-close aria-label="<?php 
esc_attr_e( 'Close', 'learnkit' );
?>">&times;</button>
		<h3 id="lk-en-modal-title" class="lk-en-modal__title"></h3>
		<div class="lk-en-modal__body" id="lk-en-modal-body">
			<div style="text-align:center;padding:30px;color:#94a3b8;">
				<span class="dashicons dashicons-update" style="animation:lk-spin 1s linear infinite;"></span>
				<?php 
esc_html_e( 'Loading…', 'learnkit' );
?>
			</div>
		</div>
		<div class="lk-en-modal__footer" id="lk-en-modal-footer" hidden></div>
	</div>
</div>

<?php 
include LEARNKIT_PLUGIN_DIR . 'admin/partials/_lk-ui-modal.php';
?>


<?php 
wp_enqueue_script( 'learnkit-enrollment-list' );
wp_add_inline_script( 'learnkit-enrollment-list', 'var learnkitEnrollmentList = ' . wp_json_encode( [
    'ajaxUrl' => $ajax_url,
    'nonce'   => $nonce,
    'i18n'    => [
        'enrollmentDetails'     => __( 'Enrollment details', 'learnkit' ),
        'editEnrollment'        => __( 'Edit enrollment', 'learnkit' ),
        'saveChanges'           => __( 'Save changes', 'learnkit' ),
        'close'                 => __( 'Close', 'learnkit' ),
        'suspendEnrollment'     => __( 'Suspend enrollment', 'learnkit' ),
        'theStudentWillLose'    => __( 'The student will lose access to this course until reactivated. Their progress and quiz attempts are preserved.', 'learnkit' ),
        'suspend'               => __( 'Suspend', 'learnkit' ),
        'reactivateEnrollment'  => __( 'Reactivate enrollment', 'learnkit' ),
        'restoreTheStudentS'    => __( 'Restore the student’s access to this course.', 'learnkit' ),
        'reactivate'            => __( 'Reactivate', 'learnkit' ),
        'removeUnenroll'        => __( 'Remove / Unenroll', 'learnkit' ),
        'theStudentWillBe'      => __( 'The student will be unenrolled from this course. The enrollment record is kept for audit; progress and certificates are not deleted.', 'learnkit' ),
        'remove'                => __( 'Remove', 'learnkit' ),
        'actionFailed'          => __( 'Action failed', 'learnkit' ),
        'done'                  => __( 'Done', 'learnkit' ),
        'networkErrorPleaseTry' => __( 'Network error. Please try again.', 'learnkit' ),
        'active'                => __( 'Active', 'learnkit' ),
        'suspended'             => __( 'Suspended', 'learnkit' ),
        'removed'               => __( 'Removed', 'learnkit' ),
    ],
] ) . ';', 'before' );