<?php

/**
 * Admin — Student List page (Academy LMS Pro style).
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'Insufficient permissions.', 'learnkit' ) );
}
// ── Query params ──────────────────────────────────────────────────────────
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-students' );
$search = $learnkit_args['s'];
$paged = max( 1, $learnkit_args['paged'] );
$per_page = $learnkit_args['per_page'];
$per_page = ( in_array( $per_page, [
    10,
    20,
    50,
    100
], true ) ? $per_page : 20 );
$f_status = $learnkit_args['status'];
$f_course = $learnkit_args['course_id'];
$f_enroll = $learnkit_args['enrollment_state'];
$f_date_from = $learnkit_args['date_from'];
$f_date_to = $learnkit_args['date_to'];
// Current filters, carried into per-page and pagination links.
$learnkit_filters = [
    's'                => $search,
    'status'           => $f_status,
    'course_id'        => $f_course,
    'enrollment_state' => $f_enroll,
    'date_from'        => $f_date_from,
    'date_to'          => $f_date_to,
    'per_page'         => ( 20 !== $per_page ? $per_page : '' ),
];
$learnkit_page_url = static function ( $n ) use($learnkit_filters) {
    return \LearnKit\Admin\Screens::url( 'learnkit-students', array_merge( $learnkit_filters, [
        'paged' => $n,
    ] ) );
};
$result = \LearnKit\Modules\StudentManager::get_students( [
    'search'           => $search,
    'paged'            => $paged,
    'per_page'         => $per_page,
    'status'           => $f_status,
    'course_id'        => $f_course,
    'enrollment_state' => $f_enroll,
    'date_from'        => $f_date_from,
    'date_to'          => $f_date_to,
] );
$students = $result['students'];
$total = $result['total'];
$num_pages = ( $total > 0 ? ceil( $total / $per_page ) : 1 );
$start_row = ($paged - 1) * $per_page + 1;
$end_row = min( $paged * $per_page, $total );
?>
<div class="wrap learnkit-page">

<?php 
echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-students' ) );
?>

	<div class="lk-main-card">

		<!-- Card header -->
		<div class="lk-card-page-header">
			<div class="lk-card-page-header-main">
				<h1 class="lk-page-title"><?php 
esc_html_e( 'Students', 'learnkit' );
?></h1>
				<div class="lk-page-actions">
					<?php 
if ( \LearnKit\Core\ModuleRegistry::is_active( 'manual-enrollment' ) ) {
    ?>
					<button type="button" class="lk-btn lk-btn-primary" id="lk-me-open-btn">
						<span class="dashicons dashicons-plus-alt2"></span>
						<?php 
    esc_html_e( 'Add / Enroll Student', 'learnkit' );
    ?>
					</button>
					<?php 
}
?>
				</div>
				<?php 
if ( \LearnKit\Core\ModuleRegistry::is_active( 'manual-enrollment' ) ) {
    include LEARNKIT_PLUGIN_DIR . 'admin/partials/students/manual-enrollment-modal.php';
}
?>
			</div>
		</div>

<?php 
?>

		<!-- Toolbar -->
		<div class="lk-card-toolbar">
			<div class="lk-tabs">
				<span class="lk-tab-link active">
					<?php 
esc_html_e( 'All Students', 'learnkit' );
?>
					<span class="lk-tab-count"><?php 
echo (int) $total;
?></span>
				</span>
			</div>
			<div class="lk-toolbar-right">
				<form method="get" action="<?php 
echo esc_url( admin_url( 'admin.php' ) );
?>" class="lk-stu-toolbar" id="lk-stu-toolbar">
					<?php 
echo wp_kses( \LearnKit\Admin\Screens::form_fields( 'learnkit-students' ), [
    'input' => [
        'type'  => [],
        'name'  => [],
        'value' => [],
    ],
] );
?>

					<div class="lk-search-box">
						<span class="dashicons dashicons-search"></span>
						<input type="search" name="s" value="<?php 
echo esc_attr( $search );
?>"
						       placeholder="<?php 
esc_attr_e( 'Search students…', 'learnkit' );
?>">
					</div>

					<?php 
$active_count = (int) (bool) $f_status + (int) (bool) $f_enroll + (int) (bool) $f_course + (int) (bool) $f_date_from + (int) (bool) $f_date_to;
?>
					<div class="lk-stu-filter-wrap">
						<button type="button" class="lk-stu-filter-btn <?php 
echo ( $active_count ? 'is-active' : '' );
?>" id="lk-stu-filter-btn" aria-haspopup="true" aria-expanded="false">
							<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M2 3h12l-4.5 5.5V14L6.5 12V8.5L2 3z"/>
							</svg>
							<span><?php 
esc_html_e( 'Filters', 'learnkit' );
?></span>
							<?php 
if ( $active_count ) {
    ?><span class="lk-stu-filter-count"><?php 
    echo (int) $active_count;
    ?></span><?php 
}
?>
						</button>

						<div class="lk-stu-filter-pop" id="lk-stu-filter-pop" hidden>
							<div class="lk-stu-filter-row">
								<label><?php 
esc_html_e( 'Status', 'learnkit' );
?></label>
								<select name="status">
									<option value=""><?php 
esc_html_e( 'Any', 'learnkit' );
?></option>
									<?php 
foreach ( [
    'active'     => __( 'Active', 'learnkit' ),
    'suspended'  => __( 'Suspended', 'learnkit' ),
    'terminated' => __( 'Terminated', 'learnkit' ),
] as $v => $lbl ) {
    ?>
									<option value="<?php 
    echo esc_attr( $v );
    ?>" <?php 
    selected( $f_status, $v );
    ?>><?php 
    echo esc_html( $lbl );
    ?></option>
									<?php 
}
?>
								</select>
							</div>

							<div class="lk-stu-filter-row">
								<label><?php 
esc_html_e( 'Enrollment', 'learnkit' );
?></label>
								<select name="enrollment_state">
									<option value=""><?php 
esc_html_e( 'Any', 'learnkit' );
?></option>
									<option value="enrolled"  <?php 
selected( $f_enroll, 'enrolled' );
?>><?php 
esc_html_e( 'Has active enrollments', 'learnkit' );
?></option>
									<option value="completed" <?php 
selected( $f_enroll, 'completed' );
?>><?php 
esc_html_e( 'Has completed a course', 'learnkit' );
?></option>
									<option value="none"      <?php 
selected( $f_enroll, 'none' );
?>><?php 
esc_html_e( 'Not enrolled in anything', 'learnkit' );
?></option>
								</select>
							</div>

							<div class="lk-stu-filter-row">
								<label><?php 
esc_html_e( 'Course', 'learnkit' );
?></label>
								<select name="course_id">
									<option value="0"><?php 
esc_html_e( 'Any course', 'learnkit' );
?></option>
									<?php 
$courses_for_filter = get_posts( [
    'post_type'      => 'learnkit_course',
    'post_status'    => ['publish', 'draft', 'private'],
    'posts_per_page' => 200,
    'orderby'        => 'title',
    'order'          => 'ASC',
] );
foreach ( $courses_for_filter as $cp ) {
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

							<div class="lk-stu-filter-row">
								<label><?php 
esc_html_e( 'Registered', 'learnkit' );
?></label>
								<div class="lk-stu-filter-dates">
									<input type="date" name="date_from" value="<?php 
echo esc_attr( $f_date_from );
?>" placeholder="<?php 
esc_attr_e( 'From', 'learnkit' );
?>">
									<span aria-hidden="true">→</span>
									<input type="date" name="date_to"   value="<?php 
echo esc_attr( $f_date_to );
?>"   placeholder="<?php 
esc_attr_e( 'To', 'learnkit' );
?>">
								</div>
							</div>

							<div class="lk-stu-filter-actions">
								<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-students' ) );
?>" class="lk-stu-filter-reset"><?php 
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

		<?php 
wp_enqueue_script( 'learnkit-student-filter' );
?>

		<!-- Table -->
		<table class="lk-data-table">
			<thead>
				<tr>
					<th><input type="checkbox" id="lk-select-all"></th>
					<th><?php 
esc_html_e( 'Student', 'learnkit' );
?></th>
					<th><?php 
esc_html_e( 'Email', 'learnkit' );
?></th>
					<th><?php 
esc_html_e( 'Mobile', 'learnkit' );
?></th>
					<th><?php 
esc_html_e( 'Enrolled', 'learnkit' );
?></th>
					<th><?php 
esc_html_e( 'Completed', 'learnkit' );
?></th>
					<th><?php 
esc_html_e( 'Registered', 'learnkit' );
?></th>
					<th><?php 
esc_html_e( 'Action', 'learnkit' );
?></th>
				</tr>
			</thead>
			<tbody>
			<?php 
$lk_action_nonce = wp_create_nonce( 'learnkit_student_action' );
if ( $students ) {
    foreach ( $students as $student ) {
        $avatar = get_avatar_url( $student->ID, [
            'size' => 36,
        ] );
        $view_url = \LearnKit\Admin\Screens::url( 'learnkit-students', [
            'action'     => 'view',
            'student_id' => $student->ID,
        ] );
        $unenroll_nonce = wp_create_nonce( 'learnkit_unenroll_student_' . $student->ID );
        $student_status = \LearnKit\Modules\StudentManager::get_status( (int) $student->ID );
        ?>
				<tr>
					<td><input type="checkbox" class="lk-row-check" value="<?php 
        echo (int) $student->ID;
        ?>"></td>
					<td>
						<div class="lk-cell-student">
							<img src="<?php 
        echo esc_url( $avatar );
        ?>" alt="" class="lk-student-avatar">
							<div>
								<div class="lk-cell-title"><?php 
        echo esc_html( $student->display_name );
        ?></div>
								<div class="lk-cell-meta">ID: <?php 
        echo (int) $student->ID;
        ?></div>
							</div>
						</div>
					</td>
					<td style="font-size:13px;"><?php 
        echo esc_html( $student->user_email );
        ?></td>
					<td style="font-size:13px;"><?php 
        $lk_mobile = learnkit_get_user_phone( (int) $student->ID );
        echo ( $lk_mobile ? esc_html( $lk_mobile ) : '<span style="color:var(--lk-text-muted);">—</span>' );
        ?></td>
					<td style="font-size:13px; font-weight:600;"><?php 
        echo (int) $student->enrollment_count;
        ?></td>
					<td style="font-size:13px;"><?php 
        echo (int) $student->completed_count;
        ?></td>
					<td style="font-size:13px; color:var(--lk-text-muted);">
						<?php 
        echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $student->user_registered ) ) );
        ?>
					</td>
					<td>
						<div class="lk-action-cell">
							<a href="<?php 
        echo esc_url( $view_url );
        ?>" class="lk-action-icon-btn" title="<?php 
        esc_attr_e( 'View Profile', 'learnkit' );
        ?>">
								<span class="dashicons dashicons-visibility"></span>
							</a>
							<div class="lk-dots-wrap">
								<button type="button" class="lk-dots-btn" aria-label="<?php 
        esc_attr_e( 'More actions', 'learnkit' );
        ?>">•••</button>
								<div class="lk-dots-menu">
									<a href="<?php 
        echo esc_url( $view_url );
        ?>">
										<span class="dashicons dashicons-visibility"></span>
										<?php 
        esc_html_e( 'View Profile', 'learnkit' );
        ?>
									</a>
									<a href="<?php 
        echo esc_url( get_edit_user_link( $student->ID ) );
        ?>">
										<span class="dashicons dashicons-edit"></span>
										<?php 
        esc_html_e( 'Edit User', 'learnkit' );
        ?>
									</a>
									<?php 
        if ( \LearnKit\Core\ModuleRegistry::is_active( 'manual-enrollment' ) ) {
            ?>
									<a href="#" class="lk-stu-enroll" data-uid="<?php 
            echo (int) $student->ID;
            ?>"
									   data-name="<?php 
            echo esc_attr( $student->display_name );
            ?>"
									   data-email="<?php 
            echo esc_attr( $student->user_email );
            ?>">
										<span class="dashicons dashicons-welcome-learn-more"></span>
										<?php 
            esc_html_e( 'Enroll Student', 'learnkit' );
            ?>
									</a>
									<?php 
        }
        ?>
									<?php 
        if ( 'active' === $student_status ) {
            ?>
									<a href="#" class="lk-stu-row-act" data-act="suspend" data-uid="<?php 
            echo (int) $student->ID;
            ?>">
										<span class="dashicons dashicons-pause"></span>
										<?php 
            esc_html_e( 'Suspend', 'learnkit' );
            ?>
									</a>
									<?php 
        } else {
            ?>
									<a href="#" class="lk-stu-row-act" data-act="activate" data-uid="<?php 
            echo (int) $student->ID;
            ?>">
										<span class="dashicons dashicons-controls-play"></span>
										<?php 
            esc_html_e( 'Reactivate', 'learnkit' );
            ?>
									</a>
									<?php 
        }
        ?>
									<?php 
        if ( 'terminated' !== $student_status ) {
            ?>
									<a href="#" class="lk-stu-row-act" data-act="terminate" data-uid="<?php 
            echo (int) $student->ID;
            ?>" style="color:#9a3412;">
										<span class="dashicons dashicons-warning"></span>
										<?php 
            esc_html_e( 'Terminate', 'learnkit' );
            ?>
									</a>
									<?php 
        }
        ?>
									<?php 
        if ( current_user_can( 'manage_options' ) ) {
            ?>
									<a href="#" class="lk-stu-row-act" data-act="delete" data-uid="<?php 
            echo (int) $student->ID;
            ?>" style="color:#991b1b;">
										<span class="dashicons dashicons-trash"></span>
										<?php 
            esc_html_e( 'Delete', 'learnkit' );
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
					<td colspan="8">
						<div class="lk-empty-state">
							<span class="dashicons dashicons-groups"></span>
							<h3><?php 
    esc_html_e( 'No Students Found', 'learnkit' );
    ?></h3>
							<p><?php 
    esc_html_e( 'Students appear here once they enroll in a course.', 'learnkit' );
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
        /* translators: 1: first row, 2: last row, 3: total */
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
    echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-students', array_merge( $learnkit_filters, [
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

<?php 
include LEARNKIT_PLUGIN_DIR . 'admin/partials/_lk-ui-modal.php';
?>

<?php 
wp_enqueue_script( 'learnkit-student-list' );
wp_add_inline_script( 'learnkit-student-list', 'var learnkitStudentList = ' . wp_json_encode( [
    'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
    'lkActionNonce' => $lk_action_nonce,
    'i18n'          => [
        'suspendStudent'            => __( 'Suspend student', 'learnkit' ),
        'theyWillLoseAccess'        => __( 'They will lose access until reactivated.', 'learnkit' ),
        'suspend'                   => __( 'Suspend', 'learnkit' ),
        'terminateStudent'          => __( 'Terminate student', 'learnkit' ),
        'allActiveEnrollmentsWill'  => __( 'All active enrollments will be revoked.', 'learnkit' ),
        'terminate'                 => __( 'Terminate', 'learnkit' ),
        'deleteStudent'             => __( 'Delete student', 'learnkit' ),
        'permanentlyDeleteThisUser' => __( 'Permanently delete this user and all their enrollments? This cannot be undone.', 'learnkit' ),
        'delete'                    => __( 'Delete', 'learnkit' ),
        'done'                      => __( 'Done', 'learnkit' ),
        'actionFailed'              => __( 'Action failed', 'learnkit' ),
    ],
] ) . ';', 'before' );