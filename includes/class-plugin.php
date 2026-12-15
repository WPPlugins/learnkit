<?php

/**
 * The core plugin class.
 *
 * @package LearnKit\Core
 */
namespace LearnKit\Core;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class Plugin {
    /** @var \LearnKit\Core\Loader */
    protected $loader;

    /** @var string */
    protected $plugin_name = 'learnkit';

    /** @var string */
    protected $version;

    public function __construct() {
        $this->version = LEARNKIT_VERSION;
        $this->load_dependencies();
        $this->define_upgrade_hooks();
        $this->register_post_types();
        $this->define_admin_hooks();
        $this->define_public_hooks();
        $this->define_api_hooks();
        $this->define_module_hooks();
    }

    // -----------------------------------------------------------------------
    // DEPENDENCY LOADING
    // -----------------------------------------------------------------------
    private function load_dependencies() {
        // Core infrastructure — most classes now autoloaded (PSR-4)
        require_once LEARNKIT_PLUGIN_DIR . 'includes/class-helpers.php';
        // function file — not a class, must stay require_once
        require_once LEARNKIT_PLUGIN_DIR . 'includes/class-rest-api.php';
        require_once LEARNKIT_PLUGIN_DIR . 'includes/class-module-registry.php';
        require_once LEARNKIT_PLUGIN_DIR . 'includes/class-addon-icons.php';
        // Two module files kept as require_once — both define global helper functions:
        require_once LEARNKIT_PLUGIN_DIR . 'includes/modules/class-template-loader.php';
        // 16 global learnkit_* functions
        require_once LEARNKIT_PLUGIN_DIR . 'includes/modules/class-notification-engine.php';
        // 1 global function
        // Phase 1 — Course & Content Management
        // Phase 2 — Student System & Enrollment
        // Phase 3 — Batch Management
        // Phase 4 — Quiz & Assessment Engine
        // Phase 5 — Assignment Management
        // Phase 6 — Certificate System
        // Phase 7 — Video Player & Media Management
        // Phase 8 — Monetization & Payments
        require_once LEARNKIT_PLUGIN_DIR . 'includes/modules/class-payment-gateway.php';
        // base class — gateways extend it
        // Gateway classes (free, stripe, paypal, razorpay, paystack, paddle) now autoloaded via PSR-4
        // Phase 9 — Offline Payments & Coupons
        // Phase 10 — Instructor Management & Commissions
        // Phase 14 — Community & Forums
        // Phase 13 — Notification System
        // Phase 12 — Gamification
        // Phase 22 — Performance & Scale
        // Phase 21 — Elementor & Gutenberg
        // Phase 20 — Theme & Template System
        // Phase 19 — SCORM / xAPI
        // Phase 18 — Anti-Piracy & Content Protection
        // Phase 17 — AI Engine (all 7 classes autoloaded via PSR-4 under LearnKit\Modules\AI)
        // Phase 16 — Analytics & Reporting
        // Phase 15 — Live Classes Integration
        // Success Stories (addon)
        // Third-party membership integrations (Priority 3)
        // Third-party service integrations (Priority 3)
        // Physical & Branch modules (Priority 3)
        // Phase 11 — Affiliate System
        // Admin
        // admin/class-admin.php autoloaded via LearnKit\Admin\Admin
        require_once LEARNKIT_PLUGIN_DIR . 'admin/settings/class-settings.php';
        // lives in admin/settings/ — outside autoloader prefix
        // Public
        // public/class-frontend.php autoloaded via LearnKit\Frontend\Frontend
        $this->loader = new \LearnKit\Core\Loader();
    }

    // -----------------------------------------------------------------------
    // MODULE HOOKS
    // -----------------------------------------------------------------------
    // -----------------------------------------------------------------------
    // SCHEMA UPGRADE
    // -----------------------------------------------------------------------
    /**
     * Run pending DB migrations after a plugin update. Activation hooks do not
     * fire on update (WP auto-update / Freemius), so this version-gated check
     * is what keeps existing installs' schema current. Early priority so the
     * schema is correct before any module starts querying.
     */
    private function define_upgrade_hooks() {
        $this->loader->add_action(
            'plugins_loaded',
            \LearnKit\Core\Activator::class,
            'maybe_upgrade',
            5
        );
    }

    // -----------------------------------------------------------------------
    // POST TYPES & TAXONOMIES
    // -----------------------------------------------------------------------
    private function register_post_types() {
        $post_types = new \LearnKit\Core\PostTypes();
        $this->loader->add_action( 'init', $post_types, 'register' );
        // Auto-flush rewrite rules once whenever the plugin version changes.
        // Runs at priority 20 so CPTs are registered (priority 10) first.
        $this->loader->add_action(
            'init',
            $this,
            'maybe_flush_rewrite_rules',
            20
        );
    }

    /**
     * Flush rewrite rules once after a version change so CPT slug changes
     * (e.g. learnkit_course → course) apply without a manual permalink save.
     * Also re-flushes when the rewrite rule set changes (tracked separately).
     */
    public function maybe_flush_rewrite_rules() {
        // Track a separate rewrite-rules version so adding new rules (quiz/assignment)
        // triggers a flush without requiring a plugin version bump.
        $rewrite_version = \LearnKit\Core\Activator::rewrite_flag();
        if ( get_option( 'learnkit_flushed_version' ) !== $rewrite_version ) {
            flush_rewrite_rules();
            update_option( 'learnkit_flushed_version', $rewrite_version );
        }
    }

    // -----------------------------------------------------------------------
    // ADMIN HOOKS
    // -----------------------------------------------------------------------
    private function define_admin_hooks() {
        $admin = new \LearnKit\Admin\Admin($this->plugin_name, $this->version);
        $this->loader->add_action(
            'admin_enqueue_scripts',
            \LearnKit\Admin\Admin::class,
            'register_shared_assets',
            5
        );
        $this->loader->add_action( 'admin_enqueue_scripts', $admin, 'enqueue_styles' );
        $this->loader->add_action( 'admin_enqueue_scripts', $admin, 'enqueue_scripts' );
        $this->loader->add_action( 'admin_menu', $admin, 'register_admin_menu' );
        // Direct link to a module page whose module is not active: explain instead of "not allowed".
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // Inject "pending enrollments" notification badges after all submenus
        // are registered — priority 999 so other modules' submenu adds run
        // first and we don't paint a badge before the row exists. The badge
        // reads live `learnkit_orders.status='pending'` count, so it auto-
        // decrements as the admin processes the queue (no seen-tracker meta).
        $this->loader->add_action(
            'admin_menu',
            $admin,
            'inject_enrollment_badges',
            999
        );
        // Process the GET-driven order status update before WP starts
        // streaming HTML — otherwise wp_safe_redirect() fires after
        // output has begun and produces the blank-screen symptom.
        $this->loader->add_action( 'admin_init', $admin, 'handle_order_status_update' );
        $this->loader->add_filter( 'admin_body_class', $admin, 'add_admin_body_class' );
        // "Anyone can register" is off: dismissible notice for administrators on LearnKit screens.
        $this->loader->add_action( 'admin_notices', $admin, 'registration_disabled_notice' );
        $this->loader->add_action( 'wp_ajax_learnkit_dismiss_registration_notice', $admin, 'ajax_dismiss_registration_notice' );
        $this->loader->add_action(
            'update_option_users_can_register',
            $admin,
            'reset_registration_notice',
            10,
            2
        );
        $this->loader->add_action( 'admin_enqueue_scripts', $admin, 'enqueue_menu_assets' );
        // Freemius' "Contact Us" link passes the current request path (/wp-admin/admin.php?...) to
        // admin_url(), which doubles the admin path; repair only that case.
        $this->loader->add_filter(
            'admin_url',
            \LearnKit\Admin\Admin::class,
            'fix_doubled_admin_path',
            10,
            2
        );
        $this->loader->add_action( 'admin_init', $admin, 'maybe_run_db_migrations' );
        // Setup Wizard: send no-cache HTTP headers before WP-Admin starts
        // streaming the page shell. Must run on admin_init — sending headers
        // from page_setup_wizard() is too late (output has already begun).
        $this->loader->add_action( 'admin_init', $admin, 'send_setup_wizard_nocache_headers' );
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        $this->loader->add_action( 'admin_init', $admin, 'handle_course_actions' );
        $this->loader->add_action( 'admin_init', $admin, 'handle_course_save' );
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        $this->loader->add_action( 'admin_init', $admin, 'handle_quiz_actions' );
        $this->loader->add_action( 'admin_init', $admin, 'handle_question_bank_actions' );
        $this->loader->add_action( 'admin_init', $admin, 'handle_quiz_save' );
        $this->loader->add_action( 'admin_init', $admin, 'handle_quiz_grade_submit' );
        $this->loader->add_action( 'admin_init', $admin, 'handle_lesson_actions' );
        $this->loader->add_action( 'admin_init', $admin, 'handle_assignment_actions' );
        $this->loader->add_action( 'admin_init', $admin, 'handle_announcement_save' );
        // Screen parameters verified before output (an expired detail link gets a real 403 page).
        $this->loader->add_action(
            'admin_init',
            $admin,
            'preload_screen_args',
            1
        );
        // CSV exports (Quiz Attempts, Submitted Assignments): sent before any admin output.
        $this->loader->add_action( 'admin_init', $admin, 'maybe_send_csv_export' );
        // Form posts that used to be processed inside the screen templates.
        $this->loader->add_action( 'admin_init', $admin, 'handle_assignment_grade_post' );
        $this->loader->add_action( 'admin_init', $admin, 'handle_order_detail_post' );
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // AJAX: auto-save new course to get a course ID before user clicks Save
        $this->loader->add_action( 'wp_ajax_learnkit_autosave_course', $admin, 'ajax_autosave_course' );
        // AJAX: module toggle (logged-in users only)
        $this->loader->add_action( 'wp_ajax_learnkit_toggle_module', $admin, 'ajax_toggle_module' );
        // AJAX: Setup Wizard step saves
        $this->loader->add_action( 'wp_ajax_learnkit_setup_wizard_save', $admin, 'ajax_setup_wizard_save' );
        // AJAX: Admin manual payment entry from Orders page
        $this->loader->add_action( 'wp_ajax_learnkit_add_manual_payment', $admin, 'ajax_add_manual_payment' );
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // AJAX: lesson modal (load + save)
        $this->loader->add_action( 'wp_ajax_learnkit_load_lesson', $admin, 'ajax_load_lesson' );
        $this->loader->add_action( 'wp_ajax_learnkit_save_lesson', $admin, 'ajax_save_lesson' );
        // AJAX: course builder search of existing content. (1.4.8: the unused quick-create handlers
        // learnkit_cb_save_quiz / learnkit_cb_save_assignment are gone: no screen called them and they created
        // learnkit_quiz / learnkit_assignment posts, while quizzes and assignments live in their own tables.)
        $this->loader->add_action( 'wp_ajax_learnkit_cb_search_content', $admin, 'ajax_cb_search_content' );
        // AJAX: get lessons by course (quiz builder + assignment modal)
        $this->loader->add_action( 'wp_ajax_learnkit_get_lessons_for_course', $admin, 'ajax_get_lessons_for_course' );
        // AJAX: lesson list bulk actions
        $this->loader->add_action( 'wp_ajax_learnkit_get_courses_for_selector', $admin, 'ajax_get_courses_for_selector' );
        $this->loader->add_action( 'wp_ajax_learnkit_bulk_delete_lessons', $admin, 'ajax_bulk_delete_lessons' );
        $this->loader->add_action( 'wp_ajax_learnkit_bulk_add_to_course', $admin, 'ajax_bulk_add_to_course' );
        // AJAX: assignment modal (load + save)
        $this->loader->add_action( 'wp_ajax_learnkit_load_assignment', $admin, 'ajax_load_assignment' );
        $this->loader->add_action( 'wp_ajax_learnkit_save_assignment', $admin, 'ajax_save_assignment' );
        // AJAX: submitted assignments — grade, return, delete
        $this->loader->add_action( 'wp_ajax_learnkit_grade_submission_ajax', $admin, 'ajax_grade_submission' );
        $this->loader->add_action( 'wp_ajax_learnkit_return_submission', $admin, 'ajax_return_submission' );
        $this->loader->add_action( 'wp_ajax_learnkit_delete_submission', $admin, 'ajax_delete_submission' );
        // AJAX: quiz wizard modal
        $this->loader->add_action( 'wp_ajax_learnkit_quiz_modal_load', $admin, 'ajax_quiz_modal_load' );
        $this->loader->add_action( 'wp_ajax_learnkit_quiz_modal_step1', $admin, 'ajax_quiz_modal_step1' );
        $this->loader->add_action( 'wp_ajax_learnkit_quiz_modal_add_question', $admin, 'ajax_quiz_modal_add_question' );
        $this->loader->add_action( 'wp_ajax_learnkit_quiz_modal_delete_question', $admin, 'ajax_quiz_modal_delete_question' );
        $this->loader->add_action( 'wp_ajax_learnkit_quiz_modal_step3', $admin, 'ajax_quiz_modal_step3' );
        // AJAX: inline status updates
        $this->loader->add_action( 'wp_ajax_learnkit_update_course_status', $admin, 'ajax_update_course_status' );
        $this->loader->add_action( 'wp_ajax_learnkit_update_quiz_status', $admin, 'ajax_update_quiz_status' );
        $this->loader->add_action( 'wp_ajax_learnkit_duplicate_course_curriculum', $admin, 'ajax_duplicate_course_with_curriculum' );
        // AJAX: taxonomy term CRUD
        $this->loader->add_action( 'wp_ajax_learnkit_save_term', $admin, 'ajax_save_term' );
        $this->loader->add_action( 'wp_ajax_learnkit_delete_term', $admin, 'ajax_delete_term' );
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // AJAX: announcements (batch dropdown + delete)
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        $this->loader->add_action( 'wp_ajax_learnkit_delete_announcement', $admin, 'ajax_delete_announcement' );
        // AJAX: settings page save
        $this->loader->add_action( 'wp_ajax_learnkit_save_settings', $admin, 'ajax_save_settings' );
    }

    // -----------------------------------------------------------------------
    // PUBLIC HOOKS
    // -----------------------------------------------------------------------
    private function define_public_hooks() {
        $public = new \LearnKit\Frontend\Frontend($this->plugin_name, $this->version);
        $auth_pages = new \LearnKit\Modules\AuthPages();
        // Full-width CSS first in the queue (it printed before every stylesheet), then the view handles.
        // View and shared scripts are registered on `wp`, before a block theme renders the content
        // (templates add their data with wp_add_inline_script(), which needs a registered handle).
        $this->loader->add_action( 'wp', \LearnKit\Admin\Admin::class, 'register_shared_assets' );
        $this->loader->add_action( 'wp', $public, 'register_view_scripts' );
        $this->loader->add_action(
            'wp_enqueue_scripts',
            $public,
            'enqueue_full_width_styles',
            1
        );
        $this->loader->add_action(
            'wp_enqueue_scripts',
            $public,
            'register_view_assets',
            2
        );
        $this->loader->add_action(
            'wp_enqueue_scripts',
            \LearnKit\Admin\Admin::class,
            'register_shared_assets',
            5
        );
        $this->loader->add_action( 'wp_enqueue_scripts', $public, 'enqueue_styles' );
        $this->loader->add_action( 'wp_enqueue_scripts', $public, 'enqueue_scripts' );
        $this->loader->add_action(
            'wp_enqueue_scripts',
            $public,
            'dequeue_theme_styles',
            9999
        );
        // Cleaner frontend for non-admin users (students etc.) — hides the WP admin bar.
        $this->loader->add_filter( 'show_admin_bar', $public, 'maybe_hide_admin_bar' );
        $this->loader->add_filter( 'template_include', $public, 'template_include' );
        // Last: run whichever LearnKit template was chosen inside a method, not at global scope.
        $this->loader->add_filter(
            'template_include',
            TemplateScope::class,
            'wrap',
            PHP_INT_MAX
        );
        $this->loader->add_filter( 'body_class', $public, 'add_full_width_body_classes' );
        $this->loader->add_filter( 'sidebars_widgets', $public, 'suppress_sidebar_widgets' );
        $this->loader->add_filter(
            'is_active_sidebar',
            $public,
            'deactivate_all_sidebars',
            10,
            2
        );
        $this->loader->add_action( 'admin_post_learnkit_enroll', $public, 'handle_free_enroll' );
        $this->loader->add_action( 'admin_post_nopriv_learnkit_enroll', $public, 'handle_free_enroll' );
        // Auth pages (login / register / page generator)
        $auth_pages->register_hooks( $this->loader );
        // Menu login icon (theme primary menu)
        $menu_login_icon = new \LearnKit\Modules\MenuLoginIcon();
        $menu_login_icon->register_hooks( $this->loader );
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // Manual Enrollment (addon-gated at runtime)
        $manual_enrollment = new \LearnKit\Modules\ManualEnrollment();
        $manual_enrollment->register_hooks( $this->loader );
    }

    // -----------------------------------------------------------------------
    // REST API HOOKS
    // -----------------------------------------------------------------------
    private function define_module_hooks() {
        // ────────────────────────────────────────────────────────────────────
        // Phase 1 — Course & Content Management
        // Engine core: CourseManager, LessonManager, CurriculumBuilder,
        // CourseReview always run. ContentDrip is the only toggleable one.
        // ────────────────────────────────────────────────────────────────────
        ( new \LearnKit\Modules\CourseManager() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\LessonManager() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\CurriculumBuilder() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\CourseReview() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\LegacyShortcodes() )->register_hooks( $this->loader );
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // ────────────────────────────────────────────────────────────────────
        // Phase 2 — Student System & Enrollment (all engine core)
        // LessonQA has its own internal enabled() check.
        // ────────────────────────────────────────────────────────────────────
        ( new \LearnKit\Modules\Enrollment() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\EnrollmentManager() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\ProgressTracker() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\Waitlist() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\StudentManager() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\StudentDashboard() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\LessonQA() )->register_hooks( $this->loader );
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // ────────────────────────────────────────────────────────────────────
        // Phase 4 — Quiz & Assessment Engine (`quizzes` is_core, always on)
        // ────────────────────────────────────────────────────────────────────
        ( new \LearnKit\Modules\QuestionBank() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\QuizManager() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\QuizAttempt() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\QuizGrader() )->register_hooks( $this->loader );
        // ────────────────────────────────────────────────────────────────────
        // Phase 5 — Assignment Management
        // ────────────────────────────────────────────────────────────────────
        if ( ModuleRegistry::is_active( 'assignments' ) ) {
            ( new \LearnKit\Modules\AssignmentManager() )->register_hooks( $this->loader );
        }
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // ────────────────────────────────────────────────────────────────────
        // Phase 8 — Monetization & Payments
        // Engine core: OrderManager, PaymentGateway (registry), Checkout,
        // Membership (CPT manager). Bundles + WooCommerce are toggleable.
        // ────────────────────────────────────────────────────────────────────
        ( new \LearnKit\Modules\OrderManager() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\PaymentGateway() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\Checkout() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\Membership() )->register_hooks( $this->loader );
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // ────────────────────────────────────────────────────────────────────
        // Phase 9 — Offline Payments, Payment Verification & Coupons
        // ────────────────────────────────────────────────────────────────────
        if ( ModuleRegistry::is_active( 'offline-payment' ) ) {
            ( new \LearnKit\Modules\OfflinePayment() )->register_hooks( $this->loader );
        }
        if ( ModuleRegistry::is_active( 'payment-verification' ) ) {
            ( new \LearnKit\Modules\PaymentVerification() )->register_hooks( $this->loader );
        }
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // ────────────────────────────────────────────────────────────────────
        // Phase 10 — Instructor Management & Commissions
        // InstructorManager always-on (every course has an instructor).
        // Commission + Payout are the multi-instructor features.
        // ────────────────────────────────────────────────────────────────────
        ( new \LearnKit\Modules\InstructorManager() )->register_hooks( $this->loader );
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // ────────────────────────────────────────────────────────────────────
        // Phase 13 — Notification System
        // Dashboard + Email + Engine always on (channel cores + dispatcher).
        // ────────────────────────────────────────────────────────────────────
        ( new \LearnKit\Modules\NotificationDashboard() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\NotificationEmail() )->register_hooks( $this->loader );
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        ( new \LearnKit_Notification_Engine() )->register_hooks( $this->loader );
        // global — defines 1 helper
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // ────────────────────────────────────────────────────────────────────
        // Phase 16 — Analytics & Reporting
        // Analytics + Reporting gated under `advanced-analytics`.
        // GA + Pixel tracking always-on (no slug; passive integrations).
        // ────────────────────────────────────────────────────────────────────
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        ( new \LearnKit\Modules\GAIntegration() )->register_hooks( $this->loader );
        ( new \LearnKit\Modules\PixelIntegration() )->register_hooks( $this->loader );
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // ────────────────────────────────────────────────────────────────────
        // Phase 20 — Theme & Template System
        // TemplateLoader always-on (defines 16 global helpers used by all templates).
        // Customizer gated under `theme-customizer`.
        // ────────────────────────────────────────────────────────────────────
        ( new \LearnKit_Template_Loader() )->register_hooks( $this->loader );
        // global — defines 16 helpers
        if ( ModuleRegistry::is_active( 'theme-customizer' ) ) {
            ( new \LearnKit\Modules\Customizer() )->register_hooks( $this->loader );
        }
        // ────────────────────────────────────────────────────────────────────
        // Phase 21 — Elementor & Gutenberg
        // ────────────────────────────────────────────────────────────────────
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        if ( ModuleRegistry::is_active( 'gutenberg' ) ) {
            ( new \LearnKit\Modules\GutenbergBlocks() )->register_hooks( $this->loader );
        }
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        if ( function_exists( 'learnkit_fs' ) ) {
        }
    }

    private function define_api_hooks() {
        $rest = new \LearnKit\Core\RestAPI();
        $this->loader->add_action( 'rest_api_init', $rest, 'register_routes' );
        $this->loader->add_filter(
            'rest_request_before_callbacks',
            $rest,
            'guard_request',
            10,
            3
        );
        ( new \LearnKit\Core\Environment() )->register_hooks( $this->loader );
        ( new \LearnKit\Core\SchemaStatus() )->register_hooks( $this->loader );
    }

    // -----------------------------------------------------------------------
    // RUN
    // -----------------------------------------------------------------------
    public function run() {
        $this->loader->run();
    }

    public function get_plugin_name() {
        return $this->plugin_name;
    }

    public function get_version() {
        return $this->version;
    }

    public function get_loader() {
        return $this->loader;
    }

}
