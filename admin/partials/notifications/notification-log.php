<?php

/**
 * Admin — Notifications
 *
 * Tabs: Notification Log | Email Templates (the premium edition adds more)
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$nonce = wp_create_nonce( 'learnkit_notifications_admin' );
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-notifications' );
$tab = $learnkit_args['ntab'];
$tabs = [
    'log'       => __( 'Notification Log', 'learnkit' ),
    'templates' => __( 'Email Templates', 'learnkit' ),
];
if ( !isset( $tabs[$tab] ) ) {
    $tab = 'log';
}
?>
<div class="wrap learnkit-page">
<div class="lk-main-card">

	<div class="lk-card-page-header">
		<div class="lk-card-page-header-main">
			<h1 class="lk-page-title"><?php 
esc_html_e( 'Notifications', 'learnkit' );
?></h1>
		</div>
	</div>

	<div class="lk-card-toolbar" style="border-bottom:1px solid var(--lk-border);">
		<nav class="lk-tabs">
			<?php 
foreach ( $tabs as $slug => $label ) {
    $active = ( $slug === $tab ? 'active' : '' );
    $url = \LearnKit\Admin\Screens::url( 'learnkit-notifications', [
        'ntab' => $slug,
    ] );
    ?>
			<a href="<?php 
    echo esc_url( $url );
    ?>" class="lk-tab-link <?php 
    echo esc_attr( $active );
    ?>">
				<?php 
    echo esc_html( $label );
    ?>
			</a>
			<?php 
}
?>
		</nav>
	</div>

	<?php 
echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-notifications' ) );
?>

	<div style="padding:0;">

<?php 
// -----------------------------------------------------------------------
// NOTIFICATION LOG TAB
// -----------------------------------------------------------------------
if ( 'log' === $tab ) {
    global $wpdb;
    $filter_user = $learnkit_args['user_id'];
    $filter_event = $learnkit_args['event'];
    $filter_unread = ( $learnkit_args['unread'] ? 1 : 0 );
    $paged = max( 1, $learnkit_args['paged'] );
    $per_page = 30;
    $learnkit_page_url = static function ( $n ) use($filter_user, $filter_event, $filter_unread) {
        return \LearnKit\Admin\Screens::url( 'learnkit-notifications', [
            'ntab'    => 'log',
            'user_id' => $filter_user,
            'event'   => $filter_event,
            'unread'  => $filter_unread,
            'paged'   => $n,
        ] );
    };
    // Optional filters are written as "( %d = 0 OR … )": a 0 switches a filter off.
    $learnkit_values = [
        (int) $filter_user,
        (int) $filter_user,
        ( $filter_event ? 1 : 0 ),
        (string) $filter_event,
        $filter_unread
    ];
    $offset = ($paged - 1) * $per_page;
    $total = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_notifications n WHERE ( %d = 0 OR n.user_id = %d ) AND ( %d = 0 OR n.type = %s ) AND ( %d = 0 OR n.is_read = 0 )",
        $learnkit_values[0],
        $learnkit_values[1],
        $learnkit_values[2],
        $learnkit_values[3],
        $learnkit_values[4]
    ) );
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT n.*, u.display_name FROM {$wpdb->prefix}learnkit_notifications n LEFT JOIN {$wpdb->users} u ON u.ID = n.user_id WHERE ( %d = 0 OR n.user_id = %d ) AND ( %d = 0 OR n.type = %s ) AND ( %d = 0 OR n.is_read = 0 ) ORDER BY n.created_at DESC LIMIT %d OFFSET %d",
        $learnkit_values[0],
        $learnkit_values[1],
        $learnkit_values[2],
        $learnkit_values[3],
        $learnkit_values[4],
        $per_page,
        $offset
    ) );
    $total_pages = (int) ceil( $total / $per_page );
    $total_notifs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_notifications" );
    $unread_notifs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_notifications WHERE is_read = 0" );
    $events = LearnKit_Notification_Engine::get_events();
    ?>
	<!-- Stats bar -->
	<div style="display:flex;gap:12px;padding:16px;border-bottom:1px solid var(--lk-border,#e5e7eb);flex-wrap:wrap;">
		<div style="background:#eff6ff;border-radius:8px;padding:12px 18px;">
			<p style="margin:0 0 2px;font-size:11px;color:#666;text-transform:uppercase;letter-spacing:.05em;"><?php 
    esc_html_e( 'Total Sent', 'learnkit' );
    ?></p>
			<p style="margin:0;font-size:20px;font-weight:700;color:#1d4ed8;"><?php 
    echo esc_html( number_format( $total_notifs ) );
    ?></p>
		</div>
		<div style="background:#fef2f2;border-radius:8px;padding:12px 18px;">
			<p style="margin:0 0 2px;font-size:11px;color:#666;text-transform:uppercase;letter-spacing:.05em;"><?php 
    esc_html_e( 'Unread', 'learnkit' );
    ?></p>
			<p style="margin:0;font-size:20px;font-weight:700;color:#ef4444;"><?php 
    echo esc_html( number_format( $unread_notifs ) );
    ?></p>
		</div>
	</div>

	<!-- Filters -->
	<div style="padding:12px 16px;border-bottom:1px solid var(--lk-border,#e5e7eb);">
		<form method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
			<?php 
    echo wp_kses( \LearnKit\Admin\Screens::form_fields( 'learnkit-notifications' ), [
        'input' => [
            'type'  => [],
            'name'  => [],
            'value' => [],
        ],
    ] );
    ?>
			<input type="hidden" name="ntab" value="log">
			<input type="number" name="user_id" placeholder="<?php 
    esc_attr_e( 'User ID', 'learnkit' );
    ?>"
			       value="<?php 
    echo esc_attr( ( $filter_user ?: '' ) );
    ?>"
			       style="width:90px;padding:6px 8px;border:1px solid var(--lk-border);border-radius:6px;font-size:13px;">
			<select name="event" class="lk-modal-select" style="width:160px;">
				<option value=""><?php 
    esc_html_e( 'All Events', 'learnkit' );
    ?></option>
				<?php 
    foreach ( $events as $slug => $def ) {
        ?>
				<option value="<?php 
        echo esc_attr( $slug );
        ?>" <?php 
        selected( $filter_event, $slug );
        ?>>
					<?php 
        echo esc_html( $def['label'] );
        ?>
				</option>
				<?php 
    }
    ?>
			</select>
			<label style="font-size:13px;display:flex;align-items:center;gap:5px;">
				<input type="checkbox" name="unread" value="1" <?php 
    checked( $filter_unread, 1 );
    ?>>
				<?php 
    esc_html_e( 'Unread only', 'learnkit' );
    ?>
			</label>
			<button type="submit" class="lk-btn lk-btn-outline lk-btn-sm"><?php 
    esc_html_e( 'Filter', 'learnkit' );
    ?></button>
			<a href="<?php 
    echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-notifications', [
        'ntab' => 'log',
    ] ) );
    ?>" class="lk-btn lk-btn-outline lk-btn-sm"><?php 
    esc_html_e( 'Reset', 'learnkit' );
    ?></a>
		</form>
	</div>

	<table class="lk-data-table">
		<thead>
			<tr>
				<th><?php 
    esc_html_e( 'User', 'learnkit' );
    ?></th>
				<th><?php 
    esc_html_e( 'Event', 'learnkit' );
    ?></th>
				<th><?php 
    esc_html_e( 'Title / Message', 'learnkit' );
    ?></th>
				<th style="text-align:center;"><?php 
    esc_html_e( 'Read', 'learnkit' );
    ?></th>
				<th><?php 
    esc_html_e( 'Sent', 'learnkit' );
    ?></th>
			</tr>
		</thead>
		<tbody>
		<?php 
    if ( empty( $rows ) ) {
        ?>
		<tr class="lk-empty-table">
			<td colspan="5">
				<div class="lk-empty-state">
					<span class="dashicons dashicons-bell" style="font-size:48px;width:48px;height:48px;color:#d1d5db;"></span>
					<h3><?php 
        esc_html_e( 'No Notifications Found', 'learnkit' );
        ?></h3>
					<p><?php 
        esc_html_e( 'Notification logs will appear here once they are sent.', 'learnkit' );
        ?></p>
				</div>
			</td>
		</tr>
		<?php 
    } else {
        foreach ( $rows as $notif ) {
            ?>
		<tr style="<?php 
            echo ( !$notif->is_read ? 'background:#eff6ff !important;' : '' );
            ?>">
			<td>
				<div style="display:flex;align-items:center;gap:8px;">
					<?php 
            echo get_avatar( $notif->user_id, 28 );
            ?>
					<span style="font-size:12px;"><?php 
            echo esc_html( ( $notif->display_name ?: '#' . $notif->user_id ) );
            ?></span>
				</div>
			</td>
			<td>
				<span style="background:var(--lk-bg);border-radius:4px;padding:2px 6px;font-size:11px;font-weight:500;">
					<?php 
            echo esc_html( $events[$notif->type]['label'] ?? $notif->type );
            ?>
				</span>
			</td>
			<td>
				<strong style="font-size:12px;"><?php 
            echo esc_html( $notif->title );
            ?></strong>
				<div style="font-size:11px;color:var(--lk-text-muted);"><?php 
            echo esc_html( wp_trim_words( $notif->message, 12 ) );
            ?></div>
			</td>
			<td style="text-align:center;">
				<?php 
            echo ( $notif->is_read ? '<span class="lk-status-pill lk-status-pill--published" style="cursor:default;">' . esc_html__( 'Read', 'learnkit' ) . '</span>' : '<span class="lk-status-pill lk-status-pill--pending" style="cursor:default;">' . esc_html__( 'Unread', 'learnkit' ) . '</span>' );
            ?>
			</td>
			<td style="font-size:11px;color:var(--lk-text-muted);"><?php 
            echo esc_html( wp_date( 'M j, Y g:i a', strtotime( $notif->created_at ) ) );
            ?></td>
		</tr>
		<?php 
        }
    }
    ?>
		</tbody>
	</table>

	<div class="lk-table-footer">
		<span><?php 
    echo esc_html( sprintf(
        /* translators: 1: first row number on this page, 2: last row number on this page, 3: total number of log entries */
        __( 'Showing %1$d–%2$d of %3$d', 'learnkit' ),
        $offset + 1,
        min( $offset + $per_page, $total ),
        $total
    ) );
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

<?php 
    // -----------------------------------------------------------------------
    // EMAIL TEMPLATES TAB
    // -----------------------------------------------------------------------
} elseif ( 'templates' === $tab ) {
    $events = LearnKit_Notification_Engine::get_events();
    $edit_event = ( '' !== $learnkit_args['edit'] ? $learnkit_args['edit'] : array_key_first( $events ) );
    $template = \LearnKit\Modules\NotificationEmail::get_template( $edit_event );
    $available_vars = '{site_name}, {site_url}, {user_name}, {user_email}, {course_title}, {lesson_title}, {quiz_title}, {score}, {badge_name}, {amount}, {order_id}';
    ?>
	<div style="display:grid;grid-template-columns:220px 1fr;gap:0;min-height:500px;">
		<!-- Event list sidebar -->
		<div style="border-right:1px solid var(--lk-border,#e5e7eb);overflow-y:auto;">
			<?php 
    foreach ( $events as $slug => $def ) {
        $is_active = $slug === $edit_event;
        ?>
			<a href="<?php 
        echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-notifications', [
            'ntab' => 'templates',
            'edit' => $slug,
        ] ) );
        ?>"
			   style="display:block;padding:10px 16px;font-size:12px;border-bottom:1px solid var(--lk-border,#e5e7eb);color:<?php 
        echo ( $is_active ? 'var(--lk-primary,#6c5ce7)' : 'var(--lk-text,#1f2937)' );
        ?>;background:<?php 
        echo ( $is_active ? 'var(--lk-primary-light,#f5f3ff)' : 'transparent' );
        ?>;text-decoration:none;font-weight:<?php 
        echo ( $is_active ? '600' : '400' );
        ?>;">
				<?php 
        echo esc_html( $def['label'] );
        ?>
			</a>
			<?php 
    }
    ?>
		</div>

		<!-- Template editor -->
		<div style="padding:20px;">
			<h3 style="margin:0 0 4px;font-size:15px;"><?php 
    echo esc_html( $events[$edit_event]['label'] ?? $edit_event );
    ?></h3>
			<p style="margin:0 0 16px;font-size:11px;color:var(--lk-text-muted);">
				<?php 
    esc_html_e( 'Available variables:', 'learnkit' );
    ?> <code><?php 
    echo esc_html( $available_vars );
    ?></code>
			</p>
			<label style="display:block;font-weight:600;margin-bottom:4px;font-size:13px;"><?php 
    esc_html_e( 'Subject', 'learnkit' );
    ?></label>
			<input type="text" id="lk-tmpl-subject" value="<?php 
    echo esc_attr( $template['subject'] );
    ?>"
			       style="width:100%;margin-bottom:12px;padding:8px;border:1px solid var(--lk-border);border-radius:6px;font-size:13px;">
			<label style="display:block;font-weight:600;margin-bottom:4px;font-size:13px;"><?php 
    esc_html_e( 'Body (HTML)', 'learnkit' );
    ?></label>
			<textarea id="lk-tmpl-body" rows="12"
			          style="width:100%;font-family:monospace;font-size:12px;padding:8px;border:1px solid var(--lk-border);border-radius:6px;"><?php 
    echo esc_textarea( $template['body'] );
    ?></textarea>
			<p style="font-size:11px;color:var(--lk-text-muted);margin:4px 0 14px;"><?php 
    esc_html_e( 'HTML is wrapped automatically in the branded email layout.', 'learnkit' );
    ?></p>
			<div style="display:flex;gap:8px;">
				<button type="button" id="lk-save-tmpl" class="lk-btn lk-btn-primary lk-btn-sm"
				        data-event="<?php 
    echo esc_attr( $edit_event );
    ?>"
				        data-nonce="<?php 
    echo esc_attr( $nonce );
    ?>"><?php 
    esc_html_e( 'Save Template', 'learnkit' );
    ?></button>
				<button type="button" id="lk-reset-tmpl" class="lk-btn lk-btn-outline lk-btn-sm"
				        data-event="<?php 
    echo esc_attr( $edit_event );
    ?>"
				        data-nonce="<?php 
    echo esc_attr( $nonce );
    ?>"><?php 
    esc_html_e( 'Reset to Default', 'learnkit' );
    ?></button>
			</div>
			<div id="lk-tmpl-msg" style="display:none;margin-top:10px;padding:8px 12px;border-radius:6px;font-size:13px;"></div>
		</div>
	</div>

<?php 
} else {
}
?>

	</div><!-- content panel -->

</div><!-- .lk-main-card -->
</div><!-- .wrap -->

<?php 
wp_enqueue_script( 'learnkit-notification-log' );
wp_add_inline_script( 'learnkit-notification-log', 'var learnkitNotificationLog = ' . wp_json_encode( [
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
    'i18n'    => [
        'saving'              => __( 'Saving…', 'learnkit' ),
        'error'               => __( 'Error.', 'learnkit' ),
        'saveTemplate'        => __( 'Save Template', 'learnkit' ),
        'resetThisTemplateTo' => __( 'Reset this template to its default?', 'learnkit' ),
    ],
] ) . ';', 'before' );