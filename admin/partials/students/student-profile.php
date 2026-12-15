<?php

/**
 * Student profile view (admin/partials/students/student-profile.php).
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) && !current_user_can( 'learnkit_manage_students' ) ) {
    wp_die( esc_html__( 'Insufficient permissions.', 'learnkit' ) );
}
$student_id = \LearnKit\Admin\Screens::args( 'learnkit-students' )['student_id'];
// Instructors see only students enrolled in a course they manage.
if ( !\LearnKit\Core\Access::can_view_student( $student_id ) ) {
    wp_die( esc_html__( 'You cannot view this student.', 'learnkit' ), '', [
        'response' => 403,
    ] );
}
$profile = \LearnKit\Modules\StudentManager::get_student_profile( $student_id );
if ( !$profile ) {
    echo '<div class="wrap"><h1>' . esc_html__( 'Student not found', 'learnkit' ) . '</h1></div>';
    return;
}
$u = $profile['user'];
$fields = $profile['fields'] ?? [];
// …and only their enrollments in those courses.
$enrollments = \LearnKit\Core\Access::scope_rows( (array) $profile['enrollments'] );
$progress = $profile['progress'];
$status = \LearnKit\Modules\StudentManager::get_status( $student_id );
$nonce = wp_create_nonce( 'learnkit_student_action' );
$back_url = admin_url( 'admin.php?page=learnkit-students' );
$status_pill = [
    'active'     => [
        'bg'    => '#d1fae5',
        'fg'    => '#065f46',
        'label' => __( 'Active', 'learnkit' ),
    ],
    'suspended'  => [
        'bg'    => '#fef3c7',
        'fg'    => '#92400e',
        'label' => __( 'Suspended', 'learnkit' ),
    ],
    'terminated' => [
        'bg'    => '#fee2e2',
        'fg'    => '#991b1b',
        'label' => __( 'Terminated', 'learnkit' ),
    ],
];
$pill = $status_pill[$status];
?>
<div class="wrap learnkit-page" style="max-width:1100px;">

	<p style="margin:8px 0 14px;"><a href="<?php 
echo esc_url( $back_url );
?>" class="button">&larr; <?php 
esc_html_e( 'Back to Students', 'learnkit' );
?></a></p>

	<div style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:24px;display:flex;gap:18px;align-items:center;margin-bottom:18px;">
		<img src="<?php 
echo esc_url( $u['avatar'] );
?>" alt="" style="width:72px;height:72px;border-radius:50%;">
		<div style="flex:1;">
			<h1 style="margin:0 0 4px;font-size:22px;"><?php 
echo esc_html( $u['name'] );
?></h1>
			<p style="margin:0;color:#64748b;font-size:13px;">
				<a href="mailto:<?php 
echo esc_attr( $u['email'] );
?>" style="color:#475569;text-decoration:none;"><?php 
echo esc_html( $u['email'] );
?></a>
				<?php 
if ( $u['phone'] ) {
    ?> · <?php 
    echo esc_html( $u['phone'] );
}
?>
				· <?php 
/* translators: %s: registration date */
printf( esc_html__( 'Joined %s', 'learnkit' ), esc_html( date_i18n( get_option( 'date_format' ), strtotime( $u['registered'] ) ) ) );
?>
			</p>
			<p style="margin:8px 0 0;">
				<span style="display:inline-block;padding:3px 10px;border-radius:999px;background:<?php 
echo esc_attr( $pill['bg'] );
?>;color:<?php 
echo esc_attr( $pill['fg'] );
?>;font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.4px;">
					<?php 
echo esc_html( $pill['label'] );
?>
				</span>
			</p>
		</div>
		<div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;">
			<a href="<?php 
echo esc_url( get_edit_user_link( $student_id ) );
?>" class="button"><?php 
esc_html_e( 'Edit User', 'learnkit' );
?></a>
			<?php 
if ( 'active' === $status ) {
    ?>
				<button type="button" class="button lk-stu-act" data-act="suspend"><?php 
    esc_html_e( 'Suspend', 'learnkit' );
    ?></button>
			<?php 
} else {
    ?>
				<button type="button" class="button lk-stu-act" data-act="activate"><?php 
    esc_html_e( 'Reactivate', 'learnkit' );
    ?></button>
			<?php 
}
?>
			<?php 
if ( 'terminated' !== $status ) {
    ?>
				<button type="button" class="button lk-stu-act" data-act="terminate" style="color:#92400e;border-color:#fde68a;"><?php 
    esc_html_e( 'Terminate', 'learnkit' );
    ?></button>
			<?php 
}
?>
			<?php 
if ( current_user_can( 'manage_options' ) ) {
    ?>
				<button type="button" class="button button-link-delete lk-stu-act" data-act="delete" style="color:#991b1b;"><?php 
    esc_html_e( 'Delete', 'learnkit' );
    ?></button>
			<?php 
}
?>
		</div>
	</div>

	<?php 
if ( !empty( $u['bio'] ) || !empty( $fields ) ) {
    ?>
	<div style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:20px 24px;margin-bottom:18px;">
		<h2 style="margin:0 0 14px;font-size:16px;"><?php 
    esc_html_e( 'Details', 'learnkit' );
    ?></h2>

		<?php 
    if ( !empty( $u['bio'] ) ) {
        ?>
		<div style="margin:0 0 16px;">
			<div style="font-size:11.5px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.4px;margin-bottom:4px;"><?php 
        esc_html_e( 'Biography', 'learnkit' );
        ?></div>
			<p style="margin:0;color:#334155;font-size:13.5px;line-height:1.6;white-space:pre-line;"><?php 
        echo esc_html( $u['bio'] );
        ?></p>
		</div>
		<?php 
    }
    ?>

		<?php 
    if ( !empty( $fields ) ) {
        ?>
		<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:14px;">
			<?php 
        foreach ( $fields as $f ) {
            ?>
			<div>
				<div style="font-size:11.5px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.4px;margin-bottom:2px;"><?php 
            echo esc_html( $f['label'] );
            ?></div>
				<div style="font-size:13.5px;color:#334155;">
					<?php 
            if ( !empty( $f['is_url'] ) ) {
                ?>
						<a href="<?php 
                echo esc_url( $f['value'] );
                ?>" target="_blank" rel="noopener noreferrer" style="color:#6366f1;text-decoration:none;word-break:break-all;"><?php 
                echo esc_html( $f['value'] );
                ?></a>
					<?php 
            } else {
                ?>
						<?php 
                echo esc_html( $f['value'] );
                ?>
					<?php 
            }
            ?>
				</div>
			</div>
			<?php 
        }
        ?>
		</div>
		<?php 
    }
    ?>
	</div>
	<?php 
}
?>

	<div style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:20px 24px;">
		<h2 style="margin:0 0 14px;font-size:16px;"><?php 
esc_html_e( 'Enrollments', 'learnkit' );
?></h2>
		<?php 
if ( empty( $enrollments ) ) {
    ?>
			<p style="color:#94a3b8;font-size:13px;margin:0;"><?php 
    esc_html_e( 'No enrollments yet.', 'learnkit' );
    ?></p>
		<?php 
} else {
    $lk_pi_active = false;
    ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php 
    esc_html_e( 'Course', 'learnkit' );
    ?></th>
<?php 
    ?>
						<th style="width:140px;"><?php 
    esc_html_e( 'Status', 'learnkit' );
    ?></th>
						<th style="width:140px;"><?php 
    esc_html_e( 'Progress', 'learnkit' );
    ?></th>
						<th style="width:160px;"><?php 
    esc_html_e( 'Enrolled', 'learnkit' );
    ?></th>
					</tr>
				</thead>
				<tbody>
				<?php 
    foreach ( $enrollments as $e ) {
        $pct = (float) ($progress[$e->course_id] ?? 0);
        ?>
					<tr>
						<td><a href="<?php 
        echo esc_url( get_edit_post_link( (int) $e->course_id ) );
        ?>"><?php 
        echo esc_html( ( $e->course_title ?: get_the_title( (int) $e->course_id ) ) );
        ?></a></td>
<?php 
        ?>
						<td><?php 
        echo esc_html( ucfirst( (string) $e->status ) );
        ?></td>
						<td>
							<div style="display:flex;align-items:center;gap:8px;">
								<div style="flex:1;height:6px;background:#e5e7eb;border-radius:3px;overflow:hidden;">
									<div style="width:<?php 
        echo (int) $pct;
        ?>%;height:100%;background:#6366f1;"></div>
								</div>
								<span style="font-size:12px;color:#475569;font-variant-numeric:tabular-nums;"><?php 
        echo (int) $pct;
        ?>%</span>
							</div>
						</td>
						<td><?php 
        echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $e->enrolled_at ) ) );
        ?></td>
					</tr>
				<?php 
    }
    ?>
				</tbody>
			</table>
		<?php 
}
?>
	</div>

</div>

<?php 
include LEARNKIT_PLUGIN_DIR . 'admin/partials/_lk-ui-modal.php';
?>

<?php 
wp_enqueue_script( 'learnkit-student-profile' );
wp_add_inline_script( 'learnkit-student-profile', 'var learnkitStudentProfile = ' . wp_json_encode( [
    'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
    'nonce'     => $nonce,
    'studentId' => (int) $student_id,
    'backUrl'   => $back_url,
    'i18n'      => [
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