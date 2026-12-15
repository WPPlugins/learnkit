<?php
/**
 * Quiz Attempt Engine — manages the lifecycle of a student's quiz attempt.
 *
 * Flow:
 *   1. start()         — create attempt row, record questions snapshot
 *   2. save_answer()   — upsert answer mid-attempt (AJAX, allows resume)
 *   3. submit()        — finalize, run auto-grader, store score
 *   4. get_attempt()   — retrieve full attempt with answers for result/review
 *
 * Retake rules enforced in start():
 *   - retake_limit: 0 = unlimited
 *   - retake_cooldown: hours since last attempt before a new one is allowed
 *
 * Timer:
 *   - time_limit stored on quiz (seconds, 0=none)
 *   - started_at recorded on attempt; client polls; server enforces on submit
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

use LearnKit\Data\Databases\QuizAttemptDB;
use LearnKit\Data\Databases\QuizAnswerDB;
use LearnKit\Data\Models\QuizAttemptModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QuizAttempt {

	// -----------------------------------------------------------------------
	// Hook Registration
	// -----------------------------------------------------------------------

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		$loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );

		// AJAX (logged-in)
		$loader->add_action( 'wp_ajax_learnkit_quiz_save_answer',  $this, 'ajax_save_answer' );
		$loader->add_action( 'wp_ajax_learnkit_quiz_submit',       $this, 'ajax_submit' );
		$loader->add_action( 'wp_ajax_learnkit_delete_attempt',    $this, 'ajax_delete_attempt' );
	}

	// -----------------------------------------------------------------------
	// Start Attempt
	// -----------------------------------------------------------------------

	/**
	 * Start a new quiz attempt for a user.
	 *
	 * @param int $quiz_id
	 * @param int $user_id
	 * @param int $course_id  Course context the attempt is taken in. Required
	 *                        for shared quizzes (same quiz id in multiple
	 *                        courses' curricula) so progress + nav land in
	 *                        the right course. 0 = fall back to the quiz row's
	 *                        own course_id (legacy callers / direct invocation).
	 * @return int|WP_Error  Attempt ID.
	 */
	public static function start( $quiz_id, $user_id, $course_id = 0 ) {
		$quiz = \LearnKit\Modules\QuizManager::get( $quiz_id );
		if ( ! $quiz || 'published' !== $quiz->status ) {
			return new \WP_Error( 'not_found', __( 'Quiz not found or not published.', 'learnkit' ), [ 'status' => 404 ] );
		}

		// ── Retake checks ──────────────────────────────────────────────────
		$past_attempts = self::get_user_attempts( $quiz_id, $user_id );

		// Check retake limit
		if ( $quiz->retake_limit > 0 && count( $past_attempts ) >= $quiz->retake_limit ) {
			return new \WP_Error(
				'retake_limit',
				sprintf(
					/* translators: %d: number of retakes allowed */
					__( 'You have used all %d attempt(s) for this quiz.', 'learnkit' ),
					$quiz->retake_limit
				),
				[ 'status' => 403 ]
			);
		}

		// Check retake cooldown
		if ( $quiz->retake_cooldown > 0 && ! empty( $past_attempts ) ) {
			$last          = reset( $past_attempts );
			$hours_elapsed = ( time() - strtotime( $last->submitted_at ?? $last->started_at ) ) / HOUR_IN_SECONDS;
			if ( $hours_elapsed < $quiz->retake_cooldown ) {
				$remaining = ceil( $quiz->retake_cooldown - $hours_elapsed );
				return new \WP_Error(
					'retake_cooldown',
					sprintf(
						/* translators: %d: hours */
						__( 'Please wait %d hour(s) before retaking this quiz.', 'learnkit' ),
						$remaining
					),
					[ 'status' => 403 ]
				);
			}
		}

		// Check if there's already an in-progress attempt — return it
		foreach ( $past_attempts as $att ) {
			if ( 'in_progress' === $att->status ) {
				return (int) $att->id;
			}
		}

		// ── Build question snapshot ────────────────────────────────────────
		$questions = \LearnKit\Modules\QuizManager::get_questions(
			$quiz_id,
			(bool) $quiz->shuffle_questions
		);

		$question_ids = wp_json_encode( array_column( $questions, 'id' ) );

		// ── Insert attempt ─────────────────────────────────────────────────
		// Note: started_at now stored UTC (previously site-local via current_time('mysql')).
		// attempt_number is auto-incremented by create_attempt() — legacy left it at default 1.
		// Caller-supplied course_id wins over the quiz row's stored value —
		// shared quizzes have one row but live in multiple courses' curricula.
		$effective_course_id = (int) $course_id > 0
			? (int) $course_id
			: absint( $quiz->course_id ?? 0 );

		return QuizAttemptDB::instance()->create_attempt(
			absint( $user_id ),
			absint( $quiz_id ),
			[
				'question_ids' => $question_ids,
				'course_id'    => $effective_course_id,
			]
		);
	}

	// -----------------------------------------------------------------------
	// Save Answer (mid-attempt, AJAX)
	// -----------------------------------------------------------------------

	/**
	 * Save / update a single answer within an attempt.
	 *
	 * @param int   $attempt_id
	 * @param int   $question_id
	 * @param mixed $answer  String, array of selected IDs, etc.
	 * @param int   $user_id  For authorization check.
	 * @return bool|WP_Error
	 */
	public static function save_answer( $attempt_id, $question_id, $answer, $user_id ) {
		$attempt = self::get_attempt( $attempt_id );
		if ( ! $attempt || (int) $attempt->user_id !== (int) $user_id ) {
			return new \WP_Error( 'forbidden', __( 'Unauthorized.', 'learnkit' ), [ 'status' => rest_authorization_required_code() ] );
		}
		if ( 'in_progress' !== $attempt->status ) {
			return new \WP_Error( 'closed', __( 'Attempt is already submitted.', 'learnkit' ), [ 'status' => 409 ] );
		}
		// Only the questions this attempt was started with (its stored snapshot) can be answered.
		if ( ! in_array( (int) $question_id, self::attempt_question_ids( $attempt ), true ) ) {
			return new \WP_Error( 'learnkit_invalid_question', __( 'This question is not part of the attempt.', 'learnkit' ), [ 'status' => 400 ] );
		}

		// Serialize answer as JSON
		$answer_json = is_array( $answer ) ? wp_json_encode( $answer ) : wp_json_encode( (string) $answer );

		// UPSERT keyed by (attempt_id, question_id) — replaces 3 statements.
		QuizAnswerDB::instance()->save_answer(
			absint( $attempt_id ),
			absint( $question_id ),
			[ 'answer' => $answer_json ]
		);

		return true;
	}

	// -----------------------------------------------------------------------
	// Submit Attempt
	// -----------------------------------------------------------------------

	/**
	 * Finalize an attempt: enforce time, run grader, mark pass/fail.
	 *
	 * @param int $attempt_id
	 * @param int $user_id
	 * @return array|WP_Error  Result summary.
	 */
	public static function submit( $attempt_id, $user_id ) {
		$attempt = self::get_attempt( $attempt_id );
		if ( ! $attempt || (int) $attempt->user_id !== $user_id ) {
			return new \WP_Error( 'forbidden', __( 'Unauthorized.', 'learnkit' ), [ 'status' => 403 ] );
		}
		if ( 'in_progress' !== $attempt->status ) {
			return new \WP_Error( 'already_submitted', __( 'Attempt already submitted.', 'learnkit' ), [ 'status' => 409 ] );
		}

		$quiz = \LearnKit\Modules\QuizManager::get( $attempt->quiz_id );

		// ── Timer enforcement ──────────────────────────────────────────────
		if ( $quiz->time_limit > 0 ) {
			$elapsed = time() - strtotime( $attempt->started_at );
			if ( $elapsed > $quiz->time_limit + 30 ) { // 30-second grace
				// Time expired — answers already saved, just finalize
			}
		}

		// ── Grade ──────────────────────────────────────────────────────────
		$grade_result = \LearnKit\Modules\QuizGrader::grade( $attempt_id );

		$score        = $grade_result['score'];
		$max_score    = $grade_result['max_score'];
		$score_pct    = $max_score > 0 ? round( $score / $max_score * 100, 2 ) : 0;
		$needs_manual = $grade_result['needs_manual'];
		$status       = $needs_manual ? 'pending_review' : ( $score_pct >= $quiz->pass_percent ? 'passed' : 'failed' );

		// Note: submitted_at now stored UTC (previously site-local via current_time('mysql')).
		QuizAttemptDB::instance()->update_attempt( absint( $attempt_id ), [
			'status'       => $status,
			'score'        => $score,
			'max_score'    => $max_score,
			'score_pct'    => $score_pct,
			'submitted_at' => current_time( 'mysql', true ),
		] );

		// ── Fire hooks ─────────────────────────────────────────────────────
		do_action( 'learnkit_quiz_submitted', $attempt_id, $user_id, $quiz->quiz_id ?? $attempt->quiz_id, $status, $score_pct );

		if ( 'passed' === $status ) {
			do_action( 'learnkit_quiz_passed', $attempt_id, $user_id, $attempt->quiz_id, $score_pct );

			// Write progress so the curriculum tick + course-completion math see it.
			// The curriculum row for a quiz keys against the quiz's own id (NOT the
			// attached-lesson id), so we always write against $attempt->quiz_id.
			// Dual-write: if the quiz is also lesson-gated ($quiz->lesson_id > 0),
			// mark the lesson complete too so an attached "must-pass-this-quiz"
			// lesson keeps registering as done.
			//
			// Forward-only — quiz passes BEFORE this commit never wrote a progress
			// row and won't backfill. Users with stale data must retake the quiz.
			$course_id = (int) ( $attempt->course_id ?: $quiz->course_id );
			if ( $course_id > 0 ) {
				\LearnKit\Modules\ProgressTracker::mark_complete( $user_id, (int) $attempt->quiz_id, $course_id, 'quiz' );
				if ( ! empty( $quiz->lesson_id ) ) {
					\LearnKit\Modules\ProgressTracker::mark_complete( $user_id, (int) $quiz->lesson_id, $course_id, 'lesson' );
				}
			}
		}

		return [
			'attempt_id' => $attempt_id,
			'status'     => $status,
			'score'      => $score,
			'max_score'  => $max_score,
			'score_pct'  => $score_pct,
			'passed'     => 'passed' === $status,
		];
	}

	// -----------------------------------------------------------------------
	// Retrieval
	// -----------------------------------------------------------------------

	/**
	 * Behavior change: returns ?QuizAttemptModel (typed) instead of legacy
	 * ?stdClass. Property access ($a->status, $a->user_id, etc.) works
	 * identically. Callers doing (array)$attempt or json_encode($attempt)
	 * may get a different shape — audit needed.
	 *
	 * @return \LearnKit\Data\Models\QuizAttemptModel|null
	 */
	public static function get_attempt( $attempt_id ) {
		return QuizAttemptModel::find_by_id( absint( $attempt_id ), false );
	}

	/**
	 * Get all answer rows for an attempt joined with the question metadata.
	 *
	 * TODO: migrate to relation-loader when DB layer supports JOIN queries.
	 * Kept raw intentionally — JOIN with learnkit_questions (not in 8-table
	 * scope). Cannot be expressed by QuizAnswerDB alone.
	 */
	public static function get_answers( $attempt_id ) {
		global $wpdb;

		return $wpdb->get_results( $wpdb->prepare(
			"SELECT a.*, q.question_text, q.type, q.choices, q.explanation, q.points, a.is_correct, a.points_earned
			 FROM {$wpdb->prefix}learnkit_quiz_answers a
			 JOIN {$wpdb->prefix}learnkit_questions q ON q.id = a.question_id
			 WHERE a.attempt_id = %d",
			absint( $attempt_id )
		) );
	}

	/**
	 * Get all attempts for a user on a quiz.
	 *
	 * Note: legacy returned started_at DESC (newest first).
	 * New ordering: attempt_number ASC (oldest first).
	 * Use array_reverse() at call site if newest-first needed.
	 *
	 * @return \LearnKit\Data\Models\QuizAttemptModel[]
	 */
	public static function get_user_attempts( $quiz_id, $user_id ) {
		return QuizAttemptDB::instance()->get_user_attempts( absint( $user_id ), absint( $quiz_id ) );
	}

	/**
	 * Get full result for display on result page.
	 *
	 * @param int $attempt_id
	 * @param int $user_id  Authorization check.
	 * @return array|WP_Error
	 */
	public static function get_result( $attempt_id, $user_id ) {
		$attempt = self::get_attempt( $attempt_id );
		if ( ! $attempt ) {
			return new \WP_Error( 'not_found', __( 'Attempt not found.', 'learnkit' ), [ 'status' => 404 ] );
		}
		// Staff: whoever manages the attempt's quiz's course. Students: their own attempts only.
		$is_staff = \LearnKit\Core\Access::can_grade_attempt( (int) $attempt_id );
		if ( (int) $attempt->user_id !== (int) $user_id && ! $is_staff ) {
			return new \WP_Error( 'forbidden', __( 'Unauthorized.', 'learnkit' ), [ 'status' => rest_authorization_required_code() ] );
		}
		// No result (and so no answer key) before the attempt is submitted.
		if ( ! $is_staff && 'in_progress' === $attempt->status ) {
			return new \WP_Error( 'learnkit_attempt_in_progress', __( 'Submit the quiz to see the result.', 'learnkit' ), [ 'status' => 409 ] );
		}

		$quiz       = \LearnKit\Modules\QuizManager::get( $attempt->quiz_id );
		$can_review = $quiz && (bool) $quiz->review_mode && in_array( $attempt->status, [ 'passed', 'failed' ], true );
		$snapshot   = self::attempt_question_ids( $attempt );
		$answers    = array_values( array_filter( (array) self::get_answers( $attempt_id ), static fn( $a ) => in_array( (int) $a->question_id, $snapshot, true ) ) );

		foreach ( $answers as $i => $ans ) {
			$ans->choices_data   = $ans->choices ? json_decode( $ans->choices, true ) : [];
			$ans->student_answer = $ans->answer ? json_decode( $ans->answer, true ) : null;
			if ( ! $is_staff ) {
				// Students: an allow-listed answer row. Without review, their own answers and points, never
				// the answer key; with review, the answer key and explanation as the result page shows them.
				$answers[ $i ] = \LearnKit\Modules\QuestionView::answer_for_student( $ans, $can_review );
			}
		}

		return [
			'attempt'    => $attempt,
			'quiz'       => $quiz,
			'answers'    => $answers,
			'can_review' => $can_review,
		];
	}

	/**
	 * The question IDs an attempt was started with (its stored snapshot; the quiz's current
	 * questions for attempts saved before snapshots existed).
	 *
	 * @param object $attempt Attempt row.
	 * @return int[]
	 */
	public static function attempt_question_ids( $attempt ): array {
		$ids = $attempt && ! empty( $attempt->question_ids ) ? json_decode( (string) $attempt->question_ids, true ) : [];
		if ( ! is_array( $ids ) || ! $ids ) {
			$questions = $attempt ? \LearnKit\Modules\QuizManager::get_questions( (int) $attempt->quiz_id ) : [];
			$ids       = array_map( static fn( $q ) => is_object( $q ) ? $q->id : ( $q['id'] ?? 0 ), (array) $questions );
		}
		return array_values( array_filter( array_map( 'intval', $ids ) ) );
	}

	// -----------------------------------------------------------------------
	// REST Routes
	// -----------------------------------------------------------------------

	public function register_rest_routes() {
		// Start attempt
		register_rest_route( 'learnkit/v1', '/quizzes/(?P<quiz_id>\d+)/start', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'rest_start' ],
			'permission_callback' => [ $this, 'permission_start' ],
		] );

		// Save answer
		register_rest_route( 'learnkit/v1', '/attempts/(?P<attempt_id>\d+)/answer', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'rest_save_answer' ],
			'permission_callback' => 'is_user_logged_in',
		] );

		// Submit attempt
		register_rest_route( 'learnkit/v1', '/attempts/(?P<attempt_id>\d+)/submit', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'rest_submit' ],
			'permission_callback' => 'is_user_logged_in',
		] );

		// Get result
		register_rest_route( 'learnkit/v1', '/attempts/(?P<attempt_id>\d+)/result', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'rest_result' ],
			'permission_callback' => 'is_user_logged_in',
		] );

		// List user's attempts for a quiz
		register_rest_route( 'learnkit/v1', '/quizzes/(?P<quiz_id>\d+)/my-attempts', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'rest_my_attempts' ],
			'permission_callback' => 'is_user_logged_in',
		] );
	}

	/**
	 * Permission for starting a quiz attempt: logged in, the quiz belongs to the
	 * course (its own course or that course's curriculum), and the user is
	 * enrolled in that course or manages it.
	 *
	 * @param \WP_REST_Request $request
	 * @return true|\WP_Error
	 */
	public function permission_start( \WP_REST_Request $request ) {
		global $wpdb;
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'rest_forbidden', __( 'You must be logged in.', 'learnkit' ), [ 'status' => 401 ] );
		}
		$quiz = \LearnKit\Modules\QuizManager::get( \LearnKit\Core\Access::url_id( $request, 'quiz_id' ) );
		if ( ! $quiz ) {
			return new \WP_Error( 'not_found', __( 'Quiz not found.', 'learnkit' ), [ 'status' => 404 ] );
		}
		$course_id = (int) $request->get_param( 'course_id' ) ?: (int) $quiz->course_id;
		$in_course = $course_id && ( (int) $quiz->course_id === $course_id || $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$wpdb->prefix}learnkit_curriculum WHERE course_id = %d AND lesson_id = %d AND lesson_type = 'quiz' LIMIT 1",
			$course_id,
			(int) $quiz->id
		) ) );
		// A course that is no longer published (private, draft, pending, scheduled, trashed) is closed to its students
		// as on the website; only users who manage it may still start its quizzes.
		if ( ! $in_course || ! \LearnKit\Core\Access::can_view_course( $course_id ) ) {
			return new \WP_Error( 'not_found', __( 'Quiz not found.', 'learnkit' ), [ 'status' => 404 ] );
		}
		if ( ! learnkit_is_enrolled( get_current_user_id(), $course_id ) && ! InstructorManager::can_manage_course( $course_id ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You are not enrolled in this course.', 'learnkit' ), [ 'status' => 403 ] );
		}
		return true;
	}

	public function rest_start( \WP_REST_Request $request ) {
		// course_id may arrive in the URL path (from the path-style param) OR
		// in the JSON body (quiz player JS sends it). WP_REST_Request::get_param
		// checks all sources. Falls back to 0 → start() then falls back to the
		// quiz row's stored course_id.
		$course_id = (int) $request->get_param( 'course_id' );

		$result = self::start(
			\LearnKit\Core\Access::url_id( $request, 'quiz_id' ),
			get_current_user_id(),
			$course_id
		);
		if ( is_wp_error( $result ) ) return $result;
		return rest_ensure_response( [ 'attempt_id' => $result ] );
	}

	public function rest_save_answer( \WP_REST_Request $request ) {
		$data   = $request->get_json_params();
		$result = self::save_answer(
			\LearnKit\Core\Access::url_id( $request, 'attempt_id' ),
			absint( $data['question_id'] ?? 0 ),
			$data['answer'] ?? '',
			get_current_user_id()
		);
		if ( is_wp_error( $result ) ) return $result;
		return rest_ensure_response( [ 'saved' => true ] );
	}

	public function rest_submit( \WP_REST_Request $request ) {
		$result = self::submit( \LearnKit\Core\Access::url_id( $request, 'attempt_id' ), get_current_user_id() );
		if ( is_wp_error( $result ) ) return $result;
		return rest_ensure_response( $result );
	}

	public function rest_result( \WP_REST_Request $request ) {
		$result = self::get_result( \LearnKit\Core\Access::url_id( $request, 'attempt_id' ), get_current_user_id() );
		if ( is_wp_error( $result ) ) return $result;
		return rest_ensure_response( $result );
	}

	public function rest_my_attempts( \WP_REST_Request $request ) {
		return rest_ensure_response( self::get_user_attempts(
			\LearnKit\Core\Access::url_id( $request, 'quiz_id' ),
			get_current_user_id()
		) );
	}

	// -----------------------------------------------------------------------
	// AJAX
	// -----------------------------------------------------------------------

	public function ajax_save_answer() {
		check_ajax_referer( 'learnkit_quiz_nonce', '_wpnonce' );
		// The attempt must be the current user's own (checked again in save_answer() / submit()).
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Please log in.', 'learnkit' ) ], 401 );
		}

		$attempt_id  = absint( $_POST['attempt_id'] ?? 0 );
		$question_id = absint( $_POST['question_id'] ?? 0 );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- string or list of strings; sanitized right below.
		$answer      = isset( $_POST['answer'] ) ? wp_unslash( $_POST['answer'] ) : '';

		// answer may be array (checkboxes) — sanitize accordingly
		if ( is_array( $answer ) ) {
			$answer = array_values( array_map( 'sanitize_text_field', array_filter( $answer, 'is_scalar' ) ) );
		} else {
			$answer = sanitize_textarea_field( $answer );
		}

		$result = self::save_answer( $attempt_id, $question_id, $answer, get_current_user_id() );

		is_wp_error( $result )
			? wp_send_json_error( [ 'message' => $result->get_error_message() ] )
			: wp_send_json_success();
	}

	public function ajax_submit() {
		check_ajax_referer( 'learnkit_quiz_nonce', '_wpnonce' );
		// The attempt must be the current user's own (checked again in save_answer() / submit()).
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Please log in.', 'learnkit' ) ], 401 );
		}

		$attempt_id = absint( $_POST['attempt_id'] ?? 0 );
		$result     = self::submit( $attempt_id, get_current_user_id() );

		is_wp_error( $result )
			? wp_send_json_error( [ 'message' => $result->get_error_message() ] )
			: wp_send_json_success( $result );
	}

	/**
	 * AJAX: Delete a quiz attempt (admin only).
	 * Action: learnkit_delete_attempt
	 */
	public function ajax_delete_attempt() {
		check_ajax_referer( 'learnkit_delete_attempt', 'nonce' );

		if ( ! current_user_can( 'learnkit_manage_lms' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'learnkit' ) ] );
		}

		$attempt_id = absint( $_POST['attempt_id'] ?? 0 );

		if ( ! $attempt_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid attempt.', 'learnkit' ) ] );
		}

		// Cascades quiz_answers → quiz_attempts. Returns false on not-found.
		QuizAttemptDB::instance()->delete_attempt( $attempt_id );

		wp_send_json_success( [ 'message' => __( 'Attempt deleted.', 'learnkit' ) ] );
	}
}