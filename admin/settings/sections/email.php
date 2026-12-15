<?php

/**
 * Settings section: Email
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
learnkit_heading( __( 'General', 'learnkit' ) );
learnkit_text_row(
    'learnkit_email_from_name',
    __( 'Name', 'learnkit' ),
    __( 'The name used for all outgoing emails.', 'learnkit' ),
    get_bloginfo( 'name' )
);
learnkit_text_row(
    'learnkit_email_from_address',
    __( 'Mail Address', 'learnkit' ),
    __( 'The email used as the From email address.', 'learnkit' ),
    get_option( 'admin_email' ),
    'email'
);
// The only LearnKit credit. Off by default: nothing is printed unless the admin switches it on.
learnkit_toggle_row(
    'learnkit_show_powered_by',
    __( 'Show "Powered by LearnKit" credit', 'learnkit' ),
    __( 'Adds a "Powered by LearnKit" line to the footer of the emails LearnKit sends. Off by default.', 'learnkit' ),
    0
);
// Footer Text: the White Label module's email footer (premium edition only).
if ( function_exists( 'learnkit_fs' ) ) {
}
learnkit_heading( __( 'Notifications', 'learnkit' ) );
?>
<p style="font-size:12px;color:#6b7280;margin-top:0;">
	<?php 
esc_html_e( 'Choose which events send a notification email.', 'learnkit' );
?>
</p>
<?php 
$lk_email_master = (bool) learnkit_opt( 'learnkit_email_notifications_enabled', 1 );
// default ON
?>
<div class="lk-setting-row" style="margin-bottom:12px;">
	<div class="lk-setting-row-label">
		<strong><?php 
esc_html_e( 'Enable Email Notifications', 'learnkit' );
?></strong>
		<span><?php 
esc_html_e( 'Master switch. When off, no notification emails are sent — regardless of the per-event email toggles below.', 'learnkit' );
?></span>
	</div>
	<div class="lk-setting-row-control">
		<label class="lk-toggle">
			<input type="hidden" name="learnkit_email_notifications_enabled" value="0">
			<input type="checkbox" name="learnkit_email_notifications_enabled" value="1" <?php 
checked( $lk_email_master );
?>>
			<span class="lk-toggle__slider"></span>
		</label>
	</div>
</div>

<table class="lk-notification-table">
	<thead>
		<tr>
			<th><?php 
esc_html_e( 'Event', 'learnkit' );
?></th>
			<th><?php 
esc_html_e( 'Email', 'learnkit' );
?></th>
			<th><?php 
esc_html_e( 'Template', 'learnkit' );
?></th>
		</tr>
	</thead>
	<tbody>
<?php 
// Rows are driven directly by the notification engine's event slugs, so the
// option keys (learnkit_notify_{slug}_email) always match the events the
// engine actually fires — no mapping table, no drift. The engine reads them in
// email_event_enabled() / is_channel_enabled().
$events = ( class_exists( 'LearnKit_Notification_Engine' ) ? \LearnKit_Notification_Engine::get_events() : [] );
foreach ( $events as $slug => $def ) {
    $row_label = ( is_array( $def ) && !empty( $def['label'] ) ? $def['label'] : $slug );
    ?>
<tr>
	<td><?php 
    echo esc_html( $row_label );
    ?></td>
	<?php 
    foreach ( ['email'] as $channel ) {
        $opt_key = 'learnkit_notify_' . $slug . '_' . $channel;
        $val = (bool) learnkit_opt( $opt_key, 1 );
        ?>
	<td>
		<label class="lk-toggle">
			<?php 
        /* Hidden 0 first so unchecked toggles persist as 0 (checkbox 1 wins when checked). */
        ?>
			<input type="hidden" name="<?php 
        echo esc_attr( $opt_key );
        ?>" value="0">
			<input type="checkbox" name="<?php 
        echo esc_attr( $opt_key );
        ?>" value="1" <?php 
        checked( $val );
        ?>>
			<span class="lk-toggle__slider"></span>
		</label>
	</td>
	<?php 
    }
    ?>
	<td>
		<button type="button" class="lk-tpl-edit lk-btn lk-btn-outline lk-btn-sm" title="<?php 
    esc_attr_e( 'Edit email template', 'learnkit' );
    ?>"
		        data-event="<?php 
    echo esc_attr( $slug );
    ?>" data-label="<?php 
    echo esc_attr( $row_label );
    ?>">
			<span class="dashicons dashicons-edit" style="font-size:15px;width:15px;height:15px;"></span>
		</button>
	</td>
</tr>
<?php 
}
?>
	</tbody>
</table>

<div style="margin-top:20px;">
	<a href="<?php 
echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-settings', [
    'section' => 'email',
    'edit'    => 'template',
] ) );
?>"
	   class="lk-btn lk-btn-outline" style="font-size:13px;">
		<span class="dashicons dashicons-edit" style="font-size:14px;width:14px;height:14px;margin-right:4px;"></span>
		<?php 
esc_html_e( 'Edit Email Templates', 'learnkit' );
?>
	</a>
</div>

<?php 
// ── Per-event template editor modal ────────────────────────────────
$lk_tpl_nonce = wp_create_nonce( 'learnkit_notifications_admin' );
?>
<div id="lk-tpl-modal" class="lk-tpl-modal" hidden>
	<div class="lk-tpl-modal__overlay"></div>
	<div class="lk-tpl-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="lk-tpl-modal-title">
		<div class="lk-tpl-modal__head">
			<h3 id="lk-tpl-modal-title" style="margin:0;font-size:16px;"><?php 
esc_html_e( 'Edit Email Template', 'learnkit' );
?></h3>
			<button type="button" class="lk-tpl-modal__close" aria-label="<?php 
esc_attr_e( 'Close', 'learnkit' );
?>">&times;</button>
		</div>
		<p id="lk-tpl-modal-event" style="margin:0 0 12px;color:#64748b;font-size:13px;"></p>
		<label style="display:block;font-weight:600;margin-bottom:4px;font-size:13px;"><?php 
esc_html_e( 'Subject', 'learnkit' );
?></label>
		<input type="text" id="lk-tpl-subject" class="lk-input" style="width:100%;box-sizing:border-box;margin-bottom:12px;">
		<label style="display:block;font-weight:600;margin-bottom:4px;font-size:13px;"><?php 
esc_html_e( 'Body (HTML)', 'learnkit' );
?></label>
		<textarea id="lk-tpl-body" rows="12" class="lk-input" style="width:100%;box-sizing:border-box;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12px;"></textarea>
		<p style="font-size:11px;color:#94a3b8;margin:4px 0 14px;"><?php 
esc_html_e( 'HTML is wrapped automatically in the branded email layout. Placeholders like {course_title} are filled at send time.', 'learnkit' );
?></p>
		<div style="display:flex;gap:8px;justify-content:flex-end;">
			<button type="button" class="lk-btn lk-btn-outline lk-btn-sm" id="lk-tpl-reset"><?php 
esc_html_e( 'Reset to Default', 'learnkit' );
?></button>
			<button type="button" class="lk-btn lk-btn-primary lk-btn-sm" id="lk-tpl-save"><?php 
esc_html_e( 'Save Template', 'learnkit' );
?></button>
		</div>
	</div>
</div>


<?php 
require_once LEARNKIT_PLUGIN_DIR . 'admin/partials/_lk-ui-modal.php';
wp_enqueue_script( 'learnkit-settings-email' );
wp_add_inline_script( 'learnkit-settings-email', 'var learnkitSettingsEmail = ' . wp_json_encode( [
    'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
    'lkTplNonce' => $lk_tpl_nonce,
    'i18n'       => [
        'loading'              => __( 'Loading…', 'learnkit' ),
        'couldNotLoadTemplate' => __( 'Could not load template', 'learnkit' ),
        'networkError'         => __( 'Network error', 'learnkit' ),
        'templateSaved'        => __( 'Template saved', 'learnkit' ),
        'saveFailed'           => __( 'Save failed', 'learnkit' ),
        'resetToDefault'       => __( 'Reset to default?', 'learnkit' ),
        'thisEventWillUse'     => __( 'This event will use the built-in default email template.', 'learnkit' ),
        'reset'                => __( 'Reset', 'learnkit' ),
        'resetToDefault2'      => __( 'Reset to default', 'learnkit' ),
        'resetFailed'          => __( 'Reset failed', 'learnkit' ),
    ],
] ) . ';', 'before' );