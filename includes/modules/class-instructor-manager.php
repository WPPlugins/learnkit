<?php

/**
 * Instructor Manager
 *
 * Responsibilities:
 *  - Instructor application (frontend form → admin review)
 *  - Approve / reject with role assignment
 *  - Multi-instructor per course (learnkit_course_instructors table)
 *  - Revenue split % per instructor per course
 *  - Public instructor profile rewrite: /instructor/{username}
 *  - Instructor meta: bio, expertise tags, website, social links
 *  - AJAX + REST API
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class InstructorManager {
    // -----------------------------------------------------------------------
    // Hook Registration
    // -----------------------------------------------------------------------
    public function register_hooks( \LearnKit\Core\Loader $loader ) {
        $loader->add_action( 'init', $this, 'register_rewrite_rules' );
        $loader->add_filter( 'query_vars', $this, 'add_query_vars' );
        $loader->add_filter( 'template_include', $this, 'template_include' );
        $loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
        // AJAX
        // Logged-in users only (guests apply through the /become-instructor/ registration page).
        $loader->add_action( 'wp_ajax_learnkit_instructor_apply', $this, 'ajax_apply' );
        $loader->add_action( 'wp_ajax_learnkit_approve_instructor', $this, 'ajax_approve' );
        $loader->add_action( 'wp_ajax_learnkit_reject_instructor', $this, 'ajax_reject' );
        $loader->add_action( 'wp_ajax_learnkit_save_course_instructors', $this, 'ajax_save_course_instructors' );
        $loader->add_action( 'wp_ajax_learnkit_publish_announcement', $this, 'ajax_publish_announcement' );
        $loader->add_action( 'wp_ajax_learnkit_save_course', $this, 'ajax_save_course' );
    }

    /**
     * AJAX — instructor saves (creates/updates) a course from the dashboard.
     */
    public function ajax_save_course() {
        check_ajax_referer( 'learnkit_save_course', 'lk_course_nonce' );
        $user_id = get_current_user_id();
        if ( !$user_id ) {
            wp_send_json_error( [
                'message' => __( 'Login required.', 'learnkit' ),
            ], 401 );
        }
        if ( !current_user_can( 'learnkit_create_courses' ) && !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ], 403 );
        }
        $course_id = ( isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0 );
        $save_action = ( isset( $_POST['save_action'] ) ? sanitize_key( $_POST['save_action'] ) : 'draft' );
        $title = ( isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '' );
        $excerpt = ( isset( $_POST['excerpt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['excerpt'] ) ) : '' );
        $content = ( isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '' );
        $price_type = ( isset( $_POST['price_type'] ) ? sanitize_key( $_POST['price_type'] ) : 'free' );
        $price = ( isset( $_POST['price'] ) ? (float) $_POST['price'] : 0 );
        $level = ( isset( $_POST['level'] ) ? sanitize_key( $_POST['level'] ) : '' );
        $language = ( isset( $_POST['language'] ) ? sanitize_text_field( wp_unslash( $_POST['language'] ) ) : '' );
        $categories = ( isset( $_POST['categories'] ) ? array_map( 'absint', (array) $_POST['categories'] ) : [] );
        $remove_thumb = !empty( $_POST['remove_thumb'] );
        if ( '' === $title ) {
            wp_send_json_error( [
                'message' => __( 'Title is required.', 'learnkit' ),
            ], 400 );
        }
        if ( 'paid' === $price_type && $price < 0 ) {
            wp_send_json_error( [
                'message' => __( 'Price cannot be negative.', 'learnkit' ),
            ], 400 );
        }
        $auto_publish = (int) get_option( 'learnkit_instructor_course_auto_publish', 0 ) === 1;
        $is_admin = current_user_can( 'manage_options' );
        // Determine target post_status from save_action + settings.
        if ( 'draft' === $save_action ) {
            $new_status = 'draft';
        } elseif ( $auto_publish || $is_admin ) {
            $new_status = 'publish';
        } else {
            $new_status = 'pending';
        }
        // Authorise editing if this is an update.
        if ( $course_id ) {
            $existing = get_post( $course_id );
            if ( !$existing || 'learnkit_course' !== $existing->post_type ) {
                wp_send_json_error( [
                    'message' => __( 'Course not found.', 'learnkit' ),
                ], 404 );
            }
            if ( !\LearnKit\Core\Access::can_manage_course( $course_id, $user_id ) ) {
                wp_send_json_error( [
                    'message' => __( 'You cannot edit this course.', 'learnkit' ),
                ], 403 );
            }
            // Don't silently re-publish pending courses unless auto-publish / admin.
            if ( 'publish' === $existing->post_status ) {
                $new_status = 'publish';
            }
        }
        $post_args = [
            'post_type'    => 'learnkit_course',
            'post_title'   => $title,
            'post_excerpt' => $excerpt,
            'post_content' => $content,
            'post_status'  => $new_status,
        ];
        if ( $course_id ) {
            // An update keeps the course's author (a co-instructor or admin saving does not take it over).
            $post_args['ID'] = $course_id;
            $result = wp_update_post( $post_args, true );
        } else {
            $post_args['post_author'] = $user_id;
            $result = wp_insert_post( $post_args, true );
            $course_id = ( is_wp_error( $result ) ? 0 : (int) $result );
        }
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [
                'message' => $result->get_error_message(),
            ], 500 );
        }
        // Meta. Price only when instructors are allowed to set it; otherwise the
        // existing price is preserved (admin controls it).
        if ( get_option( 'learnkit_instructor_update_price', 1 ) ) {
            update_post_meta( $course_id, '_learnkit_price_type', $price_type );
            update_post_meta( $course_id, '_learnkit_price', ( 'paid' === $price_type ? $price : 0 ) );
        }
        update_post_meta( $course_id, '_learnkit_level', $level );
        update_post_meta( $course_id, '_learnkit_language', $language );
        // Taxonomy.
        if ( taxonomy_exists( 'learnkit_course_category' ) ) {
            wp_set_post_terms(
                $course_id,
                $categories,
                'learnkit_course_category',
                false
            );
        }
        // Thumbnail.
        if ( $remove_thumb ) {
            delete_post_thumbnail( $course_id );
        }
        if ( !empty( $_FILES['thumbnail']['name'] ) ) {
            // Images only (the real file type is checked against this list).
            $attach_id = media_handle_upload(
                'thumbnail',
                $course_id,
                [],
                [
                    'test_form' => false,
                    'mimes'     => [
                        'jpg|jpeg|jpe' => 'image/jpeg',
                        'png'          => 'image/png',
                        'gif'          => 'image/gif',
                        'webp'         => 'image/webp',
                    ],
                ]
            );
            if ( !is_wp_error( $attach_id ) ) {
                set_post_thumbnail( $course_id, $attach_id );
            }
        }
        // Ensure instructor-course link so dashboards pick it up regardless of author-join path.
        $this->ensure_course_instructor_link( $course_id, $user_id );
        // Instructor status: mark approved once they've saved a course (if not already).
        if ( 'approved' !== get_user_meta( $user_id, '_learnkit_instructor_status', true ) ) {
            update_user_meta( $user_id, '_learnkit_instructor_status', 'approved' );
        }
        $messages = [
            'draft'   => __( 'Draft saved.', 'learnkit' ),
            'pending' => __( 'Course submitted for admin review.', 'learnkit' ),
            'publish' => __( 'Course published.', 'learnkit' ),
        ];
        $dashboard_page_id = (int) get_option( 'learnkit_dashboard_page_id', 0 );
        $dashboard_url = ( $dashboard_page_id ? get_permalink( $dashboard_page_id ) : '' );
        if ( !$dashboard_url && isset( $_SERVER['HTTP_REFERER'] ) ) {
            $dashboard_url = remove_query_arg( [
                'id',
                'tab',
                'learnkit_tab',
                '_lknonce'
            ], wp_validate_redirect( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), '' ) );
        }
        if ( !$dashboard_url ) {
            $dashboard_url = home_url( '/' );
        }
        $redirect = add_query_arg( 'learnkit_tab', 'teaching', $dashboard_url );
        wp_send_json_success( [
            'id'       => $course_id,
            'status'   => $new_status,
            'message'  => $messages[$new_status] ?? __( 'Saved.', 'learnkit' ),
            'redirect' => $redirect,
        ] );
    }

    private function ensure_course_instructor_link( $course_id, $user_id ) {
        global $wpdb;
        $table = $wpdb->prefix . 'learnkit_course_instructors';
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
            return;
        }
        $exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_course_instructors WHERE course_id = %d AND user_id = %d", $course_id, $user_id ) );
        if ( !$exists ) {
            $wpdb->insert( $table, [
                'course_id' => (int) $course_id,
                'user_id'   => (int) $user_id,
            ], ['%d', '%d'] );
        }
    }

    /**
     * AJAX — publish a course announcement (instructor).
     */
    public function ajax_publish_announcement() {
        check_ajax_referer( 'learnkit_instructor_announcement', 'lk_ann_nonce' );
        $user_id = get_current_user_id();
        if ( !$user_id ) {
            wp_send_json_error( [
                'message' => __( 'You must be logged in.', 'learnkit' ),
            ], 401 );
        }
        $course_id = ( isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0 );
        $title = ( isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '' );
        $message = ( isset( $_POST['message'] ) ? wp_kses_post( wp_unslash( $_POST['message'] ) ) : '' );
        $email_notify = !empty( $_POST['email_notify'] );
        if ( !$course_id || '' === $title || '' === $message ) {
            wp_send_json_error( [
                'message' => __( 'Course, title and message are required.', 'learnkit' ),
            ], 400 );
        }
        $courses = self::get_instructor_courses( $user_id );
        if ( !in_array( $course_id, array_map( 'intval', (array) $courses ), true ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'You are not authorised for this course.', 'learnkit' ),
            ], 403 );
        }
        global $wpdb;
        $table = $wpdb->prefix . 'learnkit_announcements';
        $ok = $wpdb->insert( $table, [
            'course_id' => $course_id,
            'batch_id'  => 0,
            'title'     => $title,
            'content'   => $message,
            'author_id' => $user_id,
        ], [
            '%d',
            '%d',
            '%s',
            '%s',
            '%d'
        ] );
        if ( false === $ok ) {
            wp_send_json_error( [
                'message' => __( 'Failed to save announcement.', 'learnkit' ),
            ], 500 );
        }
        $ann_id = (int) $wpdb->insert_id;
        if ( $email_notify && class_exists( '\\LearnKit\\Modules\\Enrollment' ) ) {
            $students = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d", $course_id ) );
            foreach ( (array) $students as $sid ) {
                $u = get_userdata( (int) $sid );
                if ( $u && $u->user_email ) {
                    learnkit_send_email( $u->user_email, sprintf( '[%s] %s', get_the_title( $course_id ), $title ), wp_strip_all_tags( $message ) );
                }
            }
        }
        wp_send_json_success( [
            'id'      => $ann_id,
            'message' => __( 'Announcement published.', 'learnkit' ),
        ] );
    }

    // -----------------------------------------------------------------------
    // Rewrite — /instructor/{username}
    // -----------------------------------------------------------------------
    public function register_rewrite_rules() {
        add_rewrite_rule( '^instructor/([^/]+)/?$', 'index.php?learnkit_instructor_slug=$matches[1]', 'top' );
    }

    /**
     * Public profile link of an instructor: /instructor/{nicename}/, or ?learnkit_instructor_slug={nicename}
     * on plain permalinks.
     *
     * @param \WP_User $user Instructor.
     * @return string Unescaped URL.
     */
    public static function profile_url( \WP_User $user ) {
        return learnkit_route_url( 'instructor/' . rawurlencode( $user->user_nicename ), [
            'learnkit_instructor_slug' => $user->user_nicename,
        ] );
    }

    public function add_query_vars( $vars ) {
        $vars[] = 'learnkit_instructor_slug';
        return $vars;
    }

    public function template_include( $template ) {
        $slug = get_query_var( 'learnkit_instructor_slug' );
        if ( !$slug ) {
            return $template;
        }
        // Gated on the "Public Profile" setting — when off, the /instructor/{slug}
        // URL falls through to the default template (no public profile page).
        if ( !get_option( 'learnkit_instructor_public_profile', 1 ) ) {
            return $template;
        }
        $user = get_user_by( 'slug', sanitize_text_field( $slug ) );
        if ( !$user || !self::can_view_profile( $user ) ) {
            // Not an approved instructor: a 404, not someone else's profile.
            global $wp_query;
            $wp_query->set_404();
            status_header( 404 );
            nocache_headers();
            $not_found = get_404_template();
            return ( $not_found ? $not_found : $template );
        }
        // Make instructor available to template
        global $learnkit_instructor_profile;
        $learnkit_instructor_profile = $user;
        $tpl = LEARNKIT_PLUGIN_DIR . 'public/partials/instructor/instructor-profile.php';
        return ( file_exists( $tpl ) ? $tpl : $template );
    }

    // -----------------------------------------------------------------------
    // Application Flow (static)
    // -----------------------------------------------------------------------
    /**
     * Submit an instructor application.
     *
     * @param int   $user_id
     * @param array $data { bio, expertise, website, motivation }
     * @return bool|WP_Error
     */
    public static function apply( $user_id, $data ) {
        $existing = get_user_meta( $user_id, '_learnkit_instructor_status', true );
        // A rejected applicant may apply again (the rejection email says so); it goes back to pending review.
        if ( $existing && 'rejected' !== $existing ) {
            return new \WP_Error('already_applied', __( 'You have already applied.', 'learnkit' ));
        }
        update_user_meta( $user_id, '_learnkit_instructor_status', 'pending' );
        update_user_meta( $user_id, '_learnkit_instructor_bio', sanitize_textarea_field( $data['bio'] ?? '' ) );
        update_user_meta( $user_id, '_learnkit_instructor_expertise', sanitize_text_field( $data['expertise'] ?? '' ) );
        update_user_meta( $user_id, '_learnkit_instructor_website', esc_url_raw( $data['website'] ?? '' ) );
        update_user_meta( $user_id, '_learnkit_instructor_motivation', sanitize_textarea_field( $data['motivation'] ?? '' ) );
        update_user_meta( $user_id, '_learnkit_instructor_applied_at', current_time( 'mysql' ) );
        do_action( 'learnkit_instructor_applied', $user_id, $data );
        // Notify admin
        $admin_email = get_option( 'admin_email' );
        $user = get_userdata( $user_id );
        learnkit_send_email( $admin_email, __( 'New Instructor Application', 'learnkit' ), sprintf(
            /* translators: 1: applicant name, 2: applicant email, 3: review URL */
            __( "%1\$s (%2\$s) has applied to become an instructor.\n\nReview: %3\$s", 'learnkit' ),
            $user->display_name,
            $user->user_email,
            admin_url( 'admin.php?page=learnkit-instructors' )
        ) );
        return true;
    }

    /**
     * Whether a user is an approved instructor: application approved, or the
     * instructor role given directly by an administrator (no application).
     *
     * @param \WP_User $user User.
     * @return bool
     */
    public static function is_approved_instructor( $user ) {
        $status = (string) get_user_meta( $user->ID, '_learnkit_instructor_status', true );
        if ( 'approved' === $status ) {
            return true;
        }
        return '' === $status && in_array( 'learnkit_instructor', (array) $user->roles, true );
    }

    /**
     * Whether the current visitor may see a user's instructor profile (page or
     * REST): approved instructors for everyone; anyone else only for that user
     * and LMS managers.
     *
     * @param \WP_User $user Profile owner.
     * @return bool
     */
    public static function can_view_profile( $user ) {
        return self::is_approved_instructor( $user ) || get_current_user_id() === (int) $user->ID || \LearnKit\Core\Access::is_lms_manager();
    }

    /**
     * Whether the current user may approve or reject instructor applications:
     * administrators and LMS managers only.
     *
     * @return bool
     */
    public static function can_review_applications() {
        return \LearnKit\Core\Access::is_lms_manager();
    }

    /**
     * The application must exist and still be pending.
     *
     * @param int $user_id Applicant.
     * @return true|\WP_Error
     */
    private static function check_pending( $user_id ) {
        if ( !$user_id || !get_userdata( $user_id ) ) {
            return new \WP_Error('learnkit_application_not_found', __( 'Application not found.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        if ( 'pending' !== get_user_meta( $user_id, '_learnkit_instructor_status', true ) ) {
            return new \WP_Error('learnkit_application_not_pending', __( 'Only a pending application can be approved or rejected.', 'learnkit' ), [
                'status' => 409,
            ]);
        }
        return true;
    }

    /**
     * Approve a pending instructor application.
     *
     * @param int $user_id
     * @return true|\WP_Error
     */
    public static function approve( $user_id ) {
        $user_id = absint( $user_id );
        $pending = self::check_pending( $user_id );
        if ( is_wp_error( $pending ) ) {
            return $pending;
        }
        update_user_meta( $user_id, '_learnkit_instructor_status', 'approved' );
        update_user_meta( $user_id, '_learnkit_instructor_approved_at', current_time( 'mysql' ) );
        // Assign instructor role
        $user = new \WP_User($user_id);
        $user->add_role( 'learnkit_instructor' );
        do_action( 'learnkit_instructor_approved', $user_id );
        // Notify applicant
        learnkit_send_email( $user->user_email, __( 'Congratulations! Your instructor application was approved', 'learnkit' ), sprintf( 
            /* translators: 1: user display name, 2: instructor dashboard URL */
            __( "Hi %1\$s,\n\nYour instructor application has been approved. You can now create and manage courses.\n\nGet started: %2\$s", 'learnkit' ),
            $user->display_name,
            self::profile_url( $user )
         ) );
        return true;
    }

    /**
     * Reject a pending instructor application.
     *
     * @param int    $user_id
     * @param string $reason
     * @return true|\WP_Error
     */
    public static function reject( $user_id, $reason = '' ) {
        $user_id = absint( $user_id );
        $pending = self::check_pending( $user_id );
        if ( is_wp_error( $pending ) ) {
            return $pending;
        }
        $reason = sanitize_textarea_field( (string) $reason );
        update_user_meta( $user_id, '_learnkit_instructor_status', 'rejected' );
        update_user_meta( $user_id, '_learnkit_instructor_reject_reason', sanitize_textarea_field( $reason ) );
        do_action( 'learnkit_instructor_rejected', $user_id, $reason );
        $user = get_userdata( $user_id );
        if ( $user ) {
            learnkit_send_email( $user->user_email, __( 'Instructor Application Update', 'learnkit' ), sprintf( 
                /* translators: 1: user display name, 2: rejection reason */
                __( "Hi %1\$s,\n\nWe reviewed your application and are unable to approve it at this time.\n\nReason: %2\$s\n\nYou may re-apply in the future.", 'learnkit' ),
                $user->display_name,
                ( $reason ?: __( 'No reason provided.', 'learnkit' ) )
             ) );
        }
        return true;
    }

    // -----------------------------------------------------------------------
    // Instructor Queries (static)
    // -----------------------------------------------------------------------
    /**
     * List instructors with optional status filter.
     *
     * @param array $args { status, per_page, page, search }
     * @return array { items: WP_User[], total: int }
     */
    public static function list( $args = [] ) {
        $status = sanitize_key( $args['status'] ?? '' );
        $search = sanitize_text_field( $args['search'] ?? '' );
        $per_page = max( 1, absint( $args['per_page'] ?? 20 ) );
        $page = max( 1, absint( $args['page'] ?? 1 ) );
        $query_args = [
            'meta_key'     => '_learnkit_instructor_status',
            'meta_value'   => ( $status ?: ['pending', 'approved', 'rejected'] ),
            'meta_compare' => ( $status ? '=' : 'IN' ),
            'number'       => $per_page,
            'offset'       => ($page - 1) * $per_page,
            'orderby'      => 'registered',
            'order'        => 'DESC',
            'count_total'  => true,
        ];
        if ( $search ) {
            $query_args['search'] = '*' . $search . '*';
            $query_args['search_columns'] = ['user_login', 'user_email', 'display_name'];
        }
        $user_query = new \WP_User_Query($query_args);
        return [
            'items' => $user_query->get_results(),
            'total' => (int) $user_query->get_total(),
        ];
    }

    /**
     * Get instructor profile meta for a user.
     *
     * @param int $user_id
     * @return array
     */
    public static function get_profile( $user_id ) {
        return [
            'status'      => get_user_meta( $user_id, '_learnkit_instructor_status', true ),
            'bio'         => get_user_meta( $user_id, '_learnkit_instructor_bio', true ),
            'expertise'   => get_user_meta( $user_id, '_learnkit_instructor_expertise', true ),
            'website'     => get_user_meta( $user_id, '_learnkit_instructor_website', true ),
            'motivation'  => get_user_meta( $user_id, '_learnkit_instructor_motivation', true ),
            'applied_at'  => get_user_meta( $user_id, '_learnkit_instructor_applied_at', true ),
            'approved_at' => get_user_meta( $user_id, '_learnkit_instructor_approved_at', true ),
            'social'      => [
                'twitter'  => get_user_meta( $user_id, '_learnkit_social_twitter', true ),
                'linkedin' => get_user_meta( $user_id, '_learnkit_social_linkedin', true ),
                'youtube'  => get_user_meta( $user_id, '_learnkit_social_youtube', true ),
            ],
        ];
    }

    /**
     * Update instructor profile meta.
     *
     * @param int   $user_id
     * @param array $data
     */
    public static function update_profile( $user_id, $data ) {
        $fields = [
            '_learnkit_instructor_bio'       => 'sanitize_textarea_field',
            '_learnkit_instructor_expertise' => 'sanitize_text_field',
            '_learnkit_instructor_website'   => 'esc_url_raw',
            '_learnkit_social_twitter'       => 'esc_url_raw',
            '_learnkit_social_linkedin'      => 'esc_url_raw',
            '_learnkit_social_youtube'       => 'esc_url_raw',
        ];
        foreach ( $fields as $key => $sanitizer ) {
            $short = str_replace( ['_learnkit_instructor_', '_learnkit_social_'], '', $key );
            if ( array_key_exists( $short, $data ) ) {
                update_user_meta( $user_id, $key, $sanitizer( $data[$short] ) );
            }
        }
    }

    // -----------------------------------------------------------------------
    // Multi-instructor Course Assignments (static)
    // -----------------------------------------------------------------------
    /**
     * Get instructors assigned to a course.
     *
     * @param int $course_id
     * @return array  Rows from learnkit_course_instructors.
     */
    public static function get_course_instructors( $course_id ) {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare( "SELECT ci.*, u.display_name, u.user_email\n\t\t\t FROM {$wpdb->prefix}learnkit_course_instructors ci\n\t\t\t LEFT JOIN {$wpdb->users} u ON u.ID = ci.user_id\n\t\t\t WHERE ci.course_id = %d\n\t\t\t ORDER BY ci.id ASC", absint( $course_id ) ) );
    }

    /**
     * Public view of a course's instructors: id, display name, avatar and public
     * profile URL. Never email, login or revenue share.
     *
     * @param int $course_id
     * @return array[]
     */
    public static function get_public_course_instructors( $course_id ) {
        $out = [];
        foreach ( self::get_course_instructors( $course_id ) as $row ) {
            $user = get_userdata( (int) $row->user_id );
            if ( !$user ) {
                continue;
            }
            $out[] = self::public_user_fields( $user );
        }
        return $out;
    }

    /**
     * Public fields of an instructor account.
     *
     * @param \WP_User $user
     * @return array
     */
    private static function public_user_fields( \WP_User $user ) {
        return [
            'id'          => (int) $user->ID,
            'name'        => $user->display_name,
            'avatar'      => get_avatar_url( $user->ID, [
                'size' => 96,
            ] ),
            'profile_url' => ( get_option( 'learnkit_instructor_public_profile', 1 ) ? self::profile_url( $user ) : '' ),
        ];
    }

    /**
     * Whether a user may manage a course: the course must exist and be a
     * LearnKit course, and the user must be an administrator or LMS manager,
     * its author, or one of its listed instructors.
     *
     * @param int $course_id
     * @param int $user_id   Defaults to the current user.
     * @return bool
     */
    public static function can_manage_course( $course_id, $user_id = 0 ) {
        global $wpdb;
        $course_id = absint( $course_id );
        $user_id = ( $user_id ? absint( $user_id ) : get_current_user_id() );
        if ( !$course_id || !$user_id || 'learnkit_course' !== get_post_type( $course_id ) ) {
            return false;
        }
        if ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'learnkit_manage_lms' ) ) {
            return true;
        }
        if ( (int) get_post_field( 'post_author', $course_id ) === $user_id ) {
            return true;
        }
        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}learnkit_course_instructors WHERE course_id = %d AND user_id = %d LIMIT 1", $course_id, $user_id ) );
    }

    /**
     * Set instructors for a course (replaces existing assignments).
     *
     * @param int   $course_id
     * @param array $instructors  [[ user_id, role, revenue_share ], ...]
     */
    public static function set_course_instructors( $course_id, $instructors ) {
        global $wpdb;
        $course_id = absint( $course_id );
        $wpdb->delete( $wpdb->prefix . 'learnkit_course_instructors', [
            'course_id' => $course_id,
        ] );
        foreach ( $instructors as $row ) {
            $user_id = absint( $row['user_id'] ?? 0 );
            if ( !$user_id ) {
                continue;
            }
            $wpdb->insert( $wpdb->prefix . 'learnkit_course_instructors', [
                'course_id'     => $course_id,
                'user_id'       => $user_id,
                'role'          => sanitize_key( $row['role'] ?? 'instructor' ),
                'revenue_share' => min( 100, max( 0, (float) ($row['revenue_share'] ?? 0) ) ),
            ] );
        }
        do_action( 'learnkit_course_instructors_updated', $course_id, $instructors );
    }

    /**
     * Get all courses an instructor is assigned to.
     *
     * @param int $user_id
     * @return int[]
     */
    public static function get_instructor_courses( $user_id ) {
        global $wpdb;
        $user_id = absint( $user_id );
        if ( !$user_id ) {
            return [];
        }
        // 1) Explicit instructor-course links.
        $linked = $wpdb->get_col( $wpdb->prepare( "SELECT course_id FROM {$wpdb->prefix}learnkit_course_instructors WHERE user_id = %d", $user_id ) );
        // 2) Courses authored directly via the WP editor.
        $authored = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts}\n\t\t\t WHERE post_type = 'learnkit_course'\n\t\t\t   AND post_author = %d\n\t\t\t   AND post_status IN ( 'publish', 'draft', 'private', 'pending', 'future' )", $user_id ) );
        $merged = array_unique( array_map( 'absint', array_merge( (array) $linked, (array) $authored ) ) );
        $merged = array_values( array_filter( $merged ) );
        return $merged;
    }

    // -----------------------------------------------------------------------
    // Dashboard Stats (static)
    // -----------------------------------------------------------------------
    /**
     * Get summary stats for an instructor's dashboard.
     *
     * @param int $user_id
     * @return array { course_count, student_count, total_earnings, pending_earnings, avg_rating }
     */
    public static function get_dashboard_stats( $user_id ) {
        global $wpdb;
        $course_ids = self::get_instructor_courses( $user_id );
        $count = count( $course_ids );
        if ( !$course_ids ) {
            return [
                'course_count'     => 0,
                'student_count'    => 0,
                'total_earnings'   => 0,
                'pending_earnings' => 0,
                'avg_rating'       => 0,
            ];
        }
        // One %d placeholder per course. With more than one chunk the distinct students are merged in PHP and the
        // average rating is built from per-chunk sums and counts (rounded like MySQL's AVG).
        $chunks = \LearnKit\Core\Sql::chunks( $course_ids );
        // Enrolled students across instructor's courses
        if ( 1 === count( $chunks ) ) {
            $student_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id IN (" . implode( ', ', array_fill( 0, count( $chunks[0] ), '%d' ) ) . ") AND status = 'active'", $chunks[0] ) );
        } else {
            $students = [];
            foreach ( $chunks as $chunk ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- dashboard stats, read live.
                $chunk_rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id IN (" . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ") AND status = 'active'", $chunk ) );
                $students = array_merge( $students, (array) $chunk_rows );
            }
            $student_count = count( array_unique( array_map( 'intval', $students ) ) );
        }
        $earnings = null;
        // Average rating across instructor's courses
        if ( 1 === count( $chunks ) ) {
            $avg_rating = (float) $wpdb->get_var( $wpdb->prepare( "SELECT AVG(rating) FROM {$wpdb->prefix}learnkit_reviews WHERE course_id IN (" . implode( ', ', array_fill( 0, count( $chunks[0] ), '%d' ) ) . ") AND status = 'approved'", $chunks[0] ) );
        } else {
            $sum = 0.0;
            $num = 0;
            foreach ( $chunks as $chunk ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- dashboard stats, read live.
                $part = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(rating) AS s, COUNT(rating) AS n FROM {$wpdb->prefix}learnkit_reviews WHERE course_id IN (" . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ") AND status = 'approved'", $chunk ) );
                $sum += (float) ($part->s ?? 0);
                $num += (int) ($part->n ?? 0);
            }
            $avg_rating = ( $num ? round( $sum / $num, 4 ) : 0.0 );
        }
        return [
            'course_count'     => $count,
            'student_count'    => $student_count,
            'total_earnings'   => (float) ($earnings->total ?? 0),
            'pending_earnings' => (float) ($earnings->pending ?? 0),
            'avg_rating'       => round( $avg_rating, 1 ),
        ];
    }

    // -----------------------------------------------------------------------
    // AJAX Handlers
    // -----------------------------------------------------------------------
    public function ajax_apply() {
        check_ajax_referer( 'learnkit_instructor_apply', 'nonce' );
        if ( !is_user_logged_in() ) {
            wp_send_json_error( [
                'message' => __( 'Please log in to apply.', 'learnkit' ),
            ] );
        }
        $result = self::apply( get_current_user_id(), [
            'bio'        => sanitize_textarea_field( wp_unslash( $_POST['bio'] ?? '' ) ),
            'expertise'  => sanitize_text_field( wp_unslash( $_POST['expertise'] ?? '' ) ),
            'website'    => esc_url_raw( wp_unslash( $_POST['website'] ?? '' ) ),
            'motivation' => sanitize_textarea_field( wp_unslash( $_POST['motivation'] ?? '' ) ),
        ] );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [
                'message' => $result->get_error_message(),
            ] );
        }
        wp_send_json_success( [
            'message' => __( 'Application submitted. We will review it shortly.', 'learnkit' ),
        ] );
    }

    public function ajax_approve() {
        check_ajax_referer( 'learnkit_instructor_admin', 'nonce' );
        if ( !self::can_review_applications() ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ], 403 );
        }
        $result = self::approve( absint( $_POST['user_id'] ?? 0 ) );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [
                'message' => $result->get_error_message(),
            ], (int) ($result->get_error_data()['status'] ?? 400) );
        }
        wp_send_json_success( [
            'message' => __( 'Instructor approved.', 'learnkit' ),
        ] );
    }

    public function ajax_reject() {
        check_ajax_referer( 'learnkit_instructor_admin', 'nonce' );
        if ( !self::can_review_applications() ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ], 403 );
        }
        $reason = sanitize_textarea_field( wp_unslash( $_POST['reason'] ?? '' ) );
        $result = self::reject( absint( $_POST['user_id'] ?? 0 ), $reason );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [
                'message' => $result->get_error_message(),
            ], (int) ($result->get_error_data()['status'] ?? 400) );
        }
        wp_send_json_success( [
            'message' => __( 'Application rejected.', 'learnkit' ),
        ] );
    }

    public function ajax_save_course_instructors() {
        check_ajax_referer( 'learnkit_instructor_admin', 'nonce' );
        $course_id = absint( $_POST['course_id'] ?? 0 );
        // Only the course author or an LMS manager decides who co-teaches (not co-instructors).
        if ( !self::can_assign_instructors( $course_id ) ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ], 403 );
        }
        // Instructor rows: only user_id, role and revenue_share are kept.
        $row_schema = [
            'type'      => 'list',
            'max_items' => 50,
            'items'     => [
                'type'   => 'object',
                'fields' => [
                    'user_id'       => [
                        'type' => 'int',
                        'min'  => 0,
                    ],
                    'role'          => [
                        'type' => 'key',
                    ],
                    'revenue_share' => [
                        'type' => 'float',
                        'min'  => 0,
                        'max'  => 100,
                    ],
                ],
            ],
        ];
        $instructors = [];
        if ( isset( $_POST['instructors'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line by learnkit_sanitize_by_schema() against the row schema.
            $instructor_rows = (array) wp_unslash( $_POST['instructors'] );
            $instructors = learnkit_sanitize_by_schema( $instructor_rows, $row_schema );
        }
        $instructors = array_map( function ( $row ) {
            return [
                'user_id'       => absint( $row['user_id'] ?? 0 ),
                'role'          => $row['role'] ?? 'instructor',
                'revenue_share' => (float) ($row['revenue_share'] ?? 0),
            ];
        }, (array) $instructors );
        self::set_course_instructors( $course_id, self::allowed_instructor_rows( $course_id, $instructors ) );
        wp_send_json_success( [
            'message' => __( 'Instructors updated.', 'learnkit' ),
        ] );
    }

    // -----------------------------------------------------------------------
    // REST API
    // -----------------------------------------------------------------------
    public function register_rest_routes() {
        $ns = 'learnkit/v1';
        register_rest_route( $ns, '/instructors', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_list'],
            'permission_callback' => fn() => current_user_can( 'learnkit_approve_instructors' ),
        ] );
        register_rest_route( $ns, '/instructors/(?P<user_id>\\d+)', [[
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get'],
            'permission_callback' => '__return_true',
        ], [
            'methods'             => \WP_REST_Server::EDITABLE,
            'callback'            => [$this, 'rest_update_profile'],
            'permission_callback' => [$this, 'rest_own_or_admin'],
        ]] );
        register_rest_route( $ns, '/instructors/(?P<user_id>\\d+)/approve', [
            'methods'             => \WP_REST_Server::EDITABLE,
            'callback'            => fn( $r ) => rest_ensure_response( self::rest_review_result( self::approve( \LearnKit\Core\Access::url_id( $r, 'user_id' ) ), 'approved' ) ),
            'permission_callback' => [$this, 'rest_permission_review'],
        ] );
        register_rest_route( $ns, '/instructors/(?P<user_id>\\d+)/reject', [
            'methods'             => \WP_REST_Server::EDITABLE,
            'callback'            => fn( $r ) => rest_ensure_response( self::rest_review_result( self::reject( \LearnKit\Core\Access::url_id( $r, 'user_id' ), (string) ($r->get_param( 'reason' ) ?? '') ), 'rejected' ) ),
            'permission_callback' => [$this, 'rest_permission_review'],
        ] );
        register_rest_route( $ns, '/courses/(?P<course_id>\\d+)/instructors', [[
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get_course_instructors'],
            'permission_callback' => '__return_true',
        ], [
            'methods'             => \WP_REST_Server::EDITABLE,
            'callback'            => [$this, 'rest_set_course_instructors'],
            'permission_callback' => [$this, 'rest_can_assign_instructors'],
        ]] );
        register_rest_route( $ns, '/my-instructor-profile', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => fn() => rest_ensure_response( self::get_profile( get_current_user_id() ) ),
            'permission_callback' => 'is_user_logged_in',
        ] );
        register_rest_route( $ns, '/my-instructor-stats', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => fn() => rest_ensure_response( self::get_dashboard_stats( get_current_user_id() ) ),
            'permission_callback' => 'is_user_logged_in',
        ] );
    }

    public function rest_own_or_admin( $req ) {
        if ( current_user_can( 'learnkit_approve_instructors' ) ) {
            return true;
        }
        return get_current_user_id() === \LearnKit\Core\Access::url_id( $req, 'user_id' );
    }

    /**
     * Approve / reject routes: administrators and LMS managers only.
     *
     * @return true|\WP_Error
     */
    public function rest_permission_review() {
        return ( self::can_review_applications() ? true : new \WP_Error('rest_forbidden', __( 'Sorry, you are not allowed to review instructor applications.', 'learnkit' ), [
            'status' => rest_authorization_required_code(),
        ]) );
    }

    /**
     * REST body for an approve / reject result.
     *
     * @param true|\WP_Error $result Result of approve() or reject().
     * @param string         $key    'approved' or 'rejected'.
     * @return array|\WP_Error
     */
    private static function rest_review_result( $result, $key ) {
        return ( is_wp_error( $result ) ? $result : [
            $key => true,
        ] );
    }

    public function rest_list( $req ) {
        $result = self::list( $req->get_params() );
        // Never the raw WP_User objects (password hash, activation key, capabilities): the public
        // fields plus what an approver needs to review an application.
        $result['items'] = array_map( static function ( $user ) {
            return self::public_user_fields( $user ) + [
                'email'      => $user->user_email,
                'status'     => (string) get_user_meta( $user->ID, '_learnkit_instructor_status', true ),
                'applied_at' => (string) get_user_meta( $user->ID, '_learnkit_instructor_applied_at', true ),
            ];
        }, array_filter( (array) $result['items'], static fn( $u ) => $u instanceof \WP_User ) );
        $result['items'] = array_values( $result['items'] );
        return rest_ensure_response( $result );
    }

    public function rest_get( $req ) {
        $user_id = \LearnKit\Core\Access::url_id( $req, 'user_id' );
        $user = get_userdata( $user_id );
        // Only approved instructors have a public profile (themselves and LMS managers excepted).
        if ( !$user || !self::can_view_profile( $user ) ) {
            return new \WP_Error('not_found', __( 'Instructor not found.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        $profile = self::get_profile( $user_id );
        return rest_ensure_response( array_merge( self::public_user_fields( $user ), [
            'course_count' => count( array_filter( self::get_instructor_courses( $user_id ), static fn( $cid ) => \LearnKit\Core\Access::can_list_course( (int) $cid ) ) ),
            'bio'          => $profile['bio'],
            'expertise'    => $profile['expertise'],
            'website'      => $profile['website'],
            'social'       => $profile['social'],
        ] ) );
    }

    public function rest_update_profile( $req ) {
        self::update_profile( \LearnKit\Core\Access::url_id( $req, 'user_id' ), \LearnKit\Core\Access::body( $req ) );
        return rest_ensure_response( self::get_profile( \LearnKit\Core\Access::url_id( $req, 'user_id' ) ) );
    }

    public function rest_get_course_instructors( $req ) {
        $course_id = \LearnKit\Core\Access::url_id( $req, 'course_id' );
        // Not read_post: for a published course it maps to the plain `read` capability, which let every
        // logged-in user past the course password.
        if ( !\LearnKit\Core\Access::can_read_course_public( $course_id ) ) {
            return new \WP_Error('not_found', __( 'Course not found.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        return rest_ensure_response( self::get_public_course_instructors( $course_id ) );
    }

    /**
     * Permission: the current user may manage THIS course (see can_manage_course()).
     *
     * @param \WP_REST_Request $req
     * @return true|\WP_Error
     */
    public function rest_can_manage_course( $req ) {
        if ( !is_user_logged_in() ) {
            return new \WP_Error('rest_forbidden', __( 'You must be logged in.', 'learnkit' ), [
                'status' => 401,
            ]);
        }
        if ( 'learnkit_course' !== get_post_type( (int) $req['course_id'] ) ) {
            return new \WP_Error('not_found', __( 'Course not found.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        if ( !self::can_manage_course( (int) $req['course_id'] ) ) {
            return new \WP_Error('rest_forbidden', __( 'You cannot edit this course.', 'learnkit' ), [
                'status' => 403,
            ]);
        }
        return true;
    }

    /**
     * Permission: change who co-teaches a course — its author or an LMS manager.
     *
     * @param \WP_REST_Request $req
     * @return true|\WP_Error
     */
    public function rest_can_assign_instructors( $req ) {
        if ( !is_user_logged_in() ) {
            return \LearnKit\Core\Access::deny( __( 'You must be logged in.', 'learnkit' ) );
        }
        if ( 'learnkit_course' !== get_post_type( \LearnKit\Core\Access::url_id( $req, 'course_id' ) ) ) {
            return \LearnKit\Core\Access::not_found( __( 'Course not found.', 'learnkit' ) );
        }
        return \LearnKit\Core\Access::check( self::can_assign_instructors( \LearnKit\Core\Access::url_id( $req, 'course_id' ) ), __( 'You cannot change this course\'s instructors.', 'learnkit' ) );
    }

    /**
     * The course author (with the instructor capability) or an LMS manager.
     *
     * @param int $course_id Course ID.
     */
    public static function can_assign_instructors( $course_id ) : bool {
        $course_id = absint( $course_id );
        if ( 'learnkit_course' !== get_post_type( $course_id ) ) {
            return false;
        }
        if ( \LearnKit\Core\Access::is_lms_manager() ) {
            return true;
        }
        return current_user_can( 'learnkit_edit_own_courses' ) && (int) get_post_field( 'post_author', $course_id ) === get_current_user_id();
    }

    /**
     * Instructor rows a save may write: only users who can teach (learnkit_edit_own_courses), and
     * revenue shares only from an LMS manager — anyone else keeps each user's stored share (0 for new rows).
     *
     * @param int   $course_id Course ID.
     * @param array $rows      Submitted rows.
     * @return array
     */
    public static function allowed_instructor_rows( $course_id, array $rows ) : array {
        global $wpdb;
        $stored = [];
        if ( !\LearnKit\Core\Access::is_lms_manager() ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- table/identifier from $wpdb->prefix; dynamic values are prepared; the stored shares are read live.
            foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT user_id, revenue_share FROM {$wpdb->prefix}learnkit_course_instructors WHERE course_id = %d", absint( $course_id ) ) ) as $r ) {
                $stored[(int) $r->user_id] = (float) $r->revenue_share;
            }
        }
        $out = [];
        foreach ( $rows as $row ) {
            $uid = ( is_array( $row ) ? absint( $row['user_id'] ?? 0 ) : 0 );
            if ( !$uid || !get_userdata( $uid ) || !user_can( $uid, 'learnkit_edit_own_courses' ) ) {
                continue;
            }
            $row['user_id'] = $uid;
            if ( !\LearnKit\Core\Access::is_lms_manager() ) {
                $row['revenue_share'] = $stored[$uid] ?? 0;
            }
            $out[] = $row;
        }
        return $out;
    }

    public function rest_set_course_instructors( $req ) {
        $instructors = self::allowed_instructor_rows( \LearnKit\Core\Access::url_id( $req, 'course_id' ), (array) ($req->get_param( 'instructors' ) ?? []) );
        self::set_course_instructors( \LearnKit\Core\Access::url_id( $req, 'course_id' ), $instructors );
        return rest_ensure_response( self::get_public_course_instructors( \LearnKit\Core\Access::url_id( $req, 'course_id' ) ) );
    }

}
