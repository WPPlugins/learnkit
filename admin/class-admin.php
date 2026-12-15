<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @package LearnKit\Admin
 */
namespace LearnKit\Admin;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class Admin {
    /** @var string */
    private $plugin_name;

    /** @var string */
    private $version;

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    // -----------------------------------------------------------------------
    // ASSETS
    // -----------------------------------------------------------------------
    /**
     * Register the assets that admin screens and front-end templates share:
     * learnkit-ui (window.learnkitUI dialogs and toasts, admin/partials/_lk-ui-modal.php)
     * learnkit-phone-intl (ManualEnrollment::render_phone_field()) and
     * learnkit-rest-url (window.learnkitRestUrl(), adds query arguments to a REST URL
     * on pretty and plain permalinks; a dependency of the scripts that need it).
     * Hooked on admin_enqueue_scripts and on `wp` + wp_enqueue_scripts (front end: `wp`
     * runs before a block theme renders the templates); the templates enqueue them.
     * Registers once.
     */
    public static function register_shared_assets() {
        if ( wp_script_is( 'learnkit-rest-url', 'registered' ) ) {
            return;
        }
        wp_register_script(
            'learnkit-rest-url',
            LEARNKIT_PLUGIN_URL . 'admin/js/learnkit-rest-url.js',
            [],
            LEARNKIT_VERSION,
            true
        );
        wp_register_style(
            'learnkit-ui',
            LEARNKIT_PLUGIN_URL . 'admin/css/learnkit-ui.css',
            [],
            LEARNKIT_VERSION
        );
        wp_register_script(
            'learnkit-ui',
            LEARNKIT_PLUGIN_URL . 'admin/js/learnkit-ui.js',
            [],
            LEARNKIT_VERSION,
            true
        );
        wp_add_inline_script( 'learnkit-ui', 'var learnkitUIL10n = ' . wp_json_encode( [
            'i18n' => [
                'ok'     => __( 'OK', 'learnkit' ),
                'cancel' => __( 'Cancel', 'learnkit' ),
            ],
        ] ) . ';', 'before' );
        wp_register_style(
            'learnkit-phone-intl',
            LEARNKIT_PLUGIN_URL . 'admin/css/learnkit-phone-intl.css',
            [],
            LEARNKIT_VERSION
        );
        wp_register_script(
            'learnkit-phone-intl',
            LEARNKIT_PLUGIN_URL . 'admin/js/learnkit-phone-intl.js',
            [],
            LEARNKIT_VERSION,
            true
        );
    }

    /** User meta: the administrator dismissed the "registration is off" notice. */
    const REG_NOTICE_META = 'learnkit_registration_notice_dismissed';

    /**
     * Administrators only, on LearnKit screens: WordPress "Anyone can register" is off, so the
     * Register page turns visitors away. Dismissible (per administrator, nonce-checked AJAX);
     * shown again after registration has been switched on and off again.
     */
    public function registration_disabled_notice() {
        if ( get_option( 'users_can_register' ) || !current_user_can( 'manage_options' ) || 0 !== strpos( Screens::current(), 'learnkit' ) ) {
            return;
        }
        if ( get_user_meta( get_current_user_id(), self::REG_NOTICE_META, true ) ) {
            return;
        }
        $learnkit_link = '<a href="' . esc_url( admin_url( 'options-general.php#users_can_register' ) ) . '">' . esc_html__( 'Settings > General', 'learnkit' ) . '</a>';
        echo '<div class="notice notice-warning is-dismissible" id="lk-registration-notice" data-nonce="' . esc_attr( wp_create_nonce( 'learnkit_dismiss_registration_notice' ) ) . '"><p>';
        /* translators: %s: link to Settings > General */
        $learnkit_msg = __( 'User registration is off: visitors cannot create an account on the LearnKit Register page. To allow sign-ups, turn on "Anyone can register" under %s (Membership).', 'learnkit' );
        echo wp_kses( sprintf( $learnkit_msg, $learnkit_link ), [
            'a' => [
                'href' => [],
            ],
        ] );
        echo '</p></div>';
        wp_print_inline_script_tag( 'document.addEventListener("click",function(e){var n=document.getElementById("lk-registration-notice");' . 'if(!n||!e.target.closest||!e.target.closest("#lk-registration-notice .notice-dismiss"))return;' . 'var b=new FormData();b.append("action","learnkit_dismiss_registration_notice");b.append("nonce",n.getAttribute("data-nonce"));' . 'fetch(' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ',{method:"POST",credentials:"same-origin",body:b});});' );
    }

    /**
     * AJAX: remember that this administrator dismissed the "registration is off" notice.
     */
    public function ajax_dismiss_registration_notice() {
        check_ajax_referer( 'learnkit_dismiss_registration_notice', 'nonce' );
        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'You are not allowed to do this.', 'learnkit' ),
            ], 403 );
        }
        update_user_meta( get_current_user_id(), self::REG_NOTICE_META, 1 );
        wp_send_json_success();
    }

    /**
     * "Anyone can register" switched on: forget the dismissals, so the notice comes back if it is switched off again.
     *
     * @param mixed $old_value Previous value.
     * @param mixed $value     New value.
     */
    public function reset_registration_notice( $old_value, $value ) {
        if ( $value && !$old_value ) {
            delete_metadata(
                'user',
                0,
                self::REG_NOTICE_META,
                '',
                true
            );
        }
    }

    /**
     * Register the screen scripts that used to be inline script blocks in the
     * admin templates. Each template enqueues its handle (and adds its data with
     * wp_add_inline_script()) where the block was, so a script loads only on the
     * screen, and in the state, that renders its markup.
     */
    private function register_screen_scripts() {
        $scripts = [
            'learnkit-announcement-list'         => [],
            'learnkit-assignment-list'           => ['jquery'],
            'learnkit-categories'                => ['jquery'],
            'learnkit-course-assignment-modal'   => ['jquery'],
            'learnkit-course-builder'            => ['jquery'],
            'learnkit-course-content-modal'      => ['jquery'],
            'learnkit-course-pricing'            => ['jquery'],
            'learnkit-course-quiz-modal'         => ['jquery'],
            'learnkit-course-settings'           => ['jquery'],
            'learnkit-enrollment-list'           => ['jquery'],
            'learnkit-instructor-courses'        => [],
            'learnkit-instructor-list'           => ['jquery'],
            'learnkit-lesson-list'               => ['jquery'],
            'learnkit-manual-enrollment'         => [],
            'learnkit-manual-instructor'         => [],
            'learnkit-notification-log'          => ['jquery'],
            'learnkit-offline-payments'          => ['jquery'],
            'learnkit-order-list'                => ['jquery'],
            'learnkit-quiz-attempts'             => [],
            'learnkit-quiz-list'                 => ['jquery'],
            'learnkit-settings'                  => [],
            'learnkit-settings-auto-enroll'      => [],
            'learnkit-settings-ecommerce-engine' => [],
            'learnkit-settings-email'            => [],
            'learnkit-settings-gateways'         => [],
            'learnkit-settings-menu-login'       => [],
            'learnkit-student-filter'            => [],
            'learnkit-student-list'              => ['jquery'],
            'learnkit-student-profile'           => [],
            'learnkit-submitted-assignments'     => [],
        ];
        foreach ( $scripts as $handle => $deps ) {
            wp_register_script(
                $handle,
                LEARNKIT_PLUGIN_URL . 'admin/js/' . $handle . '.js',
                $deps,
                LEARNKIT_VERSION,
                true
            );
        }
    }

    /**
     * Enqueue the screen stylesheets that used to be inline style blocks in
     * the admin templates, each on the screen whose template it styles, after
     * learnkit-admin.css and in the order the blocks appeared on the page.
     */
    private function enqueue_screen_styles() {
        $page = Screens::current();
        $section = ( 'learnkit-settings' === $page ? (string) Screens::arg( 'section' ) : 'general' );
        $sheets = ['learnkit-ui'];
        if ( $this->is_course_edit_page() ) {
            $sheets[] = 'learnkit-course-edit';
        }
        switch ( $page ) {
            case 'learnkit-instructors':
                array_push(
                    $sheets,
                    'learnkit-manual-instructor',
                    'learnkit-phone-intl',
                    'learnkit-instructor-list'
                );
                break;
            case 'learnkit-students':
                array_push(
                    $sheets,
                    'learnkit-manual-enrollment',
                    'learnkit-phone-intl',
                    'learnkit-student-list'
                );
                break;
            case 'learnkit-enrollments':
                $sheets[] = 'learnkit-enrollment-list';
                break;
            case 'learnkit-orders':
                $sheets[] = 'learnkit-order-list';
                break;
            case 'learnkit-settings':
                $sheets[] = 'learnkit-settings';
                if ( 'general' === $section ) {
                    $sheets[] = 'learnkit-settings-general';
                } elseif ( 'email' === $section ) {
                    $sheets[] = 'learnkit-settings-email';
                }
                break;
            case 'learnkit-tools':
                $sheets[] = 'learnkit-tools';
                break;
            case 'learnkit-whats-new':
                $sheets[] = 'learnkit-whats-new';
                break;
        }
        foreach ( $sheets as $handle ) {
            if ( wp_style_is( $handle, 'registered' ) ) {
                wp_enqueue_style( $handle );
            } else {
                wp_enqueue_style(
                    $handle,
                    LEARNKIT_PLUGIN_URL . 'admin/css/' . $handle . '.css',
                    [$this->plugin_name . '-admin'],
                    LEARNKIT_VERSION
                );
            }
        }
    }

    public function enqueue_styles( $hook_suffix ) {
        if ( !$this->is_learnkit_page( $hook_suffix ) ) {
            return;
        }
        wp_enqueue_style(
            $this->plugin_name . '-admin',
            LEARNKIT_PLUGIN_URL . 'admin/css/learnkit-admin.css',
            [],
            LEARNKIT_VERSION,
            'all'
        );
        $this->enqueue_screen_styles();
        // Add-ons page extra styles
        if ( $this->is_addons_page() ) {
            wp_enqueue_style(
                $this->plugin_name . '-addons',
                LEARNKIT_PLUGIN_URL . 'admin/css/learnkit-addons.css',
                [$this->plugin_name . '-admin'],
                LEARNKIT_VERSION,
                'all'
            );
        }
        // Setup Wizard — dedicated stylesheet enqueued in the document head
        // so styles are present before the wizard markup paints. File mtime
        // is the version, so any edit (even without bumping LEARNKIT_VERSION)
        // busts the browser cache.
        if ( $this->is_setup_wizard_page() ) {
            $css_path = LEARNKIT_PLUGIN_DIR . 'admin/css/learnkit-setup-wizard.css';
            $css_ver = ( file_exists( $css_path ) ? (string) filemtime( $css_path ) : LEARNKIT_VERSION );
            wp_enqueue_style(
                'learnkit-setup-wizard',
                LEARNKIT_PLUGIN_URL . 'admin/css/learnkit-setup-wizard.css',
                [$this->plugin_name . '-admin'],
                $css_ver,
                'all'
            );
        }
    }

    /**
     * Check if the current page is the lessons page.
     */
    private function is_lessons_page() {
        return 'learnkit-lessons' === Screens::current();
    }

    public function enqueue_scripts( $hook_suffix ) {
        if ( !$this->is_learnkit_page( $hook_suffix ) ) {
            return;
        }
        $this->register_screen_scripts();
        // Chart.js — register globally so the handle is always known to WP's script loader;
        // only enqueue (print the script tag) on the dashboard page.
        wp_register_script(
            'learnkit-chartjs',
            LEARNKIT_PLUGIN_URL . 'admin/js/vendor/chart.umd.min.js',
            [],
            '4.6.1',
            true
        );
        if ( $this->is_dashboard_page() ) {
            wp_enqueue_script( 'learnkit-chartjs' );
        }
        wp_enqueue_script(
            $this->plugin_name . '-admin',
            LEARNKIT_PLUGIN_URL . 'admin/js/learnkit-admin.js',
            ['jquery', 'wp-util', 'learnkit-chartjs'],
            LEARNKIT_VERSION,
            true
        );
        // Add-ons page extra scripts
        if ( $this->is_addons_page() ) {
            wp_enqueue_script(
                $this->plugin_name . '-addons',
                LEARNKIT_PLUGIN_URL . 'admin/js/learnkit-addons.js',
                ['jquery', $this->plugin_name . '-admin'],
                LEARNKIT_VERSION,
                true
            );
        }
        // Quiz screens: the builder template (quizzes/quiz-builder.php) enqueues
        // this handle together with its learnkitQuizBuilderData, so it loads only there.
        if ( $this->is_quiz_page() ) {
            wp_enqueue_media();
            wp_register_script(
                'learnkit-quiz-builder',
                LEARNKIT_PLUGIN_URL . 'admin/js/quiz-builder.js',
                ['jquery', $this->plugin_name . '-admin', 'learnkit-rest-url'],
                LEARNKIT_VERSION,
                true
            );
        }
        // Lessons page — WP media library for image and file uploads
        if ( $this->is_lessons_page() ) {
            wp_enqueue_media();
        }
        // Course edit — Sortable.js + Curriculum builder
        if ( $this->is_course_edit_page() ) {
            wp_enqueue_media();
            wp_enqueue_script(
                'learnkit-sortablejs',
                LEARNKIT_PLUGIN_URL . 'admin/js/sortable.min.js',
                [],
                '1.15.7',
                true
            );
            wp_enqueue_script(
                $this->plugin_name . '-curriculum',
                LEARNKIT_PLUGIN_URL . 'admin/js/learnkit-curriculum.js',
                [
                    'jquery',
                    $this->plugin_name . '-admin',
                    'learnkit-sortablejs',
                    'wp-api-request'
                ],
                LEARNKIT_VERSION,
                true
            );
        }
        // Payment settings page — multi-bank table + verification AJAX
        if ( $this->is_payment_settings_page() ) {
            wp_enqueue_media();
            wp_enqueue_style(
                'learnkit-payment-settings',
                LEARNKIT_PLUGIN_URL . 'admin/css/learnkit-payment-settings.css',
                [],
                LEARNKIT_VERSION
            );
            wp_enqueue_script(
                'learnkit-offline-payment-settings',
                LEARNKIT_PLUGIN_URL . 'admin/js/learnkit-offline-payment-settings.js',
                ['jquery', 'media-upload'],
                LEARNKIT_VERSION,
                true
            );
            wp_localize_script( 'learnkit-offline-payment-settings', 'learnkitOfflineSettings', [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'learnkit_pv_admin' ),
                'i18n'    => [
                    'bankName'     => __( 'e.g. HSBC', 'learnkit' ),
                    'accountTitle' => __( 'Account holder', 'learnkit' ),
                    'required'     => __( 'Required', 'learnkit' ),
                    'upload'       => __( 'Upload', 'learnkit' ),
                    'remove'       => __( 'Remove', 'learnkit' ),
                    'deleteRow'    => __( 'Remove row', 'learnkit' ),
                    'selectQr'     => __( 'Select QR Code Image', 'learnkit' ),
                    'useImage'     => __( 'Use this image', 'learnkit' ),
                    'creating'     => __( 'Creating…', 'learnkit' ),
                    'created'      => __( 'Page created!', 'learnkit' ),
                    'generatePage' => __( 'Generate Verification Page', 'learnkit' ),
                    'syncing'      => __( 'Syncing…', 'learnkit' ),
                    'syncBanks'    => __( 'Sync Bank List to Page', 'learnkit' ),
                    'synced'       => __( 'Banks synced.', 'learnkit' ),
                    'error'        => __( 'Something went wrong.', 'learnkit' ),
                ],
            ] );
        }
        // Setup Wizard — dedicated JS with localized ajax URL + nonces.
        // Previously the wizard shipped a fat inline script block at the bottom
        // of the partial, which made cache-busting impossible and forced a
        // hard refresh after every upgrade.
        if ( $this->is_setup_wizard_page() ) {
            $js_path = LEARNKIT_PLUGIN_DIR . 'admin/js/learnkit-setup-wizard.js';
            $js_ver = ( file_exists( $js_path ) ? (string) filemtime( $js_path ) : LEARNKIT_VERSION );
            wp_enqueue_script(
                'learnkit-setup-wizard',
                LEARNKIT_PLUGIN_URL . 'admin/js/learnkit-setup-wizard.js',
                ['jquery'],
                $js_ver,
                true
            );
            wp_localize_script( 'learnkit-setup-wizard', 'learnkitSetupWizard', [
                'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
                'wizardNonce' => wp_create_nonce( 'learnkit_setup_wizard' ),
                'createNonce' => wp_create_nonce( 'learnkit_generate_pages' ),
                'redirectUrl' => admin_url( 'admin.php?page=learnkit' ),
                'i18n'        => [
                    'saveFailed'        => __( 'Save failed.', 'learnkit' ),
                    'networkError'      => __( 'Network error.', 'learnkit' ),
                    'instituteRequired' => __( 'Institute name is required.', 'learnkit' ),
                    'creating'          => __( 'Creating…', 'learnkit' ),
                    'creatingPages'     => __( 'Creating pages…', 'learnkit' ),
                    'created'           => __( 'Created', 'learnkit' ),
                    'edit'              => __( 'Edit', 'learnkit' ),
                    'createPage'        => __( 'Create Page', 'learnkit' ),
                    'createFailed'      => __( 'Failed to create page.', 'learnkit' ),
                    'retry'             => __( 'Retry', 'learnkit' ),
                    'done'              => __( 'Done', 'learnkit' ),
                    'finishing'         => __( 'Finishing…', 'learnkit' ),
                    'allAlreadyCreated' => __( 'All pages are already created.', 'learnkit' ),
                    'onePageCreated'    => __( '1 page created successfully.', 'learnkit' ),
                    'pagesCreated'      => __( 'pages created successfully.', 'learnkit' ),
                    'createdComma'      => __( 'created,', 'learnkit' ),
                    'failedRetry'       => __( 'failed — use individual "Create Page" buttons to retry.', 'learnkit' ),
                ],
            ] );
        }
        // General settings — page generator AJAX
        if ( $this->is_general_settings_page() ) {
            wp_enqueue_style(
                'learnkit-payment-settings',
                LEARNKIT_PLUGIN_URL . 'admin/css/learnkit-payment-settings.css',
                [],
                LEARNKIT_VERSION
            );
            wp_enqueue_script(
                'learnkit-page-generator',
                LEARNKIT_PLUGIN_URL . 'admin/js/learnkit-page-generator.js',
                ['jquery'],
                LEARNKIT_VERSION,
                true
            );
            wp_localize_script( 'learnkit-page-generator', 'learnkitPageGen', [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'learnkit_generate_pages' ),
                'i18n'    => [
                    'generating' => __( 'Generating…', 'learnkit' ),
                    'generate'   => __( 'Auto-Generate All Pages', 'learnkit' ),
                    'done'       => __( 'Done!', 'learnkit' ),
                    'created'    => __( 'Created', 'learnkit' ),
                    'alreadySet' => __( 'Already set', 'learnkit' ),
                    'error'      => __( 'Something went wrong.', 'learnkit' ),
                ],
            ] );
        }
        $admin_data = [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'learnkit_admin_nonce' ),
            'i18n'    => [
                'confirm_delete' => __( 'Are you sure you want to delete this?', 'learnkit' ),
                'saving'         => __( 'Saving...', 'learnkit' ),
                'saved'          => __( 'Saved!', 'learnkit' ),
                'error'          => __( 'Something went wrong.', 'learnkit' ),
                'create'         => __( 'Create', 'learnkit' ),
            ],
        ];
        wp_localize_script( $this->plugin_name . '-admin', 'learnkitAdmin', $admin_data );
        // Screen nonces for links that admin scripts build to LearnKit screens with parameters
        // (see \LearnKit\Admin\Screens): page slug => nonce of that screen.
        $screen_nonces = [];
        foreach ( array_keys( Screens::PAGES ) as $screen_page ) {
            $screen_nonces[$screen_page] = wp_create_nonce( \LearnKit\Core\ViewRequest::nonce_action( $screen_page ) );
        }
        wp_add_inline_script( $this->plugin_name . '-admin', 'window.learnkitScreens = ' . wp_json_encode( $screen_nonces ) . ';', 'before' );
    }

    /**
     * Check if the current page is the main LearnKit dashboard.
     *
     * @return bool
     */
    private function is_dashboard_page() {
        return 'learnkit' === Screens::current();
    }

    /**
     * Check if the current page is the add-ons page.
     *
     * @return bool
     */
    private function is_addons_page() {
        return 'learnkit-addons' === Screens::current();
    }

    private function is_setup_wizard_page() {
        return 'learnkit-setup' === Screens::current();
    }

    /**
     * Check if the current page is the Tools hub.
     */
    private function is_tools_page() {
        return 'learnkit-tools' === Screens::current();
    }

    /**
     * Check if we're on the Payment settings tab.
     */
    private function is_payment_settings_page() {
        if ( 'learnkit-settings' !== Screens::current() ) {
            return false;
        }
        $sub = (string) Screens::arg( 'sub' );
        return 'payments' === Screens::arg( 'section' ) && ('' === $sub || 'offline' === $sub);
    }

    /**
     * Check if we're on the General settings tab.
     */
    private function is_general_settings_page() {
        return 'learnkit-settings' === Screens::current() && 'general' === Screens::arg( 'section' );
    }

    /**
     * Check if the current page is the course add/edit page.
     *
     * @return bool
     */
    private function is_quiz_page() {
        return 'learnkit-quizzes' === Screens::current();
    }

    private function is_course_edit_page() {
        $page = Screens::current();
        return 'learnkit-course-new' === $page || 'learnkit-courses' === $page && 'edit' === Screens::arg( 'action' );
    }

    // -----------------------------------------------------------------------
    // AJAX — Module toggle
    // -----------------------------------------------------------------------
    /**
     * AJAX handler: enable or disable a module.
     */
    public function ajax_toggle_module() {
        check_ajax_referer( 'learnkit_toggle_module', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $module_id = ( isset( $_POST['module'] ) ? sanitize_key( $_POST['module'] ) : '' );
        $enabled = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );
        if ( !$module_id ) {
            wp_send_json_error( __( 'Invalid module.', 'learnkit' ) );
        }
        // When enabling, block if the required third-party plugin is not active.
        if ( $enabled ) {
            if ( !isset( \LearnKit\Core\ModuleRegistry::indexed()[$module_id] ) ) {
                wp_send_json_error( __( 'Invalid module.', 'learnkit' ) );
            }
            if ( function_exists( 'learnkit_fs' ) ) {
            }
            $deps = \LearnKit\Core\ModuleRegistry::get_plugin_deps();
            if ( isset( $deps[$module_id] ) ) {
                $dep = $deps[$module_id];
                if ( !is_plugin_active( $dep['file'] ) ) {
                    /* translators: %s: plugin name */
                    $message = sprintf( __( 'This module requires %s to be installed and active.', 'learnkit' ), $dep['name'] );
                    wp_send_json_error( $message );
                }
            }
            // Check module-level dependencies (e.g. payment-verification needs offline-payment).
            $missing = \LearnKit\Core\ModuleRegistry::get_missing_dependencies( $module_id );
            if ( $missing ) {
                $names = array_map( [\LearnKit\Core\ModuleRegistry::class, 'label'], $missing );
                /* translators: %s: module name(s) */
                $message = sprintf( __( 'This module requires %s to be enabled first.', 'learnkit' ), implode( ', ', $names ) );
                wp_send_json_error( $message );
            }
            if ( !\LearnKit\Core\ModuleRegistry::enable( $module_id ) ) {
                wp_send_json_error( __( 'This module could not be enabled.', 'learnkit' ) );
            }
        } else {
            $result = \LearnKit\Core\ModuleRegistry::disable( $module_id );
            if ( !$result ) {
                wp_send_json_error( __( 'Core modules cannot be disabled.', 'learnkit' ) );
            }
        }
        $response = [
            'enabled' => $enabled,
        ];
        // On enable, surface any pages belonging to this module that aren't
        // created yet so the UI can prompt the user.
        if ( $enabled && class_exists( '\\LearnKit\\Modules\\AuthPages' ) ) {
            $pending = \LearnKit\Modules\AuthPages::get_pending_pages_for_module( $module_id );
            if ( $pending ) {
                $response['pendingPages'] = array_values( array_map( function ( $def ) {
                    return [
                        'option_key' => $def['option_key'],
                        'title'      => $def['title'],
                        'desc'       => $def['desc'] ?? '',
                        'icon'       => $def['icon'] ?? '📄',
                    ];
                }, $pending ) );
                $response['createPageNonce'] = wp_create_nonce( 'learnkit_generate_pages' );
            }
        }
        wp_send_json_success( $response );
    }

    // -----------------------------------------------------------------------
    // AJAX — Quiz modal wizard
    // -----------------------------------------------------------------------
    /**
     * Quiz modal: the quiz being edited must exist and be manageable by the
     * current user; otherwise the request ends with an error.
     *
     * @param int $quiz_id Quiz ID from the request.
     * @return object Quiz row.
     */
    private function quiz_modal_quiz( $quiz_id ) {
        $quiz = ( $quiz_id ? \LearnKit\Modules\QuizManager::get( (int) $quiz_id ) : null );
        if ( !$quiz ) {
            wp_send_json_error( __( 'Quiz not found.', 'learnkit' ), 404 );
        }
        if ( !\LearnKit\Core\Access::can_manage_quiz( (int) $quiz_id ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        return $quiz;
    }

    /**
     * Quiz modal: a question being edited or removed must belong to the quiz
     * (linked to it, or created for it) and be manageable, including its bank.
     *
     * @param int $question_id Question ID from the request.
     * @param int $quiz_id     Quiz already checked by quiz_modal_quiz().
     */
    private function quiz_modal_question( $question_id, $quiz_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live ownership check of one question before it is changed; must not come from a cache.
        $question = $wpdb->get_row( $wpdb->prepare( "SELECT id, quiz_id, bank_id FROM {$wpdb->prefix}learnkit_questions WHERE id = %d", (int) $question_id ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live link check (quiz ↔ question) before the question is changed; must not come from a cache.
        $link_rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_questions WHERE quiz_id = %d AND question_id = %d", (int) $quiz_id, (int) $question_id ) );
        $linked = $question && ((int) $question->quiz_id === (int) $quiz_id || $link_rows > 0);
        if ( !$linked ) {
            wp_send_json_error( __( 'That question is not part of this quiz.', 'learnkit' ), 404 );
        }
        if ( !\LearnKit\Core\Access::can_manage_question( (int) $question_id ) || (int) $question->bank_id && !\LearnKit\Core\Access::can_manage_bank( (int) $question->bank_id ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
    }

    /**
     * Step 1 — create or update quiz title + description.
     */
    public function ajax_quiz_modal_step1() {
        check_ajax_referer( 'learnkit_quiz_modal', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $quiz_id = absint( $_POST['quiz_id'] ?? 0 );
        $data = [
            'title'       => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
            'description' => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ),
            'status'      => 'draft',
        ];
        if ( empty( $data['title'] ) ) {
            wp_send_json_error( __( 'Quiz title is required.', 'learnkit' ) );
        }
        if ( $quiz_id ) {
            $this->quiz_modal_quiz( $quiz_id );
            \LearnKit\Modules\QuizManager::update( $quiz_id, $data );
        } else {
            $result = \LearnKit\Modules\QuizManager::create( $data );
            if ( is_wp_error( $result ) ) {
                wp_send_json_error( $result->get_error_message() );
            }
            $quiz_id = $result;
        }
        wp_send_json_success( [
            'quiz_id' => $quiz_id,
        ] );
    }

    /**
     * Step 2 — add or update a question on a quiz.
     */
    public function ajax_quiz_modal_add_question() {
        check_ajax_referer( 'learnkit_quiz_modal', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        global $wpdb;
        $quiz_id = absint( $_POST['quiz_id'] ?? 0 );
        $question_id = absint( $_POST['question_id'] ?? 0 );
        $type = sanitize_key( $_POST['type'] ?? 'mcq' );
        $title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
        $points = max( 0, ( isset( $_POST['points'] ) ? (float) $_POST['points'] : 1.0 ) );
        $explanation = sanitize_textarea_field( wp_unslash( $_POST['explanation'] ?? '' ) );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON string, validated and sanitized against the choices schema.
        $choices_raw = ( isset( $_POST['choices'] ) && is_string( $_POST['choices'] ) ? wp_unslash( $_POST['choices'] ) : '[]' );
        $choices = ( learnkit_decode_json_by_schema( $choices_raw, learnkit_question_choices_schema() ) ?: [] );
        $is_required = ( isset( $_POST['required'] ) ? (int) $_POST['required'] : 0 );
        $randomize_choices = ( isset( $_POST['randomize'] ) ? (int) $_POST['randomize'] : 0 );
        $display_points = ( isset( $_POST['display_pts'] ) ? (int) $_POST['display_pts'] : 1 );
        if ( !$quiz_id || !$title ) {
            wp_send_json_error( __( 'Missing quiz or question data.', 'learnkit' ) );
        }
        $this->quiz_modal_quiz( $quiz_id );
        if ( $question_id ) {
            $this->quiz_modal_question( $question_id, $quiz_id );
        }
        $q_data = [
            'quiz_id'           => $quiz_id,
            'bank_id'           => 0,
            'type'              => $type,
            'question_text'     => $title,
            'choices'           => $choices,
            'explanation'       => $explanation,
            'points'            => $points,
            'is_required'       => $is_required,
            'randomize_choices' => $randomize_choices,
            'display_points'    => $display_points,
        ];
        if ( $question_id ) {
            // Update existing question
            $wpdb->update(
                $wpdb->prefix . 'learnkit_questions',
                [
                    'type'              => $type,
                    'question_text'     => $title,
                    'choices'           => wp_json_encode( $choices ),
                    'explanation'       => $explanation,
                    'points'            => $points,
                    'is_required'       => $is_required,
                    'randomize_choices' => $randomize_choices,
                    'display_points'    => $display_points,
                ],
                [
                    'id' => $question_id,
                ],
                [
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%f',
                    '%d',
                    '%d',
                    '%d'
                ],
                ['%d']
            );
        } else {
            // Create new question and link to quiz
            $result = \LearnKit\Modules\QuestionBank::create( $q_data );
            if ( is_wp_error( $result ) ) {
                wp_send_json_error( $result->get_error_message() );
            }
            $question_id = $result;
            // Link to quiz
            $sort_order = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort_order),0)+1 FROM {$wpdb->prefix}learnkit_quiz_questions WHERE quiz_id=%d", $quiz_id ) );
            $wpdb->insert( $wpdb->prefix . 'learnkit_quiz_questions', [
                'quiz_id'     => $quiz_id,
                'question_id' => $question_id,
                'points'      => $points,
                'sort_order'  => $sort_order,
            ], [
                '%d',
                '%d',
                '%f',
                '%d'
            ] );
        }
        wp_send_json_success( [
            'question_id' => $question_id,
        ] );
    }

    /**
     * Step 2 — delete a question from a quiz.
     */
    public function ajax_quiz_modal_delete_question() {
        check_ajax_referer( 'learnkit_quiz_modal', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        global $wpdb;
        $question_id = absint( $_POST['question_id'] ?? 0 );
        $quiz_id = absint( $_POST['quiz_id'] ?? 0 );
        if ( $question_id && $quiz_id ) {
            $this->quiz_modal_quiz( $quiz_id );
            $this->quiz_modal_question( $question_id, $quiz_id );
            $wpdb->delete( $wpdb->prefix . 'learnkit_quiz_questions', [
                'quiz_id'     => $quiz_id,
                'question_id' => $question_id,
            ], ['%d', '%d'] );
        }
        wp_send_json_success();
    }

    /**
     * Load a full quiz (title, description, questions+choices, settings) for the modal editor.
     */
    public function ajax_quiz_modal_load() {
        check_ajax_referer( 'learnkit_quiz_modal', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $quiz_id = absint( $_POST['quiz_id'] ?? 0 );
        $quiz = $this->quiz_modal_quiz( $quiz_id );
        $raw_questions = \LearnKit\Modules\QuizManager::get_questions( $quiz_id );
        $questions = [];
        foreach ( $raw_questions as $q ) {
            $choices = [];
            if ( !empty( $q->choices ) ) {
                $decoded = json_decode( $q->choices, true );
                if ( is_array( $decoded ) ) {
                    $choices = $decoded;
                }
            }
            $questions[] = [
                'id'                => (int) $q->id,
                'title'             => $q->question_text ?? $q->title ?? '',
                'type'              => $q->type,
                'points'            => (float) ($q->quiz_points ?? $q->points ?? 1),
                'choices'           => $choices,
                'is_required'       => ( isset( $q->is_required ) ? (int) $q->is_required : 0 ),
                'randomize_choices' => ( isset( $q->randomize_choices ) ? (int) $q->randomize_choices : 0 ),
                'display_points'    => ( isset( $q->display_points ) ? (int) $q->display_points : 1 ),
            ];
        }
        wp_send_json_success( [
            'quiz_id'           => (int) $quiz->id,
            'title'             => $quiz->title,
            'description'       => $quiz->description ?? '',
            'time_limit'        => (int) $quiz->time_limit,
            'pass_percent'      => (float) $quiz->pass_percent,
            'shuffle_questions' => (bool) $quiz->shuffle_questions,
            'review_mode'       => (bool) $quiz->review_mode,
            'hide_number'       => (int) ($quiz->hide_number ?? 0),
            'hide_timer'        => (int) ($quiz->hide_timer ?? 0),
            'max_questions'     => (int) ($quiz->max_questions ?? 0),
            'status'            => $quiz->status,
            'questions'         => $questions,
        ] );
    }

    /**
     * Step 3 — save settings and publish quiz.
     */
    public function ajax_quiz_modal_step3() {
        check_ajax_referer( 'learnkit_quiz_modal', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        global $wpdb;
        $quiz_id = absint( $_POST['quiz_id'] ?? 0 );
        if ( !$quiz_id ) {
            wp_send_json_error( __( 'Quiz ID missing.', 'learnkit' ) );
        }
        $this->quiz_modal_quiz( $quiz_id );
        $update_data = [
            'time_limit'        => absint( $_POST['time_limit'] ?? 0 ),
            'shuffle_questions' => !empty( $_POST['shuffle_questions'] ),
            'pass_percent'      => min( 100, max( 0, ( isset( $_POST['pass_percent'] ) ? (float) $_POST['pass_percent'] : 80.0 ) ) ),
            'review_mode'       => !empty( $_POST['review_mode'] ),
            'hide_number'       => absint( $_POST['hide_number'] ?? 0 ),
            'hide_timer'        => absint( $_POST['hide_timer'] ?? 0 ),
            'max_questions'     => absint( $_POST['max_questions'] ?? 0 ),
            'status'            => 'published',
        ];
        $course_id = absint( $_POST['course_id'] ?? 0 );
        if ( $course_id ) {
            // Attach only to a course (not any post ID) that the user manages.
            if ( 'learnkit_course' !== get_post_type( $course_id ) || !\LearnKit\Core\Access::can_manage_course( $course_id ) ) {
                wp_send_json_error( __( 'Invalid course.', 'learnkit' ), 403 );
            }
            $update_data['course_id'] = $course_id;
        }
        \LearnKit\Modules\QuizManager::update( $quiz_id, $update_data );
        $quiz = \LearnKit\Modules\QuizManager::get( $quiz_id );
        $q_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_questions WHERE quiz_id=%d", $quiz_id ) );
        $author = wp_get_current_user();
        wp_send_json_success( [
            'quiz_id'        => $quiz_id,
            'title'          => ( $quiz ? $quiz->title : '' ),
            'question_count' => $q_count,
            'date'           => wp_date( 'M d, Y g:i A' ),
            'author'         => $author->display_name,
            'edit_url'       => Screens::url( 'learnkit-quizzes', [
                'action'  => 'edit',
                'quiz_id' => $quiz_id,
            ] ),
        ] );
    }

    /**
     * AJAX — update course (WP post) status.
     */
    public function ajax_update_course_status() {
        check_ajax_referer( 'learnkit_admin_nonce', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $post_id = absint( $_POST['item_id'] ?? 0 );
        $status = sanitize_key( $_POST['status'] ?? '' );
        $allowed = [
            'publish',
            'draft',
            'private',
            'pending',
            'trash'
        ];
        // Only LearnKit courses (not any post ID).
        if ( !$post_id || !in_array( $status, $allowed, true ) || 'learnkit_course' !== get_post_type( $post_id ) ) {
            wp_send_json_error( __( 'Invalid data.', 'learnkit' ) );
        }
        if ( 'trash' === $status ) {
            wp_trash_post( $post_id );
        } else {
            wp_update_post( [
                'ID'          => $post_id,
                'post_status' => $status,
            ] );
        }
        wp_send_json_success( [
            'status' => $status,
        ] );
    }

    /**
     * AJAX — duplicate a course with full curriculum (sections + lessons).
     */
    public function ajax_duplicate_course_with_curriculum() {
        check_ajax_referer( 'learnkit_admin_nonce', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        global $wpdb;
        $orig_id = absint( $_POST['course_id'] ?? 0 );
        $orig = get_post( $orig_id );
        if ( !$orig || 'learnkit_course' !== $orig->post_type ) {
            wp_send_json_error( __( 'Course not found.', 'learnkit' ) );
        }
        // 1. Duplicate the course post
        $new_id = wp_insert_post( [
            'post_type'    => 'learnkit_course',
            'post_title'   => $orig->post_title . ' ' . __( '(Copy)', 'learnkit' ),
            'post_content' => $orig->post_content,
            'post_status'  => 'draft',
            'post_author'  => get_current_user_id(),
        ] );
        if ( !$new_id || is_wp_error( $new_id ) ) {
            wp_send_json_error( __( 'Failed to duplicate course.', 'learnkit' ) );
        }
        // 2. Copy all course meta
        foreach ( get_post_meta( $orig_id ) as $key => $vals ) {
            update_post_meta( $new_id, $key, maybe_unserialize( $vals[0] ) );
        }
        // 3. Copy taxonomies
        $taxonomies = get_object_taxonomies( 'learnkit_course' );
        foreach ( $taxonomies as $tax ) {
            $terms = wp_get_object_terms( $orig_id, $tax, [
                'fields' => 'ids',
            ] );
            if ( $terms && !is_wp_error( $terms ) ) {
                wp_set_object_terms( $new_id, $terms, $tax );
            }
        }
        // 4. Copy curriculum: sections live in learnkit_sections, items in learnkit_curriculum.
        $sections = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_sections WHERE course_id = %d ORDER BY sort_order ASC", $orig_id ) );
        foreach ( $sections as $section ) {
            $wpdb->insert( $wpdb->prefix . 'learnkit_sections', [
                'course_id'   => $new_id,
                'title'       => $section->title,
                'description' => $section->description,
                'sort_order'  => (int) $section->sort_order,
                'created_at'  => current_time( 'mysql' ),
            ], [
                '%d',
                '%s',
                '%s',
                '%d',
                '%s'
            ] );
            $new_section_id = (int) $wpdb->insert_id;
            // 5. Copy this section's items. Post-backed lessons are deep-copied;
            // quizzes and assignments (custom tables) are shared by reference.
            $items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_curriculum WHERE section_id = %d ORDER BY sort_order ASC", $section->id ) );
            foreach ( $items as $item ) {
                $lesson_type = ( $item->lesson_type ?: 'text' );
                $new_lesson_id = (int) $item->lesson_id;
                if ( !in_array( $lesson_type, ['quiz', 'assignment'], true ) ) {
                    $orig_lesson = get_post( $item->lesson_id );
                    if ( !$orig_lesson ) {
                        continue;
                    }
                    $inserted = wp_insert_post( [
                        'post_type'    => $orig_lesson->post_type,
                        'post_title'   => $orig_lesson->post_title,
                        'post_content' => $orig_lesson->post_content,
                        'post_status'  => $orig_lesson->post_status,
                        'post_author'  => get_current_user_id(),
                    ] );
                    if ( !$inserted || is_wp_error( $inserted ) ) {
                        continue;
                    }
                    foreach ( get_post_meta( $orig_lesson->ID ) as $key => $vals ) {
                        update_post_meta( $inserted, $key, maybe_unserialize( $vals[0] ) );
                    }
                    $new_lesson_id = (int) $inserted;
                }
                $wpdb->insert( $wpdb->prefix . 'learnkit_curriculum', [
                    'course_id'       => $new_id,
                    'section_id'      => $new_section_id,
                    'lesson_id'       => $new_lesson_id,
                    'lesson_type'     => $lesson_type,
                    'sort_order'      => (int) $item->sort_order,
                    'is_free_preview' => (int) $item->is_free_preview,
                    'drip_type'       => ( $item->drip_type ?: 'none' ),
                    'drip_value'      => $item->drip_value,
                ], [
                    '%d',
                    '%d',
                    '%d',
                    '%s',
                    '%d',
                    '%d',
                    '%s',
                    '%s'
                ] );
            }
        }
        $edit_url = Screens::url( 'learnkit-courses', [
            'action'    => 'edit',
            'course_id' => $new_id,
        ] );
        wp_send_json_success( [
            'course_id' => $new_id,
            'title'     => get_the_title( $new_id ),
            'edit_url'  => $edit_url,
        ] );
    }

    /**
     * AJAX — update quiz status (published / draft / trash).
     */
    public function ajax_update_quiz_status() {
        check_ajax_referer( 'learnkit_admin_nonce', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $quiz_id = absint( $_POST['item_id'] ?? 0 );
        $status = sanitize_key( $_POST['status'] ?? '' );
        // Map WP-style 'publish' → 'published' for quiz custom table
        if ( 'publish' === $status ) {
            $status = 'published';
        }
        if ( !$quiz_id || !in_array( $status, ['published', 'draft', 'trash'], true ) ) {
            wp_send_json_error( __( 'Invalid data.', 'learnkit' ) );
        }
        \LearnKit\Modules\QuizManager::update( $quiz_id, [
            'status' => $status,
        ] );
        wp_send_json_success( [
            'status' => $status,
        ] );
    }

    /**
     * Run one-time DB migrations if needed (e.g. column renames after schema fix).
     * Fires on admin_init; checks a flag so it only runs once after an upgrade.
     */
    public function maybe_run_db_migrations() {
        require_once LEARNKIT_PLUGIN_DIR . 'includes/class-activator.php';
        if ( !get_option( 'learnkit_questions_migrated_v2' ) ) {
            \LearnKit\Core\Activator::maybe_migrate_question_columns();
            update_option( 'learnkit_questions_migrated_v2', true );
        }
        if ( !get_option( 'learnkit_curriculum_lesson_type_v1' ) ) {
            \LearnKit\Core\Activator::maybe_migrate_curriculum_lesson_type();
            update_option( 'learnkit_curriculum_lesson_type_v1', true );
        }
        if ( !get_option( 'learnkit_question_settings_columns_v1' ) ) {
            \LearnKit\Core\Activator::maybe_migrate_question_settings_columns();
            update_option( 'learnkit_question_settings_columns_v1', true );
        }
        if ( !get_option( 'learnkit_quiz_display_columns_v1' ) ) {
            \LearnKit\Core\Activator::maybe_migrate_quiz_display_columns();
            update_option( 'learnkit_quiz_display_columns_v1', true );
        }
        // Lesson-progress status was historically written as the singular
        // 'complete' in some code paths and as 'completed' in others. All
        // readers expect 'completed', so the singular variant was silently
        // dropped — that's why checkmarks stopped sticking after reload and
        // completion-based certificates failed to auto-issue. Migrate any
        // legacy rows on first admin hit after upgrade.
        if ( !get_option( 'learnkit_progress_status_v2' ) ) {
            global $wpdb;
            $wpdb->query( "UPDATE {$wpdb->prefix}learnkit_progress SET status = 'completed' WHERE status = 'complete'" );
            update_option( 'learnkit_progress_status_v2', true );
        }
    }

    /**
     * State-changing admin link (GET, `_wpnonce` made for "<prefix><object id>"): which operation the
     * link's nonce was made for, and the object ID. The nonce is verified before anything else is read.
     * null when the request is not such a link (marker, ID or nonce parameter absent); a link whose nonce
     * does not verify stops with the 403 "link expired" page (nothing is changed).
     *
     * @param array    $ops        Operation => nonce action prefix, e.g. [ 'delete' => 'learnkit_delete_course_' ].
     * @param string   $id_param   Query parameter holding the object ID.
     * @param string[] $extra_keys Further parameters to return (sanitize_key), read only after the nonce verified.
     * @param string   $marker     Parameter that marks the link (presence only), e.g. 'action'.
     * @return array{0:string,1:int,2:array<string,string>}|null
     */
    private static function verified_link(
        array $ops,
        string $id_param,
        array $extra_keys = [],
        string $marker = 'action'
    ) : ?array {
        // Not a link of this kind: nothing to do (presence only; nothing is used before the nonce verifies).
        if ( !isset( $_GET[$marker], $_GET[$id_param], $_GET['_wpnonce'] ) ) {
            return null;
        }
        foreach ( $ops as $op => $prefix ) {
            $valid = wp_verify_nonce( ( isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '' ), $prefix . (( isset( $_GET[$id_param] ) ? absint( $_GET[$id_param] ) : 0 )) );
            if ( $valid ) {
                $extra = [];
                foreach ( $extra_keys as $key ) {
                    $extra[$key] = ( isset( $_GET[$key] ) ? sanitize_key( wp_unslash( $_GET[$key] ) ) : '' );
                }
                $id = ( isset( $_GET[$id_param] ) ? absint( $_GET[$id_param] ) : 0 );
                if ( $id ) {
                    return [(string) $op, $id, $extra];
                }
            }
        }
        self::expired_link();
        return null;
    }

    /**
     * Stop a state-changing link whose nonce is missing, wrong or expired (nothing was changed).
     */
    private static function expired_link() : void {
        wp_die( esc_html__( 'This link has expired. Please go back, reload the page and try again.', 'learnkit' ), esc_html__( 'Link expired', 'learnkit' ), [
            'response'  => 403,
            'back_link' => true,
        ] );
    }

    public function handle_course_actions() {
        // Only a delete / duplicate link on the Courses screen (verified_link: 403 on a bad nonce).
        if ( 'learnkit-courses' !== Screens::current() ) {
            return;
        }
        $link = self::verified_link( [
            'delete'    => 'learnkit_delete_course_',
            'duplicate' => 'learnkit_duplicate_course_',
        ], 'course_id' );
        if ( null === $link ) {
            return;
        }
        [$action, $cid] = $link;
        if ( 'learnkit_course' !== get_post_type( $cid ) || !\LearnKit\Core\Access::can_manage_course( (int) $cid ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ), '', [
                'response' => 403,
            ] );
        }
        if ( 'delete' === $action ) {
            wp_trash_post( $cid );
            wp_safe_redirect( Screens::url( 'learnkit-courses', [
                'deleted' => 1,
            ] ) );
            exit;
        }
        // duplicate
        $orig = get_post( $cid );
        $new_id = wp_insert_post( [
            'post_type'    => 'learnkit_course',
            'post_title'   => $orig->post_title . ' ' . __( '(Copy)', 'learnkit' ),
            'post_content' => $orig->post_content,
            'post_status'  => 'draft',
            'post_author'  => get_current_user_id(),
        ] );
        if ( $new_id && !is_wp_error( $new_id ) ) {
            foreach ( get_post_meta( $cid ) as $key => $vals ) {
                update_post_meta( $new_id, $key, maybe_unserialize( $vals[0] ) );
            }
        }
        wp_safe_redirect( Screens::url( 'learnkit-courses', [
            'duplicated' => 1,
        ] ) );
        exit;
    }

    /**
     * AJAX: auto-save a brand-new course as a draft so we get a course ID
     * before the user has clicked the main Save button.
     * Called by the curriculum builder when courseId === 0.
     */
    public function ajax_autosave_course() {
        check_ajax_referer( 'learnkit_autosave_course', 'nonce' );
        if ( !current_user_can( 'learnkit_create_courses' ) && !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ) );
        }
        $title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
        if ( '' === $title ) {
            $title = __( 'New Course', 'learnkit' );
        }
        $course_id = wp_insert_post( [
            'post_type'   => 'learnkit_course',
            'post_title'  => $title,
            'post_status' => 'draft',
            'post_author' => get_current_user_id(),
        ], true );
        if ( is_wp_error( $course_id ) ) {
            wp_send_json_error( $course_id->get_error_message() );
        }
        wp_send_json_success( [
            'course_id'  => $course_id,
            'form_nonce' => wp_create_nonce( 'learnkit_save_course_' . $course_id ),
            'edit_url'   => Screens::url( 'learnkit-courses', [
                'action'    => 'edit',
                'course_id' => $course_id,
            ] ),
        ] );
    }

    public function handle_course_save() {
        // Cheap early return: only the course form posted to our course screens.
        $page = Screens::current();
        if ( !isset( $_POST['learnkit_course_nonce'] ) || 'learnkit-courses' !== $page && 'learnkit-course-new' !== $page ) {
            return;
        }
        // The nonce is made for "learnkit_save_course_<course id>" (0 for a new course): verify it first.
        $valid = wp_verify_nonce( sanitize_key( wp_unslash( $_POST['learnkit_course_nonce'] ) ), 'learnkit_save_course_' . (( isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0 )) );
        if ( !$valid ) {
            self::expired_link();
        }
        $submitted_id = ( isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0 );
        $post_status = self::course_status_from_request( ( isset( $_POST['post_status'] ) ? sanitize_key( wp_unslash( $_POST['post_status'] ) ) : 'publish' ) );
        // ── Physical Institute: Course Mode validation ────────────────────────
        // When the add-on is active, every course must declare a delivery
        // mode. The form defaults to "online", so the only way to hit this
        // failure path is empty/tampered input — we still block and notify
        // rather than silently coercing a value.
        // Physical Institute is paid; removed from the free edition.
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        if ( 0 === $submitted_id ) {
            // ── New course ────────────────────────────────────────────────────
            if ( !current_user_can( 'learnkit_create_courses' ) && !current_user_can( 'learnkit_manage_lms' ) ) {
                wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
            }
            $new_id = wp_insert_post( [
                'post_type'    => 'learnkit_course',
                'post_title'   => sanitize_text_field( wp_unslash( $_POST['post_title'] ?? __( 'New Course', 'learnkit' ) ) ),
                'post_content' => wp_kses_post( wp_unslash( $_POST['post_content'] ?? '' ) ),
                'post_excerpt' => sanitize_textarea_field( wp_unslash( $_POST['post_excerpt'] ?? '' ) ),
                'post_status'  => $post_status,
                'post_author'  => get_current_user_id(),
            ], true );
            if ( is_wp_error( $new_id ) ) {
                wp_die( esc_html( $new_id->get_error_message() ) );
            }
            // Meta
            foreach ( \LearnKit\Modules\CourseManager::meta_fields() as $key => $config ) {
                $raw_key = 'learnkit_' . $key;
                if ( isset( $_POST[$raw_key] ) ) {
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line by the callback registered for this field.
                    $raw_value = wp_unslash( $_POST[$raw_key] );
                    $value = call_user_func( $config['sanitize'], $raw_value );
                    update_post_meta( $new_id, '_learnkit_' . $key, $value );
                }
            }
            // Thumbnail — the form's hidden input is `learnkit_thumbnail_id`
            // (namespaced to avoid colliding with WP-core editor fields). The
            // handler historically read `_thumbnail_id` which the form never
            // sends, so featured images silently dropped on save.
            $thumb_id = absint( $_POST['learnkit_thumbnail_id'] ?? 0 );
            if ( $thumb_id && \LearnKit\Core\Access::can_use_image( $thumb_id ) ) {
                set_post_thumbnail( $new_id, $thumb_id );
            }
            // Physical Institute: assigned branches. Only persisted when the
            // chosen mode actually uses physical delivery — otherwise we
            // clear the list so stale assignments don't leak back if the
            // admin later flips the mode.
            if ( function_exists( 'learnkit_fs' ) ) {
            }
            // Taxonomies
            wp_set_post_terms( $new_id, ( isset( $_POST['learnkit_course_cat'] ) ? array_map( 'absint', (array) $_POST['learnkit_course_cat'] ) : [] ), 'learnkit_course_cat' );
            if ( isset( $_POST['learnkit_course_tag'] ) ) {
                $tags = array_filter( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_POST['learnkit_course_tag'] ) ) ) ) );
                wp_set_post_terms( $new_id, $tags, 'learnkit_course_tag' );
            }
            /**
             * Fires after a course is saved from the admin form (nonce + caps
             * verified above). Add-ons persist their own course meta here.
             */
            do_action( 'learnkit_course_saved', $new_id );
            wp_safe_redirect( Screens::url( 'learnkit-courses', [
                'action'    => 'edit',
                'course_id' => $new_id,
                'lk_notice' => ( \LearnKit\Modules\CourseManager::media_rejected() ? 'saved_media_invalid' : 'saved' ),
            ] ) );
            exit;
        } else {
            // ── Existing course ───────────────────────────────────────────────
            // A LearnKit course the user manages (author, co-instructor, LMS manager).
            if ( 'learnkit_course' !== get_post_type( $submitted_id ) || !\LearnKit\Core\Access::can_manage_course( $submitted_id ) ) {
                wp_die( esc_html__( 'Permission denied.', 'learnkit' ), '', [
                    'response' => 403,
                ] );
            }
            // Post fields
            wp_update_post( [
                'ID'           => $submitted_id,
                'post_title'   => sanitize_text_field( wp_unslash( $_POST['post_title'] ?? '' ) ),
                'post_content' => wp_kses_post( wp_unslash( $_POST['post_content'] ?? '' ) ),
                'post_excerpt' => sanitize_textarea_field( wp_unslash( $_POST['post_excerpt'] ?? '' ) ),
                'post_status'  => $post_status,
            ] );
            // Meta
            // Checkbox fields that are absent from POST when unchecked must be explicitly set to 0.
            $checkbox_meta_keys = ['enable_drip', 'refund_enabled', 'refund_block_reenroll'];
            foreach ( \LearnKit\Modules\CourseManager::meta_fields() as $key => $config ) {
                $raw_key = 'learnkit_' . $key;
                if ( isset( $_POST[$raw_key] ) ) {
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line by the callback registered for this field.
                    $raw_value = wp_unslash( $_POST[$raw_key] );
                    $value = call_user_func( $config['sanitize'], $raw_value );
                    update_post_meta( $submitted_id, '_learnkit_' . $key, $value );
                } elseif ( in_array( $key, $checkbox_meta_keys, true ) ) {
                    // Checkbox not submitted = unchecked → save 0
                    update_post_meta( $submitted_id, '_learnkit_' . $key, 0 );
                }
            }
            // Physical Institute: assigned branches.
            if ( function_exists( 'learnkit_fs' ) ) {
            }
            // Thumbnail — read the form's namespaced key (see new-course
            // branch above). The hidden input is always present, so an empty
            // value means the admin explicitly cleared the featured image.
            $thumb_raw = ( isset( $_POST['learnkit_thumbnail_id'] ) ? sanitize_text_field( wp_unslash( $_POST['learnkit_thumbnail_id'] ) ) : null );
            $thumb_id = absint( $thumb_raw );
            if ( $thumb_id ) {
                // Only an image the user can see; anything else leaves the current image as it is.
                if ( \LearnKit\Core\Access::can_use_image( $thumb_id ) ) {
                    set_post_thumbnail( $submitted_id, $thumb_id );
                }
            } elseif ( null !== $thumb_raw && '' === (string) $thumb_raw ) {
                delete_post_thumbnail( $submitted_id );
            }
            // Taxonomies
            wp_set_post_terms( $submitted_id, ( isset( $_POST['learnkit_course_cat'] ) ? array_map( 'absint', (array) $_POST['learnkit_course_cat'] ) : [] ), 'learnkit_course_cat' );
            if ( isset( $_POST['learnkit_course_tag'] ) ) {
                $tags = array_filter( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_POST['learnkit_course_tag'] ) ) ) ) );
                wp_set_post_terms( $submitted_id, $tags, 'learnkit_course_tag' );
            }
            if ( isset( $_POST['learnkit_difficulty'] ) ) {
                wp_set_post_terms( $submitted_id, [sanitize_text_field( wp_unslash( $_POST['learnkit_difficulty'] ) )], 'learnkit_difficulty' );
            }
            // Prerequisites
            $prereqs = [];
            if ( isset( $_POST['learnkit_prerequisites'] ) && is_array( $_POST['learnkit_prerequisites'] ) ) {
                $prereqs = array_filter( array_map( 'absint', $_POST['learnkit_prerequisites'] ) );
            }
            update_post_meta( $submitted_id, '_learnkit_prerequisites', array_values( $prereqs ) );
            /** @see new-course branch above — fire for add-on course meta (WC product link, …). */
            do_action( 'learnkit_course_saved', $submitted_id );
            wp_safe_redirect( Screens::url( 'learnkit-courses', [
                'action'    => 'edit',
                'course_id' => $submitted_id,
                'lk_notice' => ( \LearnKit\Modules\CourseManager::media_rejected() ? 'saved_media_invalid' : 'saved' ),
            ] ) );
            exit;
        }
    }

    /**
     * Handle quiz GET actions (delete) on admin_init (before any output).
     */
    public function handle_quiz_actions() {
        // Only a delete / duplicate link on the Quizzes screen (verified_link: 403 on a bad nonce).
        if ( 'learnkit-quizzes' !== Screens::current() ) {
            return;
        }
        $link = self::verified_link( [
            'delete'    => 'learnkit_delete_quiz_',
            'duplicate' => 'learnkit_duplicate_quiz_',
        ], 'quiz_id' );
        if ( null === $link ) {
            return;
        }
        [$action, $qid] = $link;
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'learnkit_manage_own_quizzes' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
        }
        // Only quizzes of courses the user manages.
        $target_quiz = \LearnKit\Modules\QuizManager::get( $qid );
        if ( !$target_quiz || !self::user_manages_course( (int) $target_quiz->course_id ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
        }
        if ( 'delete' === $action ) {
            \LearnKit\Modules\QuizManager::delete( $qid );
            wp_safe_redirect( Screens::url( 'learnkit-quizzes', [
                'deleted' => 1,
            ] ) );
            exit;
        }
        if ( 'duplicate' === $action ) {
            global $wpdb;
            $original = \LearnKit\Modules\QuizManager::get( $qid );
            if ( !$original ) {
                wp_safe_redirect( admin_url( 'admin.php?page=learnkit-quizzes' ) );
                exit;
            }
            // Copy the quiz row
            /* translators: %s is the original quiz title */
            $copy_title = sprintf( __( '%s (Copy)', 'learnkit' ), $original->title );
            $new_id = \LearnKit\Modules\QuizManager::create( [
                'course_id'         => $original->course_id,
                'lesson_id'         => $original->lesson_id,
                'title'             => $copy_title,
                'description'       => $original->description,
                'time_limit'        => $original->time_limit,
                'pass_percent'      => $original->pass_percent,
                'retake_limit'      => $original->retake_limit,
                'retake_cooldown'   => $original->retake_cooldown,
                'shuffle_questions' => $original->shuffle_questions,
                'shuffle_answers'   => $original->shuffle_answers,
                'show_results'      => $original->show_results,
                'review_mode'       => $original->review_mode,
                'status'            => 'draft',
            ] );
            if ( is_wp_error( $new_id ) ) {
                wp_die( esc_html( $new_id->get_error_message() ) );
            }
            // Copy question associations
            $questions = $wpdb->get_results( $wpdb->prepare( "SELECT question_id, sort_order, points FROM {$wpdb->prefix}learnkit_quiz_questions WHERE quiz_id = %d ORDER BY sort_order ASC", $qid ) );
            foreach ( $questions as $q ) {
                $wpdb->insert( $wpdb->prefix . 'learnkit_quiz_questions', [
                    'quiz_id'     => $new_id,
                    'question_id' => (int) $q->question_id,
                    'sort_order'  => (int) $q->sort_order,
                    'points'      => (float) $q->points,
                ], [
                    '%d',
                    '%d',
                    '%d',
                    '%f'
                ] );
            }
            wp_safe_redirect( Screens::url( 'learnkit-quizzes', [
                'duplicated' => 1,
            ] ) );
            exit;
        }
    }

    /**
     * Handle question bank create (POST) and delete (GET) on admin_init (before any output).
     */
    public function handle_question_bank_actions() {
        // Cheap early return: only the bank create form or a bank delete link on the Quizzes screen.
        if ( 'learnkit-quizzes' !== Screens::current() ) {
            return;
        }
        $this->create_question_bank();
        $link = self::verified_link(
            [
                'delete' => 'learnkit_delete_bank_',
            ],
            'delete_bank',
            [],
            'delete_bank'
        );
        if ( null === $link ) {
            return;
        }
        $bank_id = $link[1];
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'learnkit_manage_own_quizzes' ) || !\LearnKit\Core\Access::can_manage_bank( $bank_id ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ), '', [
                'response' => 403,
            ] );
        }
        \LearnKit\Modules\QuestionBank::delete_bank( $bank_id );
        wp_safe_redirect( Screens::url( 'learnkit-quizzes', [
            'action'       => 'question-bank',
            'bank_deleted' => 1,
        ] ) );
        exit;
    }

    /**
     * Question bank create form (POST): nonce, capability, then the fields.
     */
    private function create_question_bank() {
        // Only the bank create form (presence only; check_admin_referer() stops on a bad nonce).
        if ( !isset( $_POST['learnkit_create_bank_nonce'] ) ) {
            return;
        }
        check_admin_referer( 'learnkit_create_bank', 'learnkit_create_bank_nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'learnkit_manage_own_quizzes' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ), '', [
                'response' => 403,
            ] );
        }
        \LearnKit\Modules\QuestionBank::create_bank( [
            'name'        => sanitize_text_field( wp_unslash( $_POST['bank_name'] ?? '' ) ),
            'description' => sanitize_textarea_field( wp_unslash( $_POST['bank_description'] ?? '' ) ),
        ] );
        wp_safe_redirect( Screens::url( 'learnkit-quizzes', [
            'action'       => 'question-bank',
            'bank_created' => 1,
        ] ) );
        exit;
    }

    /**
     * Handle quiz builder form save on admin_init (before any output).
     */
    public function handle_quiz_save() {
        // Cheap early return: only the quiz form posted to the Quizzes screen.
        if ( !isset( $_POST['learnkit_quiz_nonce'] ) || 'learnkit-quizzes' !== Screens::current() ) {
            return;
        }
        check_admin_referer( 'learnkit_save_quiz', 'learnkit_quiz_nonce' );
        if ( !current_user_can( 'learnkit_manage_own_quizzes' ) && !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
        }
        $quiz_id = absint( $_POST['quiz_id'] ?? 0 );
        $data = [
            'course_id'         => absint( $_POST['course_id'] ?? 0 ),
            'lesson_id'         => absint( $_POST['lesson_id'] ?? 0 ),
            'title'             => sanitize_text_field( wp_unslash( $_POST['quiz_title'] ?? '' ) ),
            'description'       => wp_kses_post( wp_unslash( $_POST['quiz_description'] ?? '' ) ),
            'time_limit'        => absint( $_POST['time_limit_min'] ?? 0 ) * 60,
            'pass_percent'      => min( 100, max( 0, ( isset( $_POST['pass_percent'] ) ? (float) $_POST['pass_percent'] : 60.0 ) ) ),
            'retake_limit'      => absint( $_POST['retake_limit'] ?? 0 ),
            'retake_cooldown'   => absint( $_POST['retake_cooldown'] ?? 0 ),
            'shuffle_questions' => ( !empty( $_POST['shuffle_questions'] ) ? 1 : 0 ),
            'shuffle_answers'   => ( !empty( $_POST['shuffle_answers'] ) ? 1 : 0 ),
            'show_results'      => sanitize_key( $_POST['show_results'] ?? 'immediately' ),
            'review_mode'       => ( !empty( $_POST['review_mode'] ) ? 1 : 0 ),
            'status'            => sanitize_key( $_POST['quiz_status'] ?? 'draft' ),
        ];
        // Only quizzes of (and into) courses the user manages.
        $existing_quiz = ( $quiz_id ? \LearnKit\Modules\QuizManager::get( $quiz_id ) : null );
        // Current quiz (its stored course), the destination course, and a destination lesson that must
        // belong to that course and be one the user manages.
        if ( $quiz_id && (!$existing_quiz || !\LearnKit\Core\Access::can_manage_quiz( $quiz_id )) || $data['course_id'] && !self::user_manages_course( $data['course_id'] ) || $data['lesson_id'] && (\LearnKit\Core\Access::lesson_course( $data['lesson_id'] ) !== (int) $data['course_id'] || !\LearnKit\Core\Access::can_manage_lesson( $data['lesson_id'] )) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ), '', [
                'response' => 403,
            ] );
        }
        if ( $quiz_id ) {
            \LearnKit\Modules\QuizManager::update( $quiz_id, $data );
            wp_safe_redirect( Screens::url( 'learnkit-quizzes', [
                'action'  => 'edit',
                'quiz_id' => $quiz_id,
                'saved'   => 1,
            ] ) );
            exit;
        } else {
            $result = \LearnKit\Modules\QuizManager::create( $data );
            if ( is_wp_error( $result ) ) {
                wp_die( esc_html( $result->get_error_message() ) );
            }
            wp_safe_redirect( Screens::url( 'learnkit-quizzes', [
                'action'  => 'edit',
                'quiz_id' => $result,
                'saved'   => 1,
            ] ) );
            exit;
        }
    }

    /**
     * Handle manual grading form submit on admin_init (before any output).
     */
    public function handle_quiz_grade_submit() {
        // Cheap early return: only the manual-grading form posted to the Quizzes screen.
        if ( !isset( $_POST['learnkit_grade_nonce'] ) || 'learnkit-quizzes' !== Screens::current() ) {
            return;
        }
        // The nonce is made for "learnkit_grade_<attempt id>": verify it before reading anything else.
        $valid = wp_verify_nonce( sanitize_key( wp_unslash( $_POST['learnkit_grade_nonce'] ) ), 'learnkit_grade_' . (( isset( $_POST['attempt_id'] ) ? absint( $_POST['attempt_id'] ) : 0 )) );
        if ( !$valid ) {
            self::expired_link();
        }
        $attempt_id = ( isset( $_POST['attempt_id'] ) ? absint( $_POST['attempt_id'] ) : 0 );
        if ( !$attempt_id ) {
            self::expired_link();
        }
        if ( !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
        }
        $grades = ( isset( $_POST['grade'] ) ? array_map( 'floatval', (array) wp_unslash( $_POST['grade'] ) ) : [] );
        $feedback = ( isset( $_POST['feedback'] ) ? array_map( 'sanitize_textarea_field', (array) wp_unslash( $_POST['feedback'] ) ) : [] );
        foreach ( $grades as $answer_id => $pts ) {
            \LearnKit\Modules\QuizGrader::manual_grade_answer( absint( $answer_id ), $pts, $feedback[$answer_id] ?? '' );
        }
        \LearnKit\Modules\QuizGrader::finalize_manual_grading( $attempt_id );
        $quiz_id = absint( $_POST['quiz_id'] ?? 0 );
        wp_safe_redirect( Screens::url( 'learnkit-quizzes', [
            'action'  => 'manual-grading',
            'quiz_id' => $quiz_id,
            'graded'  => 1,
        ] ) );
        exit;
    }

    /**
     * admin_init: handle lesson delete/actions (GET-based, before output).
     */
    public function handle_lesson_actions() {
        // Only a lesson delete link on the Lessons screen (verified_link: 403 on a bad nonce).
        if ( 'learnkit-lessons' !== Screens::current() ) {
            return;
        }
        $link = self::verified_link( [
            'delete' => 'learnkit_delete_lesson_',
        ], 'lesson_id' );
        if ( null === $link ) {
            return;
        }
        $lid = $link[1];
        if ( !\LearnKit\Core\Access::can_manage_lesson( (int) $lid ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ), '', [
                'response' => 403,
            ] );
        }
        wp_trash_post( $lid );
        wp_safe_redirect( Screens::url( 'learnkit-lessons', [
            'deleted' => 1,
        ] ) );
        exit;
    }

    /**
     * AJAX handler: load lesson data for the edit modal.
     */
    public function ajax_load_lesson() {
        check_ajax_referer( 'learnkit_save_lesson', 'nonce' );
        if ( !current_user_can( 'learnkit_edit_own_courses' ) && !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $lesson_id = absint( $_POST['lesson_id'] ?? 0 );
        $lesson = ( $lesson_id ? get_post( $lesson_id ) : null );
        if ( !$lesson || 'learnkit_lesson' !== $lesson->post_type ) {
            wp_send_json_error( __( 'Lesson not found.', 'learnkit' ), 404 );
        }
        if ( !self::user_can_edit_lesson( $lesson_id ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $feature_image_id = (int) get_post_thumbnail_id( $lesson_id );
        $feature_image_url = ( $feature_image_id ? wp_get_attachment_image_url( $feature_image_id, 'medium' ) : '' );
        $data = [
            'lesson_id'         => $lesson_id,
            'title'             => $lesson->post_title,
            'slug'              => $lesson->post_name,
            'content'           => $lesson->post_content,
            'preview_lesson'    => (bool) get_post_meta( $lesson_id, '_learnkit_is_free_preview', true ),
            'video_source'      => ( get_post_meta( $lesson_id, '_learnkit_video_source', true ) ?: '' ),
            'video_url'         => ( get_post_meta( $lesson_id, '_learnkit_video_url', true ) ?: '' ),
            'duration'          => ( get_post_meta( $lesson_id, '_learnkit_duration', true ) ?: '00:00:00' ),
            'feature_image_id'  => $feature_image_id,
            'feature_image_url' => ( $feature_image_url ?: '' ),
        ];
        $data['status'] = $lesson->post_status;
        wp_send_json_success( $data );
    }

    /**
     * AJAX handler: save a new lesson from the Add Lesson modal (also handles updates).
     */
    public function ajax_save_lesson() {
        check_ajax_referer( 'learnkit_save_lesson', 'learnkit_lesson_nonce' );
        if ( !current_user_can( 'learnkit_edit_own_courses' ) && !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $lesson_id = absint( $_POST['lesson_id'] ?? 0 );
        $title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
        $content = wp_kses_post( wp_unslash( $_POST['content'] ?? '' ) );
        $slug = sanitize_title( ( wp_unslash( $_POST['slug'] ?? '' ) ?: $title ) );
        if ( empty( $title ) ) {
            wp_send_json_error( __( 'Lesson title is required.', 'learnkit' ) );
        }
        // Media URL: validated before anything is written, so a refused URL leaves the lesson untouched
        // and the modal keeps every other field.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- MediaEmbed::validate_input() accepts only a provider/file URL (or provider embed code) and returns the canonical URL.
        $video_url = \LearnKit\Modules\MediaEmbed::validate_input( ( is_string( $_POST['video_url'] ?? '' ) ? wp_unslash( $_POST['video_url'] ?? '' ) : '' ) );
        if ( is_wp_error( $video_url ) ) {
            wp_send_json_error( [
                'message' => $video_url->get_error_message(),
                'field'   => 'video_url',
            ] );
        }
        $video_source = sanitize_key( wp_unslash( $_POST['video_source'] ?? '' ) );
        if ( !in_array( $video_source, [
            'youtube',
            'vimeo',
            'bunnycdn',
            'self',
            'external',
            'embed'
        ], true ) ) {
            $video_source = '';
        }
        $post_status = sanitize_key( $_POST['status'] ?? 'publish' );
        if ( !in_array( $post_status, [
            'publish',
            'draft',
            'pending',
            'private'
        ], true ) ) {
            $post_status = 'publish';
        }
        if ( $lesson_id > 0 ) {
            if ( !self::user_can_edit_lesson( $lesson_id ) ) {
                wp_send_json_error( __( 'You cannot edit this lesson.', 'learnkit' ), 403 );
            }
            // Update existing lesson
            $result = wp_update_post( [
                'ID'           => $lesson_id,
                'post_title'   => $title,
                'post_name'    => $slug,
                'post_content' => $content,
                'post_status'  => $post_status,
            ], true );
            if ( is_wp_error( $result ) ) {
                wp_send_json_error( $result->get_error_message() );
            }
        } else {
            // Create new lesson
            $lesson_id = wp_insert_post( [
                'post_type'    => 'learnkit_lesson',
                'post_title'   => $title,
                'post_name'    => $slug,
                'post_content' => $content,
                'post_status'  => $post_status,
                'post_author'  => get_current_user_id(),
            ], true );
            if ( is_wp_error( $lesson_id ) ) {
                wp_send_json_error( $lesson_id->get_error_message() );
            }
        }
        // Feature image
        $feature_image_id = absint( $_POST['feature_image_id'] ?? 0 );
        if ( $feature_image_id ) {
            // Only an image the user can see; anything else leaves the current image as it is.
            if ( \LearnKit\Core\Access::can_use_image( $feature_image_id ) ) {
                set_post_thumbnail( $lesson_id, $feature_image_id );
            }
        } elseif ( $lesson_id > 0 ) {
            delete_post_thumbnail( $lesson_id );
        }
        // Video source + URL (validated above)
        if ( $video_source ) {
            update_post_meta( $lesson_id, '_learnkit_video_source', $video_source );
        } else {
            delete_post_meta( $lesson_id, '_learnkit_video_source' );
        }
        if ( $video_url ) {
            update_post_meta( $lesson_id, '_learnkit_video_url', $video_url );
        } else {
            delete_post_meta( $lesson_id, '_learnkit_video_url' );
        }
        // Lesson type — derive from video presence so the player knows to render the video block
        $lesson_type = ( $video_source && $video_url ? 'video' : 'text' );
        update_post_meta( $lesson_id, '_learnkit_type', $lesson_type );
        // Duration (Hrs:Min:Sec)
        $h = absint( $_POST['duration_h'] ?? 0 );
        $m = absint( $_POST['duration_m'] ?? 0 );
        $s = absint( $_POST['duration_s'] ?? 0 );
        $duration = sprintf(
            '%02d:%02d:%02d',
            $h,
            $m,
            $s
        );
        if ( '00:00:00' !== $duration ) {
            update_post_meta( $lesson_id, '_learnkit_duration', $duration );
        } else {
            delete_post_meta( $lesson_id, '_learnkit_duration' );
        }
        // Preview lesson
        if ( !empty( $_POST['preview_lesson'] ) ) {
            update_post_meta( $lesson_id, '_learnkit_is_free_preview', '1' );
        } else {
            delete_post_meta( $lesson_id, '_learnkit_is_free_preview' );
        }
        $lesson = get_post( $lesson_id );
        $author = get_userdata( ( $lesson ? $lesson->post_author : get_current_user_id() ) );
        wp_send_json_success( [
            'lesson_id' => $lesson_id,
            'title'     => $title,
            'date'      => get_the_date( 'M d, Y g:i A', $lesson_id ),
            'author'    => ( $author ? $author->display_name : '' ),
            'status'    => ( $lesson ? $lesson->post_status : 'publish' ),
            'edit_url'  => admin_url( 'admin.php?page=learnkit-lessons' ),
        ] );
    }

    /**
     * AJAX handler: search existing lessons/quizzes/assignments for the "Build from Existing" tab.
     */
    public function ajax_cb_search_content() {
        check_ajax_referer( 'learnkit_save_lesson', 'learnkit_cb_lesson_nonce' );
        if ( !current_user_can( 'learnkit_edit_own_courses' ) && !\LearnKit\Core\Access::is_lms_manager() ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        global $wpdb;
        $keyword = sanitize_text_field( wp_unslash( $_POST['keyword'] ?? '' ) );
        $results = [];
        // ── Lessons (WP posts) ──────────────────────────────────────────────────
        $posts = get_posts( [
            'post_type'      => 'learnkit_lesson',
            'post_status'    => ['publish', 'draft'],
            'posts_per_page' => 10,
            's'              => $keyword,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ] );
        foreach ( $posts as $p ) {
            $results[] = [
                'lesson_id'    => $p->ID,
                'lesson_title' => $p->post_title,
                'lesson_type'  => ( get_post_meta( $p->ID, '_learnkit_type', true ) ?: 'text' ),
                'post_type'    => 'learnkit_lesson',
                'status'       => $p->post_status,
                'edit_url'     => admin_url( 'admin.php?page=learnkit-lessons&action=edit&lesson_id=' . $p->ID ),
            ];
        }
        // ── Quizzes (custom table) ──────────────────────────────────────────────
        $like = '%' . $wpdb->esc_like( $keyword ) . '%';
        $quizzes = ( $keyword ? $wpdb->get_results( $wpdb->prepare( "SELECT id, title, status FROM {$wpdb->prefix}learnkit_quizzes WHERE title LIKE %s ORDER BY title ASC LIMIT 10", $like ) ) : $wpdb->get_results( "SELECT id, title, status FROM {$wpdb->prefix}learnkit_quizzes ORDER BY title ASC LIMIT 10" ) );
        foreach ( $quizzes as $q ) {
            $results[] = [
                'lesson_id'    => (int) $q->id,
                'lesson_title' => $q->title,
                'lesson_type'  => 'quiz',
                'post_type'    => 'learnkit_quiz',
                'status'       => $q->status,
                'edit_url'     => Screens::url( 'learnkit-quizzes', [
                    'action'  => 'edit',
                    'quiz_id' => $q->id,
                ] ),
            ];
        }
        // ── Assignments (custom table) ──────────────────────────────────────────
        $assignments = ( $keyword ? $wpdb->get_results( $wpdb->prepare( "SELECT id, title, status FROM {$wpdb->prefix}learnkit_assignments WHERE title LIKE %s ORDER BY title ASC LIMIT 10", $like ) ) : $wpdb->get_results( "SELECT id, title, status FROM {$wpdb->prefix}learnkit_assignments ORDER BY title ASC LIMIT 10" ) );
        foreach ( $assignments as $a ) {
            $results[] = [
                'lesson_id'    => (int) $a->id,
                'lesson_title' => $a->title,
                'lesson_type'  => 'assignment',
                'post_type'    => 'learnkit_assignment',
                'status'       => $a->status,
                'edit_url'     => admin_url( 'admin.php?page=learnkit-assignments&action=edit&assignment_id=' . $a->id ),
            ];
        }
        // Instructors see only content of courses they manage (and their own unattached items).
        if ( !\LearnKit\Core\Access::is_lms_manager() ) {
            $results = array_values( array_filter( $results, static function ( $r ) {
                if ( 'learnkit_lesson' === $r['post_type'] ) {
                    return \LearnKit\Core\Access::can_manage_lesson( (int) $r['lesson_id'] );
                }
                if ( 'learnkit_quiz' === $r['post_type'] ) {
                    return \LearnKit\Core\Access::can_manage_quiz( (int) $r['lesson_id'] );
                }
                return \LearnKit\Core\Access::can_manage_assignment( (int) $r['lesson_id'] );
            } ) );
        }
        // Sort all results by title
        usort( $results, fn( $a, $b ) => strcasecmp( $a['lesson_title'], $b['lesson_title'] ) );
        wp_send_json_success( array_slice( $results, 0, 20 ) );
    }

    // -----------------------------------------------------------------------
    // ASSIGNMENT — admin_init actions + AJAX CRUD
    // -----------------------------------------------------------------------
    /**
     * admin_init: handle assignment delete (GET-based, before output).
     */
    public function handle_assignment_actions() {
        // Only an assignment delete link on the Assignments screen (verified_link: 403 on a bad nonce).
        if ( 'learnkit-assignments' !== Screens::current() ) {
            return;
        }
        $link = self::verified_link( [
            'delete' => 'learnkit_delete_assignment_',
        ], 'id' );
        if ( null === $link ) {
            return;
        }
        $aid = $link[1];
        $target_assignment = \LearnKit\Modules\AssignmentManager::get( $aid );
        if ( !current_user_can( 'learnkit_grade_assignments' ) && !current_user_can( 'learnkit_manage_lms' ) || !$target_assignment || !self::user_manages_course( (int) $target_assignment->course_id ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
        }
        \LearnKit\Modules\AssignmentManager::delete( $aid );
        wp_safe_redirect( Screens::url( 'learnkit-assignments', [
            'deleted' => 1,
        ] ) );
        exit;
    }

    /**
     * AJAX: get lessons for a given course (used by quiz builder + assignment modal).
     */
    public function ajax_get_lessons_for_course() {
        check_ajax_referer( 'learnkit_get_lessons', 'nonce' );
        $course_id = absint( $_POST['course_id'] ?? 0 );
        if ( !$course_id ) {
            wp_send_json_success( [] );
        }
        if ( !\LearnKit\Core\Access::can_manage_course( $course_id ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $lessons = get_posts( [
            'post_type'      => 'learnkit_lesson',
            'post_status'    => ['publish', 'draft'],
            'posts_per_page' => -1,
            'post_parent'    => $course_id,
            'orderby'        => 'menu_order',
            'order'          => 'ASC',
        ] );
        // Also check by course_id meta if post_parent isn't used
        if ( empty( $lessons ) ) {
            $lessons = get_posts( [
                'post_type'      => 'learnkit_lesson',
                'post_status'    => ['publish', 'draft'],
                'posts_per_page' => -1,
                'meta_query'     => [[
                    'key'   => '_learnkit_course_id',
                    'value' => $course_id,
                ]],
                'orderby'        => 'menu_order',
                'order'          => 'ASC',
            ] );
        }
        $data = array_map( function ( $l ) {
            return [
                'id'    => $l->ID,
                'title' => $l->post_title,
            ];
        }, $lessons );
        wp_send_json_success( $data );
    }

    /**
     * AJAX: return published courses for the "Add to Course" selector modal.
     */
    public function ajax_get_courses_for_selector() {
        check_ajax_referer( 'learnkit_lesson_bulk', 'nonce' );
        if ( !current_user_can( 'learnkit_edit_own_courses' ) && !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        // Instructors: only the courses they manage (the bulk move re-checks each target course).
        $courses = \LearnKit\Core\Access::scope_rows( get_posts( [
            'post_type'      => 'learnkit_course',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ] ), 'ID' );
        wp_send_json_success( array_map( function ( $c ) {
            return [
                'id'    => $c->ID,
                'title' => $c->post_title,
            ];
        }, $courses ) );
    }

    /**
     * AJAX: move a selection of lessons to trash (bulk delete).
     */
    /**
     * Whether the current user manages a course: administrator / LMS manager, or
     * the course's author or co-instructor (InstructorManager::can_manage_course()).
     * Course 0 (content not attached to a course) is for LMS managers only.
     *
     * @param int $course_id
     * @return bool
     */
    public static function user_manages_course( $course_id ) {
        return current_user_can( 'learnkit_manage_lms' ) || current_user_can( 'manage_options' ) || (int) $course_id && \LearnKit\Modules\InstructorManager::can_manage_course( (int) $course_id );
    }

    /**
     * Whether the current user may edit a lesson: LMS manager, its author, or a
     * manager of the course it belongs to.
     *
     * @param int $lesson_id
     * @return bool
     */
    /**
     * The course status a save may set: publish, draft, pending or private; publishing (or private)
     * needs learnkit_publish_courses or an LMS manager — anyone else's course goes to review (pending).
     */
    private static function course_status_from_request( string $status ) : string {
        if ( !in_array( $status, [
            'publish',
            'draft',
            'pending',
            'private'
        ], true ) ) {
            $status = 'draft';
        }
        if ( in_array( $status, ['publish', 'private'], true ) && !current_user_can( 'learnkit_publish_courses' ) && !\LearnKit\Core\Access::is_lms_manager() ) {
            $status = 'pending';
        }
        return $status;
    }

    private static function user_can_edit_lesson( $lesson_id ) {
        // The lesson's course decides (author, co-instructor, LMS manager); a lesson not yet in a
        // course: its author or an LMS manager.
        return \LearnKit\Core\Access::can_manage_lesson( (int) $lesson_id );
    }

    public function ajax_bulk_delete_lessons() {
        check_ajax_referer( 'learnkit_lesson_bulk', 'nonce' );
        if ( !current_user_can( 'learnkit_edit_own_courses' ) && !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $ids = ( isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', (array) $_POST['ids'] ) ) : [] );
        $deleted = [];
        foreach ( $ids as $id ) {
            $post = get_post( $id );
            if ( !$post || 'learnkit_lesson' !== $post->post_type ) {
                continue;
            }
            if ( !\LearnKit\Core\Access::can_manage_lesson( (int) $id ) ) {
                continue;
            }
            if ( wp_trash_post( $id ) ) {
                $deleted[] = $id;
            }
        }
        wp_send_json_success( [
            'deleted' => $deleted,
        ] );
    }

    /**
     * AJAX: add a selection of lessons to a course's curriculum (appended unsectioned).
     * Skips lessons already present in that course to avoid duplicates.
     */
    public function ajax_bulk_add_to_course() {
        check_ajax_referer( 'learnkit_lesson_bulk', 'nonce' );
        if ( !current_user_can( 'learnkit_edit_own_courses' ) && !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $course_id = absint( $_POST['course_id'] ?? 0 );
        $ids = ( isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', (array) $_POST['ids'] ) ) : [] );
        if ( !$course_id ) {
            wp_send_json_error( __( 'Invalid course.', 'learnkit' ) );
        }
        if ( empty( $ids ) ) {
            wp_send_json_error( __( 'No lessons selected.', 'learnkit' ) );
        }
        $course = get_post( $course_id );
        if ( !$course || 'learnkit_course' !== $course->post_type ) {
            wp_send_json_error( __( 'Course not found.', 'learnkit' ) );
        }
        if ( !self::user_manages_course( $course_id ) ) {
            wp_send_json_error( __( 'You cannot edit this course.', 'learnkit' ), 403 );
        }
        $ids = array_values( array_filter( $ids, [self::class, 'user_can_edit_lesson'] ) );
        if ( empty( $ids ) ) {
            wp_send_json_error( __( 'No lessons selected.', 'learnkit' ) );
        }
        global $wpdb;
        $table = $wpdb->prefix . 'learnkit_curriculum';
        $max_order = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(sort_order) FROM {$wpdb->prefix}learnkit_curriculum WHERE course_id = %d", $course_id ) );
        $added = 0;
        foreach ( $ids as $lesson_id ) {
            $post = get_post( $lesson_id );
            if ( !$post || 'learnkit_lesson' !== $post->post_type ) {
                continue;
            }
            $exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_curriculum WHERE course_id = %d AND lesson_id = %d AND lesson_type NOT IN ( 'quiz', 'assignment' )", $course_id, $lesson_id ) );
            if ( $exists > 0 ) {
                continue;
            }
            $lesson_type = ( get_post_meta( $lesson_id, '_learnkit_type', true ) ?: 'text' );
            $max_order++;
            $wpdb->insert( $table, [
                'course_id'       => $course_id,
                'section_id'      => 0,
                'lesson_id'       => $lesson_id,
                'lesson_type'     => $lesson_type,
                'sort_order'      => $max_order,
                'is_free_preview' => 0,
                'drip_type'       => '',
                'drip_value'      => '',
            ], [
                '%d',
                '%d',
                '%d',
                '%s',
                '%d',
                '%d',
                '%s',
                '%s'
            ] );
            if ( $wpdb->rows_affected ) {
                $added++;
            }
        }
        if ( 0 === $added ) {
            wp_send_json_error( __( 'No lessons were added. They may already be in this course\'s curriculum.', 'learnkit' ) );
        }
        wp_send_json_success( [
            'added' => $added,
        ] );
    }

    /**
     * AJAX: load assignment data for the edit modal.
     */
    public function ajax_load_assignment() {
        check_ajax_referer( 'learnkit_assignment_modal', 'nonce' );
        if ( !current_user_can( 'learnkit_grade_assignments' ) && !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $aid = absint( $_POST['assignment_id'] ?? 0 );
        $assignment = ( $aid ? \LearnKit\Modules\AssignmentManager::get( $aid ) : null );
        if ( !$assignment ) {
            wp_send_json_error( __( 'Assignment not found.', 'learnkit' ), 404 );
        }
        if ( !\LearnKit\Core\Access::can_manage_assignment( $aid ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $courses = get_posts( [
            'post_type'      => 'learnkit_course',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'orderby'        => 'title',
            'order'          => 'ASC',
        ] );
        $courses_data = array_map( function ( $c ) {
            return [
                'id'    => $c->ID,
                'title' => $c->post_title,
            ];
        }, $courses );
        // Lessons for selected course
        $lessons_data = [];
        if ( $assignment->course_id ) {
            global $wpdb;
            $lessons_data = $wpdb->get_results( $wpdb->prepare( "SELECT ID as id, post_title as title FROM {$wpdb->posts}\n\t\t\t\t WHERE post_type = 'learnkit_lesson' AND post_status IN ('publish','draft')\n\t\t\t\t AND post_parent = %d ORDER BY menu_order ASC, post_title ASC", $assignment->course_id ) );
        }
        $due_val = ( $assignment->due_date ? gmdate( 'Y-m-d\\TH:i', strtotime( $assignment->due_date ) ) : '' );
        wp_send_json_success( [
            'assignment_id'         => (int) $assignment->id,
            'title'                 => $assignment->title,
            'description'           => $assignment->description ?? '',
            'instructions'          => $assignment->instructions ?? '',
            'course_id'             => (int) $assignment->course_id,
            'lesson_id'             => (int) $assignment->lesson_id,
            'allowed_file_types'    => $assignment->allowed_file_types,
            'max_file_size'         => (int) $assignment->max_file_size,
            'max_files'             => (int) $assignment->max_files,
            'total_points'          => (float) $assignment->total_points,
            'passing_points'        => (float) $assignment->passing_points,
            'due_date'              => $due_val,
            'allow_late_submission' => (bool) $assignment->allow_late_submission,
            'max_attempts'          => (int) $assignment->max_attempts,
            'plagiarism_check'      => (bool) $assignment->plagiarism_check,
            'status'                => $assignment->status,
            'courses'               => $courses_data,
            'lessons'               => $lessons_data,
        ] );
    }

    /**
     * AJAX: save (create or update) an assignment from the modal.
     */
    public function ajax_save_assignment() {
        check_ajax_referer( 'learnkit_assignment_modal', 'nonce' );
        if ( !current_user_can( 'learnkit_grade_assignments' ) && !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $aid = absint( $_POST['assignment_id'] ?? 0 );
        $data = [
            'course_id'             => absint( $_POST['course_id'] ?? 0 ),
            'lesson_id'             => absint( $_POST['lesson_id'] ?? 0 ),
            'title'                 => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
            'description'           => wp_kses_post( wp_unslash( $_POST['description'] ?? '' ) ),
            'instructions'          => wp_kses_post( wp_unslash( $_POST['instructions'] ?? '' ) ),
            'allowed_file_types'    => sanitize_text_field( wp_unslash( $_POST['allowed_file_types'] ?? 'pdf,doc,docx,zip' ) ),
            'max_file_size'         => absint( $_POST['max_file_size'] ?? 10 ),
            'max_files'             => absint( $_POST['max_files'] ?? 5 ),
            'total_points'          => ( isset( $_POST['total_points'] ) ? (float) $_POST['total_points'] : 100.0 ),
            'passing_points'        => ( isset( $_POST['passing_points'] ) ? (float) $_POST['passing_points'] : 50.0 ),
            'due_date'              => sanitize_text_field( wp_unslash( $_POST['due_date'] ?? '' ) ),
            'allow_late_submission' => ( !empty( $_POST['allow_late_submission'] ) ? 1 : 0 ),
            'max_attempts'          => absint( $_POST['max_attempts'] ?? 0 ),
            'plagiarism_check'      => ( !empty( $_POST['plagiarism_check'] ) ? 1 : 0 ),
            'status'                => sanitize_key( $_POST['status'] ?? 'publish' ),
        ];
        if ( empty( $data['title'] ) ) {
            wp_send_json_error( __( 'Assignment title is required.', 'learnkit' ) );
        }
        // Only assignments of (and into) courses the user manages.
        $existing = ( $aid > 0 ? \LearnKit\Modules\AssignmentManager::get( $aid ) : null );
        if ( $aid > 0 && (!$existing || !\LearnKit\Core\Access::can_manage_assignment( $aid )) || $data['course_id'] && !self::user_manages_course( $data['course_id'] ) || $data['lesson_id'] && (\LearnKit\Core\Access::lesson_course( $data['lesson_id'] ) !== (int) $data['course_id'] || !\LearnKit\Core\Access::can_manage_lesson( $data['lesson_id'] )) ) {
            wp_send_json_error( __( 'You cannot edit assignments of this course.', 'learnkit' ), 403 );
        }
        if ( $aid > 0 ) {
            $result = \LearnKit\Modules\AssignmentManager::update( $aid, $data );
            if ( is_wp_error( $result ) ) {
                wp_send_json_error( $result->get_error_message() );
            }
            $assignment = \LearnKit\Modules\AssignmentManager::get( $aid );
        } else {
            $result = \LearnKit\Modules\AssignmentManager::create( $data );
            if ( is_wp_error( $result ) ) {
                wp_send_json_error( $result->get_error_message() );
            }
            $aid = (int) $result;
            $assignment = \LearnKit\Modules\AssignmentManager::get( $aid );
        }
        $course_title = '';
        if ( $assignment && $assignment->course_id ) {
            $course = get_post( $assignment->course_id );
            $course_title = ( $course ? $course->post_title : '' );
        }
        $due_str = ( $assignment && $assignment->due_date ? date_i18n( get_option( 'date_format' ), strtotime( $assignment->due_date ) ) : '' );
        $is_overdue = $assignment && $assignment->due_date && strtotime( $assignment->due_date ) < time();
        wp_send_json_success( [
            'assignment_id'  => $aid,
            'title'          => ( $assignment ? $assignment->title : $data['title'] ),
            'course_title'   => $course_title,
            'total_points'   => ( $assignment ? (float) $assignment->total_points : $data['total_points'] ),
            'passing_points' => ( $assignment ? (float) $assignment->passing_points : $data['passing_points'] ),
            'due_str'        => $due_str,
            'is_overdue'     => $is_overdue,
            'status'         => ( $assignment ? $assignment->status : $data['status'] ),
            'max_attempts'   => ( $assignment ? (int) $assignment->max_attempts : $data['max_attempts'] ),
            'is_new'         => 0 === absint( $_POST['assignment_id'] ?? 0 ),
            'subs_url'       => Screens::url( 'learnkit-assignments', [
                'action' => 'submissions',
                'id'     => $aid,
            ] ),
        ] );
    }

    // -----------------------------------------------------------------------
    // AJAX — Submission: grade, return, delete
    // -----------------------------------------------------------------------
    /**
     * AJAX: grade a submission from the inline grade panel on the
     * Submitted Assignments page.
     */
    public function ajax_grade_submission() {
        check_ajax_referer( 'learnkit_grade_submission_ajax', '_lk_grade_nonce' );
        if ( !current_user_can( 'learnkit_grade_assignments' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $sub_id = absint( $_POST['submission_id'] ?? 0 );
        $grade = ( isset( $_POST['grade'] ) ? (float) $_POST['grade'] : null );
        $feedback = sanitize_textarea_field( wp_unslash( $_POST['feedback'] ?? '' ) );
        $status = sanitize_key( $_POST['grade_status'] ?? 'graded' );
        if ( !$sub_id ) {
            wp_send_json_error( __( 'Invalid submission.', 'learnkit' ) );
        }
        // Only for a submission to an assignment of a course the user manages.
        if ( !\LearnKit\Core\Access::can_grade_submission( $sub_id ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $result = \LearnKit\Modules\AssignmentManager::grade_submission(
            $sub_id,
            $grade,
            $feedback,
            $status
        );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }
        wp_send_json_success();
    }

    /**
     * AJAX: mark a graded submission as "returned" to the student.
     */
    public function ajax_return_submission() {
        check_ajax_referer( 'learnkit_return_submission', 'nonce' );
        if ( !current_user_can( 'learnkit_grade_assignments' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        global $wpdb;
        $sub_id = absint( $_POST['submission_id'] ?? 0 );
        if ( !$sub_id ) {
            wp_send_json_error( __( 'Invalid submission.', 'learnkit' ) );
        }
        // The submission must belong to an assignment of a course the user manages.
        $sub_course = (int) $wpdb->get_var( $wpdb->prepare( "SELECT a.course_id FROM {$wpdb->prefix}learnkit_assignment_submissions s\n\t\t\t JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id\n\t\t\t WHERE s.id = %d", $sub_id ) );
        if ( !self::user_manages_course( $sub_course ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $wpdb->update(
            $wpdb->prefix . 'learnkit_assignment_submissions',
            [
                'status' => 'returned',
            ],
            [
                'id' => $sub_id,
            ],
            ['%s'],
            ['%d']
        );
        wp_send_json_success();
    }

    /**
     * AJAX: delete a submission record.
     */
    public function ajax_delete_submission() {
        check_ajax_referer( 'learnkit_delete_submission', 'nonce' );
        if ( !current_user_can( 'learnkit_grade_assignments' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        global $wpdb;
        $sub_id = absint( $_POST['submission_id'] ?? 0 );
        if ( !$sub_id ) {
            wp_send_json_error( __( 'Invalid submission.', 'learnkit' ) );
        }
        // The submission must belong to an assignment of a course the user manages.
        $sub_course = (int) $wpdb->get_var( $wpdb->prepare( "SELECT a.course_id FROM {$wpdb->prefix}learnkit_assignment_submissions s\n\t\t\t JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id\n\t\t\t WHERE s.id = %d", $sub_id ) );
        if ( !self::user_manages_course( $sub_course ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $wpdb->delete( $wpdb->prefix . 'learnkit_assignment_submissions', [
            'id' => $sub_id,
        ], ['%d'] );
        wp_send_json_success();
    }

    // -----------------------------------------------------------------------
    // AJAX — Taxonomy term CRUD (categories, tags, difficulty)
    // -----------------------------------------------------------------------
    /** Allowed taxonomy slugs for this handler */
    private static $allowed_taxonomies = ['learnkit_course_cat', 'learnkit_course_tag', 'learnkit_difficulty'];

    /**
     * AJAX — save (insert or update) a taxonomy term.
     */
    public function ajax_save_term() {
        check_ajax_referer( 'learnkit_term_nonce', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $taxonomy = ( isset( $_POST['taxonomy'] ) ? sanitize_key( $_POST['taxonomy'] ) : '' );
        if ( !in_array( $taxonomy, self::$allowed_taxonomies, true ) ) {
            wp_send_json_error( __( 'Invalid taxonomy.', 'learnkit' ) );
        }
        $term_id = absint( $_POST['term_id'] ?? 0 );
        $name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
        $slug = sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) );
        $description = sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) );
        $parent = absint( $_POST['parent'] ?? 0 );
        if ( empty( $name ) ) {
            wp_send_json_error( __( 'Name is required.', 'learnkit' ) );
        }
        $args = [
            'description' => $description,
            'parent'      => $parent,
        ];
        if ( $slug ) {
            $args['slug'] = $slug;
        }
        if ( $term_id ) {
            $result = wp_update_term( $term_id, $taxonomy, array_merge( $args, [
                'name' => $name,
            ] ) );
        } else {
            $result = wp_insert_term( $name, $taxonomy, $args );
        }
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }
        $term = get_term( $result['term_id'] ?? $term_id, $taxonomy );
        wp_send_json_success( [
            'term_id'     => $term->term_id,
            'name'        => $term->name,
            'slug'        => $term->slug,
            'description' => $term->description,
            'parent'      => $term->parent,
            'count'       => (int) $term->count,
        ] );
    }

    /**
     * AJAX — delete a taxonomy term.
     */
    public function ajax_delete_term() {
        check_ajax_referer( 'learnkit_term_nonce', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $taxonomy = ( isset( $_POST['taxonomy'] ) ? sanitize_key( $_POST['taxonomy'] ) : '' );
        $term_id = absint( $_POST['term_id'] ?? 0 );
        if ( !in_array( $taxonomy, self::$allowed_taxonomies, true ) || !$term_id ) {
            wp_send_json_error( __( 'Invalid request.', 'learnkit' ) );
        }
        $result = wp_delete_term( $term_id, $taxonomy );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }
        wp_send_json_success();
    }

    // -----------------------------------------------------------------------
    // AJAX — Settings save
    // -----------------------------------------------------------------------
    /**
     * AJAX: save settings for a given section/sub.
     * Delegates to \LearnKit_Settings::ajax_save().
     */
    public function ajax_save_settings() {
        // Same nonce and capability as LearnKit_Settings::ajax_save(), checked before anything is loaded.
        check_ajax_referer( 'learnkit_save_settings', '_lk_settings_nonce' );
        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        if ( !class_exists( 'LearnKit_Settings' ) ) {
            require_once LEARNKIT_PLUGIN_DIR . 'admin/settings/class-settings.php';
        }
        \LearnKit_Settings::ajax_save();
    }

    /**
     * Only load assets on LearnKit admin pages.
     *
     * @param string $hook_suffix
     * @return bool
     */
    private function is_learnkit_page( $hook_suffix ) {
        // LearnKit's own admin pages: toplevel_page_learnkit, {menu}_page_learnkit-*, admin_page_learnkit-*.
        return false !== strpos( (string) $hook_suffix, '_page_learnkit' );
    }

    /**
     * Add body class on every LearnKit admin page so CSS can target content below the fixed header.
     */
    public function add_admin_body_class( $classes ) {
        $page = Screens::current();
        if ( 'learnkit' === $page || str_starts_with( $page, 'learnkit-' ) ) {
            $classes .= ' learnkit-admin-page';
        }
        return $classes;
    }

    // -----------------------------------------------------------------------
    // ADMIN MENU STYLES
    // -----------------------------------------------------------------------
    /**
     * The sidebar menu's stylesheet ("new" badge, separator, Add-ons highlight). The sidebar is on every admin page, so this small stylesheet is too;
     * every selector targets LearnKit's own menu items. No script.
     */
    public function enqueue_menu_assets() {
        // Only load when the LearnKit menu is present.
        if ( !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            return;
        }
        // Every registered (enabled) screen stays visible in the sidebar: nothing is hidden by CSS.
        wp_enqueue_style(
            'learnkit-admin-menu',
            LEARNKIT_PLUGIN_URL . 'admin/css/learnkit-admin-menu.css',
            [],
            LEARNKIT_VERSION
        );
    }

    /**
     * Repair an admin URL whose path already contained the admin path, for example
     * admin_url( '/wp-admin/admin.php?page=learnkit' ) → https://site/wp-admin//wp-admin/admin.php?…
     * (the Freemius "Contact Us" link builds its parent_url this way). Only an absolute path that
     * starts with this site's own admin path is changed; every other admin_url() call is untouched.
     *
     * @param string $url  The admin URL WordPress built.
     * @param string $path The path that was passed to admin_url().
     * @return string
     */
    public static function fix_doubled_admin_path( $url, $path = '' ) {
        $path = (string) $path;
        $url = (string) $url;
        $tail = ltrim( $path, '/' );
        if ( '' === $tail || '/' !== $path[0] || !str_ends_with( $url, $tail ) ) {
            return $url;
        }
        $base = substr( $url, 0, strlen( $url ) - strlen( $tail ) );
        // https://site/sub/wp-admin/
        $parts = wp_parse_url( $base );
        $admin = ( isset( $parts['path'] ) ? '/' . trim( $parts['path'], '/' ) . '/' : '' );
        if ( '' === $admin || '//' === $admin || !str_starts_with( $path, $admin ) || empty( $parts['host'] ) ) {
            return $url;
        }
        $origin = (( isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : '//' )) . $parts['host'] . (( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ));
        return $origin . $path;
    }

    // -----------------------------------------------------------------------
    // ADMIN MENU
    // -----------------------------------------------------------------------
    public function register_admin_menu() {
        // Top-level menu
        add_menu_page(
            __( 'LearnKit', 'learnkit' ),
            __( 'LearnKit', 'learnkit' ),
            'learnkit_manage_lms',
            'learnkit',
            [$this, 'page_dashboard'],
            'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="#A0A5AA"><path d="M10.394 2.08a1 1 0 00-.788 0l-7 3a1 1 0 000 1.84L5.25 8.051a.999.999 0 01.356-.257l4-1.714a1 1 0 11.788 1.838L7.667 9.088l1.94.831a1 1 0 00.787 0l7-3a1 1 0 000-1.838l-7-3zM3.31 9.397L5 10.12v4.102a8.969 8.969 0 00-1.05-.174 1 1 0 01-.89-.89 11.115 11.115 0 01.25-3.762zM9.3 16.573A9.026 9.026 0 007 14.935v-3.957l1.818.78a3 3 0 002.364 0l5.508-2.361a11.026 11.026 0 01.25 3.762 1 1 0 01-.89.89 8.968 8.968 0 00-5.35 2.524 1 1 0 01-1.4 0zM6 18a1 1 0 001-1v-2.065a8.935 8.935 0 00-2-.712V17a1 1 0 001 1z"/></svg>' ),
            30
        );
        // Module-owned pages: toggled on, licensed and code present.
        $is = static fn( string $m ): bool => \LearnKit\Core\ModuleRegistry::is_active( $m );
        // ── LAYOUT ─────────────────────────────────────────────────────────────
        //
        // Every screen registered here is shown in the sidebar (1.4.7: nothing is hidden, so each
        // enabled screen is reachable from the menu for every role that has its capability).
        // NEVER call remove_submenu_page() — it breaks direct URL access ("not allowed" error).
        // Related pages are registered right after each other so the menu order mirrors the grouping.
        //
        // Dashboard
        // ── COURSES ──────────────────────────────────────────────────────────
        //   Courses
        //   Add New Course  ← visible, right under Courses
        //   Category
        //   Tags
        //   Enrollments
        //   Batches          (own top-level menu, when batch-management active)
        //   Media Library     (when media-management active)
        // ── LESSONS ──────────────────────────────────────────────────────────
        //   Lessons
        // ── QUIZZES ──────────────────────────────────────────────────────────
        //   Quizzes
        //   Quiz Attempts
        //   Question Banks
        // ── ASSIGNMENTS ──────────────────────────────────────────────────────
        //   Assignments
        //   Submitted Assign.
        // ── ANNOUNCEMENTS ────────────────────────────────────────────────────
        //   Announcements
        // ── [separator] ──────────────────────────────────────────────────────
        //   Q&A
        //   Webhooks
        //   Instructors
        //   Payouts           (when multi-instructor active)
        //   Students
        // ── CERTIFICATES ─────────────────────────────────────────────────────
        //   Certificates
        //   Cert Templates
        //   Add-ons
        //   Create Community
        // ── MONETISATION ──────────────────────────────────────────────────────
        //   Orders
        //   Offline Payments  (when offline-payment active)
        //   Payment Confirms  (when payment-verification active)
        //   Coupons           (when coupons active)
        // ── OTHER ACTIVE MODULE PAGES ────────────────────────────────────────
        //   Success Stories / Affiliates / Gamification / Live Classes /
        //   AI Engine / SCORM / Protection / Reports / Notifications
        // ── LAST 3 (always at the very bottom) ───────────────────────────────
        //   What's New [new badge]
        //   Tools
        //   Settings
        // ── Dashboard ────────────────────────────────────────────────────────
        add_submenu_page(
            'learnkit',
            __( 'Dashboard', 'learnkit' ),
            __( 'Dashboard', 'learnkit' ),
            'learnkit_manage_lms',
            'learnkit',
            [$this, 'page_dashboard']
        );
        // ── Courses group ─────────────────────────────────────────────────────
        add_submenu_page(
            'learnkit',
            __( 'Courses', 'learnkit' ),
            __( 'Courses', 'learnkit' ),
            'learnkit_edit_own_courses',
            'learnkit-courses',
            [$this, 'page_courses']
        );
        add_submenu_page(
            'learnkit',
            __( 'Add New Course', 'learnkit' ),
            __( 'Add New Course', 'learnkit' ),
            'learnkit_create_courses',
            'learnkit-course-new',
            [$this, 'page_course_edit']
        );
        // visible
        add_submenu_page(
            'learnkit',
            __( 'Category', 'learnkit' ),
            __( 'Category', 'learnkit' ),
            'learnkit_edit_own_courses',
            'learnkit-categories',
            [$this, 'page_categories']
        );
        // Hidden: Tags, Enrollments, and course-adjacent module pages
        add_submenu_page(
            'learnkit',
            __( 'Tags', 'learnkit' ),
            __( 'Tags', 'learnkit' ),
            'learnkit_edit_own_courses',
            'learnkit-course-tags',
            [$this, 'page_course_tags']
        );
        add_submenu_page(
            'learnkit',
            __( 'Enrollments', 'learnkit' ),
            __( 'Enrollments', 'learnkit' ),
            'learnkit_manage_enrollments',
            'learnkit-enrollments',
            [$this, 'page_enrollments']
        );
        // ── Lessons ───────────────────────────────────────────────────────────
        add_submenu_page(
            'learnkit',
            __( 'Lessons', 'learnkit' ),
            __( 'Lessons', 'learnkit' ),
            'learnkit_edit_own_courses',
            'learnkit-lessons',
            [$this, 'page_lessons']
        );
        // ── Quizzes group ─────────────────────────────────────────────────────
        add_submenu_page(
            'learnkit',
            __( 'Quizzes', 'learnkit' ),
            __( 'Quizzes', 'learnkit' ),
            'learnkit_manage_own_quizzes',
            'learnkit-quizzes',
            [$this, 'page_quizzes']
        );
        add_submenu_page(
            'learnkit',
            __( 'Quiz Attempts', 'learnkit' ),
            __( 'Quiz Attempts', 'learnkit' ),
            'learnkit_manage_lms',
            'learnkit-quiz-attempts',
            [$this, 'page_quiz_attempts']
        );
        // Hidden: Question Banks (accessed from within quiz pages)
        add_submenu_page(
            'learnkit',
            __( 'Question Banks', 'learnkit' ),
            __( 'Question Banks', 'learnkit' ),
            'learnkit_manage_own_quizzes',
            'learnkit-question-banks',
            [$this, 'page_question_banks']
        );
        // ── Assignments group ─────────────────────────────────────────────────
        add_submenu_page(
            'learnkit',
            __( 'Assignments', 'learnkit' ),
            __( 'Assignments', 'learnkit' ),
            'learnkit_grade_assignments',
            'learnkit-assignments',
            [$this, 'page_assignments']
        );
        // Hidden: Submitted Assignments (accessed via Assignments page action link)
        add_submenu_page(
            'learnkit',
            __( 'Submitted Assign.', 'learnkit' ),
            __( 'Submitted Assign.', 'learnkit' ),
            'learnkit_grade_assignments',
            'learnkit-submitted-assignments',
            [$this, 'page_submitted_assignments']
        );
        // ── Announcements ─────────────────────────────────────────────────────
        add_submenu_page(
            'learnkit',
            __( 'Announcements', 'learnkit' ),
            __( 'Announcements', 'learnkit' ),
            'learnkit_manage_lms',
            'learnkit-announcements',
            [$this, 'page_announcements']
        );
        // ── Management block (separator inserted by JS before Q&A) ───────────
        add_submenu_page(
            'learnkit',
            __( 'Question &amp; Answer', 'learnkit' ),
            __( 'Question &amp; Answer', 'learnkit' ),
            'learnkit_manage_lms',
            'learnkit-qa',
            [$this, 'page_qa']
        );
        add_submenu_page(
            'learnkit',
            __( 'Instructors', 'learnkit' ),
            __( 'Instructors', 'learnkit' ),
            'learnkit_approve_instructors',
            'learnkit-instructors',
            [$this, 'page_instructors']
        );
        add_submenu_page(
            'learnkit',
            __( 'Students', 'learnkit' ),
            __( 'Students', 'learnkit' ),
            'learnkit_manage_students',
            'learnkit-students',
            [$this, 'page_students']
        );
        // ── Monetisation — all hidden ─────────────────────────────────────────
        add_submenu_page(
            'learnkit',
            __( 'Orders', 'learnkit' ),
            __( 'Orders', 'learnkit' ),
            'learnkit_manage_payments',
            'learnkit-orders',
            [$this, 'page_orders']
        );
        if ( $is( 'offline-payment' ) ) {
            add_submenu_page(
                'learnkit',
                __( 'Offline Payments', 'learnkit' ),
                __( 'Offline Payments', 'learnkit' ),
                'learnkit_manage_payments',
                'learnkit-offline-payments',
                [$this, 'page_offline_payments']
            );
        }
        if ( $is( 'payment-verification' ) ) {
            add_submenu_page(
                'learnkit',
                __( 'Payment Confirmations', 'learnkit' ),
                __( 'Payment Confirmations', 'learnkit' ),
                'learnkit_manage_payments',
                'learnkit-payment-confirmations',
                [$this, 'page_payment_confirmations']
            );
        }
        // ── Other active-module pages — all hidden ────────────────────────────
        add_submenu_page(
            'learnkit',
            __( 'Notifications', 'learnkit' ),
            __( 'Notifications', 'learnkit' ),
            'learnkit_manage_lms',
            'learnkit-notifications',
            [$this, 'page_notifications']
        );
        // ── LAST 4 — always at the very bottom of the submenu ─────────────────
        add_submenu_page(
            'learnkit',
            __( "What's New", 'learnkit' ),
            __( "What's New", 'learnkit' ) . ' <span class="lk-menu-new-badge">' . esc_html__( 'new', 'learnkit' ) . '</span>',
            'learnkit_manage_lms',
            'learnkit-whats-new',
            [$this, 'page_whats_new']
        );
        add_submenu_page(
            'learnkit',
            __( 'Add-ons', 'learnkit' ),
            __( 'Add-ons', 'learnkit' ),
            'learnkit_manage_lms',
            'learnkit-addons',
            [$this, 'page_addons']
        );
        add_submenu_page(
            'learnkit',
            __( 'Tools', 'learnkit' ),
            __( 'Tools', 'learnkit' ),
            'learnkit_manage_lms',
            'learnkit-tools',
            [$this, 'page_tools']
        );
        add_submenu_page(
            'learnkit',
            __( 'Settings', 'learnkit' ),
            __( 'Settings', 'learnkit' ),
            'learnkit_manage_lms',
            'learnkit-settings',
            [$this, 'page_settings']
        );
        // Setup Wizard — hidden from sidebar; accessible from the topbar only.
        add_submenu_page(
            'learnkit',
            __( 'Setup Wizard', 'learnkit' ),
            __( 'Setup Wizard', 'learnkit' ),
            'manage_options',
            'learnkit-setup',
            [$this, 'page_setup_wizard']
        );
        // Pass hidden slugs to enqueue_menu_assets() for CSS- and JS-based hiding.
    }

    // -----------------------------------------------------------------------
    // ENROLLMENT NOTIFICATION BADGE
    // -----------------------------------------------------------------------
    /**
     * Count of enrollment items that require admin attention.
     *
     * Operationally "actionable" means orders that admin still has to do
     * something with — approve, verify payment proof, or move out of the
     * holding queue. Already-completed orders aren't actionable (they're
     * done) and inactive/cancelled rows aren't either. So we count exactly
     * `learnkit_orders.status = 'pending'`, which is the bucket the
     * Enrollments page surfaces to admins as "Pending".
     *
     * Auto-decrements as admin works through the queue — no `last_seen`
     * meta needed; the count naturally reflects current pending state.
     *
     * Cheap: one COUNT(*) gated by the status index. Cached per request.
     */
    /**
     * Handle the GET-driven order status update.
     *
     * Previously this lived inside `orders/order-list.php`, which is
     * included from the page callback AFTER `render()` has already emitted
     * the sticky header HTML. wp_safe_redirect() at that point silently
     * fails (headers already sent), the script `exit`s mid-render, and the
     * admin sees a blank screen at the URL with `update_status=...` query
     * args. Running on `admin_init` fixes both: the update happens before
     * any output, and the redirect lands the admin cleanly back on the
     * enrollments list with a `lk_notice` flag the template renders as a
     * styled flash notice instead of a browser alert.
     */
    /**
     * Assignment grading form (Assignments › Submissions): nonce, Access, then the fields; back to
     * the submission with a "Grade saved." notice.
     */
    public function handle_assignment_grade_post() : void {
        // Cheap early return: only the grading form posted to the Assignments screen.
        if ( !isset( $_POST['lk_grade_submission'] ) || 'learnkit-assignments' !== Screens::current() ) {
            return;
        }
        check_admin_referer( 'learnkit_grade_submission', 'learnkit_grade_nonce' );
        $sub_id = ( isset( $_POST['submission_id'] ) ? absint( $_POST['submission_id'] ) : 0 );
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- ownership check on the live row.
        $assignment_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT assignment_id FROM {$wpdb->prefix}learnkit_assignment_submissions WHERE id = %d", $sub_id ) );
        if ( !$sub_id || !$assignment_id || !\LearnKit\Core\Access::can_manage_assignment( $assignment_id ) || !\LearnKit\Core\Access::can_grade_submission( $sub_id ) ) {
            wp_die( esc_html__( 'You cannot grade this submission.', 'learnkit' ), '', [
                'response' => 403,
            ] );
        }
        $grade = ( isset( $_POST['grade'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['grade'] ) ) : 0.0 );
        $feedback = ( isset( $_POST['feedback'] ) ? sanitize_textarea_field( wp_unslash( $_POST['feedback'] ) ) : '' );
        $status = ( isset( $_POST['grade_status'] ) ? sanitize_key( wp_unslash( $_POST['grade_status'] ) ) : 'graded' );
        $result = \LearnKit\Modules\AssignmentManager::grade_submission(
            $sub_id,
            $grade,
            $feedback,
            $status
        );
        if ( is_wp_error( $result ) ) {
            wp_die( esc_html( $result->get_error_message() ), '', [
                'response'  => 400,
                'back_link' => true,
            ] );
        }
        wp_safe_redirect( Screens::url( 'learnkit-assignments', [
            'action' => 'submissions',
            'id'     => $assignment_id,
            'sub_id' => $sub_id,
            'graded' => 1,
        ] ) );
        exit;
    }

    /**
     * Order detail status form (Orders › view): the nonce is made for "learnkit_update_order_<order id>"
     * (the order shown on the page); capability, then the new status.
     */
    public function handle_order_detail_post() : void {
        // Cheap early return: only the order status form posted to the Orders screen.
        if ( !isset( $_POST['lk_order_nonce'] ) || 'learnkit-orders' !== Screens::current() ) {
            return;
        }
        $order_id = absint( Screens::args( 'learnkit-orders' )['order_id'] );
        check_admin_referer( 'learnkit_update_order_' . $order_id, 'lk_order_nonce' );
        if ( !$order_id || !current_user_can( 'learnkit_manage_payments' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ), '', [
                'response' => 403,
            ] );
        }
        $new_status = ( isset( $_POST['lk_order_new_status'] ) ? sanitize_key( wp_unslash( $_POST['lk_order_new_status'] ) ) : '' );
        $allowed = [
            'pending',
            'processing',
            'completed',
            'failed',
            'refunded',
            'cancelled'
        ];
        $ok = in_array( $new_status, $allowed, true ) && (bool) \LearnKit\Modules\OrderManager::update_status( $order_id, $new_status );
        wp_safe_redirect( Screens::url( 'learnkit-orders', [
            'action'    => 'view',
            'order_id'  => $order_id,
            'lk_notice' => ( $ok ? 'status_updated' : 'status_failed' ),
        ] ) );
        exit;
    }

    /**
     * Read (and verify) the current LearnKit screen's parameters before any output, so a detail
     * screen whose link expired answers with a real 403 page instead of failing mid-page.
     */
    public function preload_screen_args() : void {
        $page = Screens::current();
        if ( '' !== $page && isset( Screens::PAGES[$page] ) ) {
            Screens::args( $page );
        }
    }

    /**
     * CSV exports of the Quiz Attempts and Submitted Assignments screens, sent before any admin output
     * (the screens build the file and exit). The export link carries the screen nonce: without a valid
     * one Screens::args() drops `export` and the screen renders normally with the "link expired" notice.
     */
    public function maybe_send_csv_export() : void {
        $exports = [
            'learnkit-quiz-attempts'         => ['quizzes/quiz-attempts', 'learnkit_manage_lms'],
            'learnkit-submitted-assignments' => ['assignments/submitted-assignments', 'learnkit_grade_assignments'],
        ];
        $page = Screens::current();
        // Only a verified export=csv on one of those screens (Screens::args() is memoized for the request).
        if ( !isset( $exports[$page] ) || 'csv' !== Screens::args( $page )['export'] ) {
            return;
        }
        if ( !current_user_can( $exports[$page][1] ) && !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ), '', [
                'response' => 403,
            ] );
        }
        include LEARNKIT_PLUGIN_DIR . 'admin/partials/' . $exports[$page][0] . '.php';
        exit;
    }

    public function handle_order_status_update() : void {
        // Only an order status link on the Orders screen (verified_link: 403 on a bad nonce).
        if ( 'learnkit-orders' !== Screens::current() ) {
            return;
        }
        $link = self::verified_link(
            [
                'status' => 'learnkit_order_status_',
            ],
            'order_id',
            ['update_status'],
            'update_status'
        );
        if ( null === $link ) {
            return;
        }
        [, $order_id, $extra] = $link;
        if ( !current_user_can( 'learnkit_manage_payments' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ), '', [
                'response' => 403,
            ] );
        }
        $new_status = $extra['update_status'];
        // Whitelist statuses so an arbitrary query value can't land in the DB.
        $allowed = [
            'pending',
            'processing',
            'completed',
            'failed',
            'refunded',
            'cancelled'
        ];
        $ok = in_array( $new_status, $allowed, true ) && class_exists( '\\LearnKit\\Modules\\OrderManager' ) && (bool) \LearnKit\Modules\OrderManager::update_status( $order_id, $new_status );
        wp_safe_redirect( Screens::url( 'learnkit-orders', [
            'lk_notice' => ( $ok ? 'status_updated' : 'status_failed' ),
            'to'        => ( $ok ? $new_status : '' ),
        ] ) );
        exit;
    }

    public static function get_new_enrollment_count() : int {
        static $cache = [];
        $user_id = get_current_user_id();
        if ( isset( $cache[$user_id] ) ) {
            return $cache[$user_id];
        }
        global $wpdb;
        // LMS managers: every pending order. Anyone else: only orders for the courses they manage.
        if ( \LearnKit\Core\Access::is_lms_manager() ) {
            $cache[$user_id] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_orders WHERE status = 'pending'" );
            return $cache[$user_id];
        }
        // No managed course: no chunk, count 0.
        $cache[$user_id] = 0;
        foreach ( \LearnKit\Core\Sql::chunks( \LearnKit\Core\Access::managed_course_ids() ) as $chunk ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- counted once per request (static cache above).
            $cache[$user_id] += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_orders WHERE status = 'pending' AND course_id IN (" . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ')', $chunk ) );
        }
        return $cache[$user_id];
    }

    /**
     * Render a WP-style notification bubble. Matches the markup the core
     * Comments / Plugins menus use, so admin themes that style those bubbles
     * pick this one up automatically.
     */
    private static function badge_html( int $count ) : string {
        if ( $count <= 0 ) {
            return '';
        }
        $display = ( $count > 99 ? '99+' : (string) $count );
        /* translators: %d: new enrollments */
        $label = sprintf( _n(
            '%d new enrollment',
            '%d new enrollments',
            $count,
            'learnkit'
        ), $count );
        return ' <span class="update-plugins count-' . esc_attr( (string) $count ) . '" aria-label="' . esc_attr( $label ) . '"><span class="plugin-count">' . esc_html( $display ) . '</span></span>';
    }

    /**
     * Append notification bubbles for actionable work — one badge per
     * owning menu, no duplication:
     *   • Pending order/enrollment count → LearnKit top menu + the
     *     renamed Enrollments submenu.
     *   • Pending refund-request count → Refund Manager top menu + its
     *     "Refund Requests" submenu. (Intentionally NOT mirrored on the
     *     LearnKit menu — the Refund Manager has its own top-level entry
     *     so a duplicate badge there would stack two bubbles for the
     *     same queue.)
     *
     * Hooked at priority 999 so we paint AFTER every other module has
     * registered its submenus. Adds at most two static COUNT(*) queries
     * per admin pageload, each gated on the relevant add-on being active
     * and statically cached.
     */
    public function inject_enrollment_badges() : void {
        $enroll_count = self::get_new_enrollment_count();
        $refund_count = 0;
        if ( $enroll_count <= 0 && $refund_count <= 0 ) {
            return;
        }
        $enroll_badge = self::badge_html( $enroll_count );
        global $menu, $submenu;
        // ── LearnKit top-level menu ────────────────────────────────────
        // Owns the ENROLLMENT badge only. Refunds have their own dedicated
        // top-level menu ("Refund Manager") with its own badge — duplicating
        // the refund count here would stack two badges side-by-side on the
        // LearnKit row and create the "two bubbles, one of them already
        // shown elsewhere" duplication.
        if ( $enroll_badge && is_array( $menu ) ) {
            foreach ( $menu as $idx => $row ) {
                if ( isset( $row[2] ) && 'learnkit' === $row[2] ) {
                    $menu[$idx][0] .= $enroll_badge;
                    break;
                }
            }
        }
        // ── Enrollments submenu (page slug stays `learnkit-orders`) ────
        if ( $enroll_badge && isset( $submenu['learnkit'] ) && is_array( $submenu['learnkit'] ) ) {
            foreach ( $submenu['learnkit'] as $idx => $row ) {
                if ( isset( $row[2] ) && 'learnkit-orders' === $row[2] ) {
                    $submenu['learnkit'][$idx][0] .= $enroll_badge;
                    break;
                }
            }
        }
    }

    // -----------------------------------------------------------------------
    // PAGE CALLBACKS
    // -----------------------------------------------------------------------
    public function page_addons() {
        $this->render( 'addons/addons' );
    }

    public function page_tools() {
        $this->render( 'tools/tools-hub' );
    }

    public function page_dashboard() {
        $this->render( 'dashboard/dashboard' );
    }

    public function page_course_tags() {
        $this->render( 'courses/course-tags' );
    }

    public function page_submitted_assignments() {
        $this->render( 'assignments/submitted-assignments' );
    }

    public function page_announcements() {
        $this->render( 'announcements/announcement-list' );
    }

    public function page_qa() {
        $this->render( 'qa/qa-list' );
    }

    public function page_whats_new() {
        $this->render( 'whats-new/whats-new' );
    }

    public function page_lessons() {
        $this->render( 'lessons/lesson-list' );
    }

    public function page_setup_wizard() {
        // No-cache headers are sent from `send_setup_wizard_nocache_headers`
        // on admin_init (registered in LearnKit::define_admin_hooks). Sending
        // them here would be a no-op — by the time this page callback fires,
        // WP-Admin has already streamed <head> and started <body>, so any
        // header() call silently fails with "headers already sent".
        $this->render( 'setup-wizard/wizard' );
    }

    /**
     * Send no-cache headers BEFORE any output for the Setup Wizard page.
     *
     * Runs on `admin_init`, which fires well before the admin shell begins
     * streaming HTML. This prevents page caches (host page-cache, CDN edge,
     * reverse proxies, object-cache plugins) from serving a stale wizard
     * snapshot — the root cause of the "first load looks broken, hard
     * refresh fixes it" report. The wizard's CSS lives in a real enqueued
     * stylesheet keyed by LEARNKIT_VERSION, so cache-busting now cascades
     * correctly on every plugin upgrade.
     */
    public function send_setup_wizard_nocache_headers() {
        if ( !$this->is_setup_wizard_page() ) {
            return;
        }
        if ( headers_sent() ) {
            return;
        }
        nocache_headers();
        header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
        header( 'Pragma: no-cache' );
    }

    /**
     * AJAX — Admin manual payment entry (Orders → Add Payment modal).
     */
    public function ajax_add_manual_payment() {
        check_ajax_referer( 'learnkit_add_manual_payment', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_payments' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ) );
        }
        $user_id = absint( $_POST['user_id'] ?? 0 );
        $course_id = absint( $_POST['course_id'] ?? 0 );
        $total = ( isset( $_POST['total'] ) ? (float) $_POST['total'] : 0.0 );
        $gateway = sanitize_text_field( wp_unslash( $_POST['gateway'] ?? 'offline' ) );
        $status = sanitize_key( $_POST['status'] ?? 'completed' );
        if ( !$user_id || !get_userdata( $user_id ) ) {
            wp_send_json_error( __( 'Please select a valid student.', 'learnkit' ) );
        }
        if ( !$course_id || 'learnkit_course' !== get_post_type( $course_id ) ) {
            wp_send_json_error( __( 'Please select a valid course.', 'learnkit' ) );
        }
        if ( $total < 0 ) {
            wp_send_json_error( __( 'Amount cannot be negative.', 'learnkit' ) );
        }
        $allowed_statuses = ['pending', 'processing', 'completed'];
        if ( !in_array( $status, $allowed_statuses, true ) ) {
            $status = 'completed';
        }
        $order_id = \LearnKit\Modules\OrderManager::create( [
            'user_id'   => $user_id,
            'course_id' => $course_id,
            'subtotal'  => $total,
            'total'     => $total,
            'currency'  => get_option( 'learnkit_currency', 'USD' ),
            'gateway'   => $gateway,
            'status'    => 'pending',
        ] );
        if ( is_wp_error( $order_id ) || !$order_id ) {
            wp_send_json_error( __( 'Failed to create order.', 'learnkit' ) );
        }
        \LearnKit\Modules\OrderManager::add_meta( $order_id, '_manual_entry_by', get_current_user_id() );
        \LearnKit\Modules\OrderManager::add_meta( $order_id, '_manual_entry_at', current_time( 'mysql' ) );
        if ( 'completed' === $status && 'offline' === $gateway ) {
            // Approve path for offline payments — mirrors the Offline Payments "Approve" flow.
            \LearnKit\Modules\OfflinePayment::approve( (int) $order_id );
        } else {
            \LearnKit\Modules\OrderManager::update_status( $order_id, $status );
        }
        wp_send_json_success( [
            'order_id' => (int) $order_id,
        ] );
    }

    /**
     * AJAX — Setup Wizard step 1 (identity) & step 2 (basics) save.
     */
    public function ajax_setup_wizard_save() {
        check_ajax_referer( 'learnkit_setup_wizard', 'nonce' );
        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ] );
        }
        $step = ( isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0 );
        if ( 1 === $step ) {
            $email = sanitize_email( wp_unslash( $_POST['admin_email'] ?? '' ) );
            $institute = sanitize_text_field( wp_unslash( $_POST['institute_name'] ?? '' ) );
            if ( !is_email( $email ) ) {
                wp_send_json_error( [
                    'message' => __( 'Please enter a valid email address.', 'learnkit' ),
                ] );
            }
            if ( !$institute ) {
                wp_send_json_error( [
                    'message' => __( 'Institute name is required.', 'learnkit' ),
                ] );
            }
            update_option( 'learnkit_admin_email', $email );
            update_option( 'learnkit_institute_name', $institute );
            wp_send_json_success();
        }
        if ( 2 === $step ) {
            $currency = sanitize_text_field( wp_unslash( $_POST['currency'] ?? 'USD' ) );
            $symbol = sanitize_text_field( wp_unslash( $_POST['currency_symbol'] ?? '$' ) );
            $position = learnkit_currency_position_value( sanitize_key( wp_unslash( $_POST['currency_position'] ?? 'before' ) ) );
            $reg_open = ( !empty( $_POST['users_can_register'] ) ? 1 : 0 );
            update_option( 'learnkit_currency', $currency );
            update_option( 'learnkit_currency_symbol', $symbol );
            update_option( 'learnkit_currency_position', $position );
            update_option( 'users_can_register', $reg_open );
            wp_send_json_success();
        }
        if ( 3 === $step ) {
            update_option( 'learnkit_setup_wizard_completed', current_time( 'mysql' ) );
            wp_send_json_success();
        }
        wp_send_json_error( [
            'message' => __( 'Unknown step.', 'learnkit' ),
        ] );
    }

    public function page_courses() {
        $action = Screens::args( 'learnkit-courses' )['action'];
        if ( 'edit' === $action ) {
            $this->render( 'courses/course-edit' );
        } elseif ( 'report' === $action ) {
            $this->render( 'courses/course-report' );
        } else {
            $this->render( 'courses/course-list' );
        }
    }

    public function page_course_edit() {
        $this->render( 'courses/course-edit' );
    }

    public function page_categories() {
        $this->render( 'courses/categories' );
    }

    public function page_students() {
        $args = Screens::args( 'learnkit-students' );
        $student_id = (int) $args['student_id'];
        if ( 'view' === $args['action'] && $student_id && get_userdata( $student_id ) ) {
            $this->render( 'students/student-profile' );
            return;
        }
        $this->render( 'students/student-list' );
    }

    public function page_enrollments() {
        $this->render( 'students/enrollment-list' );
    }

    public function page_quizzes() {
        $action = Screens::args( 'learnkit-quizzes' )['action'];
        if ( 'edit' === $action ) {
            $this->render( 'quizzes/quiz-builder' );
        } elseif ( 'manual-grading' === $action ) {
            $this->render( 'quizzes/manual-grading' );
        } elseif ( 'review-attempt' === $action ) {
            $this->render( 'quizzes/quiz-review' );
        } elseif ( 'question-bank' === $action ) {
            $this->render( 'quizzes/question-bank' );
        } else {
            $this->render( 'quizzes/quiz-list' );
        }
    }

    public function page_quiz_attempts() {
        $this->render( 'quizzes/quiz-attempts' );
    }

    public function page_question_banks() {
        $this->render( 'quizzes/question-banks' );
    }

    public function page_assignments() {
        $this->render( 'assignments/assignment-list' );
    }

    public function page_instructors() {
        $this->render( 'instructors/instructor-list' );
    }

    public function page_orders() {
        $this->render( 'orders/order-list' );
    }

    public function page_offline_payments() {
        $this->render( 'orders/offline-payments' );
    }

    public function page_payment_confirmations() {
        $this->render( 'orders/payment-confirmations' );
    }

    public function page_notifications() {
        $this->render( 'notifications/notification-log' );
    }

    public function page_settings() {
        $this->render( 'settings/settings' );
    }

    // -----------------------------------------------------------------------
    // TEMPLATE LOADER
    // -----------------------------------------------------------------------
    /**
     * Render an admin partial from admin/partials/{path}.php
     *
     * @param string $path  Relative path inside admin/partials/ (no .php extension).
     */
    private function render( $path ) {
        // Global sticky header — appears on every LearnKit admin page
        include LEARNKIT_PLUGIN_DIR . 'admin/partials/global-header.php';
        $file = LEARNKIT_PLUGIN_DIR . 'admin/partials/' . $path . '.php';
        if ( file_exists( $file ) ) {
            include $file;
        } else {
            echo '<div class="wrap"><h1>' . esc_html( __( 'LearnKit', 'learnkit' ) ) . '</h1>';
            /* translators: %s: value */
            $message = sprintf( __( 'Template not found: %s', 'learnkit' ), $path . '.php' );
            echo '<p>' . esc_html( $message ) . '</p></div>';
        }
        // Drop the LMS notification helpers (window.learnkitUI.alert/confirm/
        // select/toast) onto every LearnKit admin page exactly once, so
        // individual partials don't need to remember to include them and
        // can rely on the helpers being available for replacing native
        // alert()/confirm() calls.
        $ui_modal = LEARNKIT_PLUGIN_DIR . 'admin/partials/_lk-ui-modal.php';
        if ( file_exists( $ui_modal ) ) {
            include $ui_modal;
        }
    }

    // -----------------------------------------------------------------------
    // ANNOUNCEMENTS
    // -----------------------------------------------------------------------
    public function handle_announcement_save() {
        if ( empty( $_POST['_lk_ann_nonce'] ) ) {
            return;
        }
        check_admin_referer( 'learnkit_save_announcement', '_lk_ann_nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
        }
        global $wpdb;
        $ann_id = absint( $_POST['lk_ann_id'] ?? 0 );
        $title = sanitize_text_field( wp_unslash( $_POST['lk_ann_title'] ?? '' ) );
        $content = wp_kses_post( wp_unslash( $_POST['lk_ann_content'] ?? '' ) );
        $course_id = absint( $_POST['lk_ann_course_id'] ?? 0 );
        $batch_id = 0;
        $notify_dashboard = ( empty( $_POST['lk_ann_notify_dashboard'] ) ? 0 : 1 );
        $notify_email = ( empty( $_POST['lk_ann_notify_email'] ) ? 0 : 1 );
        if ( !$title || !$content ) {
            wp_safe_redirect( Screens::url( 'learnkit-announcements', [
                'error' => 'missing_fields',
            ] ) );
            exit;
        }
        $table = $wpdb->prefix . 'learnkit_announcements';
        if ( $ann_id ) {
            // Update existing
            $wpdb->update(
                $table,
                [
                    'title'            => $title,
                    'content'          => $content,
                    'course_id'        => $course_id,
                    'batch_id'         => $batch_id,
                    'notify_dashboard' => $notify_dashboard,
                    'notify_email'     => $notify_email,
                ],
                [
                    'id' => $ann_id,
                ],
                [
                    '%s',
                    '%s',
                    '%d',
                    '%d',
                    '%d',
                    '%d'
                ],
                ['%d']
            );
        } else {
            // Insert new and fire notification action
            $wpdb->insert( $table, [
                'title'            => $title,
                'content'          => $content,
                'course_id'        => $course_id,
                'batch_id'         => $batch_id,
                'author_id'        => get_current_user_id(),
                'notify_dashboard' => $notify_dashboard,
                'notify_email'     => $notify_email,
                'created_at'       => current_time( 'mysql' ),
            ], [
                '%s',
                '%s',
                '%d',
                '%d',
                '%d',
                '%d',
                '%d',
                '%s'
            ] );
            $ann_id = (int) $wpdb->insert_id;
            do_action( 'learnkit_announcement_created', $ann_id, [
                'course_id'        => $course_id,
                'batch_id'         => $batch_id,
                'title'            => $title,
                'content'          => $content,
                'notify_dashboard' => $notify_dashboard,
                'notify_email'     => $notify_email,
            ] );
        }
        wp_safe_redirect( Screens::url( 'learnkit-announcements', [
            'saved' => 1,
        ] ) );
        exit;
    }

    public function ajax_delete_announcement() {
        check_ajax_referer( 'learnkit_delete_announcement', '_wpnonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ], 403 );
        }
        $ann_id = absint( $_POST['ann_id'] ?? 0 );
        if ( !$ann_id ) {
            wp_send_json_error( [
                'message' => __( 'Invalid announcement.', 'learnkit' ),
            ] );
        }
        global $wpdb;
        $ok = $wpdb->delete( $wpdb->prefix . 'learnkit_announcements', [
            'id' => $ann_id,
        ], ['%d'] );
        if ( !$ok ) {
            wp_send_json_error( [
                'message' => __( 'Failed to delete announcement.', 'learnkit' ),
            ] );
        }
        wp_send_json_success( [
            'message' => __( 'Announcement deleted.', 'learnkit' ),
        ] );
    }

}
