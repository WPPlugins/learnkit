<?php
/**
 * Access — object-level authorization shared by REST routes, AJAX handlers and templates.
 *
 * Every check resolves the owner from the stored object (quiz → course, lesson → course,
 * assignment → course, review → course, attempt → quiz → course, submission → assignment →
 * course, Q&A item → lesson → course) and never from a course_id the client sends.
 *
 *   can_view_course( $course_id )          Public course page / summary: published, or the user manages it.
 *   can_view_course_content( $course_id )  Full course (description, curriculum): as above, and the course
 *                                           password is satisfied or the user is enrolled or manages it.
 *   can_view_lesson( $lesson_id )          Lesson content: manager; enrolled (and available); or a published
 *                                           free-preview lesson of a course whose password is satisfied.
 *   can_manage_course( $course_id )        Admin / LMS manager, the course author or a co-instructor.
 *   can_manage_lesson|quiz|assignment|review|question( $id )   Manage the object's (real) course.
 *   can_grade_attempt( $attempt_id )       Manage the attempt's quiz's course.
 *   can_grade_submission( $submission_id ) Manage the submission's assignment's course.
 *   can_view_student( $student_id )        Self, an LMS manager, or a manager of a course the student is in.
 *   deny() / not_found()                   WP_Error with rest_authorization_required_code() (401 / 403) or 404.
 *   check( $allowed )                      bool → true|WP_Error, for permission_callback.
 *
 * @package LearnKit\Core
 */

namespace LearnKit\Core;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- authorization decisions read the plugin's own tables live (a cached owner or enrollment row could grant stale access).

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Access {

	/** Post types a note or bookmark may point to. */
	const NOTE_POST_TYPES = [ 'learnkit_lesson', 'learnkit_course' ];

	// ── Results ───────────────────────────────────────────────────────────

	/**
	 * 401 for visitors, 403 for logged-in users.
	 *
	 * @param string $message Message.
	 */
	public static function deny( string $message = '' ): \WP_Error {
		return new \WP_Error(
			'learnkit_rest_forbidden',
			'' !== $message ? $message : __( 'Sorry, you are not allowed to do that.', 'learnkit' ),
			[ 'status' => rest_authorization_required_code() ]
		);
	}

	/**
	 * 404 — used where revealing that an object exists would itself leak information.
	 *
	 * @param string $message Message.
	 */
	public static function not_found( string $message = '' ): \WP_Error {
		return new \WP_Error( 'learnkit_rest_not_found', '' !== $message ? $message : __( 'Not found.', 'learnkit' ), [ 'status' => 404 ] );
	}

	/**
	 * Turn a boolean decision into a permission_callback result.
	 *
	 * @param bool   $allowed Decision.
	 * @param string $message Message when denied.
	 * @return true|\WP_Error
	 */
	public static function check( bool $allowed, string $message = '' ) {
		return $allowed ? true : self::deny( $message );
	}

	// ── Request IDs ───────────────────────────────────────────────────────

	/**
	 * A plain positive integer ID, or 0. Accepts a positive int or a string of digits only;
	 * rejects arrays, floats, booleans, signs, spaces, decimals, exponents, trailing text
	 * and values above PHP_INT_MAX.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function parse_id( $value ): int {
		if ( is_int( $value ) ) {
			return max( 0, $value );
		}
		if ( ! is_string( $value ) || ! preg_match( '/^[0-9]{1,19}$/', $value ) ) {
			return 0;
		}
		$id = (int) $value;
		return ( $id > 0 && (string) $id === ltrim( $value, '0' ) ) ? $id : 0;
	}

	/**
	 * A path-bound ID, from the route URL only. WP_REST_Request::get_param() and $request['x']
	 * prefer a JSON body, form body or query value with the same name over the URL value, so
	 * permission callbacks and handlers read path IDs through this method and nothing else.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $name    Path parameter name.
	 * @return int The ID, or 0 when missing or invalid.
	 */
	public static function url_id( \WP_REST_Request $request, string $name ): int {
		$url = $request->get_url_params();
		return self::parse_id( $url[ $name ] ?? null );
	}

	/**
	 * A non-numeric path parameter (a code or slug), from the route URL only.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $name    Path parameter name.
	 */
	public static function url_str( \WP_REST_Request $request, string $name ): string {
		$url = $request->get_url_params();
		return isset( $url[ $name ] ) && is_string( $url[ $name ] ) ? $url[ $name ] : '';
	}

	/**
	 * The request body as an array: the JSON object of a JSON request, else the form fields.
	 * Never the query string or the URL parameters.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function body( \WP_REST_Request $request ): array {
		$json = $request->get_json_params();
		return is_array( $json ) ? $json : (array) $request->get_body_params();
	}

	/**
	 * An ID the client sends in the body (a parent or destination such as course_id or bank_id).
	 * The permission callback and the handler both read it through this method.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $name    Field name.
	 * @return int 0 when absent or empty, -1 when present but not a plain positive integer, else the ID.
	 */
	public static function body_id( \WP_REST_Request $request, string $name ): int {
		$body = self::body( $request );
		return self::id_or_invalid( $body[ $name ] ?? null );
	}

	/**
	 * An ID the client sends in the query string or body (not the URL path), with the request's
	 * normal precedence. The permission callback and the handler both read it through this method.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $name    Parameter name.
	 * @return int 0 when absent or empty, -1 when present but not a plain positive integer, else the ID.
	 */
	public static function req_id( \WP_REST_Request $request, string $name ): int {
		return self::id_or_invalid( $request->get_param( $name ) );
	}

	/**
	 * 0 for an empty value (no ID), -1 for a non-empty value that is not a plain positive integer.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function id_or_invalid( $value ): int {
		if ( empty( $value ) ) {
			return 0;
		}
		return self::parse_id( $value ) ?: -1;
	}

	/**
	 * 400 for a malformed ID parameter.
	 *
	 * @param string $name Parameter name.
	 */
	public static function invalid_id( string $name ): \WP_Error {
		return new \WP_Error(
			'learnkit_rest_invalid_param',
			sprintf(
				/* translators: %s: request parameter name. */
				__( 'Invalid %s.', 'learnkit' ),
				$name
			),
			[ 'status' => 400 ]
		);
	}

	/**
	 * Runs before every permission callback (rest_request_before_callbacks) on LearnKit routes:
	 * a path ID that is 0 or out of range is a 404, and a query, form or JSON value that repeats
	 * a path parameter with a different value is a 400, so the URL alone names the object.
	 *
	 * @param mixed            $response Response so far (WP_Error, null or a result).
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function guard_rest_request( $response, $handler, $request ) {
		if ( null !== $response || ! $request instanceof \WP_REST_Request ) {
			return $response;
		}
		if ( 0 !== strpos( (string) $request->get_route(), '/learnkit' ) ) {
			return $response;
		}
		$sources = [ (array) $request->get_query_params(), (array) $request->get_body_params(), (array) $request->get_json_params() ];
		foreach ( (array) $request->get_url_params() as $name => $value ) {
			if ( preg_match( '/(^id$|_id$)/', (string) $name ) && 0 === self::parse_id( $value ) ) {
				return self::not_found();
			}
			foreach ( $sources as $source ) {
				if ( array_key_exists( $name, $source ) && ( ! is_scalar( $source[ $name ] ) || (string) $source[ $name ] !== (string) $value ) ) {
					return new \WP_Error(
						'learnkit_rest_param_conflict',
						sprintf(
							/* translators: %s: request parameter name. */
							__( 'The %s parameter is set by the URL and cannot be sent again with another value.', 'learnkit' ),
							$name
						),
						[ 'status' => 400 ]
					);
				}
			}
		}
		return $response;
	}

	// ── Owners ────────────────────────────────────────────────────────────

	/**
	 * The course a lesson belongs to (lesson meta, else its curriculum row).
	 *
	 * @param int $lesson_id Lesson ID.
	 */
	public static function lesson_course( int $lesson_id ): int {
		$course_id = (int) get_post_meta( $lesson_id, '_learnkit_course_id', true );
		if ( $course_id ) {
			return $course_id;
		}
		global $wpdb;
		// Lesson rows only: quiz and assignment IDs share the number space with lesson post IDs.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT course_id FROM {$wpdb->prefix}learnkit_curriculum WHERE lesson_id = %d AND lesson_type NOT IN ( 'quiz', 'assignment' ) ORDER BY id ASC LIMIT 1", $lesson_id ) );
	}

	/**
	 * A row's course_id from one of the plugin's tables (0 when the row does not exist).
	 *
	 * @param string $table Table suffix: quizzes, assignments, reviews.
	 * @param int    $id    Row ID.
	 */
	private static function row_course( string $table, int $id ): int {
		global $wpdb;
		if ( 'quizzes' === $table ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT course_id FROM {$wpdb->prefix}learnkit_quizzes WHERE id = %d", $id ) );
		}
		if ( 'assignments' === $table ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT course_id FROM {$wpdb->prefix}learnkit_assignments WHERE id = %d", $id ) );
		}
		if ( 'reviews' === $table ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT course_id FROM {$wpdb->prefix}learnkit_reviews WHERE id = %d", $id ) );
		}
		return 0;
	}

	// ── Courses and lessons ───────────────────────────────────────────────

	/**
	 * Admin / LMS manager, the course author, or a co-instructor of the course.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User (0 = current user).
	 */
	public static function can_manage_course( int $course_id, int $user_id = 0 ): bool {
		return $course_id > 0 && \LearnKit\Modules\InstructorManager::can_manage_course( $course_id, $user_id );
	}

	/**
	 * Whether the user is an LMS manager (sees and manages everything).
	 *
	 * @param int $user_id User (0 = current user).
	 */
	public static function is_lms_manager( int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		return $user_id && ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'learnkit_manage_lms' ) );
	}

	/**
	 * The public course page or summary: a published course, or one the user manages.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User (0 = current user).
	 */
	public static function can_view_course( int $course_id, int $user_id = 0 ): bool {
		$course = get_post( $course_id );
		if ( ! $course || 'learnkit_course' !== $course->post_type ) {
			return false;
		}
		return 'publish' === $course->post_status || self::can_manage_course( $course_id, $user_id );
	}

	/**
	 * Public read of a course's data (routes with no capability check, shortcodes, blocks): a published course
	 * whose password, if any, this request has entered (WordPress's post-password cookie: post_password_required()
	 * is false); a course in any other state (private, draft, pending, future, trash) only for a user who may
	 * edit or manage it. Callers answer 404 otherwise, so the course's existence is not revealed.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User (0 = current user).
	 */
	public static function can_read_course_public( int $course_id, int $user_id = 0 ): bool {
		$course = get_post( $course_id );
		if ( ! $course || 'learnkit_course' !== $course->post_type ) {
			return false;
		}
		$user_id = $user_id ?: get_current_user_id();
		if ( $user_id && ( user_can( $user_id, 'edit_post', $course_id ) || self::can_manage_course( $course_id, $user_id ) ) ) {
			return true;
		}
		return 'publish' === $course->post_status && ! post_password_required( $course );
	}

	/**
	 * Members' areas of a course (its forum, its live classes): what can_read_course_public() allows, plus students
	 * enrolled in the course while it is published. They are never asked for the course password on the course page
	 * either. A private, draft, pending, scheduled or trashed course stays closed to them.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User (0 = current user).
	 */
	public static function can_read_course_member( int $course_id, int $user_id = 0 ): bool {
		if ( self::can_read_course_public( $course_id, $user_id ) ) {
			return true;
		}
		$user_id = $user_id ?: get_current_user_id();
		return $user_id && 'publish' === get_post_status( $course_id ) && learnkit_is_enrolled( $user_id, $course_id );
	}

	/**
	 * What a course listing shows (title, thumbnail, price, enroll button): any published course, password-protected
	 * or not (WordPress lists protected posts by title too); a course in any other state only for a user who may edit
	 * or manage it.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User (0 = current user).
	 */
	public static function can_list_course( int $course_id, int $user_id = 0 ): bool {
		$course = get_post( $course_id );
		if ( ! $course || 'learnkit_course' !== $course->post_type ) {
			return false;
		}
		if ( 'publish' === $course->post_status ) {
			return true;
		}
		$user_id = $user_id ?: get_current_user_id();
		return $user_id && ( user_can( $user_id, 'edit_post', $course_id ) || self::can_manage_course( $course_id, $user_id ) );
	}

	/**
	 * Whether the course password stands between this viewer and the course content.
	 * Enrolled students and course managers are never asked for it; everyone else must have
	 * entered it (WordPress's post-password cookie, as the course page does).
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User (0 = current user).
	 */
	public static function course_password_blocks( int $course_id, int $user_id = 0 ): bool {
		$course = get_post( $course_id );
		if ( ! $course || '' === (string) $course->post_password ) {
			return false;
		}
		$user_id = $user_id ?: get_current_user_id();
		if ( $user_id && ( self::can_manage_course( $course_id, $user_id ) || learnkit_is_enrolled( $user_id, $course_id ) ) ) {
			return false;
		}
		return post_password_required( $course );
	}

	/**
	 * The full course (description, curriculum, instructor): can_view_course() and no
	 * unsatisfied course password.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User (0 = current user).
	 */
	public static function can_view_course_content( int $course_id, int $user_id = 0 ): bool {
		return self::can_view_course( $course_id, $user_id ) && ! self::course_password_blocks( $course_id, $user_id );
	}

	/**
	 * Lesson content (and what hangs off it: Q&A, notes, bookmarks).
	 * Managers always; otherwise a published lesson of a published course, and either the user
	 * is enrolled (and the lesson is available to them) or the lesson is a free preview and the
	 * course password, if any, is satisfied.
	 *
	 * @param int $lesson_id Lesson ID.
	 * @param int $user_id   User (0 = current user).
	 */
	public static function can_view_lesson( int $lesson_id, int $user_id = 0 ): bool {
		$lesson = get_post( $lesson_id );
		if ( ! $lesson || 'learnkit_lesson' !== $lesson->post_type ) {
			return false;
		}
		$user_id   = $user_id ?: get_current_user_id();
		$course_id = self::lesson_course( $lesson_id );
		if ( $user_id && $course_id && self::can_manage_course( $course_id, $user_id ) ) {
			return true;
		}
		if ( ! $course_id && $user_id && ( self::is_lms_manager( $user_id ) || (int) $lesson->post_author === $user_id ) ) {
			return true;
		}
		if ( ! $course_id || 'publish' !== $lesson->post_status || 'publish' !== get_post_status( $course_id ) ) {
			return false;
		}
		if ( $user_id && learnkit_is_enrolled( $user_id, $course_id ) ) {
			return (bool) apply_filters( 'learnkit_lesson_is_available', true, $lesson_id, $user_id );
		}
		if ( self::is_free_preview( $lesson_id ) && ! self::course_password_blocks( $course_id, $user_id ) ) {
			return (bool) apply_filters( 'learnkit_lesson_is_available', true, $lesson_id, $user_id );
		}
		return false;
	}

	/**
	 * Whether a lesson is marked as a free preview in its curriculum.
	 *
	 * @param int $lesson_id Lesson ID.
	 */
	public static function is_free_preview( int $lesson_id ): bool {
		global $wpdb;
		// Lesson rows only: quiz N or assignment N being a free preview says nothing about lesson post N.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT is_free_preview FROM {$wpdb->prefix}learnkit_curriculum WHERE lesson_id = %d AND lesson_type NOT IN ( 'quiz', 'assignment' ) ORDER BY id ASC LIMIT 1", $lesson_id ) );
	}

	/**
	 * Manage a lesson: manage its course; a lesson not yet in a course, its author or an LMS manager.
	 *
	 * @param int $lesson_id Lesson ID.
	 * @param int $user_id   User (0 = current user).
	 */
	public static function can_manage_lesson( int $lesson_id, int $user_id = 0 ): bool {
		$lesson = get_post( $lesson_id );
		if ( ! $lesson || 'learnkit_lesson' !== $lesson->post_type ) {
			return false;
		}
		$user_id   = $user_id ?: get_current_user_id();
		$course_id = self::lesson_course( $lesson_id );
		if ( $course_id ) {
			return self::can_manage_course( $course_id, $user_id );
		}
		return $user_id && ( self::is_lms_manager( $user_id ) || (int) $lesson->post_author === $user_id );
	}

	/**
	 * Whether the user may see a post through a note or bookmark: an allowed LearnKit post type
	 * the user can currently open.
	 *
	 * @param int $post_id Post ID.
	 * @param int $user_id User (0 = current user).
	 */
	public static function can_view_note_target( int $post_id, int $user_id = 0 ): bool {
		$type = get_post_type( $post_id );
		if ( ! in_array( $type, self::NOTE_POST_TYPES, true ) ) {
			return false;
		}
		return 'learnkit_lesson' === $type ? self::can_view_lesson( $post_id, $user_id ) : self::can_view_course_content( $post_id, $user_id );
	}

	// ── Course objects ────────────────────────────────────────────────────

	/**
	 * Manage a quiz: manage its stored course (an unattached quiz: LMS managers only).
	 *
	 * @param int $quiz_id Quiz ID.
	 * @param int $user_id User (0 = current user).
	 */
	public static function can_manage_quiz( int $quiz_id, int $user_id = 0 ): bool {
		$course_id = self::row_course( 'quizzes', $quiz_id );
		if ( $course_id ) {
			return self::can_manage_course( $course_id, $user_id );
		}
		global $wpdb;
		$exists = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}learnkit_quizzes WHERE id = %d", $quiz_id ) );
		return $exists && self::is_lms_manager( $user_id );
	}

	/**
	 * Manage an assignment: manage its stored course (an unattached one: its creator or an LMS manager).
	 *
	 * @param int $assignment_id Assignment ID.
	 * @param int $user_id       User (0 = current user).
	 */
	public static function can_manage_assignment( int $assignment_id, int $user_id = 0 ): bool {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT course_id, created_by FROM {$wpdb->prefix}learnkit_assignments WHERE id = %d", $assignment_id ) );
		if ( ! $row ) {
			return false;
		}
		if ( (int) $row->course_id ) {
			return self::can_manage_course( (int) $row->course_id, $user_id );
		}
		$user_id = $user_id ?: get_current_user_id();
		return self::is_lms_manager( $user_id ) || ( $user_id && (int) $row->created_by === $user_id );
	}

	/**
	 * Moderate a review: manage the review's course.
	 *
	 * @param int $review_id Review ID.
	 * @param int $user_id   User (0 = current user).
	 */
	public static function can_manage_review( int $review_id, int $user_id = 0 ): bool {
		$course_id = self::row_course( 'reviews', $review_id );
		return $course_id && self::can_manage_course( $course_id, $user_id );
	}

	/**
	 * Use or edit a question: an LMS manager; the manager of the course of the quiz it belongs to;
	 * or the creator of its question bank.
	 *
	 * @param int $question_id Question ID.
	 * @param int $user_id     User (0 = current user).
	 */
	public static function can_manage_question( int $question_id, int $user_id = 0 ): bool {
		global $wpdb;
		$user_id = $user_id ?: get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		if ( self::is_lms_manager( $user_id ) ) {
			return true;
		}
		$q = $wpdb->get_row( $wpdb->prepare( "SELECT quiz_id, bank_id FROM {$wpdb->prefix}learnkit_questions WHERE id = %d", $question_id ) );
		if ( ! $q ) {
			return false;
		}
		if ( (int) $q->quiz_id && self::can_manage_quiz( (int) $q->quiz_id, $user_id ) ) {
			return true;
		}
		if ( (int) $q->bank_id ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT created_by FROM {$wpdb->prefix}learnkit_question_banks WHERE id = %d", (int) $q->bank_id ) ) === $user_id;
		}
		return false;
	}

	/**
	 * Whether a quiz or assignment page may be shown in a course context (the /quiz/{id}/course/{cid}/
	 * and /assignment/{id}/course/{cid}/ pages): 'ok', 'not_found' (the item is not part of that course,
	 * the course content is not visible to the viewer, or the item is unpublished) or 'redirect' (part
	 * of a visible course, but the viewer is neither enrolled nor a manager and it is not a free preview).
	 *
	 * @param string $type      'quiz' or 'assignment'.
	 * @param object $item      Quiz or assignment row.
	 * @param int    $course_id Course resolved for the page.
	 * @param int    $user_id   User (0 = current user).
	 */
	public static function course_item_access( string $type, $item, int $course_id, int $user_id = 0 ): string {
		global $wpdb;
		$user_id = $user_id ?: get_current_user_id();
		if ( ! $item || ! $course_id || 'learnkit_course' !== get_post_type( $course_id ) ) {
			return 'not_found';
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, is_free_preview FROM {$wpdb->prefix}learnkit_curriculum WHERE course_id = %d AND lesson_id = %d AND lesson_type = %s LIMIT 1", $course_id, (int) $item->id, $type ) );
		if ( (int) $item->course_id !== $course_id && ! $row ) {
			return 'not_found';
		}
		if ( self::can_manage_course( $course_id, $user_id ) ) {
			return 'ok';
		}
		$published = 'quiz' === $type ? in_array( $item->status, [ 'published', 'publish' ], true ) : 'publish' === $item->status;
		if ( ! $published || ! self::can_view_course_content( $course_id, $user_id ) ) {
			return 'not_found';
		}
		if ( $user_id && learnkit_is_enrolled( $user_id, $course_id ) ) {
			return 'ok';
		}
		return ( $row && (int) $row->is_free_preview ) ? 'ok' : 'redirect';
	}

	/**
	 * Manage a question bank: its creator or an LMS manager.
	 *
	 * @param int $bank_id Bank ID.
	 * @param int $user_id User (0 = current user).
	 */
	public static function can_manage_bank( int $bank_id, int $user_id = 0 ): bool {
		global $wpdb;
		$user_id = $user_id ?: get_current_user_id();
		$owner   = $wpdb->get_var( $wpdb->prepare( "SELECT created_by FROM {$wpdb->prefix}learnkit_question_banks WHERE id = %d", $bank_id ) );
		if ( null === $owner || ! $user_id ) {
			return false;
		}
		return self::is_lms_manager( $user_id ) || (int) $owner === $user_id;
	}

	/**
	 * Grade or view a quiz attempt as staff: manage the attempt's quiz's course.
	 *
	 * @param int $attempt_id Attempt ID.
	 * @param int $user_id    User (0 = current user).
	 */
	public static function can_grade_attempt( int $attempt_id, int $user_id = 0 ): bool {
		global $wpdb;
		$quiz_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT quiz_id FROM {$wpdb->prefix}learnkit_quiz_attempts WHERE id = %d", $attempt_id ) );
		return $quiz_id && self::can_manage_quiz( $quiz_id, $user_id );
	}

	/**
	 * Grade or view a submission as staff: manage the submission's assignment's course.
	 *
	 * @param int $submission_id Submission ID.
	 * @param int $user_id       User (0 = current user).
	 */
	public static function can_grade_submission( int $submission_id, int $user_id = 0 ): bool {
		global $wpdb;
		$assignment_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT assignment_id FROM {$wpdb->prefix}learnkit_assignment_submissions WHERE id = %d", $submission_id ) );
		return $assignment_id && self::can_manage_assignment( $assignment_id, $user_id );
	}

	/**
	 * See a student's records: the student, an LMS manager, or a manager of a course the
	 * student is enrolled in.
	 *
	 * @param int $student_id Student user ID.
	 * @param int $user_id    User (0 = current user).
	 */
	public static function can_view_student( int $student_id, int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		if ( ! $user_id || ! $student_id ) {
			return false;
		}
		if ( $student_id === $user_id || self::is_lms_manager( $user_id ) ) {
			return true;
		}
		global $wpdb;
		foreach ( Sql::chunks( self::managed_course_ids( $user_id ) ) as $chunk ) {
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d AND course_id IN (" . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ') LIMIT 1', array_merge( [ $student_id ], $chunk ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * List scoping: the rows whose course the user manages (all rows for LMS managers).
	 *
	 * @param array  $rows  Rows (objects or arrays).
	 * @param string $field Course ID field.
	 * @return array
	 */
	public static function scope_rows( array $rows, string $field = 'course_id' ): array {
		if ( self::is_lms_manager() ) {
			return $rows;
		}
		$managed = self::managed_course_ids();
		$out     = [];
		foreach ( $rows as $row ) {
			$cid = (int) ( is_object( $row ) ? ( $row->$field ?? 0 ) : ( $row[ $field ] ?? 0 ) );
			if ( in_array( $cid, $managed, true ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * List scoping: the rows the user created (all rows for LMS managers).
	 *
	 * @param array  $rows  Rows (objects or arrays).
	 * @param string $field Creator field.
	 * @return array
	 */
	public static function own_rows( array $rows, string $field = 'created_by' ): array {
		if ( self::is_lms_manager() ) {
			return $rows;
		}
		$me  = get_current_user_id();
		$out = [];
		foreach ( $rows as $row ) {
			if ( (int) ( is_object( $row ) ? ( $row->$field ?? 0 ) : ( $row[ $field ] ?? 0 ) ) === $me ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * The question bank to open: the requested one if the user may manage it (LMS managers: any,
	 * including 0 = all); otherwise the first of the user's own banks (0 when they have none).
	 *
	 * @param int   $requested Requested bank ID.
	 * @param array $own_banks The user's banks (rows with ->id).
	 */
	public static function allowed_bank( int $requested, array $own_banks ): int {
		if ( self::is_lms_manager() || ( $requested && self::can_manage_bank( $requested ) ) ) {
			return $requested;
		}
		return $own_banks ? (int) ( is_object( $own_banks[0] ) ? $own_banks[0]->id : $own_banks[0]['id'] ) : 0;
	}

	/**
	 * Whether an attachment ID sent by the browser (featured image, thumbnail) may be used:
	 * an existing image attachment the user can read.
	 *
	 * @param int $attachment_id Attachment ID from the request.
	 * @param int $user_id       User (0 = current user).
	 */
	public static function can_use_image( int $attachment_id, int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		return $attachment_id > 0
			&& $user_id
			&& 'attachment' === get_post_type( $attachment_id )
			&& wp_attachment_is_image( $attachment_id )
			&& user_can( $user_id, 'read_post', $attachment_id );
	}

	/**
	 * Courses an instructor manages (authored or co-instructed). Empty for LMS managers' "all"
	 * — callers check is_lms_manager() first.
	 *
	 * @param int $user_id User (0 = current user).
	 * @return int[]
	 */
	public static function managed_course_ids( int $user_id = 0 ): array {
		$user_id = $user_id ?: get_current_user_id();
		if ( ! $user_id ) {
			return [];
		}
		global $wpdb;
		$authored = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'learnkit_course' AND post_author = %d AND post_status NOT IN ('trash','auto-draft')", $user_id ) );
		$co       = $wpdb->get_col( $wpdb->prepare( "SELECT course_id FROM {$wpdb->prefix}learnkit_course_instructors WHERE user_id = %d", $user_id ) );
		return array_values( array_unique( array_map( 'intval', array_merge( (array) $authored, (array) $co ) ) ) );
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
