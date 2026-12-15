<?php
/**
 * Progress Tracker — tracks lesson completion and course progress percentage.
 *
 * Responsibilities:
 *  - Mark individual lessons complete / incomplete
 *  - Calculate course completion percentage
 *  - Trigger course-complete event and certificate issuance
 *  - REST API: POST/DELETE /progress/{lesson_id}
 *
 * Fully migrated to the data layer — zero raw $wpdb calls. Delegates to
 * ProgressDB for everything touching wp_learnkit_progress, and to
 * EnrollmentDB for the completion-marker update on wp_learnkit_enrollments.
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

use LearnKit\Data\Databases\EnrollmentDB;
use LearnKit\Data\Databases\ProgressDB;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProgressTracker {

	// -----------------------------------------------------------------------
	// Hook Registration
	// -----------------------------------------------------------------------

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		$loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
	}

	// -----------------------------------------------------------------------
	// Core Progress API (static)
	// -----------------------------------------------------------------------

	/**
	 * Mark a curriculum item as complete for a user.
	 *
	 * @param int    $user_id
	 * @param int    $lesson_id Lesson post ID, quiz ID or assignment ID.
	 * @param int    $course_id
	 * @param string $type      'lesson', 'quiz' or 'assignment' — the same number can be all three.
	 * @return bool|\WP_Error
	 */
	public static function mark_complete( $user_id, $lesson_id, $course_id, $type = 'lesson' ) {
		$user_id   = absint( $user_id );
		$lesson_id = absint( $lesson_id );
		$course_id = absint( $course_id );
		$type      = ProgressDB::kind( (string) $type );

		// No enrollment guard here. mark_complete() is a data-layer primitive
		// that trusts its caller — the upstream quiz/assignment pass paths
		// and REST endpoints already gate on enrollment / permission. Gating
		// here too caused real bugs: a quiz pass submitted seconds before
		// enrollment landing dropped the progress write silently because
		// is_enrolled returned false at write-time. The REST permission_enrolled
		// callback (further down in this file) still guards user-initiated POSTs.

		// UPSERT — replaces 3 statements (SELECT existing + INSERT or UPDATE).
		// Timestamp stored UTC.
		try {
			ProgressDB::instance()->mark_lesson_complete( $user_id, $lesson_id, $course_id, $type );
		} catch ( \Exception $e ) {
			return new \WP_Error( 'db_error', $e->getMessage() );
		}

		/**
		 * Fired when a curriculum item is completed.
		 *
		 * @param int    $user_id
		 * @param int    $lesson_id Lesson post ID, quiz ID or assignment ID.
		 * @param int    $course_id
		 * @param string $type      'lesson', 'quiz' or 'assignment'.
		 */
		do_action( 'learnkit_lesson_completed', $user_id, $lesson_id, $course_id, $type );

		// Check if the whole course is now complete
		if ( self::is_course_complete( $user_id, $course_id ) ) {
			self::handle_course_completion( $user_id, $course_id );
		}

		return true;
	}

	/**
	 * Mark a lesson as incomplete.
	 */
	public static function mark_incomplete( $user_id, $lesson_id, $course_id, $type = 'lesson' ) {
		$type = ProgressDB::kind( (string) $type );
		ProgressDB::instance()->mark_lesson_incomplete( absint( $user_id ), absint( $lesson_id ), absint( $course_id ), $type );

		do_action( 'learnkit_lesson_marked_incomplete', $user_id, $lesson_id, $course_id, $type );
	}

	/**
	 * Save video resume position.
	 */
	public static function save_video_position( $user_id, $lesson_id, $course_id, $position ) {
		try {
			ProgressDB::instance()->save_video_position(
				absint( $user_id ),
				absint( $lesson_id ),
				absint( $course_id ),
				absint( $position )
			);
		} catch ( \Exception $e ) {
			// Swallow — video position is a checkpoint, never a fatal-path concern.
			// Match legacy behaviour which logged nothing on failure.
		}
	}

	/**
	 * Get IDs of all completed lessons for a user in a course.
	 *
	 * @return int[]
	 */
	public static function get_completed_lessons( $user_id, $course_id ) {
		return ProgressDB::instance()->get_completed_lesson_ids( absint( $user_id ), absint( $course_id ) );
	}

	/**
	 * Completed items of a user in a course as a set of "{kind}:{id}" keys (learnkit_item_key()).
	 *
	 * @return array<string,true>
	 */
	public static function get_completed_items( $user_id, $course_id ) {
		return array_fill_keys( ProgressDB::instance()->get_completed_item_keys( absint( $user_id ), absint( $course_id ) ), true );
	}

	/**
	 * Get video resume position for a lesson.
	 *
	 * @return int  Seconds from start. 0 if not saved.
	 */
	public static function get_video_position( $user_id, $lesson_id, $course_id = 0 ) {
		$p = ProgressDB::instance()->get_lesson_progress( absint( $user_id ), absint( $lesson_id ), absint( $course_id ), 'lesson' );
		return $p ? $p->video_position : 0;
	}

	/**
	 * Calculate completion percentage for a course.
	 *
	 * Delegates to ProgressDB::get_completion_percentage() which uses the same
	 * numerator (count of completed progress rows) and denominator (count of
	 * curriculum rows). Legacy rounded to 1 decimal; new implementation rounds
	 * to 2 — more precise, marginal UX change.
	 *
	 * @return float  0–100
	 */
	public static function get_course_progress( $user_id, $course_id ) {
		return ProgressDB::instance()->get_completion_percentage( absint( $user_id ), absint( $course_id ) );
	}

	/**
	 * Check if all lessons in a course are complete.
	 */
	public static function is_course_complete( $user_id, $course_id ) {
		return self::get_course_progress( $user_id, $course_id ) >= 100.0;
	}

	/**
	 * Reset all progress for a user in a course.
	 */
	public static function reset_progress( $user_id, $course_id ) {
		$user_id   = absint( $user_id );
		$course_id = absint( $course_id );

		ProgressDB::instance()->delete_user_course_progress( $user_id, $course_id );

		// Remove completion marker from enrollment. update_status() always writes
		// the status column — we pass the existing status back so only completed_at
		// is effectively changed.
		$e = EnrollmentDB::instance()->get_enrollment( $user_id, $course_id );
		if ( $e ) {
			EnrollmentDB::instance()->update_status( $e->id, $e->status, [ 'completed_at' => null ] );
		}

		do_action( 'learnkit_progress_reset', $user_id, $course_id );
	}

	// -----------------------------------------------------------------------
	// Course Completion Handler
	// -----------------------------------------------------------------------

	private static function handle_course_completion( $user_id, $course_id ) {
		$user_id   = absint( $user_id );
		$course_id = absint( $course_id );

		// Legacy: only sets completed_at, status stays 'active'.
		// To also flip status use EnrollmentModel::mark_completed().
		// Kept as-is to preserve existing behavior — audit separately.
		$e = EnrollmentDB::instance()->get_enrollment( $user_id, $course_id );
		if ( $e ) {
			EnrollmentDB::instance()->update_status(
				$e->id,
				$e->status,
				[ 'completed_at' => current_time( 'mysql', true ) ]
			);
		}

		/**
		 * Fired when a student completes a course.
		 * Hooked by: Certificate module, Gamification, Notifications.
		 *
		 * @param int $user_id
		 * @param int $course_id
		 */
		do_action( 'learnkit_course_completed', $user_id, $course_id );
	}

	// -----------------------------------------------------------------------
	// REST Routes
	// -----------------------------------------------------------------------

	public function register_rest_routes() {
		// Mark lesson complete / incomplete
		register_rest_route( 'learnkit/v1', '/progress/(?P<lesson_id>\d+)', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_mark_complete' ],
				'permission_callback' => [ $this, 'permission_enrolled' ],
				'args'                => [
					'lesson_id' => [ 'required' => true, 'type' => 'integer' ],
					'course_id' => [ 'required' => true, 'type' => 'integer' ],
				],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_mark_incomplete' ],
				'permission_callback' => [ $this, 'permission_enrolled' ],
				'args'                => [
					'lesson_id' => [ 'required' => true, 'type' => 'integer' ],
					'course_id' => [ 'required' => true, 'type' => 'integer' ],
				],
			],
		] );

		// Save video position
		register_rest_route( 'learnkit/v1', '/progress/(?P<lesson_id>\d+)/video-position', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'rest_save_video_position' ],
			// Enrolled in the lesson's own course (the client course_id is replaced by it).
			'permission_callback' => [ $this, 'permission_enrolled' ],
			'args'                => [
				'lesson_id' => [ 'required' => true, 'type' => 'integer' ],
				'course_id' => [ 'required' => true, 'type' => 'integer' ],
				'position'  => [ 'required' => true, 'type' => 'integer', 'minimum' => 0 ],
			],
		] );

		// Get course progress
		register_rest_route( 'learnkit/v1', '/courses/(?P<course_id>\d+)/progress', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'rest_get_progress' ],
			'permission_callback' => 'is_user_logged_in',
		] );
	}

	public function rest_mark_complete( \WP_REST_Request $request ) {
		$user_id   = get_current_user_id();
		$lesson_id = \LearnKit\Core\Access::url_id( $request, 'lesson_id' );
		$course_id = (int) $request->get_param( 'course_id' );

		$result = self::mark_complete( $user_id, $lesson_id, $course_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( [
			'success'  => true,
			'progress' => self::get_course_progress( $user_id, $course_id ),
			'complete' => self::is_course_complete( $user_id, $course_id ),
		] );
	}

	public function rest_mark_incomplete( \WP_REST_Request $request ) {
		$user_id   = get_current_user_id();
		$lesson_id = \LearnKit\Core\Access::url_id( $request, 'lesson_id' );
		$course_id = (int) $request->get_param( 'course_id' );

		self::mark_incomplete( $user_id, $lesson_id, $course_id );

		return rest_ensure_response( [
			'success'  => true,
			'progress' => self::get_course_progress( $user_id, $course_id ),
		] );
	}

	public function rest_save_video_position( \WP_REST_Request $request ) {
		self::save_video_position(
			get_current_user_id(),
			\LearnKit\Core\Access::url_id( $request, 'lesson_id' ),
			(int) $request->get_param( 'course_id' ),
			(int) $request->get_param( 'position' )
		);

		return rest_ensure_response( [ 'success' => true ] );
	}

	public function rest_get_progress( \WP_REST_Request $request ) {
		$user_id   = get_current_user_id();
		$course_id = \LearnKit\Core\Access::url_id( $request, 'course_id' );

		return rest_ensure_response( [
			'percentage'         => self::get_course_progress( $user_id, $course_id ),
			'completed_lessons'  => self::get_completed_lessons( $user_id, $course_id ),
			'completed_items'    => array_keys( self::get_completed_items( $user_id, $course_id ) ),
			'is_complete'        => self::is_course_complete( $user_id, $course_id ),
		] );
	}

	public function permission_enrolled( \WP_REST_Request $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		// The course is the lesson's own course, never a client-supplied one.
		$lesson_id = \LearnKit\Core\Access::url_id( $request, 'lesson_id' );
		$course_id = (int) get_post_meta( $lesson_id, '_learnkit_course_id', true );
		if ( ! $course_id || 'learnkit_lesson' !== get_post_type( $lesson_id ) ) {
			return false;
		}
		$request->set_param( 'course_id', $course_id );
		return \LearnKit\Modules\Enrollment::is_enrolled( get_current_user_id(), $course_id )
			&& \LearnKit\Core\Access::can_view_lesson( $lesson_id );
	}
}
