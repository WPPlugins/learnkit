<?php

/**
 * Settings section: Advanced → Notification
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
learnkit_heading( __( 'Notification Channels', 'learnkit' ) );
$learnkit_channels_text = __( 'The notification log and the email templates are on the Notifications page. Per-event email settings are on the Email tab.', 'learnkit' );
$learnkit_channels_args = [];
if ( function_exists( 'learnkit_fs' ) ) {
}
?>
<p style="font-size:13px;color:#6b7280;margin-top:0;">
	<?php 
echo esc_html( $learnkit_channels_text );
?>
</p>
<p>
	<a class="lk-btn lk-btn-outline" href="<?php 
echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-notifications', $learnkit_channels_args ) );
?>">
		<?php 
esc_html_e( 'Open notification settings', 'learnkit' );
?>
	</a>
</p>
