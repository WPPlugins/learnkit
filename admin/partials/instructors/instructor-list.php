<?php

/**
 * Admin — Instructor Management
 *
 * Tabs: Applications (pending) | Active Instructors | Rejected
 * Actions: approve, reject, view profile, manage courses
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$nonce = wp_create_nonce( 'learnkit_instructor_admin' );
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-instructors' );
$tab = $learnkit_args['status'];
$search = $learnkit_args['s'];
$paged = max( 1, $learnkit_args['paged'] );
$per_page = 20;
$learnkit_page_url = static function ( $n ) use($tab, $search) {
    return \LearnKit\Admin\Screens::url( 'learnkit-instructors', [
        'status' => $tab,
        's'      => $search,
        'paged'  => $n,
    ] );
};
// Count badges
$count_pending = \LearnKit\Modules\InstructorManager::list( [
    'status'   => 'pending',
    'per_page' => 1,
] )['total'];
$count_approved = \LearnKit\Modules\InstructorManager::list( [
    'status'   => 'approved',
    'per_page' => 1,
] )['total'];
$count_rejected = \LearnKit\Modules\InstructorManager::list( [
    'status'   => 'rejected',
    'per_page' => 1,
] )['total'];
$result = \LearnKit\Modules\InstructorManager::list( [
    'status'   => $tab,
    'search'   => $search,
    'per_page' => $per_page,
    'page'     => $paged,
] );
$instructors = $result['items'] ?? [];
$total = (int) ($result['total'] ?? 0);
$total_pages = (int) ceil( $total / $per_page );
$currency = get_option( 'learnkit_currency_symbol', '$' );
$tabs = [
    'pending'  => [
        'label' => __( 'Applications', 'learnkit' ),
        'count' => $count_pending,
    ],
    'approved' => [
        'label' => __( 'Active', 'learnkit' ),
        'count' => $count_approved,
    ],
    'rejected' => [
        'label' => __( 'Rejected', 'learnkit' ),
        'count' => $count_rejected,
    ],
];
?>
<div class="wrap learnkit-page">
<div class="lk-main-card">

	<div class="lk-card-page-header">
		<div class="lk-card-page-header-main">
			<h1 class="lk-page-title"><?php 
esc_html_e( 'Instructors', 'learnkit' );
?></h1>
			<div class="lk-page-actions">
				<button type="button" class="lk-btn lk-btn-primary" id="lk-mi-open-btn">
					<span class="dashicons dashicons-plus-alt2"></span>
					<?php 
esc_html_e( 'Add Instructor', 'learnkit' );
?>
				</button>
			</div>
			<?php 
include LEARNKIT_PLUGIN_DIR . 'admin/partials/instructors/manual-instructor-modal.php';
?>
		</div>
	</div>

	<?php 
echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-instructors' ) );
?>

	<div class="lk-card-toolbar">
		<nav class="lk-tabs">
			<?php 
foreach ( $tabs as $slug => $info ) {
    $active = ( $tab === $slug ? 'active' : '' );
    $url = \LearnKit\Admin\Screens::url( 'learnkit-instructors', [
        'status' => $slug,
    ] );
    ?>
			<a href="<?php 
    echo esc_url( $url );
    ?>" class="lk-tab-link <?php 
    echo esc_attr( $active );
    ?>">
				<?php 
    echo esc_html( $info['label'] );
    ?>
				<span class="lk-tab-count"><?php 
    echo (int) $info['count'];
    ?></span>
			</a>
			<?php 
}
?>
		</nav>
		<div class="lk-toolbar-right">
			<form method="get" action="<?php 
echo esc_url( admin_url( 'admin.php' ) );
?>" style="display:flex;gap:8px;align-items:center;">
				<?php 
echo wp_kses( \LearnKit\Admin\Screens::form_fields( 'learnkit-instructors' ), [
    'input' => [
        'type'  => [],
        'name'  => [],
        'value' => [],
    ],
] );
?>
				<input type="hidden" name="status" value="<?php 
echo esc_attr( $tab );
?>">
				<div class="lk-search-box">
					<span class="dashicons dashicons-search"></span>
					<input type="search" name="s" value="<?php 
echo esc_attr( $search );
?>"
					       placeholder="<?php 
esc_attr_e( 'Search by name or email…', 'learnkit' );
?>">
				</div>
			</form>
		</div>
	</div>

	<table class="lk-data-table">
		<thead>
			<tr>
				<th><?php 
esc_html_e( 'Instructor', 'learnkit' );
?></th>
				<th><?php 
esc_html_e( 'Expertise', 'learnkit' );
?></th>
				<th style="text-align:center;"><?php 
esc_html_e( 'Courses', 'learnkit' );
?></th>
<?php 
?>
				<th><?php 
esc_html_e( 'Applied', 'learnkit' );
?></th>
				<th><?php 
esc_html_e( 'Action', 'learnkit' );
?></th>
			</tr>
		</thead>
		<tbody>
		<?php 
if ( !empty( $instructors ) ) {
    foreach ( $instructors as $user ) {
        $profile = \LearnKit\Modules\InstructorManager::get_profile( $user->ID );
        $course_count = count( \LearnKit\Modules\InstructorManager::get_instructor_courses( $user->ID ) );
        $avatar = get_avatar_url( $user->ID, [
            'size' => 40,
        ] );
        $applied = ( $profile['applied_at'] ? mysql2date( get_option( 'date_format' ), $profile['applied_at'] ) : '—' );
        $profile_url = \LearnKit\Admin\Screens::url( 'learnkit-instructors', [
            'view'    => 'profile',
            'user_id' => $user->ID,
        ] );
        $courses_url = \LearnKit\Admin\Screens::url( 'learnkit-instructors', [
            'view'    => 'courses',
            'user_id' => $user->ID,
        ] );
        ?>
		<tr id="lk-instructor-row-<?php 
        echo esc_attr( $user->ID );
        ?>">
			<td>
				<div style="display:flex;align-items:center;gap:10px;">
					<img src="<?php 
        echo esc_url( $avatar );
        ?>" width="36" height="36"
					     style="border-radius:50%;flex-shrink:0;" alt="">
					<div>
						<span style="font-size:13px;font-weight:500;"><?php 
        echo esc_html( $user->display_name );
        ?></span>
						<div style="font-size:11px;color:var(--lk-text-muted);"><?php 
        echo esc_html( $user->user_email );
        ?></div>
					</div>
				</div>
			</td>
			<td style="font-size:13px;color:var(--lk-text-muted);"><?php 
        echo esc_html( ( $profile['expertise'] ?: '—' ) );
        ?></td>
			<td style="text-align:center;">
				<button type="button" class="lk-ic-pill" data-uid="<?php 
        echo (int) $user->ID;
        ?>" data-name="<?php 
        echo esc_attr( $user->display_name );
        ?>" title="<?php 
        esc_attr_e( 'View courses', 'learnkit' );
        ?>">
					<span class="dashicons dashicons-welcome-learn-more" aria-hidden="true"></span>
					<?php 
        echo (int) $course_count;
        ?>
				</button>
			</td>
<?php 
        ?>
			<td style="font-size:12px;color:var(--lk-text-muted);"><?php 
        echo esc_html( $applied );
        ?></td>
			<td>
				<div class="lk-action-cell">
					<?php 
        if ( 'approved' === $tab ) {
            ?>
					<a href="<?php 
            echo esc_url( $profile_url );
            ?>" class="lk-action-icon-btn" title="<?php 
            esc_attr_e( 'View Profile', 'learnkit' );
            ?>">
						<span class="dashicons dashicons-visibility"></span>
					</a>
					<?php 
        }
        ?>
					<div class="lk-dots-wrap">
						<button type="button" class="lk-dots-btn">•••</button>
						<div class="lk-dots-menu">
							<?php 
        // Pending applications only: a rejected applicant re-applies (back to pending) to be reviewed again.
        ?>
							<?php 
        if ( 'pending' === $tab ) {
            ?>
							<button type="button" class="lk-approve-instructor"
							        data-id="<?php 
            echo esc_attr( $user->ID );
            ?>"
							        data-nonce="<?php 
            echo esc_attr( $nonce );
            ?>">
								<span class="dashicons dashicons-yes-alt"></span>
								<?php 
            esc_html_e( 'Approve', 'learnkit' );
            ?>
							</button>
							<?php 
        }
        ?>
							<?php 
        if ( 'pending' === $tab ) {
            ?>
							<button type="button" class="lk-reject-instructor lk-menu-danger"
							        data-id="<?php 
            echo esc_attr( $user->ID );
            ?>">
								<span class="dashicons dashicons-no"></span>
								<?php 
            esc_html_e( 'Reject', 'learnkit' );
            ?>
							</button>
							<?php 
        }
        ?>
							<?php 
        if ( 'approved' === $tab ) {
            ?>
							<a href="<?php 
            echo esc_url( $profile_url );
            ?>">
								<span class="dashicons dashicons-admin-users"></span>
								<?php 
            esc_html_e( 'Profile', 'learnkit' );
            ?>
							</a>
							<a href="<?php 
            echo esc_url( $courses_url );
            ?>">
								<span class="dashicons dashicons-welcome-learn-more"></span>
								<?php 
            esc_html_e( 'Courses', 'learnkit' );
            ?>
							</a>
							<?php 
        }
        ?>
						</div>
					</div>
				</div>

				<!-- Reject reason form (hidden by default) -->
				<div class="lk-reject-form" id="lk-reject-<?php 
        echo esc_attr( $user->ID );
        ?>" style="display:none;margin-top:8px;">
					<textarea rows="2"
					          placeholder="<?php 
        esc_attr_e( 'Reason (optional)…', 'learnkit' );
        ?>"
					          class="lk-reject-reason"
					          style="width:100%;font-size:12px;border:1px solid var(--lk-border);border-radius:6px;padding:6px;"></textarea>
					<button type="button" class="lk-btn lk-btn-primary lk-btn-sm lk-reject-confirm"
					        data-id="<?php 
        echo esc_attr( $user->ID );
        ?>"
					        data-nonce="<?php 
        echo esc_attr( $nonce );
        ?>"
					        style="margin-top:4px;">
						<?php 
        esc_html_e( 'Confirm Reject', 'learnkit' );
        ?>
					</button>
				</div>
			</td>
		</tr>
		<?php 
    }
} else {
    ?>
		<tr class="lk-empty-table">
			<?php 
    $lk_cols = 5;
    ?>
			<td colspan="<?php 
    echo (int) $lk_cols;
    ?>">
				<div class="lk-empty-state">
					<span class="dashicons dashicons-groups" style="font-size:48px;width:48px;height:48px;color:#d1d5db;"></span>
					<h3>
						<?php 
    if ( 'pending' === $tab ) {
        esc_html_e( 'No Pending Applications', 'learnkit' );
    } elseif ( 'approved' === $tab ) {
        esc_html_e( 'No Active Instructors', 'learnkit' );
    } else {
        esc_html_e( 'No Rejected Applications', 'learnkit' );
    }
    ?>
					</h3>
					<p><?php 
    esc_html_e( 'Instructor applications will appear here once users apply.', 'learnkit' );
    ?></p>
				</div>
			</td>
		</tr>
		<?php 
}
?>
		</tbody>
	</table>

	<div class="lk-table-footer">
		<span><?php 
/* translators: 1: number shown, 2: total */
echo esc_html( sprintf( __( 'Showing %1$d out of %2$d', 'learnkit' ), count( $instructors ), (int) $total ) );
?></span>
		<div class="lk-table-footer-right">
			<?php 
if ( $total_pages > 1 ) {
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
    for ($i = max( 1, $paged - 2 ); $i <= min( $total_pages, $paged + 2 ); $i++) {
        ?>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( $i ) );
        ?>" class="<?php 
        echo ( $i === $paged ? 'lk-page-active' : '' );
        ?>"><?php 
        echo (int) $i;
        ?></a>
				<?php 
    }
    ?>
				<?php 
    if ( $paged < $total_pages ) {
        ?>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( $paged + 1 ) );
        ?>">&rsaquo;</a>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( $total_pages ) );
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
</div><!-- .wrap -->

<?php 
wp_enqueue_script( 'learnkit-instructor-list' );
wp_add_inline_script( 'learnkit-instructor-list', 'var learnkitInstructorList = ' . wp_json_encode( [
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
    'i18n'    => [
        'approving'       => __( 'Approving…', 'learnkit' ),
        'anErrorOccurred' => __( 'An error occurred.', 'learnkit' ),
        'approve'         => __( 'Approve', 'learnkit' ),
        'rejecting'       => __( 'Rejecting…', 'learnkit' ),
        'confirmReject'   => __( 'Confirm Reject', 'learnkit' ),
    ],
] ) . ';', 'before' );
?>

<!-- Courses count popup ─────────────────────────────────────────────── -->
<div id="lk-ic-modal" class="lk-ic-modal" role="dialog" aria-modal="true" aria-labelledby="lk-ic-title">
	<div class="lk-ic-dialog">
		<button type="button" class="lk-ic-close" aria-label="<?php 
esc_attr_e( 'Close', 'learnkit' );
?>">&times;</button>
		<header style="margin-bottom:14px;">
			<p style="margin:0;font-size:11.5px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;font-weight:700;"><?php 
esc_html_e( 'Courses', 'learnkit' );
?></p>
			<h2 id="lk-ic-title" style="margin:2px 0 0;font-size:18px;color:#0f172a;"></h2>
		</header>

		<div class="lk-ic-stats" id="lk-ic-stats"></div>

		<div class="lk-ic-list" id="lk-ic-list">
			<p class="lk-ic-empty" style="color:#94a3b8;font-size:13px;text-align:center;padding:18px 0;"><?php 
esc_html_e( 'Loading…', 'learnkit' );
?></p>
		</div>
	</div>
</div>


<?php 
wp_enqueue_script( 'learnkit-instructor-courses' );
wp_add_inline_script( 'learnkit-instructor-courses', 'var learnkitInstructorCourses = ' . wp_json_encode( [
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
    'nonce'   => wp_create_nonce( \LearnKit\Modules\ManualEnrollment::NONCE ),
    'i18n'    => [
        'published'           => __( 'Published', 'learnkit' ),
        'draft'               => __( 'Draft', 'learnkit' ),
        'pending'             => __( 'Pending', 'learnkit' ),
        'private'             => __( 'Private', 'learnkit' ),
        'scheduled'           => __( 'Scheduled', 'learnkit' ),
        'loading'             => __( 'Loading…', 'learnkit' ),
        'total'               => __( 'Total', 'learnkit' ),
        'view'                => __( 'View', 'learnkit' ),
        'edit'                => __( 'Edit', 'learnkit' ),
        'thisInstructorHasNo' => __( 'This instructor has no courses yet.', 'learnkit' ),
    ],
] ) . ';', 'before' );