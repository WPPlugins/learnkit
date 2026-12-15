<?php
/**
 * Quiz Grader — auto-grades objective question types and provides manual grading UI support.
 *
 * Auto-graded types:
 *   mcq, multiple_select, true_false, fill_blank, ordering, matching, image_choice
 *
 * Manually graded types:
 *   essay, short_answer (configurable), hotspot (configurable)
 *
 * Partial scoring:
 *   - multiple_select: award points proportional to correct selections
 *   - fill_blank: each blank worth equal fraction
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

use LearnKit\Data\Databases\QuizAttemptDB;
use LearnKit\Data\Databases\QuizAnswerDB;
use LearnKit\Data\Filters\QuizAttemptFilter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QuizGrader {

	// No manual types — all quiz questions are auto-graded (essays belong in Assignments).
	const MANUAL_TYPES = [];

	// -----------------------------------------------------------------------
	// Hook Registration
	// -----------------------------------------------------------------------

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		$loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
	}

	// -----------------------------------------------------------------------
	// Auto-grading
	// -----------------------------------------------------------------------

	/**
	 * Grade all answers in an attempt.
	 *
	 * @param int $attempt_id
	 * @return array {
	 *   @type float $score
	 *   @type float $max_score
	 *   @type bool  $needs_manual  True if any essay/short_answer present.
	 * }
	 */
	public static function grade( $attempt_id ) {
		global $wpdb;

		// TODO: migrate to relation-loader when DB layer supports JOIN queries.
		// Kept raw — JOIN with learnkit_questions (not in 8-table scope) needed
		// for q.type, q.choices, q.points per answer.
		$answers = $wpdb->get_results( $wpdb->prepare(
			"SELECT a.id, a.question_id, a.answer,
			        q.type, q.choices, q.points AS max_points
			 FROM {$wpdb->prefix}learnkit_quiz_answers a
			 JOIN {$wpdb->prefix}learnkit_questions q ON q.id = a.question_id
			 WHERE a.attempt_id = %d",
			absint( $attempt_id )
		) );

		// Also account for questions in the attempt that have no answer row yet
		$attempt       = \LearnKit\Modules\QuizAttempt::get_attempt( $attempt_id );
		$question_ids  = $attempt ? json_decode( $attempt->question_ids, true ) : [];

		// Only answers to the attempt's own questions (its snapshot) count.
		$snapshot = $attempt ? \LearnKit\Modules\QuizAttempt::attempt_question_ids( $attempt ) : [];
		$answers  = array_values( array_filter( (array) $answers, static fn( $a ) => in_array( (int) $a->question_id, $snapshot, true ) ) );

		// Also fetch max_score from quiz_questions override (per-quiz point values).
		// TODO: migrate later — `learnkit_quiz_questions` is unmapped (not in 8-table scope).
		$qq_points = [];
		foreach ( \LearnKit\Core\Sql::chunks( $question_ids ?: [] ) as $chunk ) {
			$qq_rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT question_id, points FROM {$wpdb->prefix}learnkit_quiz_questions WHERE quiz_id = %d AND question_id IN (" . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ')',
				array_merge( [ (int) $attempt->quiz_id ], $chunk )
			) );
			foreach ( (array) $qq_rows as $r ) {
				$qq_points[ $r->question_id ] = (float) $r->points;
			}
		}

		$total_score     = 0.0;
		$max_score       = 0.0;
		$needs_manual    = false;

		// Note: each save_answer() flushes the quiz_answers
		// cache group. In large quizzes this fires N times.
		// Future optimization: batch-mode flush suppression.
		foreach ( $answers as $ans ) {
			$max_pts  = isset( $qq_points[ $ans->question_id ] ) ? $qq_points[ $ans->question_id ] : (float) $ans->max_points;
			$max_score += $max_pts;

			$student_answer = json_decode( $ans->answer, true );
			$choices        = $ans->choices ? json_decode( $ans->choices, true ) : [];

			if ( in_array( $ans->type, self::MANUAL_TYPES, true ) ) {
				// Manual — don't award points yet; flag for instructor
				$needs_manual = true;
				$is_correct   = null;
				$earned       = 0.0;
			} else {
				[ $is_correct, $earned ] = self::grade_answer( $ans->type, $student_answer, $choices, $max_pts );
				$total_score += $earned;
			}

			// Update the answer row with grading data — UPSERT by (attempt_id, question_id).
			QuizAnswerDB::instance()->save_answer(
				absint( $attempt_id ),
				(int) $ans->question_id,
				[
					'is_correct'    => is_null( $is_correct ) ? null : (int) $is_correct,
					'points_earned' => $earned,
				]
			);
		}

		// Add max_score for unanswered questions
		if ( $question_ids ) {
			$answered_ids = array_column( $answers, 'question_id' );
			$unanswered   = array_diff( $question_ids, $answered_ids );
			foreach ( $unanswered as $qid ) {
				$q = \LearnKit\Modules\QuestionBank::get( $qid );
				if ( $q ) {
					$max_score += isset( $qq_points[ $qid ] ) ? $qq_points[ $qid ] : (float) $q->points;
				}
			}
		}

		return [
			'score'        => $total_score,
			'max_score'    => $max_score,
			'needs_manual' => $needs_manual,
		];
	}

	/**
	 * Grade a single answer for an objective question type.
	 *
	 * @param string $type
	 * @param mixed  $student_answer  Decoded from JSON.
	 * @param array  $choices         Decoded from JSON.
	 * @param float  $max_pts
	 * @return array [bool $is_correct, float $earned]
	 */
	public static function grade_answer( $type, $student_answer, $choices, $max_pts ) {
		switch ( $type ) {

			case 'mcq':
			case 'true_false':
			case 'image_choice':
				// Student submits single text matching 'text' of a correct choice.
				// Choices are stored with key 'correct' (bool) from the quiz builder JS.
				// The answer key always comes from the stored question ($choices); the student's answer is
				// only ever compared with it, and anything but a plain value counts as no answer.
				$correct       = array_filter( $choices, fn( $c ) => ! empty( $c['correct'] ) || ! empty( $c['is_correct'] ) );
				$correct_texts = array_column( array_values( $correct ), 'text' );
				$is_correct    = in_array( is_scalar( $student_answer ) ? (string) $student_answer : '', $correct_texts, true );
				return [ $is_correct, $is_correct ? $max_pts : 0.0 ];

			case 'multiple_select':
				// Student submits array of selected texts; partial credit
				if ( ! is_array( $student_answer ) ) $student_answer = [];
				$student_answer  = array_values( array_filter( $student_answer, 'is_scalar' ) );
				$correct_texts   = array_column( array_filter( $choices, fn( $c ) => ! empty( $c['correct'] ) || ! empty( $c['is_correct'] ) ), 'text' );
				$incorrect_texts = array_column( array_filter( $choices, fn( $c ) => empty( $c['correct'] ) && empty( $c['is_correct'] ) ), 'text' );
				$correct_selected   = count( array_intersect( $student_answer, $correct_texts ) );
				$incorrect_selected = count( array_intersect( $student_answer, $incorrect_texts ) );
				$total_correct      = count( $correct_texts );
				// Partial score: correct_selected/total_correct minus penalty for wrong picks
				$ratio = $total_correct > 0
					? max( 0, ( $correct_selected - $incorrect_selected ) / $total_correct )
					: 0;
				$earned = round( $max_pts * $ratio, 2 );
				return [ $ratio >= 1, $earned ];

			case 'fill_blank':
				// Choices: [{ "answer": "expected" }, ...]
				if ( ! is_array( $student_answer ) ) $student_answer = [ $student_answer ];
				$blanks = count( $choices );
				if ( 0 === $blanks ) return [ false, 0.0 ];
				$pts_per_blank = $max_pts / $blanks;
				$earned = 0.0;
				$all_correct = true;
				foreach ( $choices as $i => $c ) {
					$expected = strtolower( trim( $c['answer'] ?? '' ) );
					$given    = strtolower( trim( is_scalar( $student_answer[ $i ] ?? '' ) ? (string) ( $student_answer[ $i ] ?? '' ) : '' ) );
					if ( $expected === $given ) {
						$earned += $pts_per_blank;
					} else {
						$all_correct = false;
					}
				}
				return [ $all_correct, round( $earned, 2 ) ];

			case 'hotspot':
				// Student submits { x, y } coordinates; check if inside any correct region. The regions come
				// from the stored question only; anything else the student sends (e.g. "regions") is ignored.
				if ( ! is_array( $student_answer ) ) return [ false, 0.0 ];
				$regions = $choices['regions'] ?? [];
				$x = is_scalar( $student_answer['x'] ?? null ) ? (float) $student_answer['x'] : -1.0;
				$y = is_scalar( $student_answer['y'] ?? null ) ? (float) $student_answer['y'] : -1.0;
				foreach ( $regions as $r ) {
					if ( $x >= $r['x'] && $x <= $r['x'] + $r['w'] && $y >= $r['y'] && $y <= $r['y'] + $r['h'] ) {
						return [ true, $max_pts ];
					}
				}
				return [ false, 0.0 ];

			default:
				return [ null, 0.0 ]; // Unknown type
		}
	}

	// -----------------------------------------------------------------------
	// Manual Grading
	// -----------------------------------------------------------------------

	/**
	 * Instructor grades a single answer (essay/short_answer).
	 *
	 * @param int    $answer_id
	 * @param float  $points_earned
	 * @param string $feedback
	 */
	public static function manual_grade_answer( $answer_id, $points_earned, $feedback = '' ) {
		QuizAnswerDB::instance()->update_by_id( absint( $answer_id ), [
			'points_earned'    => max( 0, (float) $points_earned ),
			'instructor_notes' => sanitize_textarea_field( $feedback ),
			'is_correct'       => null, // Essay doesn't have binary correct
		] );
	}

	/**
	 * After all manual answers are graded, finalize the attempt score and status.
	 *
	 * @param int $attempt_id
	 * @return array { status, score, max_score, score_pct }
	 */
	public static function finalize_manual_grading( $attempt_id ) {
		global $wpdb;

		$attempt = \LearnKit\Modules\QuizAttempt::get_attempt( $attempt_id );
		if ( ! $attempt ) return [];

		$quiz = \LearnKit\Modules\QuizManager::get( $attempt->quiz_id );

		// Sum all earned points (cached aggregation)
		$score = QuizAnswerDB::instance()->get_attempt_score( absint( $attempt_id ) );

		// TODO: migrate to relation-loader when DB layer supports JOIN queries.
		// Kept raw — JOIN with learnkit_questions (not in 8-table scope) for SUM(q.points).
		$max_score = (float) $wpdb->get_var( $wpdb->prepare(
			"SELECT SUM(q.points)
			 FROM {$wpdb->prefix}learnkit_quiz_answers a
			 JOIN {$wpdb->prefix}learnkit_questions q ON q.id = a.question_id
			 WHERE a.attempt_id = %d",
			absint( $attempt_id )
		) );

		$score_pct = $max_score > 0 ? round( $score / $max_score * 100, 2 ) : 0;
		$status    = $score_pct >= $quiz->pass_percent ? 'passed' : 'failed';

		QuizAttemptDB::instance()->update_attempt( absint( $attempt_id ), [
			'status'    => $status,
			'score'     => $score,
			'max_score' => $max_score,
			'score_pct' => $score_pct,
		] );

		do_action( 'learnkit_quiz_manually_graded', $attempt_id, $attempt->user_id, $attempt->quiz_id, $status, $score_pct );

		if ( 'passed' === $status ) {
			do_action( 'learnkit_quiz_passed', $attempt_id, $attempt->user_id, $attempt->quiz_id, $score_pct );
		}

		return compact( 'status', 'score', 'max_score', 'score_pct' );
	}

	/**
	 * Get all attempts requiring manual grading (pending_review).
	 *
	 * @param int $quiz_id  Optional filter.
	 * @param int $per_page
	 * @param int $page
	 * @return array { attempts: object[], total: int }
	 */
	public static function get_pending_review( $quiz_id = 0, $per_page = 20, $page = 1 ) {
		global $wpdb;   // needed for the kept-raw JOIN query below

		$offset = ( $page - 1 ) * $per_page;

		// Pending-review count (all quizzes when $quiz_id is 0).
		$count_quiz = $quiz_id ? absint( $quiz_id ) : 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- grading queue count, read live.
		$total      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_attempts WHERE status = %s AND ( %d = 0 OR quiz_id = %d )", QuizAttemptFilter::STATUS_PENDING_REVIEW, $count_quiz, $count_quiz ) );

		// TODO: migrate to relation-loader when DB layer supports JOIN queries.
		// Kept raw — 3-table JOIN (quiz_attempts + users + quizzes — both unmapped).
		if ( $quiz_id ) {
			$attempts = $wpdb->get_results( $wpdb->prepare(
				"SELECT a.*, u.display_name, u.user_email, q.title AS quiz_title
				 FROM {$wpdb->prefix}learnkit_quiz_attempts a
				 JOIN {$wpdb->users} u ON u.ID = a.user_id
				 JOIN {$wpdb->prefix}learnkit_quizzes q ON q.id = a.quiz_id
				 WHERE a.status = 'pending_review' AND a.quiz_id = %d
				 ORDER BY a.submitted_at ASC
				 LIMIT %d OFFSET %d",
				absint( $quiz_id ), $per_page, $offset
			) );
		} else {
			$attempts = $wpdb->get_results( $wpdb->prepare(
				"SELECT a.*, u.display_name, u.user_email, q.title AS quiz_title
				 FROM {$wpdb->prefix}learnkit_quiz_attempts a
				 JOIN {$wpdb->users} u ON u.ID = a.user_id
				 JOIN {$wpdb->prefix}learnkit_quizzes q ON q.id = a.quiz_id
				 WHERE a.status = 'pending_review'
				 ORDER BY a.submitted_at ASC
				 LIMIT %d OFFSET %d",
				$per_page, $offset
			) );
		}

		return [ 'attempts' => $attempts, 'total' => $total ];
	}

	// -----------------------------------------------------------------------
	// REST Routes (manual grading)
	// -----------------------------------------------------------------------

	public function register_rest_routes() {
		register_rest_route( 'learnkit/v1', '/attempts/(?P<attempt_id>\d+)/grade', [
			'methods'             => \WP_REST_Server::EDITABLE,
			'callback'            => [ $this, 'rest_manual_grade' ],
			'permission_callback' => [ $this, 'permission_grade_attempt' ],
		] );

		register_rest_route( 'learnkit/v1', '/attempts/(?P<attempt_id>\d+)/finalize-grading', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'rest_finalize' ],
			'permission_callback' => [ $this, 'permission_grade_attempt' ],
		] );

		register_rest_route( 'learnkit/v1', '/quizzes/pending-review', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'rest_pending_review' ],
			'permission_callback' => [ $this, 'permission_instructor' ],
		] );
	}

	public function permission_instructor() {
		return current_user_can( 'learnkit_manage_lms' ) || current_user_can( 'learnkit_instructor' ) || current_user_can( 'manage_options' );
	}

	/** Whether the current user manages every course (administrator or LMS manager). */
	private static function is_lms_admin() {
		return current_user_can( 'manage_options' ) || current_user_can( 'learnkit_manage_lms' );
	}

	/** Whether the current user may grade attempts of this quiz: it belongs to a course they manage. */
	private static function can_grade_quiz( $quiz_id ) {
		if ( self::is_lms_admin() ) {
			return true;
		}
		$quiz = \LearnKit\Modules\QuizManager::get( (int) $quiz_id );
		return $quiz && InstructorManager::can_manage_course( (int) $quiz->course_id );
	}

	/**
	 * Permission for grading one attempt: the attempt exists and its quiz belongs
	 * to a course the current user owns or co-teaches (or the user is an
	 * administrator / LMS manager).
	 *
	 * @param \WP_REST_Request $request
	 * @return true|\WP_Error
	 */
	public function permission_grade_attempt( \WP_REST_Request $request ) {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'rest_forbidden', __( 'You must be logged in.', 'learnkit' ), [ 'status' => 401 ] );
		}
		$attempt = \LearnKit\Modules\QuizAttempt::get_attempt( \LearnKit\Core\Access::url_id( $request, 'attempt_id' ) );
		if ( ! $attempt ) {
			return new \WP_Error( 'not_found', __( 'Attempt not found.', 'learnkit' ), [ 'status' => 404 ] );
		}
		if ( ! self::can_grade_quiz( (int) $attempt->quiz_id ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You cannot grade attempts for this course.', 'learnkit' ), [ 'status' => 403 ] );
		}
		return true;
	}

	public function rest_manual_grade( \WP_REST_Request $request ) {
		global $wpdb;
		$attempt_id = \LearnKit\Core\Access::url_id( $request, 'attempt_id' );
		$answer_id  = absint( $request->get_param( 'answer_id' ) );
		$points     = $request->get_param( 'points_earned' );

		// The answer must belong to this attempt; the score is capped by the question's points.
		$answer = $wpdb->get_row( $wpdb->prepare(
			"SELECT a.attempt_id, q.points
			 FROM {$wpdb->prefix}learnkit_quiz_answers a
			 LEFT JOIN {$wpdb->prefix}learnkit_questions q ON q.id = a.question_id
			 WHERE a.id = %d",
			$answer_id
		) );
		if ( ! $answer || (int) $answer->attempt_id !== $attempt_id ) {
			return new \WP_Error( 'not_found', __( 'Answer not found in this attempt.', 'learnkit' ), [ 'status' => 404 ] );
		}
		if ( ! is_numeric( $points ) || (float) $points < 0 || (float) $points > (float) $answer->points ) {
			/* translators: %s: the question's maximum points */
			$message = sprintf( __( 'Points must be a number between 0 and %s.', 'learnkit' ), (float) $answer->points );
			return new \WP_Error( 'invalid_points', $message, [ 'status' => 400 ] );
		}

		self::manual_grade_answer( $answer_id, (float) $points, (string) ( $request->get_param( 'feedback' ) ?? '' ) );
		return rest_ensure_response( [ 'graded' => true ] );
	}

	public function rest_finalize( \WP_REST_Request $request ) {
		// Only a submitted attempt that is waiting for manual review can be finalized.
		$attempt = \LearnKit\Modules\QuizAttempt::get_attempt( \LearnKit\Core\Access::url_id( $request, 'attempt_id' ) );
		if ( ! $attempt || 'pending_review' !== $attempt->status ) {
			return new \WP_Error( 'learnkit_attempt_not_pending', __( 'This attempt is not waiting for review.', 'learnkit' ), [ 'status' => 409 ] );
		}
		$result = self::finalize_manual_grading( \LearnKit\Core\Access::url_id( $request, 'attempt_id' ) );
		return rest_ensure_response( $result );
	}

	public function rest_pending_review( \WP_REST_Request $request ) {
		$quiz_id = (int) ( $request->get_param( 'quiz_id' ) ?: 0 );
		// Instructors see only their own courses' quizzes, one quiz at a time.
		if ( ! self::is_lms_admin() && ( ! $quiz_id || ! self::can_grade_quiz( $quiz_id ) ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Choose a quiz from one of your courses.', 'learnkit' ), [ 'status' => 403 ] );
		}
		return rest_ensure_response( self::get_pending_review(
			$quiz_id,
			(int) ( $request->get_param( 'per_page' ) ?: 20 ),
			(int) ( $request->get_param( 'page' )     ?: 1 )
		) );
	}
}