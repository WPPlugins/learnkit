<?php
/**
 * Settings section: Advanced → Analytics
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

learnkit_heading( __( 'Google Analytics 4', 'learnkit' ) );
learnkit_text_row( 'learnkit_ga4_measurement_id', __( 'GA4 Measurement ID', 'learnkit' ), __( 'Format: G-XXXXXXXXXX. Found in GA4 → Admin → Data Streams. Leave empty to turn Google Analytics off.', 'learnkit' ), 'G-XXXXXXXXXX' );

learnkit_heading( __( 'Meta / Facebook Pixel', 'learnkit' ) );
learnkit_text_row( 'learnkit_meta_pixel_id', __( 'Meta Pixel ID', 'learnkit' ), __( 'Digits only. Found in Meta Events Manager → Data Sources. Leave empty to turn the Pixel off.', 'learnkit' ) );

learnkit_heading( __( 'Data & Privacy', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_analytics_exclude_admins', __( 'Exclude Administrators', 'learnkit' ), __( 'Do not load Google Analytics or the Meta Pixel for logged-in administrators.', 'learnkit' ) );
?>
<p style="font-size:12px;color:#6b7280;margin-top:8px;">
	<?php
	echo wp_kses(
		sprintf(
			/* translators: %s: filter name */
			esc_html__( 'LearnKit does not include a cookie banner. To load tracking only after visitors consent, use a consent plugin that returns false from the %s filter until consent is given.', 'learnkit' ),
			'<code>learnkit_tracking_allowed</code>'
		),
		[ 'code' => [] ]
	);
	?>
</p>
