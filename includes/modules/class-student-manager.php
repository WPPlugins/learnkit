<?php

/**
 * Student Manager — admin-side student list, profile view, manual enrollment,
 * progress reset, and CSV export/import.
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class StudentManager {
    // -----------------------------------------------------------------------
    // Hook Registration
    // -----------------------------------------------------------------------
    public function register_hooks( \LearnKit\Core\Loader $loader ) {
        $loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
        // CSV export / import (admin-post) — Import / Export is paid; removed from the free edition.
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        // Status / delete AJAX
        $loader->add_action( 'wp_ajax_learnkit_student_status', $this, 'ajax_set_status' );
        $loader->add_action( 'wp_ajax_learnkit_student_delete', $this, 'ajax_delete' );
        $loader->add_action( 'wp_ajax_learnkit_student_enrollments', $this, 'ajax_enrollments' );
        // Issue a certificate from the student list — Certificates is paid.
        if ( function_exists( 'learnkit_fs' ) ) {
        }
    }

    /** Return courses the student is enrolled in (used by Assign Certificate dialog). */
    public function ajax_enrollments() : void {
        check_ajax_referer( 'learnkit_student_action', 'nonce' );
        $this->authorize();
        $user_id = absint( $_POST['user_id'] ?? 0 );
        if ( !$user_id ) {
            wp_send_json_error( [
                'message' => __( 'Invalid user.', 'learnkit' ),
            ] );
        }
        $rows = \LearnKit\Modules\Enrollment::get_user_enrollments( $user_id );
        $out = [];
        foreach ( $rows as $e ) {
            $cid = (int) $e->course_id;
            // Instructors see this student's enrollments in their own courses only.
            if ( !self::is_lms_manager() && !InstructorManager::can_manage_course( $cid ) ) {
                continue;
            }
            $progress = ( class_exists( '\\LearnKit\\Modules\\ProgressTracker' ) ? (float) \LearnKit\Modules\ProgressTracker::get_course_progress( $user_id, $cid ) : 0 );
            $completed = !empty( $e->completed_at ) || $progress >= 100;
            $out[] = [
                'course_id' => $cid,
                'title'     => ( $e->course_title ?: get_the_title( $cid ) ),
                'progress'  => round( $progress, 1 ),
                'completed' => $completed,
            ];
        }
        wp_send_json_success( [
            'courses' => $out,
        ] );
    }

    const STATUS_META = '_learnkit_student_status';

    /** @return string  active|suspended|terminated */
    public static function get_status( int $user_id ) : string {
        $s = (string) get_user_meta( $user_id, self::STATUS_META, true );
        return ( in_array( $s, ['suspended', 'terminated'], true ) ? $s : 'active' );
    }

    private function authorize() : void {
        check_ajax_referer( 'learnkit_student_action', 'nonce' );
        if ( !current_user_can( 'manage_options' ) && !current_user_can( 'learnkit_manage_students' ) && !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ], 403 );
        }
    }

    /** Whether the current user manages every student (administrator or LMS manager). */
    private static function is_lms_manager() : bool {
        return current_user_can( 'manage_options' ) || current_user_can( 'learnkit_manage_lms' );
    }

    public function ajax_set_status() : void {
        check_ajax_referer( 'learnkit_student_action', 'nonce' );
        $this->authorize();
        $user_id = absint( $_POST['user_id'] ?? 0 );
        $status = sanitize_key( $_POST['status'] ?? '' );
        if ( !$user_id || !get_userdata( $user_id ) ) {
            wp_send_json_error( [
                'message' => __( 'Invalid user.', 'learnkit' ),
            ] );
        }
        // The account status (and terminate, which ends every enrollment) is site-wide:
        // LMS managers only, and an administrator account only by an administrator.
        if ( !self::is_lms_manager() || user_can( $user_id, 'manage_options' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ], 403 );
        }
        if ( !in_array( $status, ['active', 'suspended', 'terminated'], true ) ) {
            wp_send_json_error( [
                'message' => __( 'Invalid status.', 'learnkit' ),
            ] );
        }
        update_user_meta( $user_id, self::STATUS_META, $status );
        // On terminate, mark all active enrollments as terminated so course access is removed.
        if ( 'terminated' === $status ) {
            global $wpdb;
            $wpdb->update(
                $wpdb->prefix . 'learnkit_enrollments',
                [
                    'status' => 'terminated',
                ],
                [
                    'user_id' => $user_id,
                    'status'  => 'active',
                ],
                ['%s'],
                ['%d', '%s']
            );
        }
        do_action( 'learnkit_student_status_changed', $user_id, $status );
        /* translators: %s: new status */
        $message = sprintf( __( 'Student status updated to %s.', 'learnkit' ), $status );
        wp_send_json_success( [
            'message' => $message,
            'status'  => $status,
        ] );
    }

    public function ajax_delete() : void {
        check_ajax_referer( 'learnkit_student_action', 'nonce' );
        $this->authorize();
        // Hard delete is admin-only — never delegate to instructors.
        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Only administrators can delete users.', 'learnkit' ),
            ], 403 );
        }
        $user_id = absint( $_POST['user_id'] ?? 0 );
        if ( !$user_id || !get_userdata( $user_id ) ) {
            wp_send_json_error( [
                'message' => __( 'Invalid user.', 'learnkit' ),
            ] );
        }
        if ( $user_id === get_current_user_id() ) {
            wp_send_json_error( [
                'message' => __( 'You cannot delete your own account from here.', 'learnkit' ),
            ] );
        }
        global $wpdb;
        $wpdb->delete( $wpdb->prefix . 'learnkit_enrollments', [
            'user_id' => $user_id,
        ], ['%d'] );
        $ok = wp_delete_user( $user_id );
        if ( !$ok ) {
            wp_send_json_error( [
                'message' => __( 'Could not delete the user.', 'learnkit' ),
            ] );
        }
        do_action( 'learnkit_student_deleted', $user_id );
        wp_send_json_success( [
            'message' => __( 'Student deleted.', 'learnkit' ),
        ] );
    }

    // -----------------------------------------------------------------------
    // Query Helpers (static)
    // -----------------------------------------------------------------------
    /**
     * Get paginated list of students with enrollment stats.
     *
     * @param array $args {
     *   @type string $search
     *   @type int    $paged
     *   @type int    $per_page
     *   @type string $orderby   display_name|user_email|enrolled|date
     *   @type string $order     ASC|DESC
     * }
     * @return array { students: array, total: int }
     */
    public static function get_students( $args = [] ) {
        global $wpdb;
        $args = wp_parse_args( $args, [
            'search'           => '',
            'paged'            => 1,
            'per_page'         => 20,
            'orderby'          => 'registered',
            'order'            => 'DESC',
            'status'           => '',
            'course_id'        => 0,
            'enrollment_state' => '',
            'date_from'        => '',
            'date_to'          => '',
        ] );
        $search = sanitize_text_field( $args['search'] );
        $offset = (max( 1, (int) $args['paged'] ) - 1) * (int) $args['per_page'];
        $per_page = (int) $args['per_page'];
        // Include any user who:
        //   - has an enrollment row, OR
        //   - carries the learnkit_student role (via wp_capabilities meta), OR
        //   - was created via manual-enrollment (stable _learnkit_is_student marker)
        // All three branches share the same WHERE so the count badge and the
        // list rows always agree.
        $status_filter = sanitize_key( $args['status'] );
        $course_id = (int) $args['course_id'];
        $enroll_state = sanitize_key( $args['enrollment_state'] );
        $date_from = \LearnKit\Core\Sql::ymd( (string) $args['date_from'] );
        $date_to = \LearnKit\Core\Sql::ymd( (string) $args['date_to'] );
        $is_flagged = in_array( $status_filter, ['suspended', 'terminated'], true );
        $like = '%' . $wpdb->esc_like( (string) $search ) . '%';
        // A student is any user who has an enrollment row, carries the
        // learnkit_student role, or was created by manual enrollment
        // (_learnkit_is_student marker). The list and the count share the same
        // static WHERE; each optional filter is switched off by a 0 flag or ''.
        $values = [
            $wpdb->prefix . 'capabilities',
            '%' . $wpdb->esc_like( 'learnkit_student' ) . '%',
            '_learnkit_is_student',
            '1',
            ( $search ? 1 : 0 ),
            $like,
            $like,
            ( $is_flagged ? 1 : 0 ),
            self::STATUS_META,
            (string) $status_filter,
            ( 'active' === $status_filter ? 1 : 0 ),
            self::STATUS_META,
            'suspended',
            'terminated',
            (int) $course_id,
            (int) $course_id,
            ( 'enrolled' === $enroll_state ? 1 : 0 ),
            ( 'completed' === $enroll_state ? 1 : 0 ),
            ( 'none' === $enroll_state ? 1 : 0 ),
            // Date bounds are always valid DATETIME literals (MySQL 8 strict mode rejects ' 00:00:00').
            ( '' !== $date_from ? 1 : 0 ),
            \LearnKit\Core\Sql::day_start( $date_from ),
            ( '' !== $date_to ? 1 : 0 ),
            \LearnKit\Core\Sql::day_end( $date_to ),
        ];
        $rows = array_merge( $values, [$per_page, $offset] );
        // ORDER BY: one literal query per column and direction of this fixed map.
        $order_col = [
            'display_name' => 'display_name',
            'user_email'   => 'user_email',
            'registered'   => 'user_registered',
            'enrolled'     => 'enrollment_count',
        ][$args['orderby']] ?? 'user_registered';
        $order_dir = ( 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC' );
        $order_key = $order_col . ' ' . $order_dir;
        if ( 'display_name ASC' === $order_key ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin student list, read live.
            $students = $wpdb->get_results( $wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered, COUNT(DISTINCT e.course_id) AS enrollment_count, COUNT(DISTINCT CASE WHEN e.completed_at IS NOT NULL THEN e.course_id END) AS completed_count FROM {$wpdb->users} u LEFT JOIN {$wpdb->prefix}learnkit_enrollments e ON e.user_id = u.ID AND e.status = 'active' WHERE ( u.ID IN ( SELECT DISTINCT user_id FROM {$wpdb->prefix}learnkit_enrollments ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value IN ( %s, %s ) ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE status = 'active' ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE completed_at IS NOT NULL ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments ) ) AND ( %d = 0 OR u.user_registered >= %s ) AND ( %d = 0 OR u.user_registered <= %s ) GROUP BY u.ID ORDER BY display_name ASC LIMIT %d OFFSET %d",
                $rows[0],
                $rows[1],
                $rows[2],
                $rows[3],
                $rows[4],
                $rows[5],
                $rows[6],
                $rows[7],
                $rows[8],
                $rows[9],
                $rows[10],
                $rows[11],
                $rows[12],
                $rows[13],
                $rows[14],
                $rows[15],
                $rows[16],
                $rows[17],
                $rows[18],
                $rows[19],
                $rows[20],
                $rows[21],
                $rows[22],
                $rows[23],
                $rows[24]
            ) );
        } elseif ( 'display_name DESC' === $order_key ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin student list, read live.
            $students = $wpdb->get_results( $wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered, COUNT(DISTINCT e.course_id) AS enrollment_count, COUNT(DISTINCT CASE WHEN e.completed_at IS NOT NULL THEN e.course_id END) AS completed_count FROM {$wpdb->users} u LEFT JOIN {$wpdb->prefix}learnkit_enrollments e ON e.user_id = u.ID AND e.status = 'active' WHERE ( u.ID IN ( SELECT DISTINCT user_id FROM {$wpdb->prefix}learnkit_enrollments ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value IN ( %s, %s ) ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE status = 'active' ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE completed_at IS NOT NULL ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments ) ) AND ( %d = 0 OR u.user_registered >= %s ) AND ( %d = 0 OR u.user_registered <= %s ) GROUP BY u.ID ORDER BY display_name DESC LIMIT %d OFFSET %d",
                $rows[0],
                $rows[1],
                $rows[2],
                $rows[3],
                $rows[4],
                $rows[5],
                $rows[6],
                $rows[7],
                $rows[8],
                $rows[9],
                $rows[10],
                $rows[11],
                $rows[12],
                $rows[13],
                $rows[14],
                $rows[15],
                $rows[16],
                $rows[17],
                $rows[18],
                $rows[19],
                $rows[20],
                $rows[21],
                $rows[22],
                $rows[23],
                $rows[24]
            ) );
        } elseif ( 'user_email ASC' === $order_key ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin student list, read live.
            $students = $wpdb->get_results( $wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered, COUNT(DISTINCT e.course_id) AS enrollment_count, COUNT(DISTINCT CASE WHEN e.completed_at IS NOT NULL THEN e.course_id END) AS completed_count FROM {$wpdb->users} u LEFT JOIN {$wpdb->prefix}learnkit_enrollments e ON e.user_id = u.ID AND e.status = 'active' WHERE ( u.ID IN ( SELECT DISTINCT user_id FROM {$wpdb->prefix}learnkit_enrollments ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value IN ( %s, %s ) ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE status = 'active' ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE completed_at IS NOT NULL ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments ) ) AND ( %d = 0 OR u.user_registered >= %s ) AND ( %d = 0 OR u.user_registered <= %s ) GROUP BY u.ID ORDER BY user_email ASC LIMIT %d OFFSET %d",
                $rows[0],
                $rows[1],
                $rows[2],
                $rows[3],
                $rows[4],
                $rows[5],
                $rows[6],
                $rows[7],
                $rows[8],
                $rows[9],
                $rows[10],
                $rows[11],
                $rows[12],
                $rows[13],
                $rows[14],
                $rows[15],
                $rows[16],
                $rows[17],
                $rows[18],
                $rows[19],
                $rows[20],
                $rows[21],
                $rows[22],
                $rows[23],
                $rows[24]
            ) );
        } elseif ( 'user_email DESC' === $order_key ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin student list, read live.
            $students = $wpdb->get_results( $wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered, COUNT(DISTINCT e.course_id) AS enrollment_count, COUNT(DISTINCT CASE WHEN e.completed_at IS NOT NULL THEN e.course_id END) AS completed_count FROM {$wpdb->users} u LEFT JOIN {$wpdb->prefix}learnkit_enrollments e ON e.user_id = u.ID AND e.status = 'active' WHERE ( u.ID IN ( SELECT DISTINCT user_id FROM {$wpdb->prefix}learnkit_enrollments ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value IN ( %s, %s ) ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE status = 'active' ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE completed_at IS NOT NULL ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments ) ) AND ( %d = 0 OR u.user_registered >= %s ) AND ( %d = 0 OR u.user_registered <= %s ) GROUP BY u.ID ORDER BY user_email DESC LIMIT %d OFFSET %d",
                $rows[0],
                $rows[1],
                $rows[2],
                $rows[3],
                $rows[4],
                $rows[5],
                $rows[6],
                $rows[7],
                $rows[8],
                $rows[9],
                $rows[10],
                $rows[11],
                $rows[12],
                $rows[13],
                $rows[14],
                $rows[15],
                $rows[16],
                $rows[17],
                $rows[18],
                $rows[19],
                $rows[20],
                $rows[21],
                $rows[22],
                $rows[23],
                $rows[24]
            ) );
        } elseif ( 'enrollment_count ASC' === $order_key ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin student list, read live.
            $students = $wpdb->get_results( $wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered, COUNT(DISTINCT e.course_id) AS enrollment_count, COUNT(DISTINCT CASE WHEN e.completed_at IS NOT NULL THEN e.course_id END) AS completed_count FROM {$wpdb->users} u LEFT JOIN {$wpdb->prefix}learnkit_enrollments e ON e.user_id = u.ID AND e.status = 'active' WHERE ( u.ID IN ( SELECT DISTINCT user_id FROM {$wpdb->prefix}learnkit_enrollments ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value IN ( %s, %s ) ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE status = 'active' ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE completed_at IS NOT NULL ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments ) ) AND ( %d = 0 OR u.user_registered >= %s ) AND ( %d = 0 OR u.user_registered <= %s ) GROUP BY u.ID ORDER BY enrollment_count ASC LIMIT %d OFFSET %d",
                $rows[0],
                $rows[1],
                $rows[2],
                $rows[3],
                $rows[4],
                $rows[5],
                $rows[6],
                $rows[7],
                $rows[8],
                $rows[9],
                $rows[10],
                $rows[11],
                $rows[12],
                $rows[13],
                $rows[14],
                $rows[15],
                $rows[16],
                $rows[17],
                $rows[18],
                $rows[19],
                $rows[20],
                $rows[21],
                $rows[22],
                $rows[23],
                $rows[24]
            ) );
        } elseif ( 'enrollment_count DESC' === $order_key ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin student list, read live.
            $students = $wpdb->get_results( $wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered, COUNT(DISTINCT e.course_id) AS enrollment_count, COUNT(DISTINCT CASE WHEN e.completed_at IS NOT NULL THEN e.course_id END) AS completed_count FROM {$wpdb->users} u LEFT JOIN {$wpdb->prefix}learnkit_enrollments e ON e.user_id = u.ID AND e.status = 'active' WHERE ( u.ID IN ( SELECT DISTINCT user_id FROM {$wpdb->prefix}learnkit_enrollments ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value IN ( %s, %s ) ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE status = 'active' ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE completed_at IS NOT NULL ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments ) ) AND ( %d = 0 OR u.user_registered >= %s ) AND ( %d = 0 OR u.user_registered <= %s ) GROUP BY u.ID ORDER BY enrollment_count DESC LIMIT %d OFFSET %d",
                $rows[0],
                $rows[1],
                $rows[2],
                $rows[3],
                $rows[4],
                $rows[5],
                $rows[6],
                $rows[7],
                $rows[8],
                $rows[9],
                $rows[10],
                $rows[11],
                $rows[12],
                $rows[13],
                $rows[14],
                $rows[15],
                $rows[16],
                $rows[17],
                $rows[18],
                $rows[19],
                $rows[20],
                $rows[21],
                $rows[22],
                $rows[23],
                $rows[24]
            ) );
        } elseif ( 'user_registered ASC' === $order_key ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin student list, read live.
            $students = $wpdb->get_results( $wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered, COUNT(DISTINCT e.course_id) AS enrollment_count, COUNT(DISTINCT CASE WHEN e.completed_at IS NOT NULL THEN e.course_id END) AS completed_count FROM {$wpdb->users} u LEFT JOIN {$wpdb->prefix}learnkit_enrollments e ON e.user_id = u.ID AND e.status = 'active' WHERE ( u.ID IN ( SELECT DISTINCT user_id FROM {$wpdb->prefix}learnkit_enrollments ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value IN ( %s, %s ) ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE status = 'active' ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE completed_at IS NOT NULL ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments ) ) AND ( %d = 0 OR u.user_registered >= %s ) AND ( %d = 0 OR u.user_registered <= %s ) GROUP BY u.ID ORDER BY user_registered ASC LIMIT %d OFFSET %d",
                $rows[0],
                $rows[1],
                $rows[2],
                $rows[3],
                $rows[4],
                $rows[5],
                $rows[6],
                $rows[7],
                $rows[8],
                $rows[9],
                $rows[10],
                $rows[11],
                $rows[12],
                $rows[13],
                $rows[14],
                $rows[15],
                $rows[16],
                $rows[17],
                $rows[18],
                $rows[19],
                $rows[20],
                $rows[21],
                $rows[22],
                $rows[23],
                $rows[24]
            ) );
        } else {
            $students = $wpdb->get_results( $wpdb->prepare(
                "SELECT u.ID, u.display_name, u.user_email, u.user_registered, COUNT(DISTINCT e.course_id) AS enrollment_count, COUNT(DISTINCT CASE WHEN e.completed_at IS NOT NULL THEN e.course_id END) AS completed_count FROM {$wpdb->users} u LEFT JOIN {$wpdb->prefix}learnkit_enrollments e ON e.user_id = u.ID AND e.status = 'active' WHERE ( u.ID IN ( SELECT DISTINCT user_id FROM {$wpdb->prefix}learnkit_enrollments ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value IN ( %s, %s ) ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE status = 'active' ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE completed_at IS NOT NULL ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments ) ) AND ( %d = 0 OR u.user_registered >= %s ) AND ( %d = 0 OR u.user_registered <= %s ) GROUP BY u.ID ORDER BY user_registered DESC LIMIT %d OFFSET %d",
                $rows[0],
                $rows[1],
                $rows[2],
                $rows[3],
                $rows[4],
                $rows[5],
                $rows[6],
                $rows[7],
                $rows[8],
                $rows[9],
                $rows[10],
                $rows[11],
                $rows[12],
                $rows[13],
                $rows[14],
                $rows[15],
                $rows[16],
                $rows[17],
                $rows[18],
                $rows[19],
                $rows[20],
                $rows[21],
                $rows[22],
                $rows[23],
                $rows[24]
            ) );
            // user_registered DESC.
        }
        $total = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT u.ID) FROM {$wpdb->users} u WHERE ( u.ID IN ( SELECT DISTINCT user_id FROM {$wpdb->prefix}learnkit_enrollments ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s ) OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value IN ( %s, %s ) ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE status = 'active' ) ) AND ( %d = 0 OR u.ID IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments WHERE completed_at IS NOT NULL ) ) AND ( %d = 0 OR u.ID NOT IN ( SELECT user_id FROM {$wpdb->prefix}learnkit_enrollments ) ) AND ( %d = 0 OR u.user_registered >= %s ) AND ( %d = 0 OR u.user_registered <= %s )",
            $values[0],
            $values[1],
            $values[2],
            $values[3],
            $values[4],
            $values[5],
            $values[6],
            $values[7],
            $values[8],
            $values[9],
            $values[10],
            $values[11],
            $values[12],
            $values[13],
            $values[14],
            $values[15],
            $values[16],
            $values[17],
            $values[18],
            $values[19],
            $values[20],
            $values[21],
            $values[22]
        ) );
        return compact( 'students', 'total' );
    }

    /**
     * Get full profile data for one student.
     */
    public static function get_student_profile( $user_id ) {
        global $wpdb;
        $user = get_userdata( absint( $user_id ) );
        if ( !$user ) {
            return null;
        }
        $enrollments = \LearnKit\Modules\Enrollment::get_user_enrollments( $user_id );
        $progress = [];
        foreach ( $enrollments as $e ) {
            $progress[$e->course_id] = \LearnKit\Modules\ProgressTracker::get_course_progress( $user_id, $e->course_id );
        }
        // Profile detail fields the student entered at registration. All stored
        // as learnkit_{key} meta (see AuthPages). Only non-empty values are
        // returned. Socials carry is_url=true so the view links them.
        $field_defs = [
            'gender'        => [
                'label'  => __( 'Gender', 'learnkit' ),
                'is_url' => false,
            ],
            'date_of_birth' => [
                'label'  => __( 'Date of Birth', 'learnkit' ),
                'is_url' => false,
            ],
            'qualification' => [
                'label'  => __( 'Qualification', 'learnkit' ),
                'is_url' => false,
            ],
            'country'       => [
                'label'  => __( 'Country', 'learnkit' ),
                'is_url' => false,
            ],
            'city'          => [
                'label'  => __( 'City', 'learnkit' ),
                'is_url' => false,
            ],
            'expertise'     => [
                'label'  => __( 'Areas of Expertise', 'learnkit' ),
                'is_url' => false,
            ],
            'facebook'      => [
                'label'  => __( 'Facebook', 'learnkit' ),
                'is_url' => true,
            ],
            'twitter'       => [
                'label'  => __( 'Twitter / X', 'learnkit' ),
                'is_url' => true,
            ],
            'linkedin'      => [
                'label'  => __( 'LinkedIn', 'learnkit' ),
                'is_url' => true,
            ],
            'website'       => [
                'label'  => __( 'Website', 'learnkit' ),
                'is_url' => true,
            ],
        ];
        $fields = [];
        foreach ( $field_defs as $key => $def ) {
            $value = (string) get_user_meta( $user->ID, 'learnkit_' . $key, true );
            if ( '' === trim( $value ) ) {
                continue;
            }
            if ( 'gender' === $key ) {
                $value = ucfirst( $value );
            }
            $fields[] = [
                'key'    => $key,
                'label'  => $def['label'],
                'value'  => $value,
                'is_url' => $def['is_url'],
            ];
        }
        return [
            'user'        => [
                'id'         => $user->ID,
                'name'       => $user->display_name,
                'email'      => $user->user_email,
                'registered' => $user->user_registered,
                'avatar'     => get_avatar_url( $user->ID, [
                    'size' => 80,
                ] ),
                'bio'        => get_user_meta( $user->ID, 'learnkit_bio', true ),
                'phone'      => learnkit_get_user_phone( $user->ID ),
            ],
            'fields'      => $fields,
            'enrollments' => $enrollments,
            'progress'    => $progress,
        ];
    }

    // -----------------------------------------------------------------------
    // REST Routes
    // -----------------------------------------------------------------------
    public function register_rest_routes() {
        // List students
        register_rest_route( 'learnkit/v1', '/students', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_list_students'],
            'permission_callback' => [$this, 'permission_manage_lms'],
            'args'                => [
                'search'   => [
                    'type'    => 'string',
                    'default' => '',
                ],
                'page'     => [
                    'type'    => 'integer',
                    'default' => 1,
                    'minimum' => 1,
                ],
                'per_page' => [
                    'type'    => 'integer',
                    'default' => 20,
                    'minimum' => 1,
                    'maximum' => 100,
                ],
            ],
        ] );
        // Get single student profile
        register_rest_route( 'learnkit/v1', '/students/(?P<user_id>\\d+)', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get_student'],
            'permission_callback' => [$this, 'permission_manage_lms'],
        ] );
        // Reset student progress
        register_rest_route( 'learnkit/v1', '/students/(?P<user_id>\\d+)/progress/(?P<course_id>\\d+)', [
            'methods'             => \WP_REST_Server::DELETABLE,
            'callback'            => [$this, 'rest_reset_progress'],
            'permission_callback' => [$this, 'permission_manage_lms'],
        ] );
    }

    public function rest_list_students( \WP_REST_Request $request ) {
        $result = self::get_students( [
            'search'   => $request->get_param( 'search' ),
            'paged'    => $request->get_param( 'page' ),
            'per_page' => $request->get_param( 'per_page' ),
        ] );
        $response = rest_ensure_response( $result['students'] );
        $response->header( 'X-WP-Total', $result['total'] );
        return $response;
    }

    public function rest_get_student( \WP_REST_Request $request ) {
        $profile = self::get_student_profile( \LearnKit\Core\Access::url_id( $request, 'user_id' ) );
        if ( !$profile ) {
            return new \WP_Error('not_found', __( 'Student not found.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        return rest_ensure_response( $profile );
    }

    public function rest_reset_progress( \WP_REST_Request $request ) {
        $user_id = \LearnKit\Core\Access::url_id( $request, 'user_id' );
        $course_id = \LearnKit\Core\Access::url_id( $request, 'course_id' );
        \LearnKit\Modules\ProgressTracker::reset_progress( $user_id, $course_id );
        return rest_ensure_response( [
            'success' => true,
        ] );
    }

    public function permission_manage_lms() {
        return current_user_can( 'learnkit_manage_lms' ) || current_user_can( 'manage_options' );
    }

}
