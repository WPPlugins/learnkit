<?php

/**
 * Add-ons / Modules manager page.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$all_modules = array_values( array_filter( \LearnKit\Core\ModuleRegistry::all_labeled(), ['\\LearnKit\\Core\\ModuleRegistry', 'visible_in_list'] ) );
$categories = \LearnKit\Core\ModuleRegistry::categories();
$active_ids = \LearnKit\Core\ModuleRegistry::get_active();
$plugin_deps = \LearnKit\Core\ModuleRegistry::get_plugin_deps();
$settings_map = \LearnKit\Core\ModuleRegistry::get_settings_urls();
$manage_map = \LearnKit\Core\ModuleRegistry::get_manage_urls();
// Group modules by category
$grouped = [];
foreach ( $all_modules as $module ) {
    $grouped[$module['category']][] = $module;
}
?>

<div class="wrap learnkit-page learnkit-addons-page">

	<div class="lk-addons-body">

		<?php 
// ── Toolbar ─────────────────────────────────────────────────
?>
		<div class="lk-addons-toolbar">
			<div class="lk-addons-toolbar__left">
				<input
					type="search"
					id="lk-addon-search"
					class="lk-addon-search"
					placeholder="<?php 
esc_attr_e( 'Search add-ons…', 'learnkit' );
?>"
				>
			</div>
			<div class="lk-addons-toolbar__right">
				<button class="lk-filter-btn lk-filter-btn--active" data-filter="all"><?php 
esc_html_e( 'All', 'learnkit' );
?></button>
				<button class="lk-filter-btn" data-filter="active"><?php 
esc_html_e( 'Active', 'learnkit' );
?></button>
				<button class="lk-filter-btn" data-filter="inactive"><?php 
esc_html_e( 'Inactive', 'learnkit' );
?></button>
			</div>
		</div>

		<?php 
// ── Category tabs ───────────────────────────────────────────
?>
		<div class="lk-addon-cats" id="lk-addon-cats">
			<?php 
foreach ( $categories as $slug => $label ) {
    ?>
				<?php 
    $count = 0;
    if ( 'all' === $slug ) {
        $count = count( $all_modules );
    } elseif ( isset( $grouped[$slug] ) ) {
        $count = count( $grouped[$slug] );
    }
    if ( 'all' !== $slug && 0 === $count ) {
        continue;
    }
    ?>
				<button
					class="lk-cat-tab<?php 
    echo ( 'all' === $slug ? ' lk-cat-tab--active' : '' );
    ?>"
					data-cat="<?php 
    echo esc_attr( $slug );
    ?>"
				>
					<?php 
    echo esc_html( $label );
    ?>
					<span class="lk-cat-count"><?php 
    echo esc_html( $count );
    ?></span>
				</button>
			<?php 
}
?>
		</div>

		<?php 
// ── Module sections ─────────────────────────────────────────
?>
		<?php 
foreach ( $grouped as $cat_slug => $modules ) {
    $cat_label = $categories[$cat_slug] ?? $cat_slug;
    $cat_active = count( array_filter( $modules, fn( $m ) => in_array( $m['id'], $active_ids, true ) ) );
    ?>
		<div class="lk-addon-section" data-section="<?php 
    echo esc_attr( $cat_slug );
    ?>">

			<div class="lk-addon-section__header">
				<h2 class="lk-addon-section__title"><?php 
    echo esc_html( $cat_label );
    ?></h2>
				<span class="lk-addon-section__meta">
					<?php 
    /* translators: 1: active count 2: total count */
    printf( esc_html__( '%1$d/%2$d Active', 'learnkit' ), (int) $cat_active, count( $modules ) );
    ?>
				</span>
			</div>

			<div class="lk-addon-grid">
				<?php 
    foreach ( $modules as $module ) {
        $mid = $module['id'];
        $is_active = in_array( $mid, $active_ids, true );
        $is_core = !empty( $module['is_core'] );
        $is_pro = !empty( $module['pro'] );
        $is_new = !empty( $module['new'] );
        $is_soon = !empty( $module['coming_soon'] );
        // Premium edition only: a paid module the active plan does not
        // include, or whose code is absent, is locked and never shown as active.
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // Third-party plugin dependency check
        $dep = $plugin_deps[$mid] ?? null;
        $dep_missing = false;
        $dep_installed = false;
        if ( $dep ) {
            $dep_installed = file_exists( WP_PLUGIN_DIR . '/' . $dep['file'] );
            $dep_missing = !is_plugin_active( $dep['file'] );
            /* translators: %s: plugin name */
            $dep_activate_title = sprintf( __( '%s is installed but not active. Click to activate.', 'learnkit' ), $dep['name'] );
            /* translators: %s: plugin name */
            $dep_install_title = sprintf( __( 'Requires %s. Click to install.', 'learnkit' ), $dep['name'] );
        }
        // Settings URL and manage URL
        $settings_url = $settings_map[$mid] ?? null;
        $manage_url = $manage_map[$mid] ?? null;
        ?>
				<div
					class="lk-addon-card<?php 
        echo ( $is_active ? ' lk-addon-card--active' : '' );
        echo ( $is_core ? ' lk-addon-card--core' : '' );
        ?>"
					data-id="<?php 
        echo esc_attr( $mid );
        ?>"
					data-cat="<?php 
        echo esc_attr( $module['category'] );
        ?>"
					data-name="<?php 
        echo esc_attr( strtolower( $module['name'] ) );
        ?>"
					data-active="<?php 
        echo ( $is_active ? '1' : '0' );
        ?>"
				>
					<div class="lk-addon-card__header">

						<?php 
        // Icon
        ?>
						<div class="lk-addon-icon" style="background:<?php 
        echo esc_attr( $module['icon_color'] );
        ?>; color:<?php 
        echo esc_attr( $module['icon_fg'] );
        ?>;">
							<?php 
        echo wp_kses( learnkit_addon_icon( $module['icon'], $module['icon_fg'] ), learnkit_allowed_svg_html() );
        ?>
						</div>

						<?php 
        // Badges
        ?>
						<div class="lk-addon-badges">
							<?php 
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        ?>
							<?php 
        if ( $is_pro ) {
            ?>
								<span class="lk-badge-pill lk-badge-pill--pro"><?php 
            esc_html_e( 'Pro', 'learnkit' );
            ?></span>
							<?php 
        }
        ?>
							<?php 
        if ( $is_new ) {
            ?>
								<span class="lk-badge-pill lk-badge-pill--new"><?php 
            esc_html_e( 'New', 'learnkit' );
            ?></span>
							<?php 
        }
        ?>
							<?php 
        if ( $is_soon ) {
            ?>
								<span class="lk-badge-pill lk-badge-pill--soon"><?php 
            esc_html_e( 'Coming soon', 'learnkit' );
            ?></span>
							<?php 
        }
        ?>
							<?php 
        if ( $is_core ) {
            ?>
								<span class="lk-badge-pill lk-badge-pill--core"><?php 
            esc_html_e( 'Core', 'learnkit' );
            ?></span>
							<?php 
        }
        ?>
							<?php 
        if ( $dep && $dep_missing ) {
            ?>
								<?php 
            if ( $dep_installed ) {
                ?>
									<a href="<?php 
                echo esc_url( admin_url( 'plugins.php' ) );
                ?>" class="lk-badge-pill lk-badge-pill--dep" title="<?php 
                echo esc_attr( $dep_activate_title );
                ?>">
										<?php 
                esc_html_e( 'Activate', 'learnkit' );
                ?> <?php 
                echo esc_html( $dep['name'] );
                ?>
									</a>
								<?php 
            } else {
                ?>
									<a href="<?php 
                echo esc_url( admin_url( 'plugin-install.php?s=' . urlencode( $dep['name'] ) . '&tab=search&type=term' ) );
                ?>" class="lk-badge-pill lk-badge-pill--dep" title="<?php 
                echo esc_attr( $dep_install_title );
                ?>">
										<?php 
                esc_html_e( 'Install', 'learnkit' );
                ?> <?php 
                echo esc_html( $dep['name'] );
                ?>
									</a>
								<?php 
            }
            ?>
							<?php 
        }
        ?>
						</div>

						<?php 
        // Action buttons — only shown when module is active
        ?>
						<?php 
        if ( $is_active ) {
            ?>
						<div class="lk-addon-actions">

							<?php 
            // Settings gear — shown when module has a settings tab
            ?>
							<?php 
            if ( !$is_core && $settings_url ) {
                ?>
							<a
								href="<?php 
                echo esc_url( $settings_url );
                ?>"
								class="lk-addon-action-btn lk-addon-action-btn--settings"
								title="<?php 
                esc_attr_e( 'Settings', 'learnkit' );
                ?>"
							>
								<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
							</a>
							<?php 
            }
            ?>

							<?php 
            // Manage button — shown when module has a management page
            ?>
							<?php 
            if ( $manage_url ) {
                ?>
							<a
								href="<?php 
                echo esc_url( $manage_url );
                ?>"
								class="lk-addon-action-btn lk-addon-action-btn--manage"
								title="<?php 
                esc_attr_e( 'Manage', 'learnkit' );
                ?>"
							>
								<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
							</a>
							<?php 
            }
            ?>

						</div><!-- .lk-addon-actions -->
						<?php 
        }
        // is_active
        ?>

						<?php 
        // Toggle — disabled for core modules or when required plugin is missing
        ?>
						<?php 
        $toggle_disabled = $is_core || $is_soon || $dep && $dep_missing && !$is_active;
        $toggle_title = '';
        if ( $is_soon ) {
            $toggle_title = __( 'Coming soon — not available yet', 'learnkit' );
        } elseif ( $is_core ) {
            $toggle_title = __( 'Core module — always active', 'learnkit' );
        } elseif ( $dep && $dep_missing ) {
            /* translators: %s: plugin name */
            $toggle_title = sprintf( __( 'Install and activate %s first', 'learnkit' ), $dep['name'] );
        }
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        ?>
						<label class="lk-toggle<?php 
        echo ( $toggle_disabled ? ' lk-toggle--disabled' : '' );
        ?>" title="<?php 
        echo esc_attr( $toggle_title );
        ?>">
							<input
								type="checkbox"
								class="lk-toggle__input lk-module-toggle"
								data-id="<?php 
        echo esc_attr( $mid );
        ?>"
								<?php 
        checked( $is_active );
        ?>
								<?php 
        disabled( $toggle_disabled );
        ?>
							>
							<span class="lk-toggle__slider"></span>
						</label>

					</div><!-- .lk-addon-card__header -->

					<div class="lk-addon-card__body">
						<h3 class="lk-addon-card__name"><?php 
        echo esc_html( $module['name'] );
        ?></h3>
						<p class="lk-addon-card__desc"><?php 
        echo esc_html( $module['desc'] );
        ?></p>
<?php 
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        ?>
					</div>

					<?php 
        if ( $dep && $dep_missing ) {
            ?>
					<div class="lk-addon-dep-notice">
						<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
						<?php 
            if ( $dep_installed ) {
                /* translators: %s: plugin name */
                printf( esc_html__( 'Activate %s to use this module.', 'learnkit' ), '<strong>' . esc_html( $dep['name'] ) . '</strong>' );
            } else {
                /* translators: %s: plugin name */
                printf( esc_html__( 'Requires %s to be installed.', 'learnkit' ), '<strong>' . esc_html( $dep['name'] ) . '</strong>' );
            }
            ?>
					</div>
					<?php 
        }
        ?>

				</div><!-- .lk-addon-card -->
				<?php 
    }
    ?>
			</div><!-- .lk-addon-grid -->

		</div><!-- .lk-addon-section -->
		<?php 
}
?>

		<?php 
// No results message
?>
		<div class="lk-addon-no-results" style="display:none;">
			<p><?php 
esc_html_e( 'No add-ons found.', 'learnkit' );
?></p>
		</div>

<?php 
// The premium edition shows a card for every paid module instead.
$learnkit_list_more_modules = true;
if ( function_exists( 'learnkit_fs' ) ) {
}
if ( $learnkit_list_more_modules ) {
    include __DIR__ . '/more-modules.php';
}
?>
	</div><!-- .lk-addons-body -->
</div><!-- .learnkit-addons-page -->

<?php 
wp_localize_script( 'learnkit-admin', 'learnkitAddons', [
    'nonce'       => wp_create_nonce( 'learnkit_toggle_module' ),
    'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
    'activeIds'   => $active_ids,
    'settingsUrl' => $settings_map,
    'manageUrl'   => $manage_map,
    'i18n'        => [
        'enabled'         => __( 'Module enabled.', 'learnkit' ),
        'disabled'        => __( 'Module disabled.', 'learnkit' ),
        'error'           => __( 'Could not update module. Please try again.', 'learnkit' ),
        'settingsTip'     => __( 'Settings', 'learnkit' ),
        'manageTip'       => __( 'Manage', 'learnkit' ),
        'pagePromptTitle' => __( 'Create pages for this module', 'learnkit' ),
        'pagePromptLead'  => __( 'This module needs the following page(s) to work. Create them now?', 'learnkit' ),
        'createPage'      => __( 'Create Page', 'learnkit' ),
        'creating'        => __( 'Creating…', 'learnkit' ),
        'pageCreated'     => __( 'Page created', 'learnkit' ),
        'pageLinked'      => __( 'Page linked', 'learnkit' ),
        'edit'            => __( 'Edit', 'learnkit' ),
        'later'           => __( 'Later', 'learnkit' ),
    ],
] );