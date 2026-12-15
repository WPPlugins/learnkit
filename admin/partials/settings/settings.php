<?php

/**
 * Admin Settings Page — vertical sidebar layout.
 *
 * URL params:
 *   ?page=learnkit-settings                         → General
 *   ?page=learnkit-settings&section=brand           → Brand & Style
 *   ?page=learnkit-settings&section=pages&sub=course → Pages > Course Page
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'Insufficient permissions.', 'learnkit' ) );
}
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-settings' );
$section = ( $learnkit_args['section'] ? $learnkit_args['section'] : 'general' );
$sub = $learnkit_args['sub'];
$lk_offline_module = \LearnKit\Core\ModuleRegistry::is_active( 'offline-payment' );
$lk_offline_gateway = $lk_offline_module && (bool) get_option( 'learnkit_gateway_offline_enabled' );
$lk_woo_active = false;
// ── Section registry ──────────────────────────────────────────────────────────
$payments_subs = [
    'engine' => __( 'eCommerce Engine', 'learnkit' ),
];
// The tab is there whenever the add-on is active, so the bank details can be set up before the gateway
// is switched on (the tab itself says when the gateway is still off).
if ( $lk_offline_module ) {
    $payments_subs['offline'] = __( 'Offline Payment', 'learnkit' );
}
// Redirect away from hidden sub-tabs
if ( $section === 'payments' ) {
    if ( $sub === 'offline' && !$lk_offline_module ) {
        $sub = 'engine';
    }
}
$lk_multi_currency_active = false;
$lk_advanced_subs = [
    'notification' => __( 'Notification', 'learnkit' ),
];
$lk_advanced_subs['analytics'] = __( 'Analytics', 'learnkit' );
$nav = [
    'general'      => [
        'label' => __( 'General', 'learnkit' ),
        'icon'  => 'dashicons-admin-settings',
    ],
    'brand'        => [
        'label' => __( 'Brand & Style', 'learnkit' ),
        'icon'  => 'dashicons-art',
    ],
    'pages'        => [
        'label' => __( 'Pages', 'learnkit' ),
        'icon'  => 'dashicons-admin-page',
        'subs'  => [
            'course'         => __( 'Course Page', 'learnkit' ),
            'learn'          => __( 'Learn Page', 'learnkit' ),
            'instructor'     => __( 'Instructor Page', 'learnkit' ),
            'student'        => __( 'Student Page', 'learnkit' ),
            'dashboard'      => __( 'Dashboard Page', 'learnkit' ),
            'password-reset' => __( 'Password Reset Page', 'learnkit' ),
        ],
    ],
    'email'        => [
        'label' => __( 'Email', 'learnkit' ),
        'icon'  => 'dashicons-email-alt',
    ],
    'payments'     => [
        'label' => __( 'Payments', 'learnkit' ),
        'icon'  => 'dashicons-cart',
        'subs'  => $payments_subs,
    ],
    'form-builder' => [
        'label' => __( 'Form Builder', 'learnkit' ),
        'icon'  => 'dashicons-feedback',
        'subs'  => [
            'instructor' => __( 'Instructor Form', 'learnkit' ),
            'student'    => __( 'Student Form', 'learnkit' ),
        ],
    ],
    'advanced'     => [
        'label' => __( 'Advanced', 'learnkit' ),
        'icon'  => 'dashicons-admin-tools',
        'subs'  => $lk_advanced_subs,
    ],
];
if ( !$lk_multi_currency_active && 'currency' === $section ) {
    // Addon disabled — bounce back to General.
    $section = 'general';
}
// Normalise sub — missing, unknown or hidden sub-tab → first sub-tab of the section.
if ( isset( $nav[$section]['subs'] ) && (!$sub || !isset( $nav[$section]['subs'][$sub] )) ) {
    $sub = array_key_first( $nav[$section]['subs'] );
}
// ── File resolver ─────────────────────────────────────────────────────────────
if ( !function_exists( 'learnkit_settings_section_file' ) ) {
    function learnkit_settings_section_file(  string $section, string $sub  ) : string {
        $map = [
            'general'      => 'general',
            'brand'        => 'brand-style',
            'pages'        => 'pages-' . (( $sub ?: 'course' )),
            'email'        => 'email',
            'payments'     => 'payments-' . (( $sub ?: 'engine' )),
            'form-builder' => 'form-builder-' . (( $sub ?: 'instructor' )),
            'advanced'     => 'advanced-' . (( $sub ?: 'notification' )),
        ];
        $slug = $map[$section] ?? 'general';
        return LEARNKIT_PLUGIN_DIR . 'admin/settings/sections/' . $slug . '.php';
    }

}
$section_file = learnkit_settings_section_file( $section, $sub );
?>

<div class="wrap learnkit-page">
<?php 
echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-settings' ) );
?>

	<!-- ── Page header: Title + Save ─────────────────────────────────── -->
	<div class="lks-header">
		<h1><?php 
esc_html_e( 'Settings', 'learnkit' );
?></h1>
		<button type="button" id="lk-settings-save-btn" class="lk-btn lk-btn-primary" style="min-width:110px;">
			<?php 
esc_html_e( 'Save Changes', 'learnkit' );
?>
		</button>
	</div>

	<!-- ── Two-column layout ─────────────────────────────────────────── -->
	<div class="lks-layout">

		<!-- Sidebar -->
		<nav class="lks-sidebar" aria-label="<?php 
esc_attr_e( 'Settings navigation', 'learnkit' );
?>">
		<?php 
$prev_had_subs = false;
foreach ( $nav as $sec_slug => $sec ) {
    $has_subs = !empty( $sec['subs'] );
    $is_active = $section === $sec_slug;
    if ( $prev_had_subs && !$has_subs ) {
        echo '<div class="lks-nav-divider"></div>';
    }
    $prev_had_subs = $has_subs;
    $cls = 'lks-nav-item' . (( $is_active ? ' active' : '' )) . (( $has_subs && $is_active ? ' open' : '' ));
    ?>
			<?php 
    if ( $has_subs ) {
        ?>
			<button class="<?php 
        echo esc_attr( $cls );
        ?>"
			        data-toggle="lks-sub-<?php 
        echo esc_attr( $sec_slug );
        ?>"
			        type="button">
				<span class="lks-nav-item-left">
					<span class="dashicons <?php 
        echo esc_attr( $sec['icon'] );
        ?>"></span>
					<?php 
        echo esc_html( $sec['label'] );
        ?>
				</span>
				<span class="lks-chevron">▾</span>
			</button>
			<div class="lks-subnav <?php 
        echo ( $is_active ? 'open' : '' );
        ?>"
			     id="lks-sub-<?php 
        echo esc_attr( $sec_slug );
        ?>">
				<div class="lks-subnav-inner">
				<?php 
        foreach ( $sec['subs'] as $sub_slug => $sub_label ) {
            $sub_url = \LearnKit\Admin\Screens::url( 'learnkit-settings', [
                'section' => $sec_slug,
                'sub'     => $sub_slug,
            ] );
            $sub_active = $is_active && $sub === $sub_slug;
            ?>
				<a href="<?php 
            echo esc_url( $sub_url );
            ?>"
				   class="<?php 
            echo ( $sub_active ? 'active' : '' );
            ?>">
					<?php 
            echo esc_html( $sub_label );
            ?>
				</a>
				<?php 
        }
        ?>
				</div>
			</div>

			<?php 
    } else {
        ?>
			<a href="<?php 
        echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-settings', [
            'section' => $sec_slug,
        ] ) );
        ?>"
			   class="<?php 
        echo esc_attr( $cls );
        ?>">
				<span class="lks-nav-item-left">
					<span class="dashicons <?php 
        echo esc_attr( $sec['icon'] );
        ?>"></span>
					<?php 
        echo esc_html( $sec['label'] );
        ?>
				</span>
			</a>
			<?php 
    }
    ?>
		<?php 
}
?>
		</nav>

		<!-- Content card -->
		<div class="lks-content">
			<div class="lks-card">
				<div class="lks-card-body">
					<form id="lk-settings-form" autocomplete="off">
						<?php 
wp_nonce_field( 'learnkit_save_settings', '_lk_settings_nonce' );
?>
						<input type="hidden" name="section" value="<?php 
echo esc_attr( $section );
?>">
						<input type="hidden" name="sub"     value="<?php 
echo esc_attr( $sub );
?>">
						<div class="lks-section-wrap">
						<?php 
if ( file_exists( $section_file ) ) {
    include $section_file;
} else {
    /* translators: %s: value */
    $learnkit_not_found = __( 'Section not found: %s', 'learnkit' );
    echo '<p style="color:#9ca3af;font-size:13px;margin:0;">' . esc_html( sprintf( $learnkit_not_found, $section . (( $sub ? '/' . $sub : '' )) ) ) . '</p>';
}
?>
						</div>
					</form>
				</div>
			</div>
		</div>

	</div><!-- .lks-layout -->
</div><!-- .wrap -->

<!-- Toast -->
<div id="lk-settings-toast">
	<span class="dashicons dashicons-yes-alt" style="font-size:15px;width:15px;height:15px;"></span>
	<span id="lk-toast-msg"><?php 
esc_html_e( 'Settings saved.', 'learnkit' );
?></span>
</div>

<?php 
wp_enqueue_script( 'learnkit-settings' );
wp_add_inline_script( 'learnkit-settings', 'var learnkitSettings = ' . wp_json_encode( [
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
    'section' => (string) $section,
    'sub'     => (string) $sub,
    'i18n'    => [
        'saving'        => __( 'Saving…', 'learnkit' ),
        'settingsSaved' => __( 'Settings saved.', 'learnkit' ),
        'saveFailed'    => __( 'Save failed.', 'learnkit' ),
        'networkError'  => __( 'Network error.', 'learnkit' ),
    ],
] ) . ';', 'before' );