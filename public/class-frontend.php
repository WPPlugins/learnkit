<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @package LearnKit\Frontend
 */
namespace LearnKit\Frontend;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class Frontend {
    /** @var string */
    private $plugin_name;

    /** @var string */
    private $version;

    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    // ── Assets ────────────────────────────────────────────────────────────
    public function enqueue_styles() {
        // The notification preferences page is not an LMS page (no learnkit-public.css),
        // but its template uses the learnkitUI toasts.
        if ( $this->is_page_option( 'learnkit_notification_prefs_page_id' ) ) {
            wp_enqueue_style( 'learnkit-ui' );
        }
        if ( !$this->is_lms_page() ) {
            return;
        }
        // Dashicons — WP only auto-enqueues these in wp-admin. Our public
        // templates use `<span class="dashicons …">` for the "What You Will
        // Learn" checkmarks, purchase-card includes icons, hero stat icons,
        // accordion chevrons, etc. Without this enqueue the glyphs render
        // as empty boxes and the outcomes list looks "missing its bullets".
        wp_enqueue_style( 'dashicons' );
        wp_enqueue_style(
            $this->plugin_name,
            LEARNKIT_PLUGIN_URL . 'public/css/learnkit-public.css',
            ['dashicons', 'learnkit-theme-vars'],
            LEARNKIT_VERSION,
            'all'
        );
        // Auth pages CSS (login / register)
        if ( $this->is_auth_page() ) {
            wp_enqueue_style(
                'learnkit-auth',
                LEARNKIT_PLUGIN_URL . 'public/css/learnkit-auth.css',
                [],
                LEARNKIT_VERSION
            );
        }
        $this->enqueue_view_styles();
    }

    /**
     * Hide the WordPress admin bar for non-admin / non-LMS-manager users.
     *
     * Students (learnkit_student role) and any other logged-in non-privileged
     * user get a cleaner frontend with no top admin bar. Anyone who can
     * manage the LMS or has manage_options keeps the admin bar so they can
     * jump between admin and frontend quickly.
     *
     * @param bool $show
     * @return bool
     */
    public function maybe_hide_admin_bar( $show ) {
        if ( !is_user_logged_in() ) {
            return $show;
        }
        if ( current_user_can( 'learnkit_manage_lms' ) || current_user_can( 'manage_options' ) ) {
            return $show;
        }
        return false;
    }

    public function enqueue_scripts() {
        if ( !$this->is_lms_page() ) {
            return;
        }
        wp_enqueue_script(
            $this->plugin_name,
            LEARNKIT_PLUGIN_URL . 'public/js/learnkit-public.js',
            ['jquery'],
            LEARNKIT_VERSION,
            true
        );
        wp_localize_script( $this->plugin_name, 'learnkitPublic', [
            'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
            'nonce'      => wp_create_nonce( 'wp_rest' ),
            'restUrl'    => rest_url( 'learnkit/v1' ),
            'isLoggedIn' => ( is_user_logged_in() ? 1 : 0 ),
        ] );
        // Auth pages JS (login / register)
        if ( $this->is_auth_page() ) {
            wp_enqueue_script(
                'learnkit-auth',
                LEARNKIT_PLUGIN_URL . 'public/js/learnkit-auth.js',
                ['jquery'],
                LEARNKIT_VERSION,
                true
            );
            $dashboard_id = (int) get_option( 'learnkit_dashboard_page_id', 0 );
            wp_localize_script( 'learnkit-auth', 'learnkitAuth', [
                'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
                'dashboardUrl' => ( $dashboard_id ? get_permalink( $dashboard_id ) : home_url() ),
                'i18n'         => [
                    'loginSuccess'    => __( 'Signed in! Redirecting…', 'learnkit' ),
                    'registerSuccess' => __( 'Account created! Redirecting…', 'learnkit' ),
                    'requiredFields'  => __( 'Please fill all required fields.', 'learnkit' ),
                    'pwdTooShort'     => __( 'Password must be at least 6 characters.', 'learnkit' ),
                    'pwdMismatch'     => __( 'Passwords do not match.', 'learnkit' ),
                    'acceptTerms'     => __( 'Please accept the terms to continue.', 'learnkit' ),
                    'error'           => __( 'Something went wrong. Please try again.', 'learnkit' ),
                    'resetSent'       => __( 'Password reset email sent! Check your inbox.', 'learnkit' ),
                    'pwdWeak'         => __( 'Weak', 'learnkit' ),
                    'pwdFair'         => __( 'Fair', 'learnkit' ),
                    'pwdGood'         => __( 'Good', 'learnkit' ),
                    'pwdStrong'       => __( 'Strong', 'learnkit' ),
                ],
            ] );
        }
        // Quiz player script (registered by register_view_scripts()) — enqueued on quiz pages.
        if ( get_query_var( 'learnkit_quiz_id' ) ) {
            wp_enqueue_script( 'learnkit-quiz-player' );
        }
    }

    /**
     * Register the view scripts of the public templates. Hooked on `wp`, before
     * any template renders: a block theme renders the page content (shortcodes,
     * LearnKit templates) before wp_head(), and wp_add_inline_script() on a handle
     * that is not registered yet drops the template's data (the script then
     * printed without it, e.g. learnkitInstructorCurriculum is not defined).
     * Also called from register_view_assets(); registers once.
     */
    public function register_view_scripts() {
        if ( wp_script_is( 'learnkit-quiz-player', 'registered' ) ) {
            return;
        }
        wp_register_script(
            'learnkit-quiz-player',
            LEARNKIT_PLUGIN_URL . 'public/js/quiz-player.js',
            ['jquery', 'learnkit-rest-url'],
            LEARNKIT_VERSION,
            true
        );
        $scripts = [
            'learnkit-assignment-submit'          => [],
            'learnkit-checkout'                   => ['jquery'],
            'learnkit-course-player'              => ['jquery'],
            'learnkit-countdown'                  => [],
            'learnkit-dashboard-bookmarks'        => ['jquery'],
            'learnkit-dashboard-notes'            => ['jquery'],
            'learnkit-dashboard-profile'          => ['jquery'],
            'learnkit-instructor-announcements'   => ['jquery'],
            'learnkit-instructor-assignment-edit' => ['jquery'],
            'learnkit-instructor-course-edit'     => ['jquery'],
            'learnkit-instructor-curriculum'      => ['jquery'],
            'learnkit-instructor-quiz-edit'       => ['jquery'],
            'learnkit-learn-sidebar'              => ['jquery'],
            'learnkit-notification-preferences'   => ['jquery'],
            'learnkit-offline-proof'              => ['jquery'],
            'learnkit-register-role'              => [],
            'learnkit-single-course'              => ['jquery', 'learnkit-rest-url'],
        ];
        foreach ( $scripts as $handle => $deps ) {
            wp_register_script(
                $handle,
                LEARNKIT_PLUGIN_URL . 'public/js/' . $handle . '.js',
                $deps,
                LEARNKIT_VERSION,
                [
                    'in_footer' => true,
                    'strategy'  => 'defer',
                ]
            );
        }
    }

    /**
     * Register the view scripts (register_view_scripts()) and stylesheets of the
     * public templates. Registered on every front-end request because templates
     * and shortcodes can render anywhere. Stylesheets are enqueued in <head> by
     * enqueue_view_styles(); each template enqueues its script (and adds its
     * data with wp_add_inline_script()) where its markup is rendered, and
     * enqueues its stylesheet too when the page was not detected.
     */
    public function register_view_assets() {
        $this->register_view_scripts();
        // Theme variables (Customizer module): LearnKit stylesheets depend on this handle, so it
        // must exist even when that module is off (a missing dependency drops the stylesheet).
        if ( !wp_style_is( 'learnkit-theme-vars', 'registered' ) ) {
            wp_register_style(
                'learnkit-theme-vars',
                false,
                [],
                LEARNKIT_VERSION
            );
        }
        foreach ( [
            'learnkit-course-listing',
            'learnkit-course-listing-1',
            'learnkit-single-course',
            'learnkit-course-player',
            'learnkit-font-inherit'
        ] as $handle ) {
            wp_register_style(
                $handle,
                LEARNKIT_PLUGIN_URL . 'public/css/' . $handle . '.css',
                ['learnkit-theme-vars'],
                LEARNKIT_VERSION
            );
        }
        // Courses per row on the course archive, per breakpoint.
        $desktop = max( 1, min( 6, (int) learnkit_get_option( 'learnkit_courses_per_row_desktop', 3 ) ) );
        $tablet = max( 1, min( 4, (int) learnkit_get_option( 'learnkit_courses_per_row_tablet', 2 ) ) );
        $mobile = max( 1, min( 2, (int) learnkit_get_option( 'learnkit_courses_per_row_mobile', 1 ) ) );
        foreach ( [
            'learnkit-course-listing'   => '.lk-course-grid',
            'learnkit-course-listing-1' => '.lkc1-grid--grid',
        ] as $handle => $selector ) {
            wp_add_inline_style( $handle, sprintf(
                '%1$s{grid-template-columns:repeat(%2$d,minmax(0,1fr));}@media(max-width:1024px){%1$s{grid-template-columns:repeat(%3$d,minmax(0,1fr));}}@media(max-width:600px){%1$s{grid-template-columns:repeat(%4$d,minmax(0,1fr));}}',
                $selector,
                absint( $desktop ),
                absint( $tablet ),
                absint( $mobile )
            ) );
        }
        // Lesson player content width (Settings → Pages → Learn).
        $width = (int) get_option( 'learnkit_content_width', 0 );
        $unit = get_option( 'learnkit_content_width_unit', 'px' );
        if ( !in_array( $unit, ['px', '%', 'vw'], true ) ) {
            $unit = 'px';
        }
        if ( $width > 0 ) {
            wp_add_inline_style( 'learnkit-course-player', '.lk-player__content-area{max-width:' . absint( $width ) . $unit . ';margin-inline:auto;}' );
        }
    }

    /**
     * Enqueue, in <head>, the stylesheets of the LearnKit views this request
     * renders: course archive, course page, lesson player, and the pages that
     * carry the phone field.
     */
    private function enqueue_view_styles() {
        if ( $this->is_course_listing_view() ) {
            $templates = learnkit_course_templates();
            $listing = $templates[learnkit_resolve_course_template()]['listing'] ?? '';
            wp_enqueue_style( ( 'course-listing-1.php' === $listing ? 'learnkit-course-listing-1' : 'learnkit-course-listing' ) );
        }
        if ( is_singular( 'learnkit_course' ) ) {
            wp_enqueue_style( 'learnkit-single-course' );
        }
        if ( is_singular( 'learnkit_lesson' ) ) {
            wp_enqueue_style( 'learnkit-course-player' );
        }
        if ( $this->is_page_option( 'learnkit_register_page_id' ) || $this->is_page_option( 'learnkit_checkout_page_id' ) || $this->has_shortcode_in_post( ['learnkit_register', 'learnkit_checkout'] ) ) {
            wp_enqueue_style( 'learnkit-phone-intl' );
        }
        // "Load LearnKit Font" off: hand typography back to the active theme.
        if ( !get_option( 'learnkit_load_font', 0 ) ) {
            wp_enqueue_style( 'learnkit-font-inherit' );
            return;
        }
        // Scoped font variables and rules on body.lk-isolated-body so no theme
        // rule overrides the fonts chosen in the Customizer.
        $fonts = \LearnKit\Modules\Customizer::get_google_fonts_list();
        $heading = (string) get_theme_mod( 'learnkit_font_heading', 'Inter' );
        $body = (string) get_theme_mod( 'learnkit_font_body', 'Inter' );
        $heading = ( isset( $fonts[$heading] ) ? $heading : 'Inter' );
        $body = ( isset( $fonts[$body] ) ? $body : 'Inter' );
        $sz_base = absint( get_theme_mod( 'learnkit_font_size_base', 16 ) );
        $sz_h1 = absint( get_theme_mod( 'learnkit_font_size_heading', 32 ) );
        wp_add_inline_style( $this->plugin_name, "body.lk-isolated-body {\n" . "\t--lk-font-heading: '" . $heading . "', sans-serif;\n" . "\t--lk-font-body: '" . $body . "', sans-serif;\n" . "\t--lk-font-size-base: " . $sz_base . "px;\n" . "\t--lk-font-size-h1: " . $sz_h1 . "px;\n" . "\tfont-family: var(--lk-font-body);\n" . "\tfont-size: var(--lk-font-size-base);\n" . "}\n" . "body.lk-isolated-body h1,\nbody.lk-isolated-body h2,\nbody.lk-isolated-body h3,\n" . "body.lk-isolated-body h4,\nbody.lk-isolated-body h5,\nbody.lk-isolated-body h6 { font-family: var(--lk-font-heading); }\n" );
    }

    /**
     * Enqueue the sidebar-suppression stylesheet on full-width LearnKit pages.
     * Hooked early on wp_enqueue_scripts so it prints before other stylesheets,
     * where the inline block used to print (wp_head priority 5).
     */
    public function enqueue_full_width_styles() {
        if ( !$this->is_full_width_lms_page() ) {
            return;
        }
        wp_enqueue_style(
            'learnkit-full-width',
            LEARNKIT_PLUGIN_URL . 'public/css/learnkit-full-width.css',
            [],
            LEARNKIT_VERSION
        );
    }

    /**
     * Course archive views: the course post type archive and taxonomies, the
     * Courses page, and posts with a course-listing shortcode.
     */
    private function is_course_listing_view() {
        return is_post_type_archive( 'learnkit_course' ) || is_tax( ['learnkit_course_cat', 'learnkit_course_tag', 'learnkit_difficulty'] ) || $this->is_page_option( 'learnkit_courses_page_id' ) || $this->has_shortcode_in_post( ['learnkit_courses'] );
    }

    /**
     * Whether the current request is the page stored in a page-ID option.
     *
     * @param string $option Option name, for example learnkit_register_page_id.
     */
    private function is_page_option( $option ) {
        $page_id = (int) get_option( $option, 0 );
        return $page_id && is_page( $page_id );
    }

    /**
     * Whether the current singular post contains one of the shortcodes.
     *
     * @param string[] $tags Shortcode tags.
     */
    private function has_shortcode_in_post( array $tags ) {
        if ( !is_singular() ) {
            return false;
        }
        $post = get_post();
        if ( !$post || empty( $post->post_content ) ) {
            return false;
        }
        // Old tags (lk_*) still in content are rendered under the current names.
        $content = learnkit_rewrite_legacy_shortcodes( $post->post_content );
        foreach ( $tags as $tag ) {
            if ( has_shortcode( $content, $tag ) ) {
                return true;
            }
        }
        return false;
    }

    // ── Template overrides ────────────────────────────────────────────────
    /**
     * Override templates for learnkit_course and learnkit_lesson.
     * Theme can override via: theme/learnkit/single-course.php etc.
     *
     * @param string $template
     * @return string
     */
    public function template_include( $template ) {
        if ( is_singular( 'learnkit_course' ) ) {
            return $this->locate_template( 'single-course.php', 'courses/single-course.php' );
        }
        if ( is_singular( 'learnkit_lesson' ) ) {
            // Access check — redirect if no permission
            $lesson_id = get_the_ID();
            $user_id = get_current_user_id();
            if ( class_exists( '\\LearnKit\\Modules\\LessonManager' ) ) {
                $manager = new \LearnKit\Modules\LessonManager();
                if ( !$manager->can_access_lesson_frontend( $lesson_id, $user_id ) ) {
                    $course_id = (int) get_post_meta( $lesson_id, '_learnkit_course_id', true );
                    $redirect = ( $course_id ? get_permalink( $course_id ) : learnkit_courses_url() );
                    wp_safe_redirect( $redirect );
                    exit;
                }
            }
            return $this->locate_template( 'course-player.php', 'courses/course-player.php' );
        }
        if ( is_post_type_archive( 'learnkit_course' ) || is_tax( ['learnkit_course_cat', 'learnkit_course_tag', 'learnkit_difficulty'] ) ) {
            return $this->locate_template( 'archive-course.php', 'courses/archive-course.php' );
        }
        // Admin-selected "Courses page" — render the same archive listing,
        // so the user doesn't have to paste a shortcode into the page content.
        if ( is_page() ) {
            $courses_page_id = (int) get_option( 'learnkit_courses_page_id', 0 );
            if ( $courses_page_id && get_the_ID() === $courses_page_id ) {
                return $this->locate_template( 'archive-course.php', 'courses/archive-course.php' );
            }
        }
        // Auth pages (login / register / forgot password)
        if ( is_page() ) {
            $page_id = get_the_ID();
            $login_id = (int) get_option( 'learnkit_login_page_id', 0 );
            $register_id = (int) get_option( 'learnkit_register_page_id', 0 );
            $lostpassword_id = (int) get_option( 'learnkit_lostpassword_page_id', 0 );
            if ( $login_id && $page_id === $login_id ) {
                return $this->locate_template( 'login.php', 'auth/login.php' );
            }
            if ( $register_id && $page_id === $register_id ) {
                return $this->locate_template( 'register.php', 'auth/register.php' );
            }
            if ( $lostpassword_id && $page_id === $lostpassword_id ) {
                return $this->locate_template( 'forgot-password.php', 'auth/forgot-password.php' );
            }
        }
        // Community pages
        if ( is_page() ) {
            $page_id = get_the_ID();
            if ( $page_id && $page_id === (int) get_option( 'learnkit_forum_page_id' ) ) {
                return $this->locate_template( 'forum.php', 'community/forum.php' );
            }
            if ( $page_id && $page_id === (int) get_option( 'learnkit_feed_page_id' ) ) {
                return $this->locate_template( 'activity-feed.php', 'community/activity-feed.php' );
            }
            if ( $page_id && $page_id === (int) get_option( 'learnkit_messages_page_id' ) ) {
                return $this->locate_template( 'messages.php', 'community/messages.php' );
            }
        }
        // Notification preferences page
        if ( is_page() ) {
            $page_id = get_the_ID();
            if ( $page_id && $page_id === (int) get_option( 'learnkit_notification_prefs_page_id' ) ) {
                return $this->locate_template( 'notification-preferences.php', 'notifications/notification-preferences.php' );
            }
        }
        // Gamification pages
        if ( is_page() ) {
            $page_id = get_the_ID();
            if ( $page_id && $page_id === (int) get_option( 'learnkit_leaderboard_page_id' ) ) {
                return $this->locate_template( 'leaderboard.php', 'gamification/leaderboard.php' );
            }
            if ( $page_id && $page_id === (int) get_option( 'learnkit_badges_page_id' ) ) {
                return $this->locate_template( 'badges.php', 'gamification/badges.php' );
            }
            if ( $page_id && $page_id === (int) get_option( 'learnkit_rewards_page_id' ) ) {
                return $this->locate_template( 'rewards-store.php', 'gamification/rewards-store.php' );
            }
        }
        // Checkout page
        if ( is_page() ) {
            $page_id = get_the_ID();
            $checkout_id = (int) get_option( 'learnkit_checkout_page_id', 0 );
            $cart_id = (int) get_option( 'learnkit_cart_page_id', 0 );
            // The cart template prints a whole page (header + footer); rendered through the [learnkit_cart]
            // shortcode it would nest a second document inside the theme's content, run through the_content.
            if ( $checkout_id && $page_id === $checkout_id || $cart_id && $page_id === $cart_id ) {
                return $this->locate_template( 'cart.php', 'checkout/cart.php' );
            }
        }
        // Live Classes pages
        if ( is_page() ) {
            $page_id = get_the_ID();
            if ( $page_id && $page_id === (int) get_option( 'learnkit_live_class_page_id' ) ) {
                return $this->locate_template( 'class-calendar.php', 'live-classes/class-calendar.php' );
            }
            if ( $page_id && $page_id === (int) get_option( 'learnkit_live_join_page_id' ) ) {
                return $this->locate_template( 'join-class.php', 'live-classes/join-class.php' );
            }
            if ( $page_id && $page_id === (int) get_option( 'learnkit_live_recording_page_id' ) ) {
                return $this->locate_template( 'recording-player.php', 'live-classes/recording-player.php' );
            }
        }
        return $template;
    }

    /**
     * Locate template: theme > plugin.
     *
     * @param string $theme_file   Filename to look for in theme/learnkit/
     * @param string $plugin_file  Path inside public/partials/
     * @return string
     */
    private function locate_template( $theme_file, $plugin_file ) {
        // Delegate to the canonical template loader (checks child theme → parent theme → plugin)
        if ( class_exists( 'LearnKit_Template_Loader' ) ) {
            $path = \LearnKit_Template_Loader::locate( str_replace( '.php', '', $plugin_file ) );
            if ( $path ) {
                return $path;
            }
        }
        // Fallback: direct lookup
        $theme_path = get_stylesheet_directory() . '/learnkit/' . $theme_file;
        $plugin_path = LEARNKIT_PLUGIN_DIR . 'public/partials/' . $plugin_file;
        if ( file_exists( $theme_path ) ) {
            return $theme_path;
        }
        if ( file_exists( $plugin_path ) ) {
            return $plugin_path;
        }
        return get_index_template();
    }

    // ── Free enrollment handler ───────────────────────────────────────────
    /**
     * Handle POST admin-post action: learnkit_enroll (free courses).
     */
    public function handle_free_enroll() {
        // The nonce is made for "learnkit_enroll_<course id>": verify it before anything else is read.
        $valid = wp_verify_nonce( ( isset( $_POST['lk_enroll_nonce'] ) ? sanitize_key( wp_unslash( $_POST['lk_enroll_nonce'] ) ) : '' ), 'learnkit_enroll_' . (( isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0 )) );
        if ( !$valid ) {
            wp_die( esc_html__( 'This link has expired. Please go back, reload the page and try again.', 'learnkit' ), '', [
                'response'  => 403,
                'back_link' => true,
            ] );
        }
        $course_id = ( isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0 );
        if ( !is_user_logged_in() ) {
            wp_safe_redirect( wp_login_url( get_permalink( $course_id ) ) );
            exit;
        }
        $user_id = get_current_user_id();
        // A published LearnKit course whose content the user may see (draft, private and
        // password-protected courses cannot be joined by posting their ID).
        if ( 'learnkit_course' !== get_post_type( $course_id ) || !\LearnKit\Core\Access::can_view_course_content( $course_id ) ) {
            wp_safe_redirect( home_url( '/' ) );
            exit;
        }
        $price_type = get_post_meta( $course_id, '_learnkit_price_type', true );
        if ( 'free' !== $price_type ) {
            wp_safe_redirect( get_permalink( $course_id ) );
            exit;
        }
        if ( learnkit_is_enrolled( $user_id, $course_id ) ) {
            wp_safe_redirect( get_permalink( $course_id ) );
            exit;
        }
        // Enroll
        global $wpdb;
        $max = (int) get_post_meta( $course_id, '_learnkit_max_students', true );
        if ( $max > 0 ) {
            $current = \LearnKit\Modules\CourseManager::get_enrollment_count( $course_id );
            if ( $current >= $max ) {
                wp_safe_redirect( add_query_arg( 'lk_msg', 'course_full', get_permalink( $course_id ) ) );
                exit;
            }
        }
        $wpdb->insert( $wpdb->prefix . 'learnkit_enrollments', [
            'user_id'     => $user_id,
            'course_id'   => $course_id,
            'status'      => 'active',
            'enrolled_at' => current_time( 'mysql' ),
        ], [
            '%d',
            '%d',
            '%s',
            '%s'
        ] );
        // Update enrollment count meta cache
        $count = \LearnKit\Modules\CourseManager::get_enrollment_count( $course_id );
        update_post_meta( $course_id, '_learnkit_enrollment_count', $count );
        do_action(
            'learnkit_student_enrolled',
            $user_id,
            $course_id,
            'free'
        );
        // Redirect to the first curriculum item (a lesson post, or a quiz / assignment with its own route).
        $curriculum = \LearnKit\Modules\CurriculumBuilder::get_visible_curriculum( $course_id );
        $first_item = null;
        foreach ( $curriculum as $section ) {
            if ( !empty( $section['items'][0]['lesson_id'] ) ) {
                $first_item = $section['items'][0];
                break;
            }
        }
        $redirect = ( $first_item ? learnkit_item_url( $first_item, $course_id ) : get_permalink( $course_id ) );
        wp_safe_redirect( add_query_arg( 'lk_enrolled', '1', $redirect ) );
        exit;
    }

    // ── Style isolation ───────────────────────────────────────────────────
    /**
     * Remove all stylesheets sourced from /wp-content/themes/ on plugin pages
     * so the active theme cannot inject layout or typography into the plugin UI.
     * Runs at wp_enqueue_scripts priority 9999, after every theme/plugin hook.
     */
    public function dequeue_theme_styles() {
        // Only strip theme styles inside the in-lesson "learning mode" routes
        // (active lesson player, quiz attempt, assignment attempt). Those
        // templates render a fully plugin-owned shell and want zero theme CSS
        // bleed-through. Every other LMS page (courses archive, single course,
        // student dashboard, certificates, instructor pages, checkout, auth,
        // community, gamification) now renders the theme's real header — so
        // the theme's stylesheet must STAY enqueued, otherwise the theme's
        // custom header (currency switcher, login icon, primary nav) loads
        // without styles and looks broken.
        if ( !$this->is_learning_mode_route() ) {
            return;
        }
        global $wp_styles;
        if ( empty( $wp_styles->registered ) ) {
            return;
        }
        $themes_uri = trailingslashit( content_url( 'themes' ) );
        foreach ( $wp_styles->registered as $handle => $style ) {
            if ( !empty( $style->src ) && strpos( $style->src, $themes_uri ) !== false ) {
                wp_dequeue_style( $handle );
            }
        }
    }

    /**
     * Learning-mode route detection. Mirrors learnkit_is_learning_mode() in
     * the template loader so both layers (PHP shell + asset pipeline) agree
     * on what counts as "active lesson / quiz / assignment view".
     */
    private function is_learning_mode_route() {
        if ( is_singular( 'learnkit_lesson' ) ) {
            return true;
        }
        if ( (int) get_query_var( 'learnkit_quiz_id' ) > 0 ) {
            return true;
        }
        if ( (int) get_query_var( 'learnkit_assignment_id' ) > 0 ) {
            return true;
        }
        return false;
    }

    // ── Helpers ───────────────────────────────────────────────────────────
    private function is_lms_page() {
        if ( is_singular( ['learnkit_course', 'learnkit_lesson'] ) || is_post_type_archive( 'learnkit_course' ) || is_tax( ['learnkit_course_cat', 'learnkit_course_tag', 'learnkit_difficulty'] ) || get_query_var( 'learnkit_quiz_id' ) || get_query_var( 'learnkit_assignment_id' ) || $this->is_auth_page() || learnkit_is_lms_page() ) {
            return true;
        }
        // Also load assets when a page contains any LearnKit shortcode.
        if ( is_singular() ) {
            $post = get_post();
            if ( $post && !empty( $post->post_content ) ) {
                $shortcodes = [
                    'learnkit_courses',
                    'learnkit_dashboard',
                    'learnkit_login',
                    'learnkit_register',
                    'learnkit_forgot_password',
                    'learnkit_checkout',
                    'learnkit_cart',
                    'learnkit_payment_verification'
                ];
                // Old tags (lk_*) still in content are rendered under the current names.
                $content = learnkit_rewrite_legacy_shortcodes( $post->post_content );
                foreach ( $shortcodes as $sc ) {
                    if ( has_shortcode( $content, $sc ) ) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    private function is_auth_page() {
        if ( !is_page() ) {
            return false;
        }
        $id = (int) get_the_ID();
        $login_id = (int) get_option( 'learnkit_login_page_id', 0 );
        $register_id = (int) get_option( 'learnkit_register_page_id', 0 );
        $lostpassword_id = (int) get_option( 'learnkit_lostpassword_page_id', 0 );
        return $login_id && $id === $login_id || $register_id && $id === $register_id || $lostpassword_id && $id === $lostpassword_id;
    }

    // ── Full-width / sidebar suppression ──────────────────────────────────
    /**
     * Returns true for any LearnKit frontend page that should be full-width
     * with no sidebar. Learning-mode pages are excluded — those already render
     * inside a full-screen plugin-owned shell and must not be disturbed.
     */
    private function is_full_width_lms_page() {
        if ( $this->is_learning_mode_route() ) {
            return false;
        }
        return function_exists( 'learnkit_is_full_width_page' ) && learnkit_is_full_width_page();
    }

    /**
     * Add full-width body classes so popular themes switch to their one-column
     * layout automatically. We add every common variant because different themes
     * use different class names — adding extras costs nothing.
     *
     * @param string[] $classes
     * @return string[]
     */
    public function add_full_width_body_classes( $classes ) {
        if ( !$this->is_full_width_lms_page() ) {
            return $classes;
        }
        $classes[] = 'full-width';
        $classes[] = 'no-sidebar';
        $classes[] = 'page-full-width';
        $classes[] = 'page-template-full-width';
        $classes[] = 'has-no-sidebar';
        $classes[] = 'sidebar-none';
        $classes[] = 'learnkit-full-width';
        return $classes;
    }

    /**
     * Empty all active sidebar widget areas on LearnKit full-width pages so
     * widgets registered by the theme or other plugins do not appear.
     * The wp_inactive_widgets area is left alone to avoid data loss.
     *
     * @param array $sidebars  Sidebar → widget ID lists.
     * @return array
     */
    public function suppress_sidebar_widgets( $sidebars ) {
        if ( !$this->is_full_width_lms_page() ) {
            return $sidebars;
        }
        foreach ( $sidebars as $key => &$widgets ) {
            if ( 'wp_inactive_widgets' === $key ) {
                continue;
            }
            $widgets = [];
        }
        unset($widgets);
        return $sidebars;
    }

    /**
     * Tell themes that every sidebar is inactive on LearnKit full-width pages.
     * Themes that gate their sidebar column HTML on is_active_sidebar() will
     * skip rendering the column entirely, removing the empty wrapper element.
     *
     * @param bool       $is_active
     * @param int|string $index
     * @return bool
     */
    public function deactivate_all_sidebars( $is_active, $index ) {
        if ( !$this->is_full_width_lms_page() ) {
            return $is_active;
        }
        return false;
    }

}
