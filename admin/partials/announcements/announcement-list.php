<?php

/**
 * Admin partial: Announcements with custom LearnKit UI
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
global $wpdb;
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-announcements' );
$action = $learnkit_args['action'];
echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-announcements' ) );
// Show admin notices
if ( $learnkit_args['saved'] ) {
    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Announcement saved successfully.', 'learnkit' ) . '</p></div>';
}
if ( 'missing_fields' === $learnkit_args['error'] ) {
    echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Title and content are required.', 'learnkit' ) . '</p></div>';
}
if ( 'new' === $action || 'edit' === $action ) {
    $ann_id = $learnkit_args['id'];
    $ann = null;
    if ( $ann_id ) {
        $ann = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_announcements WHERE id = %d", $ann_id ) );
    }
    $title = ( $ann ? esc_attr( $ann->title ) : '' );
    $content = ( $ann ? wp_kses_post( $ann->content ) : '' );
    $course_id = ( $ann ? (int) $ann->course_id : 0 );
    $notify_dashboard = ( $ann ? (int) $ann->notify_dashboard : 1 );
    $notify_email = ( $ann ? (int) $ann->notify_email : 0 );
    // Get all courses for the dropdown
    $courses = $wpdb->get_results( "\n\t\tSELECT ID, post_title FROM {$wpdb->posts}\n\t\tWHERE post_type = 'learnkit_course' AND post_status = 'publish'\n\t\tORDER BY post_title ASC\n\t" );
    ?>
	<div class="wrap learnkit-page">
		<form method="post" id="lk-announcement-form">
			<?php 
    wp_nonce_field( 'learnkit_save_announcement', '_lk_ann_nonce' );
    ?>
			<input type="hidden" name="lk_ann_id" value="<?php 
    echo esc_attr( $ann_id );
    ?>">

			<!-- Sticky topbar with breadcrumb + save button -->
			<div class="lk-editor-topbar">
				<div class="lk-editor-topbar-left">
					<a href="<?php 
    echo esc_url( add_query_arg( 'page', 'learnkit-announcements', admin_url( 'admin.php' ) ) );
    ?>"><?php 
    esc_html_e( 'Announcements', 'learnkit' );
    ?></a>
					<span style="margin:0 8px;color:#9ca3af;">›</span>
					<span><?php 
    echo ( $ann_id ? esc_html__( 'Edit Announcement', 'learnkit' ) : esc_html__( 'New Announcement', 'learnkit' ) );
    ?></span>
				</div>
				<div class="lk-editor-topbar-right">
					<button type="submit" class="lk-btn lk-btn-primary">
						<?php 
    echo ( $ann_id ? esc_html__( 'Update Announcement', 'learnkit' ) : esc_html__( 'Publish Announcement', 'learnkit' ) );
    ?>
					</button>
				</div>
			</div>

			<!-- Two-column editor body -->
			<div class="lk-editor-body" style="margin-top:20px;">

				<!-- Main column: Content card -->
				<div class="lk-editor-main">
					<div class="lk-card">
						<div class="lk-card-head">
							<h3><?php 
    esc_html_e( 'Announcement Content', 'learnkit' );
    ?></h3>
						</div>
						<div class="lk-card-body">

							<!-- Title field -->
							<div class="lk-field">
								<label class="lk-label">
									<?php 
    esc_html_e( 'Title', 'learnkit' );
    ?>
									<span style="color:#ef4444;">*</span>
								</label>
								<input type="text" name="lk_ann_title" id="lk_ann_title" class="lk-input" value="<?php 
    echo esc_attr( $title );
    ?>" placeholder="<?php 
    esc_attr_e( 'Announcement title...', 'learnkit' );
    ?>" required>
								<span class="lk-field-hint"><?php 
    esc_html_e( 'A clear, concise title for this announcement.', 'learnkit' );
    ?></span>
							</div>

							<!-- Content field -->
							<div class="lk-field" style="margin-top:20px;">
								<label class="lk-label">
									<?php 
    esc_html_e( 'Content', 'learnkit' );
    ?>
									<span style="color:#ef4444;">*</span>
								</label>
								<?php 
    wp_editor( $content, 'lk_ann_content', [
        'textarea_name' => 'lk_ann_content',
        'media_buttons' => false,
        'textarea_rows' => 8,
        'tinymce'       => [
            'toolbar1' => 'bold,italic,underline,separator,bullist,numlist,separator,link,unlink',
        ],
        'quicktags'     => false,
    ] );
    ?>
								<span class="lk-field-hint" style="margin-top:8px;display:block;"><?php 
    esc_html_e( 'Rich text editor with bold, italic, lists, and links.', 'learnkit' );
    ?></span>
							</div>

						</div>
					</div>
				</div>

				<!-- Sidebar: Target Audience + Notification Channels -->
				<div class="lk-editor-sidebar">

					<!-- Target Audience Card -->
					<div class="lk-card" style="margin-bottom:16px;">
						<div class="lk-card-head">
							<h3><?php 
    esc_html_e( 'Target Audience', 'learnkit' );
    ?></h3>
						</div>
						<div class="lk-card-body">

							<!-- Course select -->
							<div class="lk-field">
								<label class="lk-label">
									<?php 
    esc_html_e( 'Course', 'learnkit' );
    ?>
									<span style="color:#ef4444;">*</span>
								</label>
								<select name="lk_ann_course_id" id="lk_ann_course_id" class="lk-select" required>
									<option value="0"><?php 
    esc_html_e( '— All Students —', 'learnkit' );
    ?></option>
									<?php 
    foreach ( (array) $courses as $c ) {
        ?>
										<option value="<?php 
        echo esc_attr( $c->ID );
        ?>"<?php 
        selected( $course_id, $c->ID );
        ?>>
											<?php 
        echo esc_html( $c->post_title );
        ?>
										</option>
									<?php 
    }
    ?>
								</select>
								<span class="lk-field-hint"><?php 
    esc_html_e( 'Who should receive this announcement?', 'learnkit' );
    ?></span>
							</div>

<?php 
    ?>

						</div>
					</div>

					<!-- Notification Channels Card -->
					<div class="lk-card">
						<div class="lk-card-head">
							<h3><?php 
    esc_html_e( 'Notification Channels', 'learnkit' );
    ?></h3>
						</div>
						<div class="lk-card-body">

							<!-- Dashboard toggle -->
							<div class="lk-field">
								<label style="display:flex;align-items:center;gap:8px;margin-bottom:0;cursor:pointer;font-weight:500;font-size:13px;">
									<input type="checkbox" name="lk_ann_notify_dashboard" value="1" <?php 
    checked( $notify_dashboard, 1 );
    ?> style="margin:0;cursor:pointer;">
									<?php 
    esc_html_e( 'Dashboard Bell', 'learnkit' );
    ?>
								</label>
								<span class="lk-field-hint" style="margin-top:6px;"><?php 
    esc_html_e( 'Show a notification bell in the student dashboard.', 'learnkit' );
    ?></span>
							</div>

							<!-- Email toggle -->
							<div class="lk-field" style="margin-top:14px;">
								<label style="display:flex;align-items:center;gap:8px;margin-bottom:0;cursor:pointer;font-weight:500;font-size:13px;">
									<input type="checkbox" name="lk_ann_notify_email" value="1" <?php 
    checked( $notify_email, 1 );
    ?> style="margin:0;cursor:pointer;">
									<?php 
    esc_html_e( 'Send Email', 'learnkit' );
    ?>
								</label>
								<span class="lk-field-hint" style="margin-top:6px;"><?php 
    esc_html_e( 'Send the announcement via branded HTML email.', 'learnkit' );
    ?></span>
							</div>

						</div>
					</div>

				</div>

			</div>

		</form>
	</div>

	<?php 
    ?>

	<?php 
    return;
}
// ============================================================
// LIST VIEW
// ============================================================
// Load announcements from the database
$announcements = $wpdb->get_results( "\n\tSELECT a.*, c.post_title as course_title\n\tFROM {$wpdb->prefix}learnkit_announcements a\n\tLEFT JOIN {$wpdb->posts} c ON c.ID = a.course_id AND c.post_type = 'learnkit_course'\n\tORDER BY a.created_at DESC\n\tLIMIT 50\n" );
?>
<div class="wrap learnkit-page">

	<!-- Header with Add New button -->
	<div class="lk-editor-topbar" style="margin-bottom:20px;">
		<div class="lk-editor-topbar-left">
			<h1 style="margin:0;font-size:18px;font-weight:600;"><?php 
esc_html_e( 'Announcements', 'learnkit' );
?></h1>
		</div>
		<div class="lk-editor-topbar-right">
			<a href="<?php 
echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-announcements', [
    'action' => 'new',
] ) );
?>" class="lk-btn lk-btn-primary">
				<?php 
esc_html_e( '+ Add New', 'learnkit' );
?>
			</a>
		</div>
	</div>

	<?php 
if ( empty( $announcements ) ) {
    ?>
		<!-- Empty state -->
		<div class="lk-card">
			<div class="lk-card-body" style="text-align:center;padding:40px 32px;">
				<svg style="width:60px;height:60px;margin-bottom:16px;opacity:.5;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M11 5.882V19.24a1.76 1.76 0 002.496 1.597l5.416-3.692a1.76 1.76 0 000-2.99L13.496 9.945a1.76 1.76 0 00-2.496 1.597V5.882m0 0A1.97 1.97 0 019 3.5A2 2 0 0011 1h2a2 2 0 012 2.5m0 0A1.97 1.97 0 0115 3.5"></path></svg>
				<p style="margin:0;font-size:14px;color:#6b7280;">
					<?php 
    esc_html_e( 'No announcements yet. Create one to notify your students.', 'learnkit' );
    ?>
				</p>
			</div>
		</div>
	<?php 
} else {
    ?>
		<!-- Data table -->
		<div class="lk-card">
			<table class="lk-data-table">
				<thead>
					<tr>
						<th><?php 
    esc_html_e( 'Title', 'learnkit' );
    ?></th>
						<th style="width:180px;"><?php 
    esc_html_e( 'Course', 'learnkit' );
    ?></th>
						<th style="width:140px;"><?php 
    esc_html_e( 'Channels', 'learnkit' );
    ?></th>
						<th style="width:140px;"><?php 
    esc_html_e( 'Date', 'learnkit' );
    ?></th>
						<th style="width:90px;text-align:center;"><?php 
    esc_html_e( 'Actions', 'learnkit' );
    ?></th>
					</tr>
				</thead>
				<tbody>
					<?php 
    foreach ( (array) $announcements as $ann ) {
        ?>
						<tr class="lk-table-row" data-ann-id="<?php 
        echo esc_attr( $ann->id );
        ?>">
							<td style="font-weight:500;">
								<a href="<?php 
        echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-announcements', [
            'action' => 'edit',
            'id'     => $ann->id,
        ] ) );
        ?>" style="color:#6c5ce7;text-decoration:none;">
									<?php 
        echo esc_html( $ann->title );
        ?>
								</a>
							</td>
							<td>
								<?php 
        echo ( $ann->course_id ? esc_html( ( $ann->course_title ?: '(Deleted)' ) ) : esc_html__( 'All Students', 'learnkit' ) );
        ?>
							</td>
							<td>
								<div style="display:flex;gap:6px;flex-wrap:wrap;">
									<?php 
        if ( $ann->notify_dashboard ) {
            ?>
										<span class="lk-badge--info" style="font-size:11px;padding:4px 8px;background:#e0e7ff;color:#4c1d95;border-radius:4px;">
											<?php 
            esc_html_e( 'Bell', 'learnkit' );
            ?>
										</span>
									<?php 
        }
        ?>
									<?php 
        if ( $ann->notify_email ) {
            ?>
										<span class="lk-badge--success" style="font-size:11px;padding:4px 8px;background:#dcfce7;color:#166534;border-radius:4px;">
											<?php 
            esc_html_e( 'Email', 'learnkit' );
            ?>
										</span>
									<?php 
        }
        ?>
								</div>
							</td>
							<td style="font-size:12px;color:#6b7280;">
								<?php 
        echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $ann->created_at ) ) );
        ?>
							</td>
							<td style="text-align:center;">
								<a href="<?php 
        echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-announcements', [
            'action' => 'edit',
            'id'     => $ann->id,
        ] ) );
        ?>" class="lk-btn lk-btn-xs" style="display:inline-block;margin-right:4px;">
									<?php 
        esc_html_e( 'Edit', 'learnkit' );
        ?>
								</a>
								<button type="button" class="lk-btn lk-btn-xs lk-btn-delete" data-ann-id="<?php 
        echo esc_attr( $ann->id );
        ?>" style="display:inline-block;">
									<?php 
        esc_html_e( 'Delete', 'learnkit' );
        ?>
								</button>
							</td>
						</tr>
					<?php 
    }
    ?>
				</tbody>
			</table>
		</div>
	<?php 
}
?>

</div>

<?php 
wp_enqueue_script( 'learnkit-announcement-list' );
wp_add_inline_script( 'learnkit-announcement-list', 'var learnkitAnnouncementList = ' . wp_json_encode( [
    'deleteAnnouncementNonce' => wp_create_nonce( 'learnkit_delete_announcement' ),
    'ajaxUrl'                 => admin_url( 'admin-ajax.php' ),
    'i18n'                    => [
        'deleteAnnouncement'  => __( 'Delete announcement?', 'learnkit' ),
        'thisCannotBeUndone'  => __( 'This cannot be undone.', 'learnkit' ),
        'delete'              => __( 'Delete', 'learnkit' ),
        'deleting'            => __( 'Deleting…', 'learnkit' ),
        'announcementDeleted' => __( 'Announcement deleted', 'learnkit' ),
        'deleteFailed'        => __( 'Delete failed', 'learnkit' ),
        'networkError'        => __( 'Network error', 'learnkit' ),
    ],
] ) . ';', 'before' );