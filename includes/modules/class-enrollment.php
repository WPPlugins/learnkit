<?php
/**
 * Enrollment module — wraps the wp_learnkit_enrollments data layer.
 *
 * Most CRUD is delegated to \LearnKit\Data\Databases\EnrollmentDB.
 * Two methods still hold raw $wpdb JOINs (get_user_enrollments,
 * get_course_enrollments) — JOINs against wp_posts/wp_users that the
 * data layer doesn't yet support. Marked TODO for relation-loader phase.
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

use LearnKit\Data\Databases\EnrollmentDB;
use LearnKit\Data\Filters\EnrollmentFilter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Enrollment {

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		$loader->add_action( 'init',                $this, 'maybe_schedule_cron' );
		$loader->add_action( 'learnkit_expire_cron',$this, 'process_expired_enrollments' );
		$loader->add_action( 'rest_api_init',       $this, 'register_rest_routes' );
	}

	public function maybe_schedule_cron() {
		if ( ! wp_next_scheduled( 'learnkit_expire_cron' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'learnkit_expire_cron' );
		}
	}

	// -----------------------------------------------------------------------
	// CRUD — delegates to EnrollmentDB
	// -----------------------------------------------------------------------

	/**
	 * Enroll a student in a course.
	 *
	 * @param int   $user_id
	 * @param int   $course_id
	 * @param array $args {
	 *   @type string   $status      'active'|'pending'. Default 'active'.
	 *   @type int      $batch_id    Optional batch ID.
	 *   @type string   $expires_at  MySQL datetime or null.
	 *   @type string   $source      'free'|'manual'|'invite'|'payment'|'auto'. Default 'free'.
	 * }
	 * @return int|\WP_Error  Enrollment ID on success.
	 */
	public static function enroll( $user_id, $course_id, $args = [] ) {
		$user_id   = absint( $user_id );
		$course_id = absint( $course_id );

		if ( ! $user_id || ! $course_id ) {
			return new \WP_Error( 'invalid_ids', __( 'Invalid user or course ID.', 'learnkit' ) );
		}

		$existing = EnrollmentDB::instance()->get_enrollment( $user_id, $course_id );

		// State 1: already actively enrolled — error (unchanged).
		if ( $existing && $existing->is_active() ) {
			return new \WP_Error( 'already_enrolled', __( 'Student is already enrolled.', 'learnkit' ) );
		}

		$defaults = [
			'status'     => 'active',
			'batch_id'   => 0,
			'expires_at' => null,
			'source'     => 'free',
			// 0 = not order-sourced (manual/free/gift/legacy). Persisted as
			// NULL in source_order_id so the order-revoke listener leaves
			// these rows alone. Populated by OrderManager::on_order_completed().
			'order_id'   => 0,
		];
		$args = wp_parse_args( $args, $defaults );

		// Default enrollment-mode gate. 'open' lets anyone self-enroll for free;
		// any other mode ('closed'/'invite') restricts signups to admin/manual,
		// payment, and invite flows, so only self-service free enrollment is blocked.
		$mode = get_option( 'learnkit_enrollment_mode', 'open' );
		if ( 'open' !== $mode && 'free' === $args['source'] ) {
			return new \WP_Error(
				'enrollment_closed',
				__( 'Self-enrollment is currently disabled. Please contact the site administrator to enroll.', 'learnkit' )
			);
		}

		// Pre-enroll gate. Extension point for modules that may block enrollment
		// (e.g. Prerequisites blocks self-service source='free' when required
		// courses aren't completed). Return a WP_Error to deny; null = allow.
		// Runs after args are resolved so 'source' is reliable.
		$gate = apply_filters( 'learnkit_pre_enroll', null, $user_id, $course_id, $args );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}

		// State 2: existing-but-inactive row → REACTIVATE.
		// Skips capacity check (user was already enrolled at some point — re-granting
		// access shouldn't be denied because the class filled up after they were
		// terminated). Skips role-grant (still on the user from the original enroll).
		// DOES refresh student-count meta + wp_posts cache-bust because unenroll()
		// decrements those, so reactivation must re-increment.
		if ( $existing ) {
			try {
				$enrollment_id = EnrollmentDB::instance()->reactivate( $user_id, $course_id );
			} catch ( \Exception $e ) {
				return new \WP_Error( 'db_error', $e->getMessage() );
			}

			// Optional: wipe prior progress so the student restarts the course.
			if ( get_option( 'learnkit_reset_progress_on_reenroll', 0 )
				&& class_exists( '\LearnKit\Modules\ProgressTracker' ) ) {
				ProgressTracker::reset_progress( $user_id, $course_id );
			}

			global $wpdb;
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$wpdb->posts} SET comment_count = comment_count WHERE ID = %d",
				$course_id
			) );
			update_post_meta( $course_id, '_learnkit_student_count', self::get_enrollment_count( $course_id ) );

			/**
			 * Fired when a previously-cancelled/terminated/expired enrollment is
			 * reactivated. Distinct from learnkit_student_enrolled so listeners
			 * (welcome email, first-enroll bonus, certificate-issuance checks)
			 * can skip first-time-only side effects.
			 *
			 * @param int $user_id
			 * @param int $course_id
			 * @param int $enrollment_id
			 */
			do_action( 'learnkit_student_reactivated', $user_id, $course_id, $enrollment_id );

			return $enrollment_id;
		}

		// State 3: no existing row → fresh INSERT path.

		// Capacity check — only on truly new enrollments.
		$max = (int) get_post_meta( $course_id, '_learnkit_max_students', true );
		if ( $max > 0 ) {
			$count = self::get_enrollment_count( $course_id );
			if ( $count >= $max ) {
				// Add to waitlist instead
				if ( class_exists( '\LearnKit\Modules\Waitlist' ) ) {
					\LearnKit\Modules\Waitlist::add( $user_id, $course_id, (int) ( $args['batch_id'] ?? 0 ) );
				}
				return new \WP_Error( 'course_full', __( 'Course is full. Added to waitlist.', 'learnkit' ) );
			}
		}

		$db_extra = [
			'batch_id'   => absint( $args['batch_id'] ),
			'status'     => sanitize_key( $args['status'] ),
			'expires_at' => $args['expires_at'] ? sanitize_text_field( $args['expires_at'] ) : null,
		];
		// Persist order linkage so EnrollmentDB::revoke_by_order() can target
		// this exact row when the order is refunded/cancelled/failed. NULL
		// (not-set) means "not order-sourced" — safe-by-default.
		if ( ! empty( $args['order_id'] ) ) {
			$db_extra['source_order_id'] = absint( $args['order_id'] );
		}

		// Note: enrolled_at now stored UTC (previously site-local via current_time('mysql'))
		try {
			$enrollment_id = EnrollmentDB::instance()->enroll( $user_id, $course_id, $db_extra );
		} catch ( \Exception $e ) {
			return new \WP_Error( 'db_error', $e->getMessage() );
		}

		global $wpdb;
		// wp_posts cache-bust — kept raw (not an enrollment query)
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->posts} SET comment_count = comment_count WHERE ID = %d",
			$course_id
		) );
		update_post_meta( $course_id, '_learnkit_student_count', self::get_enrollment_count( $course_id ) );

		// Assign student role if not already an LMS role
		$user = get_userdata( $user_id );
		if ( $user && ! array_intersect( $user->roles, [ 'learnkit_instructor', 'learnkit_admin', 'administrator' ] ) ) {
			$user->add_role( 'learnkit_student' );
		}

		/**
		 * Fired when a student is enrolled for the first time (new row).
		 * For reactivation of prior enrollments, see learnkit_student_reactivated.
		 *
		 * @param int    $user_id
		 * @param int    $course_id
		 * @param int    $enrollment_id
		 * @param string $source
		 */
		do_action( 'learnkit_student_enrolled', $user_id, $course_id, $enrollment_id, $args['source'] );

		return $enrollment_id;
	}

	/**
	 * Unenroll a student from a course (soft — status='cancelled').
	 * Legacy: was 'inactive'. Δ1 — switched to canonical 'cancelled'.
	 *
	 * @param int    $user_id
	 * @param int    $course_id
	 * @param string $reason 'manual'|'expired'|'refund'
	 * @return bool
	 */
	public static function unenroll( $user_id, $course_id, $reason = 'manual' ) {
		$deleted = EnrollmentDB::instance()->unenroll( absint( $user_id ), absint( $course_id ) );

		if ( $deleted ) {
			update_post_meta( $course_id, '_learnkit_student_count', self::get_enrollment_count( $course_id ) );

			// Promote next waitlisted student
			if ( class_exists( '\LearnKit\Modules\Waitlist' ) ) {
				\LearnKit\Modules\Waitlist::promote_next( $course_id );
			}

			do_action( 'learnkit_student_unenrolled', $user_id, $course_id, $reason );
		}

		return $deleted;
	}

	/**
	 * Check if a user is actively enrolled in a course.
	 * Δ2 preserved — strict-active only. Cancelled/expired/completed → false.
	 */
	public static function is_enrolled( $user_id, $course_id ) {
		$e = EnrollmentDB::instance()->get_enrollment( absint( $user_id ), absint( $course_id ) );
		return $e && $e->is_active();
	}

	/**
	 * Get a single enrollment record.
	 *
	 * Behavior change: returns ?EnrollmentModel (typed) instead of stdClass.
	 * Both expose the same properties; callers reading $e->user_id, $e->status
	 * etc. work unchanged. Callers doing (array)$e or json_encode($e) get a
	 * different shape — audit needed.
	 *
	 * @return \LearnKit\Data\Models\EnrollmentModel|null
	 */
	public static function get_enrollment( $user_id, $course_id ) {
		return EnrollmentDB::instance()->get_enrollment( absint( $user_id ), absint( $course_id ) );
	}

	/**
	 * Get all active enrollments for a user, joined with wp_posts for course_title.
	 *
	 * TODO: migrate to relation-loader when DB layer supports JOIN queries.
	 * Kept raw intentionally — single-table EnrollmentDB cannot express this JOIN
	 * without a relation-loader (planned next phase).
	 *
	 * @return object[]  stdClass rows with extra `course_title` column.
	 */
	public static function get_user_enrollments( $user_id ) {
		global $wpdb;

		// Include completed courses — a finished course must stay visible on the
		// dashboard (BUG-2/3). Only access-revoked states (cancelled/expired/
		// suspended) are hidden.
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT e.*, p.post_title AS course_title
			 FROM {$wpdb->prefix}learnkit_enrollments e
			 JOIN {$wpdb->posts} p ON p.ID = e.course_id
			 WHERE e.user_id = %d AND e.status IN ( 'active', 'completed' )
			 ORDER BY e.enrolled_at DESC",
			absint( $user_id )
		) );
	}

	/**
	 * Get all enrollments for a course, joined with wp_users for display data.
	 *
	 * TODO: migrate to relation-loader when DB layer supports JOIN queries.
	 * Kept raw intentionally — single-table EnrollmentDB cannot express this JOIN
	 * without a relation-loader (planned next phase).
	 *
	 * @return object[]  stdClass rows with extra `display_name` + `user_email` columns.
	 */
	public static function get_course_enrollments( $course_id, $status = 'active' ) {
		global $wpdb;

		return $wpdb->get_results( $wpdb->prepare(
			"SELECT e.*, u.display_name, u.user_email
			 FROM {$wpdb->prefix}learnkit_enrollments e
			 JOIN {$wpdb->users} u ON u.ID = e.user_id
			 WHERE e.course_id = %d AND e.status = %s
			 ORDER BY e.enrolled_at DESC",
			absint( $course_id ),
			sanitize_key( $status )
		) );
	}

	/**
	 * Count active enrollments for a course.
	 */
	public static function get_enrollment_count( $course_id ) {
		return EnrollmentDB::instance()->count_by_course( absint( $course_id ), EnrollmentFilter::STATUS_ACTIVE );
	}

	/**
	 * Group / bulk enroll multiple users in a course.
	 *
	 * @param int[]  $user_ids
	 * @param int    $course_id
	 * @param array  $args  Same as ::enroll() args.
	 * @return array { enrolled: int[], failed: int[] }
	 */
	public static function group_enroll( $user_ids, $course_id, $args = [] ) {
		$args['source'] = 'manual';
		$enrolled = [];
		$failed   = [];

		foreach ( $user_ids as $uid ) {
			$result = self::enroll( absint( $uid ), absint( $course_id ), $args );
			if ( is_wp_error( $result ) ) {
				$failed[] = absint( $uid );
			} else {
				$enrolled[] = absint( $uid );
			}
		}

		return compact( 'enrolled', 'failed' );
	}

	// -----------------------------------------------------------------------
	// Expiry Cron
	// -----------------------------------------------------------------------

	/**
	 * Called daily by WP-Cron. Marks expired enrollments cancelled.
	 */
	public function process_expired_enrollments() {
		// Gated on the "Expire Enrollment" setting. Default on preserves the
		// prior behavior (cron always revoked); off disables auto-expiry.
		if ( ! get_option( 'learnkit_course_expire_enrollment', 1 ) ) {
			return;
		}
		$expired = EnrollmentDB::instance()->find_expired( current_time( 'mysql', true ) );

		foreach ( $expired as $row ) {
			self::unenroll( $row->user_id, $row->course_id, 'expired' );
		}
	}

	// -----------------------------------------------------------------------
	// REST Routes
	// -----------------------------------------------------------------------

	public function register_rest_routes() {
		// Enroll in a course
		register_rest_route( 'learnkit/v1', '/courses/(?P<course_id>\d+)/enroll', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'rest_enroll' ],
			'permission_callback' => [ $this, 'permission_logged_in' ],
			'args'                => [
				'course_id' => [ 'required' => true, 'type' => 'integer', 'minimum' => 1 ],
			],
		] );

		// Get students enrolled in a course (admin/instructor)
		register_rest_route( 'learnkit/v1', '/courses/(?P<course_id>\d+)/students', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'rest_get_students' ],
			'permission_callback' => [ $this, 'permission_manage_lms' ],
		] );

		// Unenroll a user
		register_rest_route( 'learnkit/v1', '/enrollments/(?P<course_id>\d+)', [
			'methods'             => \WP_REST_Server::DELETABLE,
			'callback'            => [ $this, 'rest_unenroll' ],
			'permission_callback' => [ $this, 'permission_manage_lms' ],
			'args'                => [
				'user_id' => [ 'required' => true, 'type' => 'integer', 'minimum' => 1 ],
			],
		] );

		// Group enroll
		register_rest_route( 'learnkit/v1', '/courses/(?P<course_id>\d+)/group-enroll', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'rest_group_enroll' ],
			'permission_callback' => [ $this, 'permission_manage_lms' ],
		] );
	}

	public function rest_enroll( \WP_REST_Request $request ) {
		$user_id   = get_current_user_id();
		$course_id = \LearnKit\Core\Access::url_id( $request, 'course_id' );

		// Self-enrollment is free: only published, free courses (paid courses go through checkout).
		if ( ! CourseManager::is_public_course( $course_id ) ) {
			return new \WP_Error( 'not_found', __( 'Course not found.', 'learnkit' ), [ 'status' => 404 ] );
		}
		if ( ! CourseManager::is_free_course( $course_id ) ) {
			return new \WP_Error( 'payment_required', __( 'This course must be purchased.', 'learnkit' ), [ 'status' => 403 ] );
		}

		$result = self::enroll( $user_id, $course_id, [ 'source' => 'free' ] );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( [
			'success'       => true,
			'enrollment_id' => $result,
			'message'       => __( 'Enrolled successfully.', 'learnkit' ),
		] );
	}

	public function rest_unenroll( \WP_REST_Request $request ) {
		$user_id   = (int) $request->get_param( 'user_id' );
		$course_id = \LearnKit\Core\Access::url_id( $request, 'course_id' );

		$ok = self::unenroll( $user_id, $course_id, 'manual' );

		return rest_ensure_response( [ 'success' => $ok ] );
	}

	public function rest_get_students( \WP_REST_Request $request ) {
		$course_id   = \LearnKit\Core\Access::url_id( $request, 'course_id' );
		$enrollments = self::get_course_enrollments( $course_id );

		return rest_ensure_response( $enrollments );
	}

	public function rest_group_enroll( \WP_REST_Request $request ) {
		$course_id = \LearnKit\Core\Access::url_id( $request, 'course_id' );
		$user_ids  = array_map( 'absint', (array) $request->get_param( 'user_ids' ) );

		if ( empty( $user_ids ) ) {
			return new \WP_Error( 'no_users', __( 'No user IDs provided.', 'learnkit' ), [ 'status' => 400 ] );
		}

		$result = self::group_enroll( $user_ids, $course_id );

		return rest_ensure_response( $result );
	}

	// -----------------------------------------------------------------------
	// Permission Callbacks
	// -----------------------------------------------------------------------

	public function permission_logged_in() {
		return is_user_logged_in();
	}

	public function permission_manage_lms() {
		return current_user_can( 'learnkit_manage_lms' ) || current_user_can( 'manage_options' );
	}
}
