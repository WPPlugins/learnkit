<?php
/**
 * Waitlist — queues students when a course is full; auto-promotes when a spot opens.
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Waitlist {

	// -----------------------------------------------------------------------
	// Hook Registration
	// -----------------------------------------------------------------------

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		$loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );

		// Auto-promote when a student is unenrolled
		$loader->add_action( 'learnkit_student_unenrolled', $this, 'on_unenroll', 10, 2 );
	}

	// -----------------------------------------------------------------------
	// Core Waitlist API (static)
	// -----------------------------------------------------------------------

	/**
	 * Add a user to the waitlist for a course.
	 */
	public static function add( $user_id, $course_id, $batch_id = 0 ) {
		global $wpdb;

		if ( self::is_on_waitlist( $user_id, $course_id ) ) {
			return false;
		}

		$wpdb->insert(
			$wpdb->prefix . 'learnkit_waitlists',
			[
				'user_id'    => absint( $user_id ),
				'course_id'  => absint( $course_id ),
				'batch_id'   => absint( $batch_id ),
				'created_at' => current_time( 'mysql' ),
			],
			[ '%d', '%d', '%d', '%s' ]
		);

		do_action( 'learnkit_waitlist_joined', $user_id, $course_id );

		return true;
	}

	/**
	 * Remove a user from the waitlist.
	 */
	public static function remove( $user_id, $course_id ) {
		global $wpdb;

		$deleted = $wpdb->delete(
			$wpdb->prefix . 'learnkit_waitlists',
			[ 'user_id' => absint( $user_id ), 'course_id' => absint( $course_id ) ],
			[ '%d', '%d' ]
		);

		return (bool) $deleted;
	}

	/**
	 * Check if a user is on the waitlist for a course.
	 */
	public static function is_on_waitlist( $user_id, $course_id ) {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}learnkit_waitlists
			 WHERE user_id = %d AND course_id = %d",
			absint( $user_id ), absint( $course_id )
		) );
	}

	/**
	 * Get ordered waitlist for a course (oldest first).
	 *
	 * @return object[]
	 */
	public static function get_waitlist( $course_id ) {
		global $wpdb;

		return $wpdb->get_results( $wpdb->prepare(
			"SELECT w.*, u.display_name, u.user_email
			 FROM {$wpdb->prefix}learnkit_waitlists w
			 JOIN {$wpdb->users} u ON u.ID = w.user_id
			 WHERE w.course_id = %d
			 ORDER BY w.created_at ASC",
			absint( $course_id )
		) );
	}

	/**
	 * Count of users on the waitlist for a course.
	 */
	public static function get_count( $course_id ) {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_waitlists WHERE course_id = %d",
			absint( $course_id )
		) );
	}

	/**
	 * Promote the next person from the waitlist.
	 * Called automatically when a student unenrolls or a seat opens.
	 */
	public static function promote_next( $course_id ) {
		global $wpdb;

		$max = (int) get_post_meta( absint( $course_id ), '_learnkit_max_students', true );
		if ( ! $max ) {
			return; // Unlimited — no promotion needed
		}

		$current = \LearnKit\Modules\Enrollment::get_enrollment_count( $course_id );
		if ( $current >= $max ) {
			return; // Still full
		}

		// Get oldest waitlist entry
		$next = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}learnkit_waitlists
			 WHERE course_id = %d
			 ORDER BY created_at ASC
			 LIMIT 1",
			absint( $course_id )
		) );

		if ( ! $next ) {
			return;
		}

		// Remove from waitlist
		self::remove( $next->user_id, $course_id );

		// Enroll the user
		\LearnKit\Modules\Enrollment::enroll( $next->user_id, $course_id, [
			'source'   => 'waitlist',
			'batch_id' => $next->batch_id,
		] );

		do_action( 'learnkit_waitlist_promoted', $next->user_id, $course_id );
	}

	// -----------------------------------------------------------------------
	// Action Handlers
	// -----------------------------------------------------------------------

	public function on_unenroll( $user_id, $course_id ) {
		self::promote_next( $course_id );
	}

	// -----------------------------------------------------------------------
	// REST Routes
	// -----------------------------------------------------------------------

	public function register_rest_routes() {
		// Join waitlist
		register_rest_route( 'learnkit/v1', '/courses/(?P<course_id>\d+)/waitlist', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_join' ],
				'permission_callback' => 'is_user_logged_in',
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_leave' ],
				'permission_callback' => 'is_user_logged_in',
			],
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get' ],
				'permission_callback' => [ $this, 'permission_manage_lms' ],
			],
		] );
	}

	public function rest_join( \WP_REST_Request $request ) {
		$user_id   = get_current_user_id();
		$course_id = \LearnKit\Core\Access::url_id( $request, 'course_id' );

		// Promotion from the waitlist enrolls without payment, so only published free courses have one.
		if ( ! CourseManager::is_public_course( $course_id ) ) {
			return new \WP_Error( 'not_found', __( 'Course not found.', 'learnkit' ), [ 'status' => 404 ] );
		}
		if ( ! CourseManager::is_free_course( $course_id ) ) {
			return new \WP_Error( 'payment_required', __( 'This course must be purchased.', 'learnkit' ), [ 'status' => 403 ] );
		}

		if ( \LearnKit\Modules\Enrollment::is_enrolled( $user_id, $course_id ) ) {
			return new \WP_Error( 'already_enrolled', __( 'Already enrolled.', 'learnkit' ), [ 'status' => 400 ] );
		}

		self::add( $user_id, $course_id );

		return rest_ensure_response( [
			'success'  => true,
			'position' => self::get_count( $course_id ),
		] );
	}

	public function rest_leave( \WP_REST_Request $request ) {
		$user_id   = get_current_user_id();
		$course_id = \LearnKit\Core\Access::url_id( $request, 'course_id' );

		self::remove( $user_id, $course_id );

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_get( \WP_REST_Request $request ) {
		$course_id = \LearnKit\Core\Access::url_id( $request, 'course_id' );

		return rest_ensure_response( self::get_waitlist( $course_id ) );
	}

	public function permission_manage_lms() {
		return current_user_can( 'learnkit_manage_lms' ) || current_user_can( 'manage_options' );
	}
}