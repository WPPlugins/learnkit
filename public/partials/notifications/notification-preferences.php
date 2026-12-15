<?php

/**
 * Student Notification Preferences Page
 *
 * Lets students toggle each notification channel per event type.
 * Embedded in student dashboard or as a standalone page.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !is_user_logged_in() ) {
    wp_safe_redirect( wp_login_url( get_permalink() ) );
    exit;
}
$user_id = get_current_user_id();
$events = LearnKit_Notification_Engine::get_events();
$prefs = LearnKit_Notification_Engine::get_user_preferences( $user_id );
$channels = ['dashboard', 'email'];
$channel_labels = [
    'dashboard' => [__( 'Dashboard', 'learnkit' ), '🔔'],
    'email'     => [__( 'Email', 'learnkit' ), '✉️'],
];
// Hide channels that are globally disabled.
$visible_channels = array_filter( $channels, function ( $ch ) {
    return true;
} );
learnkit_get_header();
?>

<div class="lk-notification-prefs" style="max-width:760px;margin:0 auto;">
	<h2 style="margin-bottom:4px;"><?php 
esc_html_e( 'Notification Preferences', 'learnkit' );
?></h2>
	<p style="color:#888;margin-bottom:20px;font-size:13px;"><?php 
esc_html_e( 'Choose which notifications you want to receive and through which channels.', 'learnkit' );
?></p>

	<div id="lk-prefs-msg" style="display:none;padding:10px 14px;border-radius:6px;margin-bottom:14px;font-size:13px;"></div>

<?php 
?>

	<!-- Preferences grid -->
	<form id="lk-prefs-form">
		<?php 
wp_nonce_field( 'learnkit_notification_prefs', 'lk_prefs_nonce' );
?>
		<div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;overflow:hidden;">

			<!-- Header row -->
			<div style="display:grid;grid-template-columns:1fr <?php 
echo esc_attr( str_repeat( '80px ', count( $visible_channels ) ) );
?>;padding:10px 16px;border-bottom:2px solid #e0e0e0;background:#fafafa;">
				<div style="font-size:12px;font-weight:700;color:#555;text-transform:uppercase;"><?php 
esc_html_e( 'Event', 'learnkit' );
?></div>
				<?php 
foreach ( $visible_channels as $ch ) {
    ?>
				<div style="text-align:center;font-size:11px;font-weight:700;color:#555;text-transform:uppercase;">
					<?php 
    echo esc_html( $channel_labels[$ch][1] );
    ?><br>
					<?php 
    echo esc_html( $channel_labels[$ch][0] );
    ?>
				</div>
				<?php 
}
?>
			</div>

			<!-- Event rows -->
			<?php 
foreach ( $events as $event_slug => $event_def ) {
    ?>
			<div style="display:grid;grid-template-columns:1fr <?php 
    echo esc_attr( str_repeat( '80px ', count( $visible_channels ) ) );
    ?>;padding:12px 16px;border-bottom:1px solid #f0f0f0;align-items:center;">
				<div>
					<p style="margin:0;font-size:13px;font-weight:600;color:#1f2937;"><?php 
    echo esc_html( $event_def['label'] );
    ?></p>
				</div>
				<?php 
    foreach ( $visible_channels as $ch ) {
        $key = $event_slug . '|' . $ch;
        $enabled = ( isset( $prefs[$key] ) ? $prefs[$key] : true );
        ?>
				<div style="text-align:center;">
					<label class="lk-toggle" style="display:inline-flex;align-items:center;cursor:pointer;position:relative;">
						<input type="checkbox" name="prefs[<?php 
        echo esc_attr( $key );
        ?>]" value="1"
							<?php 
        checked( $enabled );
        ?>
							style="width:0;height:0;opacity:0;position:absolute;">
						<span style="display:inline-block;width:36px;height:20px;border-radius:10px;background:<?php 
        echo ( $enabled ? '#6d28d9' : '#d1d5db' );
        ?>;position:relative;transition:background .2s;">
							<span style="position:absolute;top:2px;left:<?php 
        echo ( $enabled ? '18px' : '2px' );
        ?>;width:16px;height:16px;border-radius:50%;background:#fff;transition:left .2s;box-shadow:0 1px 3px rgba(0,0,0,.2);"></span>
						</span>
					</label>
				</div>
				<?php 
    }
    ?>
			</div>
			<?php 
}
?>
		</div>

		<div style="margin-top:16px;display:flex;gap:10px;align-items:center;">
			<button type="button" id="lk-save-prefs" class="button button-primary"
				data-nonce="<?php 
echo esc_attr( wp_create_nonce( 'learnkit_notification_prefs' ) );
?>">
				<?php 
esc_html_e( 'Save Preferences', 'learnkit' );
?>
			</button>
			<label style="font-size:13px;">
				<input type="checkbox" id="lk-global-optout" <?php 
checked( (bool) learnkit_get_meta_with_legacy(
    'user',
    $user_id,
    '_learnkit_notification_optout_all',
    '_lk_notification_optout_all'
) );
?>>
				<?php 
esc_html_e( 'Pause all notifications', 'learnkit' );
?>
			</label>
		</div>
	</form>
</div>

<?php 
wp_enqueue_script( 'learnkit-notification-preferences' );
wp_add_inline_script( 'learnkit-notification-preferences', 'var learnkitNotificationPreferences = ' . wp_json_encode( [
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
    'i18n'    => [
        'saving'          => __( 'Saving…', 'learnkit' ),
        'error'           => __( 'Error.', 'learnkit' ),
        'savePreferences' => __( 'Save Preferences', 'learnkit' ),
    ],
] ) . ';', 'before' );
// learnkitUI helper (toasts/confirm) — not auto-injected on the front end.
require_once LEARNKIT_PLUGIN_DIR . 'admin/partials/_lk-ui-modal.php';
learnkit_get_footer();