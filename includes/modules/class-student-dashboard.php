<?php

/**
 * Student Dashboard — frontend shortcode router.
 *
 * Registers [learnkit_dashboard] shortcode.
 * Routes to sub-pages: my-courses, profile, notes, bookmarks, certificates, orders.
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class StudentDashboard {
    /** Sub-pages and their template files. */
    const PAGES = [
        'overview'                 => 'overview.php',
        'my-courses'               => 'my-courses.php',
        'profile'                  => 'profile.php',
        'notes'                    => 'notes.php',
        'bookmarks'                => 'bookmarks.php',
        'announcements'            => 'batch-announcements.php',
        'assignments'              => 'assignments.php',
        'orders'                   => 'orders.php',
        'teaching'                 => 'teaching.php',
        'course-edit'              => 'instructor-course-edit.php',
        'curriculum'               => 'instructor-curriculum.php',
        'lessons'                  => 'instructor-lessons.php',
        'quizzes'                  => 'instructor-quizzes.php',
        'quiz-edit'                => 'instructor-quiz-edit.php',
        'instructor-assignments'   => 'instructor-assignments.php',
        'assignment-edit'          => 'instructor-assignment-edit.php',
        'qa'                       => 'instructor-qa.php',
        'instructor-announcements' => 'instructor-announcements.php',
        'students'                 => 'students.php',
    ];

    // -----------------------------------------------------------------------
    // Hook Registration
    // -----------------------------------------------------------------------
    public function register_hooks( \LearnKit\Core\Loader $loader ) {
        $loader->add_shortcode( 'learnkit_dashboard', $this, 'render_dashboard' );
        // Hard-block direct access to the configured Dashboard page when logged out.
        $loader->add_action( 'template_redirect', $this, 'guard_dashboard_access' );
        // REST: notes CRUD
        $loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
        // REST: bookmarks toggle
        $loader->add_action( 'rest_api_init', $this, 'register_bookmark_routes' );
        // AJAX: save profile
        $loader->add_action( 'wp_ajax_learnkit_save_profile', $this, 'ajax_save_profile' );
        // Enqueue dashboard assets on dashboard page
        $loader->add_action( 'wp_enqueue_scripts', $this, 'maybe_enqueue_assets' );
        // Tab routing: public query var learnkit_tab (legacy ?tab= links are mapped to it).
        // Late, so a `tab` var another plugin registers is seen as theirs and never unset.
        $loader->add_filter(
            'query_vars',
            $this,
            'register_query_vars',
            99
        );
        $loader->add_filter( 'request', $this, 'map_legacy_tab' );
        // Instructor payout request form (Payouts tab, premium): processed before output, then redirected.
        if ( function_exists( 'learnkit_fs' ) ) {
        }
    }

    /** @var string Permalink of the page rendering the dashboard in this request ('' = not rendering). */
    private static $render_base = '';

    /** @var bool Whether `tab` was registered as a public query var by this class (not by core or another plugin). */
    private static $own_tab_var = false;

    /**
     * Public query vars: `learnkit_tab` (dashboard tab), the legacy `tab`, and `learnkit_payout`
     * (result flag of the payout request form).
     *
     * @param string[] $vars Public query vars.
     * @return string[]
     */
    public function register_query_vars( $vars ) {
        $vars = (array) $vars;
        if ( !in_array( 'tab', $vars, true ) ) {
            $vars[] = 'tab';
            self::$own_tab_var = true;
        }
        $vars[] = 'learnkit_tab';
        $vars[] = 'learnkit_payout';
        return $vars;
    }

    /**
     * Links made before the rename (?tab=x) keep working on the dashboard page: `tab` is moved to
     * `learnkit_tab`. On other pages `tab` is left as it would be without this class.
     *
     * @param array $query_vars Parsed query vars.
     * @return array
     */
    public function map_legacy_tab( $query_vars ) {
        if ( !isset( $query_vars['tab'] ) ) {
            return $query_vars;
        }
        $dashboard_id = (int) get_option( 'learnkit_dashboard_page_id', 0 );
        if ( $dashboard_id && !CourseManager::request_is_page( (array) $query_vars, $dashboard_id, ['tab', 'learnkit_tab', 'learnkit_payout'] ) ) {
            if ( self::$own_tab_var ) {
                unset($query_vars['tab']);
            }
            return $query_vars;
        }
        if ( !isset( $query_vars['learnkit_tab'] ) && is_string( $query_vars['tab'] ) ) {
            $query_vars['learnkit_tab'] = $query_vars['tab'];
        }
        unset($query_vars['tab']);
        return $query_vars;
    }

    /**
     * URL of a dashboard tab. With $args, the tab's parameters are added with the tab's
     * ViewRequest nonce (screen key 'dashboard-<tab>').
     *
     * @param string $tab  Tab key.
     * @param array  $args Tab parameters.
     * @return string Unescaped URL.
     */
    public static function tab_url( string $tab, array $args = [] ) : string {
        $base = self::$render_base;
        if ( '' === $base ) {
            $page_id = (int) get_option( 'learnkit_dashboard_page_id', 0 );
            $base = ( $page_id ? (string) get_permalink( $page_id ) : '' );
        }
        if ( '' === $base ) {
            $base = learnkit_dashboard_url();
        }
        $base = add_query_arg( 'learnkit_tab', rawurlencode( $tab ), $base );
        return ( $args ? \LearnKit\Core\ViewRequest::url( $base, $args, 'dashboard-' . $tab ) : $base );
    }

    // -----------------------------------------------------------------------
    // Shortcode
    // -----------------------------------------------------------------------
    /**
     * Redirect to the login page when an anonymous visitor opens the
     * configured Dashboard page directly.
     */
    public function guard_dashboard_access() {
        if ( is_user_logged_in() || is_admin() ) {
            return;
        }
        $dashboard_id = (int) get_option( 'learnkit_dashboard_page_id', 0 );
        // is_page(): on an archive the queried object ID is a term or user ID, which can equal the page ID.
        if ( !$dashboard_id || !is_page( $dashboard_id ) ) {
            return;
        }
        $login_id = (int) get_option( 'learnkit_login_page_id', 0 );
        $login = ( $login_id ? get_permalink( $login_id ) : wp_login_url() );
        // The LearnKit login page reads learnkit_redirect_to; wp-login.php reads redirect_to.
        $target = add_query_arg( ( $login_id ? 'learnkit_redirect_to' : 'redirect_to' ), rawurlencode( get_permalink( $dashboard_id ) ), $login );
        wp_safe_redirect( $target );
        exit;
    }

    public function render_dashboard( $atts ) {
        if ( !is_user_logged_in() ) {
            return sprintf(
                '<div class="lk-dashboard-login"><p>%s <a href="%s">%s</a></p></div>',
                esc_html__( 'Please', 'learnkit' ),
                esc_url( wp_login_url( get_permalink() ) ),
                esc_html__( 'log in to view your dashboard.', 'learnkit' )
            );
        }
        $tab = get_query_var( 'learnkit_tab' );
        $tab = ( is_string( $tab ) && '' !== $tab ? sanitize_key( $tab ) : 'overview' );
        if ( !array_key_exists( $tab, self::pages() ) ) {
            $tab = 'overview';
        }
        $roles = $this->get_user_dashboard_roles();
        // Guard instructor-only tabs.
        $instructor_tabs = [
            'teaching',
            'course-edit',
            'curriculum',
            'lessons',
            'quizzes',
            'quiz-edit',
            'instructor-assignments',
            'assignment-edit',
            'qa',
            'grade-book',
            'instructor-announcements',
            'earnings',
            'students',
            'payouts'
        ];
        if ( in_array( $tab, $instructor_tabs, true ) && !$roles['is_instructor'] ) {
            $tab = 'overview';
        }
        // Tabs owned by a module that is not active fall back to the overview.
        if ( !$this->is_tab_available( $tab ) ) {
            $tab = 'overview';
        }
        $template_file = self::pages()[$tab];
        // Tab links built while rendering point at the page that holds the dashboard.
        self::$render_base = (string) get_permalink();
        ob_start();
        $this->render_sidebar( $tab, $roles );
        echo '<div class="lk-dash-content">';
        $this->load_template( $template_file );
        echo '</div>';
        return '<div class="lk-dashboard-wrap" data-lk-role-student="' . (( $roles['is_student'] ? '1' : '0' )) . '" data-lk-role-instructor="' . (( $roles['is_instructor'] ? '1' : '0' )) . '">' . ob_get_clean() . '</div>';
    }

    /**
     * Determine which dashboard sections apply to the current user.
     *
     * @return array{is_student:bool,is_instructor:bool}
     */
    public function get_user_dashboard_roles() {
        $user_id = get_current_user_id();
        if ( !$user_id ) {
            return [
                'is_student'    => false,
                'is_instructor' => false,
            ];
        }
        // Instructor: approved application, OR authored any course,
        // OR assigned as course instructor via manager, OR admin.
        $is_instructor = 'approved' === get_user_meta( $user_id, '_learnkit_instructor_status', true );
        if ( !$is_instructor && user_can( $user_id, 'manage_options' ) ) {
            $is_instructor = true;
        }
        if ( !$is_instructor && class_exists( '\\LearnKit\\Modules\\InstructorManager' ) ) {
            $courses = \LearnKit\Modules\InstructorManager::get_instructor_courses( $user_id );
            if ( !empty( $courses ) ) {
                $is_instructor = true;
            }
        }
        if ( !$is_instructor ) {
            $authored = get_posts( [
                'post_type'      => 'learnkit_course',
                'author'         => $user_id,
                'post_status'    => [
                    'publish',
                    'draft',
                    'private',
                    'pending',
                    'future'
                ],
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ] );
            if ( !empty( $authored ) ) {
                $is_instructor = true;
            }
        }
        // Student: any past/present enrollment. Pure instructors without any
        // enrollments don't see the student section. Non-instructors default
        // to student so they can browse and enroll.
        $is_student = !$is_instructor;
        if ( class_exists( '\\LearnKit\\Modules\\Enrollment' ) ) {
            $enrollments = \LearnKit\Modules\Enrollment::get_user_enrollments( $user_id );
            if ( !empty( $enrollments ) ) {
                $is_student = true;
            }
        }
        return [
            'is_student'    => (bool) $is_student,
            'is_instructor' => (bool) $is_instructor,
        ];
    }

    // -----------------------------------------------------------------------
    // Template Loading
    // -----------------------------------------------------------------------
    /**
     * Whether a dashboard tab can be shown: tabs owned by a module need that
     * module active (toggled on, licensed, code present); others always can.
     *
     * @param string $tab Tab key from self::PAGES.
     * @return bool
     */
    private function is_tab_available( string $tab ) : bool {
        return true;
    }

    /**
     * Dashboard tab → template file. Tabs of paid features are added in the premium edition.
     *
     * @return array<string,string>
     */
    private static function pages() : array {
        $pages = self::PAGES;
        return $pages;
    }

    private function render_sidebar( $active_tab, $roles = null ) {
        $user = wp_get_current_user();
        $roles = ( $roles ?: $this->get_user_dashboard_roles() );
        $general = [
            'overview' => [
                'label' => __( 'Dashboard', 'learnkit' ),
                'icon'  => 'dashicons-chart-area',
            ],
        ];
        $notes_enabled = (bool) get_option( 'learnkit_lesson_notes_enabled' );
        $qa_enabled = (bool) get_option( 'learnkit_lesson_qa_enabled' );
        $student_nav = [
            'my-courses'    => [
                'label' => __( 'My Courses', 'learnkit' ),
                'icon'  => 'dashicons-welcome-learn-more',
            ],
            'announcements' => [
                'label' => __( 'Announcements', 'learnkit' ),
                'icon'  => 'dashicons-megaphone',
            ],
            'assignments'   => [
                'label' => __( 'Assignments', 'learnkit' ),
                'icon'  => 'dashicons-media-document',
            ],
        ];
        if ( $notes_enabled ) {
            $student_nav['notes'] = [
                'label' => __( 'My Notes', 'learnkit' ),
                'icon'  => 'dashicons-edit',
            ];
        }
        $student_nav['bookmarks'] = [
            'label' => __( 'Bookmarks', 'learnkit' ),
            'icon'  => 'dashicons-bookmark',
        ];
        $student_nav['orders'] = [
            'label' => __( 'Orders', 'learnkit' ),
            'icon'  => 'dashicons-cart',
        ];
        $instructor_nav = [
            'teaching'               => [
                'label' => __( 'Courses', 'learnkit' ),
                'icon'  => 'dashicons-welcome-write-blog',
            ],
            'lessons'                => [
                'label' => __( 'All Lessons', 'learnkit' ),
                'icon'  => 'dashicons-book',
            ],
            'quizzes'                => [
                'label' => __( 'Quizzes', 'learnkit' ),
                'icon'  => 'dashicons-editor-help',
            ],
            'instructor-assignments' => [
                'label' => __( 'Assignments', 'learnkit' ),
                'icon'  => 'dashicons-media-document',
            ],
        ];
        if ( $qa_enabled ) {
            $instructor_nav['qa'] = [
                'label' => __( 'Question & Answer', 'learnkit' ),
                'icon'  => 'dashicons-format-chat',
            ];
        }
        $instructor_nav['students'] = [
            'label' => __( 'Students', 'learnkit' ),
            'icon'  => 'dashicons-groups',
        ];
        $instructor_nav['instructor-announcements'] = [
            'label' => __( 'Announcements', 'learnkit' ),
            'icon'  => 'dashicons-megaphone',
        ];
        $account_nav = [
            'profile' => [
                'label' => __( 'Profile', 'learnkit' ),
                'icon'  => 'dashicons-admin-users',
            ],
        ];
        $render_items = function ( $items ) use($active_tab) {
            foreach ( $items as $slug => $item ) {
                $url = self::tab_url( $slug );
                $active = ( $slug === $active_tab ? 'lk-dash-nav-item--active' : '' );
                ?>
			<a href="<?php 
                echo esc_url( $url );
                ?>" class="lk-dash-nav-item <?php 
                echo esc_attr( $active );
                ?>">
				<span class="dashicons <?php 
                echo esc_attr( $item['icon'] );
                ?>"></span>
				<?php 
                echo esc_html( $item['label'] );
                ?>
			</a>
			<?php 
            }
        };
        ?>
		<aside class="lk-dash-sidebar">
			<div class="lk-dash-user">
				<img src="<?php 
        echo esc_url( get_avatar_url( $user->ID, [
            'size' => 72,
        ] ) );
        ?>"
				     alt="<?php 
        echo esc_attr( $user->display_name );
        ?>" class="lk-dash-avatar">
				<div class="lk-dash-user-info">
					<strong><?php 
        echo esc_html( $user->display_name );
        ?></strong>
					<span><?php 
        echo esc_html( $user->user_email );
        ?></span>
					<?php 
        if ( $roles['is_instructor'] && $roles['is_student'] ) {
            ?>
						<em class="lk-dash-role-badge"><?php 
            esc_html_e( 'Student · Instructor', 'learnkit' );
            ?></em>
					<?php 
        } elseif ( $roles['is_instructor'] ) {
            ?>
						<em class="lk-dash-role-badge"><?php 
            esc_html_e( 'Instructor', 'learnkit' );
            ?></em>
					<?php 
        } else {
            ?>
						<em class="lk-dash-role-badge"><?php 
            esc_html_e( 'Student', 'learnkit' );
            ?></em>
					<?php 
        }
        ?>
				</div>
			</div>

			<nav class="lk-dash-nav">
				<?php 
        $render_items( $general );
        ?>

				<?php 
        if ( $roles['is_student'] ) {
            ?>
					<div class="lk-dash-nav-group"><?php 
            esc_html_e( 'Learning', 'learnkit' );
            ?></div>
					<?php 
            $render_items( $student_nav );
            ?>
				<?php 
        }
        ?>

				<?php 
        if ( $roles['is_instructor'] ) {
            ?>
					<div class="lk-dash-nav-group"><?php 
            esc_html_e( 'Teaching', 'learnkit' );
            ?></div>
					<?php 
            $render_items( $instructor_nav );
            ?>
				<?php 
        }
        ?>

				<div class="lk-dash-nav-group"><?php 
        esc_html_e( 'Account', 'learnkit' );
        ?></div>
				<?php 
        $render_items( $account_nav );
        ?>

				<a href="<?php 
        echo esc_url( wp_logout_url( home_url() ) );
        ?>" class="lk-dash-nav-item lk-dash-nav-item--logout">
					<span class="dashicons dashicons-exit"></span>
					<?php 
        esc_html_e( 'Log Out', 'learnkit' );
        ?>
				</a>
			</nav>
		</aside>
		<?php 
    }

    private function load_template( $file ) {
        // Allow theme override
        $theme_file = get_stylesheet_directory() . '/learnkit/dashboard/' . $file;
        $plugin_file = LEARNKIT_PLUGIN_DIR . 'public/partials/dashboard/' . $file;
        if ( file_exists( $theme_file ) ) {
            include $theme_file;
        } elseif ( file_exists( $plugin_file ) ) {
            include $plugin_file;
        } else {
            echo '<p>' . esc_html__( 'Template not found.', 'learnkit' ) . '</p>';
        }
    }

    // -----------------------------------------------------------------------
    // Asset Enqueue
    // -----------------------------------------------------------------------
    public function maybe_enqueue_assets() {
        global $post;
        if ( !is_a( $post, 'WP_Post' ) ) {
            return;
        }
        if ( has_shortcode( learnkit_rewrite_legacy_shortcodes( $post->post_content ), 'learnkit_dashboard' ) ) {
            wp_enqueue_style( 'learnkit-public' );
            wp_enqueue_script(
                'learnkit-dashboard',
                LEARNKIT_PLUGIN_URL . 'public/js/learnkit-dashboard.js',
                ['jquery'],
                LEARNKIT_VERSION,
                true
            );
            wp_localize_script( 'learnkit-dashboard', 'learnkitDash', [
                'ajax_url'   => admin_url( 'admin-ajax.php' ),
                'nonce'      => wp_create_nonce( 'learnkit_dashboard' ),
                'api_base'   => esc_url_raw( rest_url( 'learnkit/v1' ) ),
                'rest_nonce' => wp_create_nonce( 'wp_rest' ),
            ] );
        }
    }

    // -----------------------------------------------------------------------
    // AJAX: Save Profile
    // -----------------------------------------------------------------------
    public function ajax_save_profile() {
        check_ajax_referer( 'learnkit_dashboard', 'nonce' );
        if ( !is_user_logged_in() ) {
            wp_send_json_error( __( 'Not logged in.', 'learnkit' ) );
        }
        $user_id = get_current_user_id();
        $display_name = sanitize_text_field( wp_unslash( $_POST['display_name'] ?? '' ) );
        $bio = sanitize_textarea_field( wp_unslash( $_POST['bio'] ?? '' ) );
        // Stored in the same normalized form as manual enrollment ("+digits"), so the contact number
        // uniqueness check (ManualEnrollment::phone_owner()) compares like with like.
        $phone = \LearnKit\Modules\ManualEnrollment::sanitize_phone( sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ) );
        wp_update_user( [
            'ID'           => $user_id,
            'display_name' => $display_name,
        ] );
        update_user_meta( $user_id, 'description', $bio );
        update_user_meta( $user_id, 'learnkit_phone', $phone );
        wp_send_json_success( __( 'Profile saved.', 'learnkit' ) );
    }

    // -----------------------------------------------------------------------
    // REST: Notes
    // -----------------------------------------------------------------------
    public function register_rest_routes() {
        // Get notes for a lesson
        register_rest_route( 'learnkit/v1', '/notes/(?P<lesson_id>\\d+)', [[
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get_note'],
            'permission_callback' => [$this, 'permission_note_target'],
        ], [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'rest_save_note'],
            'permission_callback' => [$this, 'permission_note_target'],
            'args'                => [
                'note' => [
                    'required'          => true,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_textarea_field',
                ],
            ],
        ], [
            'methods'             => \WP_REST_Server::DELETABLE,
            'callback'            => [$this, 'rest_delete_note'],
            'permission_callback' => 'is_user_logged_in',
        ]] );
        // Get all notes for current user
        register_rest_route( 'learnkit/v1', '/notes', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get_all_notes'],
            'permission_callback' => 'is_user_logged_in',
        ] );
    }

    /**
     * permission_callback for reading / writing a note or adding a bookmark: logged in, and the
     * target is a LearnKit lesson or course the user can open now (Access::can_view_note_target).
     * Removing one's own note or bookmark needs no target check (DELETE routes stay is_user_logged_in).
     *
     * @param \WP_REST_Request $request Request.
     * @return true|\WP_Error
     */
    public function permission_note_target( \WP_REST_Request $request ) {
        if ( !is_user_logged_in() ) {
            return \LearnKit\Core\Access::deny( __( 'You must be logged in.', 'learnkit' ) );
        }
        $post_id = \LearnKit\Core\Access::url_id( $request, 'lesson_id' );
        if ( !in_array( get_post_type( $post_id ), \LearnKit\Core\Access::NOTE_POST_TYPES, true ) ) {
            return \LearnKit\Core\Access::not_found( __( 'Lesson not found.', 'learnkit' ) );
        }
        return \LearnKit\Core\Access::check( \LearnKit\Core\Access::can_view_note_target( $post_id ), __( 'You do not have access to this lesson.', 'learnkit' ) );
    }

    /**
     * The current user's notes or bookmarks whose lesson (or course) they can still open, with
     * public fields only. Stored rows pointing anywhere else are left out (read-time filter).
     *
     * @param string $table 'notes' or 'bookmarks'.
     * @return array[]
     */
    public static function visible_items( string $table ) : array {
        global $wpdb;
        $user_id = get_current_user_id();
        if ( !$user_id ) {
            return [];
        }
        if ( 'notes' === $table ) {
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, lesson_id, note, created_at, updated_at FROM {$wpdb->prefix}learnkit_notes WHERE user_id = %d ORDER BY updated_at DESC", $user_id ) );
        } else {
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, lesson_id, created_at FROM {$wpdb->prefix}learnkit_bookmarks WHERE user_id = %d ORDER BY created_at DESC", $user_id ) );
        }
        $items = [];
        foreach ( (array) $rows as $row ) {
            $post_id = (int) $row->lesson_id;
            if ( !\LearnKit\Core\Access::can_view_note_target( $post_id, $user_id ) ) {
                continue;
            }
            $course_id = ( 'learnkit_lesson' === get_post_type( $post_id ) ? \LearnKit\Core\Access::lesson_course( $post_id ) : $post_id );
            $item = [
                'id'           => (int) $row->id,
                'lesson_id'    => $post_id,
                'lesson_title' => get_the_title( $post_id ),
                'lesson_url'   => get_permalink( $post_id ),
                'course_id'    => $course_id,
                'course_title' => ( $course_id ? get_the_title( $course_id ) : '' ),
                'created_at'   => $row->created_at,
            ];
            if ( 'notes' === $table ) {
                $item['note'] = $row->note;
                $item['updated_at'] = $row->updated_at;
            }
            $items[] = $item;
        }
        return $items;
    }

    public function rest_get_note( \WP_REST_Request $request ) {
        global $wpdb;
        $note = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_notes\n\t\t\t WHERE user_id = %d AND lesson_id = %d", get_current_user_id(), \LearnKit\Core\Access::url_id( $request, 'lesson_id' ) ) );
        return rest_ensure_response( $note );
    }

    public function rest_save_note( \WP_REST_Request $request ) {
        global $wpdb;
        $user_id = get_current_user_id();
        $lesson_id = \LearnKit\Core\Access::url_id( $request, 'lesson_id' );
        $note = sanitize_textarea_field( $request->get_param( 'note' ) );
        $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}learnkit_notes WHERE user_id = %d AND lesson_id = %d", $user_id, $lesson_id ) );
        if ( $existing ) {
            $wpdb->update(
                $wpdb->prefix . 'learnkit_notes',
                [
                    'note'       => $note,
                    'updated_at' => current_time( 'mysql' ),
                ],
                [
                    'user_id'   => $user_id,
                    'lesson_id' => $lesson_id,
                ],
                ['%s', '%s'],
                ['%d', '%d']
            );
        } else {
            $wpdb->insert( $wpdb->prefix . 'learnkit_notes', [
                'user_id'    => $user_id,
                'lesson_id'  => $lesson_id,
                'note'       => $note,
                'created_at' => current_time( 'mysql' ),
                'updated_at' => current_time( 'mysql' ),
            ], [
                '%d',
                '%d',
                '%s',
                '%s',
                '%s'
            ] );
        }
        return rest_ensure_response( [
            'success' => true,
        ] );
    }

    public function rest_delete_note( \WP_REST_Request $request ) {
        global $wpdb;
        $wpdb->delete( $wpdb->prefix . 'learnkit_notes', [
            'user_id'   => get_current_user_id(),
            'lesson_id' => \LearnKit\Core\Access::url_id( $request, 'lesson_id' ),
        ], ['%d', '%d'] );
        return rest_ensure_response( [
            'success' => true,
        ] );
    }

    public function rest_get_all_notes( \WP_REST_Request $request ) {
        return rest_ensure_response( self::visible_items( 'notes' ) );
    }

    // -----------------------------------------------------------------------
    // REST: Bookmarks
    // -----------------------------------------------------------------------
    public function register_bookmark_routes() {
        register_rest_route( 'learnkit/v1', '/bookmarks/(?P<lesson_id>\\d+)', [[
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'rest_add_bookmark'],
            'permission_callback' => [$this, 'permission_note_target'],
        ], [
            'methods'             => \WP_REST_Server::DELETABLE,
            'callback'            => [$this, 'rest_remove_bookmark'],
            'permission_callback' => 'is_user_logged_in',
        ]] );
        register_rest_route( 'learnkit/v1', '/bookmarks', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get_bookmarks'],
            'permission_callback' => 'is_user_logged_in',
        ] );
    }

    public function rest_add_bookmark( \WP_REST_Request $request ) {
        global $wpdb;
        $user_id = get_current_user_id();
        $lesson_id = \LearnKit\Core\Access::url_id( $request, 'lesson_id' );
        $exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}learnkit_bookmarks WHERE user_id = %d AND lesson_id = %d", $user_id, $lesson_id ) );
        if ( !$exists ) {
            $wpdb->insert( $wpdb->prefix . 'learnkit_bookmarks', [
                'user_id'    => $user_id,
                'lesson_id'  => $lesson_id,
                'created_at' => current_time( 'mysql' ),
            ], ['%d', '%d', '%s'] );
        }
        return rest_ensure_response( [
            'success'    => true,
            'bookmarked' => true,
        ] );
    }

    public function rest_remove_bookmark( \WP_REST_Request $request ) {
        global $wpdb;
        $wpdb->delete( $wpdb->prefix . 'learnkit_bookmarks', [
            'user_id'   => get_current_user_id(),
            'lesson_id' => \LearnKit\Core\Access::url_id( $request, 'lesson_id' ),
        ], ['%d', '%d'] );
        return rest_ensure_response( [
            'success'    => true,
            'bookmarked' => false,
        ] );
    }

    public function rest_get_bookmarks( \WP_REST_Request $request ) {
        return rest_ensure_response( self::visible_items( 'bookmarks' ) );
    }

}
