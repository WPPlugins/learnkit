<?php

/**
 * Settings section: Payments → eCommerce Engine
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
learnkit_heading( __( 'eCommerce Engine', 'learnkit' ) );
?>
<p style="margin:-6px 0 14px;font-size:12px;color:#6b7280;">
	<?php 
esc_html_e( 'Choose how students pay for your courses. The payment gateways shown below depend on the engine you select.', 'learnkit' );
?>
</p>
<?php 
$current_engine = learnkit_opt( 'learnkit_ecommerce_engine', 'native' );
$engines = [[
    'value'       => 'native',
    'label'       => __( 'LearnKit Native', 'learnkit' ),
    'desc'        => __( 'Built-in checkout with offline payments.', 'learnkit' ),
    'recommended' => true,
    'plugin_file' => '',
    'icon'        => '🛒',
]];
?>
<div class="lk-engine-cards" style="margin-top:16px;">
<?php 
foreach ( $engines as $engine ) {
    $is_active = $current_engine === $engine['value'];
    $plugin_ok = empty( $engine['plugin_file'] ) || is_plugin_active( $engine['plugin_file'] );
    // Availability + reason. WooCommerce additionally needs its add-on toggled on.
    $available = $plugin_ok;
    $reason = __( 'Install and activate the required plugin first.', 'learnkit' );
    $lk_badge = __( 'Plugin Required', 'learnkit' );
    ?>
<div class="lk-engine-card <?php 
    echo ( $engine['recommended'] ? 'recommended' : '' );
    ?>"<?php 
    echo ( $available ? '' : ' style="opacity:.55;"' );
    ?>>
	<div class="lk-engine-card-info">
		<div class="lk-engine-card-icon" style="font-size:20px;"><?php 
    echo esc_html( $engine['icon'] );
    ?></div>
		<div class="lk-engine-card-text">
			<h4>
				<?php 
    echo esc_html( $engine['label'] );
    ?>
				<?php 
    if ( $engine['recommended'] ) {
        ?>
				<span class="lk-engine-badge recommended"><?php 
        esc_html_e( 'Recommended', 'learnkit' );
        ?></span>
				<?php 
    }
    ?>
			</h4>
			<p><?php 
    echo esc_html( $engine['desc'] );
    ?></p>
		</div>
	</div>
	<div style="display:flex;align-items:center;gap:10px;flex-shrink:0;">
		<?php 
    if ( !$available ) {
        ?>
		<span class="lk-engine-badge required" title="<?php 
        echo esc_attr( $reason );
        ?>">
			<?php 
        echo esc_html( $lk_badge );
        ?>
		</span>
		<?php 
    } else {
        ?>
		<label class="lk-toggle">
			<input type="radio" name="learnkit_ecommerce_engine" value="<?php 
        echo esc_attr( $engine['value'] );
        ?>"
			       <?php 
        checked( $current_engine, $engine['value'] );
        ?>
			       style="position:absolute;opacity:0;width:0;height:0;">
			<span class="lk-toggle__slider" style="<?php 
        echo ( $is_active ? 'background:#6c5ce7;' : '' );
        ?>"></span>
		</label>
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
wp_enqueue_script( 'learnkit-settings-ecommerce-engine' );
?>

<?php 
if ( 'native' === $current_engine ) {
    ?>
<div id="lk-native-gateways" style="margin-top:24px;">
<?php 
} else {
    ?>
<div id="lk-native-gateways" style="margin-top:24px;display:none;">
<?php 
}
?>

<?php 
learnkit_heading( __( 'Payment Gateways', 'learnkit' ) );
// ── Helper: gateway section ────────────────────────────────────────────────
if ( !function_exists( 'learnkit_gateway_section' ) ) {
    function learnkit_gateway_section(
        $id,
        $icon,
        $label,
        $enabled_key,
        $fields_html
    ) {
        $enabled = (bool) get_option( $enabled_key );
        ?>
		<div class="lk-gateway-block" style="border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;margin-bottom:12px;">
			<div class="lk-gateway-header" style="display:flex;align-items:center;justify-content:space-between;padding:14px 16px;background:#f9fafb;cursor:pointer;" data-target="lk-gw-fields-<?php 
        echo esc_attr( $id );
        ?>">
				<div style="display:flex;align-items:center;gap:10px;">
					<span style="font-size:22px;line-height:1;"><?php 
        echo esc_html( $icon );
        ?></span>
					<span style="font-size:14px;font-weight:600;color:#111827;"><?php 
        echo esc_html( $label );
        ?></span>
					<?php 
        if ( $enabled ) {
            ?>
					<span style="font-size:11px;background:#d1fae5;color:#065f46;padding:2px 8px;border-radius:20px;font-weight:600;"><?php 
            esc_html_e( 'Active', 'learnkit' );
            ?></span>
					<?php 
        }
        ?>
				</div>
				<div style="display:flex;align-items:center;gap:10px;">
					<label class="lk-toggle" onclick="event.stopPropagation()">
						<?php 
        /* Hidden 0 first — unchecked checkboxes don't submit, and the
        			AJAX save handler skips absent keys, so without this a gateway
        			could never be switched OFF from this page. */
        ?>
						<input type="hidden" name="<?php 
        echo esc_attr( $enabled_key );
        ?>" value="0">
						<input type="checkbox" name="<?php 
        echo esc_attr( $enabled_key );
        ?>" value="1" <?php 
        checked( $enabled );
        ?>
						       onchange="document.getElementById('lk-gw-fields-<?php 
        echo esc_attr( $id );
        ?>').style.display=this.checked?'':'none';">
						<span class="lk-toggle__slider"></span>
					</label>
					<span class="lk-gw-chevron" style="font-size:12px;color:#6b7280;transition:transform .2s;"><?php 
        echo ( $enabled ? '▲' : '▼' );
        ?></span>
				</div>
			</div>
			<div id="lk-gw-fields-<?php 
        echo esc_attr( $id );
        ?>" style="padding:16px;<?php 
        echo ( $enabled ? '' : 'display:none;' );
        ?>border-top:1px solid #e5e7eb;">
				<?php 
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form fields buffered by learnkit_gateway_fields(), which escapes every value it prints.
        echo $fields_html;
        ?>
			</div>
		</div>
		<?php 
    }

}
// ── Helper: standard gateway field set ─────────────────────────────────────
// Renders credential inputs (canonical learnkit_gateway_{id}_{key} names),
// a Test/Sandbox-mode toggle, and the copy-paste webhook URL for the gateway.
if ( !function_exists( 'learnkit_gateway_fields' ) ) {
    function learnkit_gateway_fields(  $gateway_id, $rows  ) {
        ob_start();
        ?>
		<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
		<?php 
        foreach ( $rows as $row ) {
            list( $key, $label, $type, $placeholder ) = $row;
            $full = !empty( $row[4] );
            $opt_name = "learnkit_gateway_{$gateway_id}_{$key}";
            ?>
			<div class="lk-field"<?php 
            echo ( $full ? ' style="grid-column:1/-1;"' : '' );
            ?>>
				<label><?php 
            echo esc_html( $label );
            ?></label>
				<input type="<?php 
            echo esc_attr( $type );
            ?>"
				       name="<?php 
            echo esc_attr( $opt_name );
            ?>"
				       value="<?php 
            echo esc_attr( get_option( $opt_name ) );
            ?>"
				       class="lk-input"
				       placeholder="<?php 
            echo esc_attr( $placeholder );
            ?>">
			</div>
		<?php 
        }
        ?>
		</div>

		<?php 
        // Test / sandbox mode — gateways default to test mode until switched off.
        $tm_name = "learnkit_gateway_{$gateway_id}_test_mode";
        $tm_on = (bool) get_option( $tm_name, true );
        ?>
		<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:14px;padding-top:12px;border-top:1px dashed #e5e7eb;">
			<div>
				<strong style="font-size:13px;color:#111827;"><?php 
        esc_html_e( 'Test / Sandbox Mode', 'learnkit' );
        ?></strong>
				<span style="display:block;font-size:11px;color:#6b7280;"><?php 
        esc_html_e( 'Use the test credentials above and the gateway sandbox environment.', 'learnkit' );
        ?></span>
			</div>
			<label class="lk-toggle">
				<input type="hidden" name="<?php 
        echo esc_attr( $tm_name );
        ?>" value="0">
				<input type="checkbox" name="<?php 
        echo esc_attr( $tm_name );
        ?>" value="1" <?php 
        checked( $tm_on );
        ?>>
				<span class="lk-toggle__slider"></span>
			</label>
		</div>

		<div class="lk-field" style="margin-top:12px;">
			<label><?php 
        esc_html_e( 'Webhook URL', 'learnkit' );
        ?></label>
			<input type="text" readonly value="<?php 
        echo esc_attr( rest_url( 'learnkit/v1/webhook/' . $gateway_id ) );
        ?>" class="lk-input" onclick="this.select();">
			<span style="font-size:11px;color:#6b7280;margin-top:4px;display:block;"><?php 
        esc_html_e( 'Add this URL in the gateway dashboard so payment events reach LearnKit.', 'learnkit' );
        ?></span>
		</div>
		<?php 
        return ob_get_clean();
    }

}
// ── Offline Payment ────────────────────────────────────────────────────────
// Gateway is linked to the "Offline Payment" add-on (module).
// The toggle is disabled until the module is active.
$offline_module_active = \LearnKit\Core\ModuleRegistry::is_active( 'offline-payment' );
$offline_settings_url = \LearnKit\Admin\Screens::url( 'learnkit-settings', [
    'section' => 'payments',
    'sub'     => 'offline',
] );
$offline_addons_url = admin_url( 'admin.php?page=learnkit-addons#offline-payment' );
$offline_admin_url = admin_url( 'admin.php?page=learnkit-offline-payments' );
ob_start();
if ( !$offline_module_active ) {
    ?>
	<div style="padding:12px 14px;background:#fef3c7;border:1px solid #fcd34d;border-radius:6px;margin-bottom:10px;">
		<p style="margin:0 0 6px;font-size:13px;color:#92400e;font-weight:600;">
			<?php 
    esc_html_e( 'Offline Payment add-on is disabled.', 'learnkit' );
    ?>
		</p>
		<p style="margin:0;font-size:12px;color:#92400e;">
			<?php 
    esc_html_e( 'Enable the Offline Payment add-on to accept bank transfers and manual payments.', 'learnkit' );
    ?>
		</p>
		<a href="<?php 
    echo esc_url( $offline_addons_url );
    ?>" class="lk-btn lk-btn-primary lk-btn-sm" style="margin-top:10px;">
			<?php 
    esc_html_e( 'Enable Offline Payment Add-on →', 'learnkit' );
    ?>
		</a>
	</div>
<?php 
} else {
    ?>
	<p style="margin:0 0 10px;font-size:13px;color:#374151;">
		<?php 
    esc_html_e( 'Allow students to pay via bank transfer, cash deposit, or any manual method and upload proof for admin review.', 'learnkit' );
    ?>
	</p>
	<div style="display:flex;gap:8px;flex-wrap:wrap;">
		<a href="<?php 
    echo esc_url( $offline_settings_url );
    ?>" class="lk-btn lk-btn-primary lk-btn-sm">
			<?php 
    esc_html_e( 'Configure Banks & Instructions →', 'learnkit' );
    ?>
		</a>
		<a href="<?php 
    echo esc_url( $offline_admin_url );
    ?>" class="lk-btn lk-btn-sm">
			<?php 
    esc_html_e( 'View Offline Payments', 'learnkit' );
    ?>
		</a>
	</div>
<?php 
}
$offline_html = ob_get_clean();
// Render offline gateway — toggle is locked-off when module is inactive.
$offline_enabled = $offline_module_active && (bool) get_option( 'learnkit_gateway_offline_enabled' );
?>
<div class="lk-gateway-block" style="border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;margin-bottom:12px;<?php 
echo ( !$offline_module_active ? 'opacity:.85;' : '' );
?>">
	<div class="lk-gateway-header" style="display:flex;align-items:center;justify-content:space-between;padding:14px 16px;background:#f9fafb;cursor:pointer;" data-target="lk-gw-fields-offline">
		<div style="display:flex;align-items:center;gap:10px;">
			<span style="font-size:22px;line-height:1;">🏦</span>
			<span style="font-size:14px;font-weight:600;color:#111827;"><?php 
esc_html_e( 'Offline / Bank Transfer', 'learnkit' );
?></span>
			<?php 
if ( $offline_enabled ) {
    ?>
				<span style="font-size:11px;background:#d1fae5;color:#065f46;padding:2px 8px;border-radius:20px;font-weight:600;"><?php 
    esc_html_e( 'Active', 'learnkit' );
    ?></span>
			<?php 
} elseif ( !$offline_module_active ) {
    ?>
				<span style="font-size:11px;background:#fef3c7;color:#92400e;padding:2px 8px;border-radius:20px;font-weight:600;"><?php 
    esc_html_e( 'Add-on Required', 'learnkit' );
    ?></span>
			<?php 
}
?>
		</div>
		<div style="display:flex;align-items:center;gap:10px;">
			<label class="lk-toggle" onclick="event.stopPropagation()" <?php 
echo ( $offline_module_active ? '' : 'style="pointer-events:none;opacity:.5;"' );
?> title="<?php 
echo ( $offline_module_active ? '' : esc_attr__( 'Enable the Offline Payment add-on first.', 'learnkit' ) );
?>">
				<input type="checkbox" name="learnkit_gateway_offline_enabled" value="1" <?php 
checked( $offline_enabled );
?> <?php 
disabled( !$offline_module_active );
?>
				       onchange="document.getElementById('lk-gw-fields-offline').style.display=this.checked?'':'none';">
				<span class="lk-toggle__slider"></span>
			</label>
			<span class="lk-gw-chevron" style="font-size:12px;color:#6b7280;transition:transform .2s;"><?php 
echo ( $offline_enabled ? '▲' : '▼' );
?></span>
		</div>
	</div>
	<div id="lk-gw-fields-offline" style="padding:16px;<?php 
echo ( $offline_enabled ? '' : 'display:none;' );
?>border-top:1px solid #e5e7eb;">
		<?php 
echo wp_kses_post( $offline_html );
?>
	</div>
</div>

<?php 
/**
 * Gateway add-ons inject their settings cards here — the settings-UI
 * counterpart of the `learnkit_register_payment_gateways` action.
 * Cards should be rendered with learnkit_gateway_section()/learnkit_gateway_fields().
 */
do_action( 'learnkit_gateway_settings_sections' );
?>

</div><!-- #lk-native-gateways -->

<?php 
wp_enqueue_script( 'learnkit-settings-gateways' );