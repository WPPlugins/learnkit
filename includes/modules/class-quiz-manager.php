<?php
/**
 * Quiz Manager — CRUD for quizzes and their questions.
 *
 * A quiz can be attached to a lesson or directly to a course.
 * Settings: time_limit (seconds, 0=none), pass_percent, retake_limit (0=unlimited),
 * retake_cooldown (hours), shuffle_questions, shuffle_answers,
 * show_results (immediately|after_all|never), review_mode (on|off).
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QuizManager {

	// -----------------------------------------------------------------------
	// Hook Registration
	// -----------------------------------------------------------------------

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		$loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
	}

	// -----------------------------------------------------------------------
	// CRUD — Quizzes
	// -----------------------------------------------------------------------

	/**
	 * Create a quiz.
	 *
	 * @param array $data {
	 *   course_id, lesson_id, title, description, time_limit, pass_percent,
	 *   retake_limit, retake_cooldown, shuffle_questions, shuffle_answers,
	 *   show_results, review_mode, status
	 * }
	 * @return int|WP_Error  Quiz ID.
	 */
	public static function create( $data ) {
		global $wpdb;

		$inserted = $wpdb->insert(
			$wpdb->prefix . 'learnkit_quizzes',
			[
				'course_id'          => absint( $data['course_id'] ?? 0 ),
				'lesson_id'          => absint( $data['lesson_id'] ?? 0 ),
				'title'              => sanitize_text_field( $data['title'] ?? '' ),
				'description'        => wp_kses_post( $data['description'] ?? '' ),
				'time_limit'         => absint( $data['time_limit'] ?? 0 ),
				'pass_percent'       => min( 100, max( 0, (float) ( $data['pass_percent'] ?? 60 ) ) ),
				'retake_limit'       => absint( $data['retake_limit'] ?? 0 ),
				'retake_cooldown'    => absint( $data['retake_cooldown'] ?? 0 ),
				'shuffle_questions'  => (int) ! empty( $data['shuffle_questions'] ),
				'shuffle_answers'    => (int) ! empty( $data['shuffle_answers'] ),
				'show_results'       => sanitize_key( $data['show_results'] ?? 'immediately' ),
				'review_mode'        => (int) ! empty( $data['review_mode'] ),
				'status'             => sanitize_key( $data['status'] ?? 'draft' ),
				'created_at'         => current_time( 'mysql' ),
			],
			[ '%d', '%d', '%s', '%s', '%d', '%f', '%d', '%d', '%d', '%d', '%s', '%d', '%s', '%s' ]
		);

		if ( ! $inserted ) {
			return new \WP_Error( 'db_error', __( 'Could not create quiz.', 'learnkit' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Update a quiz.
	 */
	public static function update( $quiz_id, $data ) {
		global $wpdb;

		$fields = [];
		$formats = [];

		$map = [
			'course_id'         => [ 'absint',       '%d' ],
			'lesson_id'         => [ 'absint',       '%d' ],
			'title'             => [ 'sanitize_text_field', '%s' ],
			'description'       => [ 'wp_kses_post', '%s' ],
			'time_limit'        => [ 'absint',       '%d' ],
			'pass_percent'      => [ null,           '%f' ],
			'retake_limit'      => [ 'absint',       '%d' ],
			'retake_cooldown'   => [ 'absint',       '%d' ],
			'shuffle_questions' => [ null,           '%d' ],
			'shuffle_answers'   => [ null,           '%d' ],
			'show_results'      => [ 'sanitize_key', '%s' ],
			'review_mode'       => [ null,           '%d' ],
			'hide_number'       => [ 'absint',       '%d' ],
			'hide_timer'        => [ 'absint',       '%d' ],
			'max_questions'     => [ 'absint',       '%d' ],
			'status'            => [ 'sanitize_key', '%s' ],
		];

		foreach ( $map as $key => [ $fn, $fmt ] ) {
			if ( ! array_key_exists( $key, $data ) ) continue;
			$val = $data[ $key ];
			if ( $fn ) $val = $fn( $val );
			if ( in_array( $key, [ 'shuffle_questions', 'shuffle_answers', 'review_mode', 'hide_number', 'hide_timer' ], true ) ) {
				$val = (int) $val;
			}
			if ( 'pass_percent' === $key ) {
				$val = min( 100, max( 0, (float) $val ) );
			}
			$fields[ $key ] = $val;
			$formats[]      = $fmt;
		}

		if ( empty( $fields ) ) {
			return;
		}

		$wpdb->update(
			$wpdb->prefix . 'learnkit_quizzes',
			$fields,
			[ 'id' => absint( $quiz_id ) ],
			$formats,
			[ '%d' ]
		);
	}

	/**
	 * Delete a quiz and its questions.
	 */
	public static function delete( $quiz_id ) {
		global $wpdb;

		$quiz_id = absint( $quiz_id );

		$wpdb->delete( $wpdb->prefix . 'learnkit_quiz_questions', [ 'quiz_id' => $quiz_id ], [ '%d' ] );
		$wpdb->delete( $wpdb->prefix . 'learnkit_quizzes',        [ 'id'      => $quiz_id ], [ '%d' ] );
	}

	/**
	 * Get a single quiz by ID.
	 *
	 * @param int $quiz_id
	 * @return object|null
	 */
	public static function get( $quiz_id ) {
		global $wpdb;

		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}learnkit_quizzes WHERE id = %d",
			absint( $quiz_id )
		) );
	}

	/**
	 * Get quiz for a lesson (one quiz per lesson).
	 */
	public static function get_for_lesson( $lesson_id ) {
		global $wpdb;

		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}learnkit_quizzes WHERE lesson_id = %d AND status = 'published' LIMIT 1",
			absint( $lesson_id )
		) );
	}

	/**
	 * Get all quizzes for a course.
	 */
	public static function get_for_course( $course_id ) {
		global $wpdb;

		return $wpdb->get_results( $wpdb->prepare(
			"SELECT q.*, l.post_title AS lesson_title
			 FROM {$wpdb->prefix}learnkit_quizzes q
			 LEFT JOIN {$wpdb->posts} l ON l.ID = q.lesson_id
			 WHERE q.course_id = %d
			 ORDER BY q.created_at ASC",
			absint( $course_id )
		) );
	}

	/**
	 * List quizzes with optional filtering (for admin list page).
	 *
	 * @param array $args { course_id, status, published_only (published quizzes only: "published", or the legacy "publish"), per_page, page }
	 * @return array { quizzes: object[], total: int }
	 */
	public static function list( $args = [] ) {
		global $wpdb;

		$course_id = absint( $args['course_id'] ?? 0 );
		$status    = sanitize_key( $args['status'] ?? '' ) ?: '';
		$published = empty( $args['published_only'] ) ? 0 : 1;
		$per_page  = isset( $args['per_page'] ) ? (int) $args['per_page'] : 20;
		$page      = isset( $args['page'] )     ? max( 1, (int) $args['page'] ) : 1;
		$offset    = ( $page - 1 ) * $per_page;

		// Optional filters: 0 or '' switches a filter off.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quizzes q WHERE ( %d = 0 OR q.course_id = %d ) AND ( %s = '' OR q.status = %s ) AND ( %d = 0 OR q.status IN ( 'published', 'publish' ) )", $course_id, $course_id, $status, $status, $published ) );

		$quizzes = $wpdb->get_results( $wpdb->prepare(
			"SELECT q.*, p.post_title AS course_title, l.post_title AS lesson_title,
			        (SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_questions WHERE quiz_id = q.id) AS question_count,
			        (SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_attempts WHERE quiz_id = q.id) AS attempt_count
			 FROM {$wpdb->prefix}learnkit_quizzes q
			 LEFT JOIN {$wpdb->posts} p ON p.ID = q.course_id
			 LEFT JOIN {$wpdb->posts} l ON l.ID = q.lesson_id
			 WHERE ( %d = 0 OR q.course_id = %d ) AND ( %s = '' OR q.status = %s ) AND ( %d = 0 OR q.status IN ( 'published', 'publish' ) )
			 ORDER BY q.created_at DESC, q.id DESC
			 LIMIT %d OFFSET %d",
			$course_id,
			$course_id,
			$status,
			$status,
			$published,
			$per_page,
			$offset
		) );

		return [ 'quizzes' => $quizzes, 'total' => $total ];
	}

	// -----------------------------------------------------------------------
	// Questions within a Quiz
	// -----------------------------------------------------------------------

	/**
	 * Add a question to a quiz.
	 *
	 * @param int   $quiz_id
	 * @param int   $question_id  Question from learnkit_questions table.
	 * @param int   $sort_order
	 * @param float $points       Override points for this quiz context.
	 */
	public static function add_question( $quiz_id, $question_id, $sort_order = 0, $points = null ) {
		global $wpdb;

		// Get default points from question if not overridden
		if ( null === $points ) {
			$q      = $wpdb->get_row( $wpdb->prepare( "SELECT points FROM {$wpdb->prefix}learnkit_questions WHERE id = %d", absint( $question_id ) ) );
			$points = $q ? (float) $q->points : 1.0;
		}

		$wpdb->replace(
			$wpdb->prefix . 'learnkit_quiz_questions',
			[
				'quiz_id'     => absint( $quiz_id ),
				'question_id' => absint( $question_id ),
				'sort_order'  => (int) $sort_order,
				'points'      => (float) $points,
			],
			[ '%d', '%d', '%d', '%f' ]
		);
	}

	/**
	 * Remove a question from a quiz.
	 */
	public static function remove_question( $quiz_id, $question_id ) {
		global $wpdb;

		$wpdb->delete(
			$wpdb->prefix . 'learnkit_quiz_questions',
			[ 'quiz_id' => absint( $quiz_id ), 'question_id' => absint( $question_id ) ],
			[ '%d', '%d' ]
		);
	}

	/**
	 * Get all questions for a quiz (ordered, with full question data).
	 *
	 * @param int  $quiz_id
	 * @param bool $shuffle  Randomize order.
	 * @return object[]
	 */
	public static function get_questions( $quiz_id, $shuffle = false ) {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT qq.sort_order, qq.points AS quiz_points, q.*
			 FROM {$wpdb->prefix}learnkit_quiz_questions qq
			 JOIN {$wpdb->prefix}learnkit_questions q ON q.id = qq.question_id
			 WHERE qq.quiz_id = %d
			 ORDER BY qq.sort_order ASC",
			absint( $quiz_id )
		) );

		if ( $shuffle ) {
			shuffle( $rows );
		}

		// Decode choices JSON for each question
		foreach ( $rows as $q ) {
			$q->choices_data = $q->choices ? json_decode( $q->choices, true ) : [];
			// Shuffle answer choices if enabled
			if ( $shuffle ) {
				shuffle( $q->choices_data );
			}
		}

		return $rows;
	}

	/**
	 * Reorder questions within a quiz.
	 *
	 * @param int   $quiz_id
	 * @param int[] $question_ids  Ordered array of question IDs.
	 */
	public static function reorder_questions( $quiz_id, $question_ids ) {
		global $wpdb;

		foreach ( $question_ids as $order => $qid ) {
			$wpdb->update(
				$wpdb->prefix . 'learnkit_quiz_questions',
				[ 'sort_order' => (int) $order ],
				[ 'quiz_id' => absint( $quiz_id ), 'question_id' => absint( $qid ) ],
				[ '%d' ],
				[ '%d', '%d' ]
			);
		}
	}

	// -----------------------------------------------------------------------
	// REST Routes
	// -----------------------------------------------------------------------

	public function register_rest_routes() {
		// Quiz CRUD for a course
		register_rest_route( 'learnkit/v1', '/courses/(?P<course_id>\d+)/quizzes', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_list' ],
				'permission_callback' => [ $this, 'permission_view_course' ],
				'args'                => [
					'page'     => [ 'type' => 'integer', 'minimum' => 1, 'default' => 1, 'validate_callback' => 'rest_validate_request_arg', 'sanitize_callback' => 'absint' ],
					'per_page' => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::LIST_MAX_PER_PAGE, 'default' => self::LIST_MAX_PER_PAGE, 'validate_callback' => 'rest_validate_request_arg', 'sanitize_callback' => 'absint' ],
				],
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_create' ],
				'permission_callback' => [ $this, 'permission_edit_course' ],
			],
		] );

		// Single quiz
		register_rest_route( 'learnkit/v1', '/quizzes/(?P<quiz_id>\d+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get' ],
				'permission_callback' => [ $this, 'permission_view_course' ],
			],
			[
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'rest_update' ],
				'permission_callback' => [ $this, 'permission_edit_course' ],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_delete' ],
				'permission_callback' => [ $this, 'permission_edit_course' ],
			],
		] );

		// Questions in a quiz
		register_rest_route( 'learnkit/v1', '/quizzes/(?P<quiz_id>\d+)/questions', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				// Course managers get the full questions (answer keys included); a student who may take
				// the quiz in that course gets them without any answer key (rest_get_questions()).
				'callback'            => [ $this, 'rest_get_questions' ],
				'permission_callback' => [ $this, 'permission_read_questions' ],
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_add_question' ],
				'permission_callback' => [ $this, 'permission_edit_course' ],
			],
		] );

		register_rest_route( 'learnkit/v1', '/quizzes/(?P<quiz_id>\d+)/questions/reorder', [
			'methods'             => \WP_REST_Server::EDITABLE,
			'callback'            => [ $this, 'rest_reorder_questions' ],
			'permission_callback' => [ $this, 'permission_edit_course' ],
		] );

		register_rest_route( 'learnkit/v1', '/quizzes/(?P<quiz_id>\d+)/questions/(?P<question_id>\d+)', [
			'methods'             => \WP_REST_Server::DELETABLE,
			'callback'            => [ $this, 'rest_remove_question' ],
			'permission_callback' => [ $this, 'permission_edit_course' ],
		] );
	}

	/**
	 * Permission for changing quizzes. The quiz's own stored course decides (Access::can_manage_quiz);
	 * a course_id in the request is only the parent of a new quiz (collection route) or the
	 * destination of a move, and is checked as such — so is a destination lesson_id and a question
	 * being attached.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function permission_edit_course( \WP_REST_Request $request ) {
		if ( ! is_user_logged_in() ) {
			return \LearnKit\Core\Access::deny( __( 'You must be logged in.', 'learnkit' ) );
		}
		$deny    = __( 'You cannot edit this course.', 'learnkit' );
		$params  = $request->get_url_params();
		$quiz_id = \LearnKit\Core\Access::url_id( $request, 'quiz_id' );

		if ( array_key_exists( 'quiz_id', $params ) ) {
			if ( ! $quiz_id || ! self::get( $quiz_id ) ) {
				return \LearnKit\Core\Access::not_found( __( 'Quiz not found.', 'learnkit' ) );
			}
			if ( ! \LearnKit\Core\Access::can_manage_quiz( $quiz_id ) ) {
				return \LearnKit\Core\Access::deny( $deny );
			}
		} else {
			$course_id = \LearnKit\Core\Access::url_id( $request, 'course_id' );
			if ( ! $course_id ) {
				return \LearnKit\Core\Access::not_found( __( 'Course not found.', 'learnkit' ) );
			}
			if ( ! \LearnKit\Core\Access::can_manage_course( $course_id ) ) {
				return \LearnKit\Core\Access::deny( $deny );
			}
		}

		if ( 'GET' === $request->get_method() ) {
			return true;
		}
		// Destination checks for anything the body sets; the handlers write the same body (Access::body()).
		$body = \LearnKit\Core\Access::body( $request );
		$dest = [];
		foreach ( [ 'course_id', 'lesson_id', 'question_id' ] as $field ) {
			$dest[ $field ] = \LearnKit\Core\Access::body_id( $request, $field );
			if ( $dest[ $field ] < 0 ) {
				return \LearnKit\Core\Access::invalid_id( $field );
			}
		}
		if ( $quiz_id && array_key_exists( 'course_id', $body ) && $dest['course_id'] && ! \LearnKit\Core\Access::can_manage_course( $dest['course_id'] ) ) {
			return \LearnKit\Core\Access::deny( __( 'You cannot move a quiz into this course.', 'learnkit' ) );
		}
		if ( $dest['lesson_id'] && ! \LearnKit\Core\Access::can_manage_lesson( $dest['lesson_id'] ) ) {
			return \LearnKit\Core\Access::deny( __( 'You cannot attach a quiz to this lesson.', 'learnkit' ) );
		}
		if ( $dest['question_id'] && ! \LearnKit\Core\Access::can_manage_question( $dest['question_id'] ) ) {
			return \LearnKit\Core\Access::deny( __( 'You cannot use this question.', 'learnkit' ) );
		}
		return true;
	}

	/**
	 * Permission for reading quiz details (never the questions): the quiz's stored course must be
	 * one whose content the user may see (published, course password satisfied or enrolled), or one
	 * they manage. A course_id in the URL is used only on the collection route.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function permission_view_course( \WP_REST_Request $request ) {
		$params  = $request->get_url_params();
		$quiz_id = \LearnKit\Core\Access::url_id( $request, 'quiz_id' );
		if ( array_key_exists( 'quiz_id', $params ) ) {
			$quiz = $quiz_id ? self::get( $quiz_id ) : null;
			if ( ! $quiz ) {
				return \LearnKit\Core\Access::not_found( __( 'Quiz not found.', 'learnkit' ) );
			}
			if ( \LearnKit\Core\Access::can_manage_quiz( $quiz_id ) ) {
				return true;
			}
			$ok = in_array( $quiz->status, [ 'published', 'publish' ], true ) && \LearnKit\Core\Access::can_view_course_content( (int) $quiz->course_id );
			return $ok ? true : \LearnKit\Core\Access::not_found( __( 'Quiz not found.', 'learnkit' ) );
		}
		$course_id = \LearnKit\Core\Access::url_id( $request, 'course_id' );
		if ( $course_id && \LearnKit\Core\Access::can_view_course_content( $course_id ) ) {
			return true;
		}
		return \LearnKit\Core\Access::not_found( __( 'Course not found.', 'learnkit' ) );
	}

	/** Quiz fields a learner (student or guest) gets from the course quiz list: no attempt counts, answers or grading data. */
	const LEARNER_LIST_FIELDS = [ 'id', 'course_id', 'lesson_id', 'title', 'description', 'time_limit', 'pass_percent', 'retake_limit', 'status', 'course_title', 'lesson_title', 'question_count' ];

	/** Largest page of the course quiz list (per_page). */
	const LIST_MAX_PER_PAGE = 100;

	/**
	 * GET courses/{course_id}/quizzes. Every role gets the same shape:
	 * { quizzes: [...], total, page, per_page, total_pages } (and the X-WP-Total / X-WP-TotalPages headers),
	 * paged by ?page= and ?per_page= (1–100, default 100), each quiz with its front-end link.
	 * Managers of the course: all its quizzes (any status) with every column. Students and guests: the published
	 * quizzes of a published course, limited to LEARNER_LIST_FIELDS.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_list( \WP_REST_Request $request ) {
		$course_id = (int) \LearnKit\Core\Access::url_id( $request, 'course_id' );
		$manager   = \LearnKit\Core\Access::can_manage_course( $course_id );
		if ( ! $manager && 'publish' !== get_post_status( $course_id ) ) {
			return \LearnKit\Core\Access::not_found( __( 'Course not found.', 'learnkit' ) );
		}
		$per_page = (int) $request->get_param( 'per_page' );
		$per_page = $per_page > 0 ? min( $per_page, self::LIST_MAX_PER_PAGE ) : self::LIST_MAX_PER_PAGE;
		$page     = max( 1, (int) $request->get_param( 'page' ) );

		$list  = self::list( [ 'course_id' => $course_id, 'published_only' => ! $manager, 'per_page' => $per_page, 'page' => $page ] );
		$total = (int) $list['total'];

		$quizzes = [];
		foreach ( (array) $list['quizzes'] as $row ) {
			$row         = (array) $row;
			$item        = $manager ? $row : array_intersect_key( $row, array_flip( self::LEARNER_LIST_FIELDS ) );
			$item['url'] = learnkit_item_url( [ 'lesson_id' => (int) $row['id'], 'lesson_type' => 'quiz' ], $course_id );
			$quizzes[]   = $item;
		}
		$pages    = $total > 0 ? (int) ceil( $total / $per_page ) : 0;
		$response = rest_ensure_response( [
			'quizzes'     => $quizzes,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => $pages,
		] );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) $pages );
		return $response;
	}

	public function rest_create( \WP_REST_Request $request ) {
		$data              = \LearnKit\Core\Access::body( $request );
		$data['course_id'] = \LearnKit\Core\Access::url_id( $request, 'course_id' );
		$result            = self::create( $data );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( self::get( $result ) );
	}

	public function rest_get( \WP_REST_Request $request ) {
		$quiz = self::get( \LearnKit\Core\Access::url_id( $request, 'quiz_id' ) );
		if ( ! $quiz ) {
			return new \WP_Error( 'not_found', __( 'Quiz not found.', 'learnkit' ), [ 'status' => 404 ] );
		}
		return rest_ensure_response( $quiz );
	}

	public function rest_update( \WP_REST_Request $request ) {
		$quiz_id = \LearnKit\Core\Access::url_id( $request, 'quiz_id' );
		self::update( $quiz_id, \LearnKit\Core\Access::body( $request ) );
		return rest_ensure_response( self::get( $quiz_id ) );
	}

	public function rest_delete( \WP_REST_Request $request ) {
		self::delete( \LearnKit\Core\Access::url_id( $request, 'quiz_id' ) );
		return rest_ensure_response( [ 'deleted' => true ] );
	}

	/**
	 * permission_callback for reading a quiz's questions: a manager of the quiz's course, or a student
	 * who may open the quiz in its course (Access::course_item_access: the quiz belongs to the course,
	 * is published, the course content is visible and the student is enrolled or it is a free preview).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function permission_read_questions( \WP_REST_Request $request ) {
		$quiz_id = \LearnKit\Core\Access::url_id( $request, 'quiz_id' );
		$quiz    = $quiz_id ? self::get( $quiz_id ) : null;
		if ( ! $quiz ) {
			return \LearnKit\Core\Access::not_found( __( 'Quiz not found.', 'learnkit' ) );
		}
		if ( is_user_logged_in() && \LearnKit\Core\Access::can_manage_quiz( $quiz_id ) ) {
			return true;
		}
		// The course the quiz is opened in (a quiz can sit in another course's curriculum);
		// course_item_access() checks the quiz really belongs to it.
		$course_id = \LearnKit\Core\Access::req_id( $request, 'course_id' );
		if ( $course_id < 0 ) {
			return \LearnKit\Core\Access::invalid_id( 'course_id' );
		}
		$course_id = $course_id ?: (int) $quiz->course_id;
		$access    = \LearnKit\Core\Access::course_item_access( 'quiz', $quiz, $course_id );
		if ( 'not_found' === $access ) {
			return \LearnKit\Core\Access::not_found( __( 'Quiz not found.', 'learnkit' ) );
		}
		return \LearnKit\Core\Access::check( 'ok' === $access, __( 'You must be enrolled in this course.', 'learnkit' ) );
	}

	public function rest_get_questions( \WP_REST_Request $request ) {
		$quiz_id   = \LearnKit\Core\Access::url_id( $request, 'quiz_id' );
		$questions = self::get_questions( $quiz_id );
		if ( is_user_logged_in() && \LearnKit\Core\Access::can_manage_quiz( $quiz_id ) ) {
			return rest_ensure_response( $questions );
		}
		// Students: allow-listed fields only (QuestionView), never any answer or grading data.
		return rest_ensure_response( array_map( [ \LearnKit\Modules\QuestionView::class, 'for_student' ], (array) $questions ) );
	}

	public function rest_add_question( \WP_REST_Request $request ) {
		$data = \LearnKit\Core\Access::body( $request );
		self::add_question(
			\LearnKit\Core\Access::url_id( $request, 'quiz_id' ),
			max( 0, \LearnKit\Core\Access::body_id( $request, 'question_id' ) ),
			(int) ( $data['sort_order'] ?? 0 ),
			isset( $data['points'] ) ? (float) $data['points'] : null
		);
		return rest_ensure_response( self::get_questions( \LearnKit\Core\Access::url_id( $request, 'quiz_id' ) ) );
	}

	public function rest_remove_question( \WP_REST_Request $request ) {
		self::remove_question(
			\LearnKit\Core\Access::url_id( $request, 'quiz_id' ),
			\LearnKit\Core\Access::url_id( $request, 'question_id' )
		);
		return rest_ensure_response( [ 'removed' => true ] );
	}

	public function rest_reorder_questions( \WP_REST_Request $request ) {
		$data = \LearnKit\Core\Access::body( $request );
		self::reorder_questions(
			\LearnKit\Core\Access::url_id( $request, 'quiz_id' ),
			array_map( [ \LearnKit\Core\Access::class, 'parse_id' ], (array) ( $data['question_ids'] ?? [] ) )
		);
		return rest_ensure_response( [ 'reordered' => true ] );
	}
}