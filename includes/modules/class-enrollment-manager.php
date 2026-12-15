<?php

/**
 * Enrollment Manager — admin-side service for the Enrollment Management screen.
 *
 * Wraps optimised SQL against `wp_learnkit_enrollments` (joined to users + posts)
 * for the list table, plus AJAX endpoints for view / edit / suspend / remove.
 *
 * Status values used by this module:
 *   - active     — full access (existing behaviour)
 *   - suspended  — row preserved, course access blocked (\LearnKit\Modules\Enrollment::is_enrolled
 *                  only returns true for 'active', so suspending immediately revokes access
 *                  without deleting the row or progress data)
 *   - inactive   — "removed/unenrolled" (existing \LearnKit\Modules\Enrollment::unenroll() behaviour;
 *                  preserves the row for audit + progress integrity)
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

use LearnKit\Data\Databases\EnrollmentDB;
use LearnKit\Data\Databases\ProgressDB;
use LearnKit\Data\Filters\EnrollmentFilter;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class EnrollmentManager {
    const NONCE = 'learnkit_enrollments_nonce';

    public function register_hooks( \LearnKit\Core\Loader $loader ) {
        $loader->add_action( 'wp_ajax_learnkit_enrollment_view', $this, 'ajax_view' );
        $loader->add_action( 'wp_ajax_learnkit_enrollment_update', $this, 'ajax_update' );
        $loader->add_action( 'wp_ajax_learnkit_enrollment_suspend', $this, 'ajax_suspend' );
        $loader->add_action( 'wp_ajax_learnkit_enrollment_reactivate', $this, 'ajax_reactivate' );
        $loader->add_action( 'wp_ajax_learnkit_enrollment_remove', $this, 'ajax_remove' );
    }

    /* ─────────────────────────────────────────────────────────────────────
     * Capability gate — single source of truth for every entry point.
     * ───────────────────────────────────────────────────────────────────── */
    public static function current_user_can_manage() : bool {
        return current_user_can( 'learnkit_manage_enrollments' ) || current_user_can( 'learnkit_manage_lms' ) || current_user_can( 'manage_options' );
    }

    private function require_cap_or_die() : void {
        if ( !current_user_can( 'learnkit_manage_enrollments' ) && !current_user_can( 'learnkit_manage_lms' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions.', 'learnkit' ),
            ], 403 );
        }
    }

    /**
     * Instructors act only on enrollments in courses they manage; administrators
     * and LMS managers on every enrollment.
     *
     * @param int $enrollment_id
     */
    private static function require_course_access( $enrollment_id ) : void {
        if ( current_user_can( 'learnkit_manage_lms' ) || current_user_can( 'manage_options' ) ) {
            return;
        }
        $row = self::get_one( (int) $enrollment_id );
        if ( !$row || !InstructorManager::can_manage_course( (int) $row->course_id ) ) {
            wp_send_json_error( [
                'message' => __( 'Insufficient permissions.', 'learnkit' ),
            ], 403 );
        }
    }

    /* ─────────────────────────────────────────────────────────────────────
     * List query — paginated, filtered, search-enabled.
     *
     * Joins enrollments → users → posts in a single prepared statement.
     * Returns rows pre-shaped for the admin table partial to keep the view
     * thin and avoid per-row lookups.
     * ───────────────────────────────────────────────────────────────────── */
    /**
     * @param array $args {
     *   @type string $search    Free-text — matches user display_name / email / login + course title.
     *   @type int    $course_id Filter by course.
     *   @type string $status    Filter by enrollment status.
     *   @type int    $batch_id  Filter by batch.
     *   @type string $date_from Y-m-d, inclusive lower bound on enrolled_at.
     *   @type string $date_to   Y-m-d, inclusive upper bound on enrolled_at.
     *   @type int    $paged
     *   @type int    $per_page
     * }
     * @return array{ rows: array<int,object>, total: int }
     */
    // TODO: migrate to relation-loader when DB layer supports JOIN queries.
    // Kept raw intentionally — admin Enrollments list with dynamic WHERE
    // across 3 tables (enrollments + users + posts) and search across 5
    // columns. EnrollmentDB cannot express this without a relation-loader.
    public static function get_list( array $args = [] ) : array {
        global $wpdb;
        $defaults = [
            'search'    => '',
            'course_id' => 0,
            'status'    => '',
            'batch_id'  => 0,
            'date_from' => '',
            'date_to'   => '',
            'paged'     => 1,
            'per_page'  => 20,
        ];
        $args = wp_parse_args( $args, $defaults );
        $paged = max( 1, (int) $args['paged'] );
        $per_page = max( 1, min( 200, (int) $args['per_page'] ) );
        $offset = ($paged - 1) * $per_page;
        $course_id = (int) $args['course_id'];
        $status = ( in_array( $args['status'], [
            'active',
            'suspended',
            'inactive',
            'pending'
        ], true ) ? $args['status'] : '' );
        $batch_id = (int) $args['batch_id'];
        $date_from = \LearnKit\Core\Sql::ymd( (string) $args['date_from'] );
        $date_to = \LearnKit\Core\Sql::ymd( (string) $args['date_to'] );
        $search = (string) $args['search'];
        $like = '%' . $wpdb->esc_like( $search ) . '%';
        // Instructors see the enrollments of the courses they manage only; none when they manage none.
        $scope_ids = ( \LearnKit\Core\Access::is_lms_manager() ? null : \LearnKit\Core\Sql::ids( \LearnKit\Core\Access::managed_course_ids() ) );
        if ( [] === $scope_ids ) {
            return [
                'rows'  => [],
                'total' => 0,
            ];
        }
        // Optional filters are written as "( %d = 0 OR column = %d )": 0 or '' switches a filter off.
        // Date bounds are always valid DATETIME literals (MySQL 8 strict mode rejects ' 00:00:00').
        $values = [
            $course_id,
            $course_id,
            $status,
            $status,
            $batch_id,
            $batch_id,
            ( '' !== $date_from ? 1 : 0 ),
            \LearnKit\Core\Sql::day_start( $date_from ),
            ( '' !== $date_to ? 1 : 0 ),
            \LearnKit\Core\Sql::day_end( $date_to ),
            ( '' !== $search ? 1 : 0 ),
            $like,
            $like,
            $like,
            $like,
            ( preg_match( '/^[0-9]+$/', $search ) ? (int) $search : 0 )
        ];
        if ( null === $scope_ids ) {
            $total = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_enrollments e LEFT JOIN {$wpdb->users} u ON u.ID = e.user_id LEFT JOIN {$wpdb->posts} p ON p.ID = e.course_id WHERE ( %d = 0 OR e.course_id = %d ) AND ( %s = '' OR e.status = %s ) AND ( %d = 0 OR e.batch_id = %d ) AND ( %d = 0 OR e.enrolled_at >= %s ) AND ( %d = 0 OR e.enrolled_at <= %s ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s OR p.post_title LIKE %s OR e.id = %d )",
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
                $values[15]
            ) );
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT e.id, e.user_id, e.course_id, e.batch_id, e.status,\n\t\t\t\t\te.delivery_mode, e.branch_id,\n\t\t\t\t\te.enrolled_at, e.expires_at, e.completed_at,\n\t\t\t\t\tu.display_name, u.user_email, u.user_login, u.user_registered,\n\t\t\t\t\tp.post_title AS course_title, p.post_status AS course_status\n\t\t\t\tFROM {$wpdb->prefix}learnkit_enrollments e\n\t\t\t\tLEFT JOIN {$wpdb->users} u ON u.ID = e.user_id\n\t\t\t\tLEFT JOIN {$wpdb->posts} p ON p.ID = e.course_id\n\t\t\t\tWHERE ( %d = 0 OR e.course_id = %d ) AND ( %s = '' OR e.status = %s ) AND ( %d = 0 OR e.batch_id = %d ) AND ( %d = 0 OR e.enrolled_at >= %s ) AND ( %d = 0 OR e.enrolled_at <= %s ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s OR p.post_title LIKE %s OR e.id = %d )\n\t\t\t\tORDER BY e.enrolled_at DESC, e.id DESC\n\t\t\t\tLIMIT %d OFFSET %d",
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
                $per_page,
                $offset
            ) );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- staff list count, read live.
            $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_enrollments e LEFT JOIN {$wpdb->users} u ON u.ID = e.user_id LEFT JOIN {$wpdb->posts} p ON p.ID = e.course_id WHERE e.course_id IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") AND ( %d = 0 OR e.course_id = %d ) AND ( %s = '' OR e.status = %s ) AND ( %d = 0 OR e.batch_id = %d ) AND ( %d = 0 OR e.enrolled_at >= %s ) AND ( %d = 0 OR e.enrolled_at <= %s ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s OR p.post_title LIKE %s OR e.id = %d )", array_merge( $scope_ids, $values ) ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- staff list, read live.
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT e.id, e.user_id, e.course_id, e.batch_id, e.status, e.delivery_mode, e.branch_id, e.enrolled_at, e.expires_at, e.completed_at, u.display_name, u.user_email, u.user_login, u.user_registered, p.post_title AS course_title, p.post_status AS course_status FROM {$wpdb->prefix}learnkit_enrollments e LEFT JOIN {$wpdb->users} u ON u.ID = e.user_id LEFT JOIN {$wpdb->posts} p ON p.ID = e.course_id WHERE e.course_id IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") AND ( %d = 0 OR e.course_id = %d ) AND ( %s = '' OR e.status = %s ) AND ( %d = 0 OR e.batch_id = %d ) AND ( %d = 0 OR e.enrolled_at >= %s ) AND ( %d = 0 OR e.enrolled_at <= %s ) AND ( %d = 0 OR u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s OR p.post_title LIKE %s OR e.id = %d ) ORDER BY e.enrolled_at DESC, e.id DESC LIMIT %d OFFSET %d", array_merge( $scope_ids, $values, [$per_page, $offset] ) ) );
        }
        return [
            'rows'  => ( $rows ?: [] ),
            'total' => $total,
        ];
    }

    /**
     * Fetch a single enrollment row (with joined user + course details).
     *
     * TODO: migrate to relation-loader when DB layer supports JOIN queries.
     * Kept raw intentionally — admin view modal needs joined display_name,
     * user_email, course_title, course_status from wp_users + wp_posts.
     */
    public static function get_one( int $enrollment_id ) {
        global $wpdb;
        if ( $enrollment_id <= 0 ) {
            return null;
        }
        return $wpdb->get_row( $wpdb->prepare( "SELECT e.*, u.display_name, u.user_email, u.user_login, u.user_registered,\n\t\t\t\t\tp.post_title AS course_title, p.post_status AS course_status\n\t\t\t FROM {$wpdb->prefix}learnkit_enrollments e\n\t\t\t LEFT JOIN {$wpdb->users} u ON u.ID = e.user_id\n\t\t\t LEFT JOIN {$wpdb->posts} p ON p.ID = e.course_id\n\t\t\t WHERE e.id = %d\n\t\t\t LIMIT 1", $enrollment_id ) );
    }

    /**
     * Compute course progress for a user (lessons completed / total).
     *
     * Returns `[ percent, completed, total ]`. Progress data is preserved
     * across status transitions so the same numbers remain valid after a
     * suspend or remove — that's the audit-safe property the module relies on.
     */
    public static function get_progress( int $user_id, int $course_id ) : array {
        $total = 0;
        // TODO: could migrate to CurriculumDB::get_item_count()
        // but CurriculumBuilder includes non-lesson items
        // (quizzes, assignments) — semantics differ. Audit first.
        if ( class_exists( '\\LearnKit\\Modules\\CurriculumBuilder' ) ) {
            foreach ( \LearnKit\Modules\CurriculumBuilder::get_curriculum( $course_id ) as $section ) {
                $total += count( $section['items'] );
            }
        }
        $completed = ProgressDB::instance()->count_completed( $user_id, $course_id );
        $percent = ( $total > 0 ? (int) round( $completed / $total * 100 ) : 0 );
        return [$percent, $completed, $total];
    }

    /* ─────────────────────────────────────────────────────────────────────
     * Status mutation helpers — every public state change goes through one
     * of these so the cached `_learnkit_student_count` post-meta and the
     * fired action hooks stay consistent across the plugin.
     * ───────────────────────────────────────────────────────────────────── */
    private static function set_status( int $enrollment_id, string $new_status ) : bool {
        $row = self::get_one( $enrollment_id );
        if ( !$row ) {
            return false;
        }
        // 'inactive' kept for backward compat with
        // pre-v2.4 unenroll() rows. Canonical is 'cancelled'.
        $allowed = [EnrollmentFilter::STATUS_ACTIVE, EnrollmentFilter::STATUS_SUSPENDED, 'inactive'];
        if ( !in_array( $new_status, $allowed, true ) ) {
            return false;
        }
        $ok = EnrollmentDB::instance()->update_status( $enrollment_id, $new_status );
        if ( $ok ) {
            // Refresh the cached active-student count on the course post.
            update_post_meta( (int) $row->course_id, '_learnkit_student_count', \LearnKit\Modules\Enrollment::get_enrollment_count( (int) $row->course_id ) );
        }
        return $ok;
    }

    public static function suspend( int $enrollment_id ) : bool {
        $row = self::get_one( $enrollment_id );
        if ( !$row ) {
            return false;
        }
        $ok = self::set_status( $enrollment_id, 'suspended' );
        if ( $ok ) {
            do_action(
                'learnkit_enrollment_suspended',
                (int) $row->user_id,
                (int) $row->course_id,
                $enrollment_id
            );
        }
        return $ok;
    }

    public static function reactivate( int $enrollment_id ) : bool {
        $row = self::get_one( $enrollment_id );
        if ( !$row ) {
            return false;
        }
        $ok = self::set_status( $enrollment_id, 'active' );
        if ( $ok ) {
            do_action(
                'learnkit_enrollment_reactivated',
                (int) $row->user_id,
                (int) $row->course_id,
                $enrollment_id
            );
        }
        return $ok;
    }

    /**
     * "Remove" — soft-unenroll. Delegates to \LearnKit\Modules\Enrollment::unenroll() so
     * the existing unenroll pipeline (waitlist promotion, cached count, action
     * hooks for notifications/reporting) runs unchanged. Progress + quiz
     * attempts + certificates are preserved by design.
     */
    public static function remove( int $enrollment_id ) : bool {
        $row = self::get_one( $enrollment_id );
        if ( !$row ) {
            return false;
        }
        return \LearnKit\Modules\Enrollment::unenroll( (int) $row->user_id, (int) $row->course_id, 'manual' );
    }

    /* ─────────────────────────────────────────────────────────────────────
     * AJAX endpoints
     * ───────────────────────────────────────────────────────────────────── */
    private function verify_request() : int {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->require_cap_or_die();
        $enrollment_id = ( isset( $_POST['enrollment_id'] ) ? absint( $_POST['enrollment_id'] ) : 0 );
        if ( !$enrollment_id ) {
            wp_send_json_error( [
                'message' => __( 'Missing enrollment ID.', 'learnkit' ),
            ], 400 );
        }
        self::require_course_access( $enrollment_id );
        return $enrollment_id;
    }

    public function ajax_view() {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->require_cap_or_die();
        $enrollment_id = ( isset( $_POST['enrollment_id'] ) ? absint( $_POST['enrollment_id'] ) : 0 );
        $row = ( $enrollment_id ? self::get_one( $enrollment_id ) : null );
        if ( !$row ) {
            wp_send_json_error( [
                'message' => __( 'Enrollment not found.', 'learnkit' ),
            ], 404 );
        }
        self::require_course_access( $enrollment_id );
        [$percent, $completed, $total_lessons] = self::get_progress( (int) $row->user_id, (int) $row->course_id );
        $details = [
            'id'              => (int) $row->id,
            'user_id'         => (int) $row->user_id,
            'course_id'       => (int) $row->course_id,
            'status'          => (string) $row->status,
            'enrolled_at'     => (string) $row->enrolled_at,
            'expires_at'      => ( $row->expires_at ? (string) $row->expires_at : '' ),
            'completed_at'    => ( $row->completed_at ? (string) $row->completed_at : '' ),
            'student_name'    => (string) $row->display_name,
            'student_email'   => (string) $row->user_email,
            'student_login'   => (string) $row->user_login,
            'user_registered' => (string) $row->user_registered,
            'avatar'          => get_avatar_url( (int) $row->user_id, [
                'size' => 64,
            ] ),
            'course_title'    => (string) $row->course_title,
            'course_url'      => ( $row->course_id ? get_permalink( (int) $row->course_id ) : '' ),
            'progress'        => [
                'percent'   => $percent,
                'completed' => $completed,
                'total'     => $total_lessons,
            ],
            'extra_rows'      => [],
        ];
        wp_send_json_success( $details );
    }

    public function ajax_update() {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->require_cap_or_die();
        $enrollment_id = $this->verify_request();
        $status = ( isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '' );
        $expires = ( isset( $_POST['expires_at'] ) ? sanitize_text_field( wp_unslash( $_POST['expires_at'] ) ) : '' );
        if ( $status && !in_array( $status, ['active', 'suspended', 'inactive'], true ) ) {
            wp_send_json_error( [
                'message' => __( 'Invalid status.', 'learnkit' ),
            ], 400 );
        }
        // Normalise expires_at: empty → NULL, datetime-local "Y-m-d\TH:i" → "Y-m-d H:i:00".
        $expires_sql = null;
        if ( $expires !== '' ) {
            $ts = strtotime( str_replace( 'T', ' ', $expires ) );
            if ( !$ts ) {
                wp_send_json_error( [
                    'message' => __( 'Invalid expiry date.', 'learnkit' ),
                ], 400 );
            }
            $expires_sql = gmdate( 'Y-m-d H:i:s', $ts );
        }
        $row = self::get_one( $enrollment_id );
        if ( !$row ) {
            wp_send_json_error( [
                'message' => __( 'Enrollment not found.', 'learnkit' ),
            ], 404 );
        }
        // Note: update_status() always writes status column.
        // If only expires_at changed, this redundantly
        // writes the existing status value — harmless.
        $status_to_write = ( $status ?: (string) $row->status );
        $extra = [
            'expires_at' => $expires_sql,
        ];
        // Batches are a premium feature: the free edition never reads or writes batch_id.
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        EnrollmentDB::instance()->update_status( $enrollment_id, $status_to_write, $extra );
        // Keep the cached student-count in sync if status changed.
        if ( $status ) {
            update_post_meta( (int) $row->course_id, '_learnkit_student_count', \LearnKit\Modules\Enrollment::get_enrollment_count( (int) $row->course_id ) );
        }
        wp_send_json_success( [
            'message' => __( 'Enrollment updated.', 'learnkit' ),
        ] );
    }

    public function ajax_suspend() {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->require_cap_or_die();
        $enrollment_id = $this->verify_request();
        $ok = self::suspend( $enrollment_id );
        ( $ok ? wp_send_json_success( [
            'message' => __( 'Enrollment suspended.', 'learnkit' ),
        ] ) : wp_send_json_error( [
            'message' => __( 'Could not suspend enrollment.', 'learnkit' ),
        ] ) );
    }

    public function ajax_reactivate() {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->require_cap_or_die();
        $enrollment_id = $this->verify_request();
        $ok = self::reactivate( $enrollment_id );
        ( $ok ? wp_send_json_success( [
            'message' => __( 'Enrollment reactivated.', 'learnkit' ),
        ] ) : wp_send_json_error( [
            'message' => __( 'Could not reactivate enrollment.', 'learnkit' ),
        ] ) );
    }

    public function ajax_remove() {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->require_cap_or_die();
        $enrollment_id = $this->verify_request();
        $ok = self::remove( $enrollment_id );
        ( $ok ? wp_send_json_success( [
            'message' => __( 'Student unenrolled.', 'learnkit' ),
        ] ) : wp_send_json_error( [
            'message' => __( 'Could not unenroll student.', 'learnkit' ),
        ] ) );
    }

}
