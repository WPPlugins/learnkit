<?php
/**
 * Lesson Q&A module — student questions + instructor replies.
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) exit;

class LessonQA {

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		$loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
	}

	private function enabled() {
		return (bool) get_option( 'learnkit_lesson_qa_enabled' );
	}

	public function register_rest_routes() {
		register_rest_route( 'learnkit/v1', '/qa/lesson/(?P<lesson_id>\d+)', [
			[
				// Whoever may open the lesson (Access::can_view_lesson): enrolled students, course
				// managers, and visitors on a free-preview lesson whose course password is satisfied.
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_list' ],
				'permission_callback' => [ $this, 'permission_read_lesson' ],
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_ask' ],
				'permission_callback' => [ $this, 'permission_write_lesson' ],
			],
		] );

		register_rest_route( 'learnkit/v1', '/qa/(?P<id>\d+)/reply', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'rest_reply' ],
			'permission_callback' => [ $this, 'permission_reply' ],
		] );

		register_rest_route( 'learnkit/v1', '/qa/(?P<id>\d+)', [
			'methods'             => \WP_REST_Server::DELETABLE,
			'callback'            => [ $this, 'rest_delete' ],
			'permission_callback' => [ $this, 'permission_moderate' ],
		] );

		register_rest_route( 'learnkit/v1', '/qa/(?P<id>\d+)/resolve', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'rest_resolve' ],
			'permission_callback' => [ $this, 'permission_moderate' ],
		] );
	}

	private function table() {
		global $wpdb;
		return $wpdb->prefix . 'learnkit_lesson_questions';
	}

	private function course_for_lesson( $lesson_id ) {
		return (int) get_post_meta( (int) $lesson_id, '_learnkit_course_id', true );
	}

	private function is_instructor_for( $user_id, $course_id ) {
		$post = get_post( (int) $course_id );
		if ( $post && (int) $post->post_author === (int) $user_id ) return true;
		if ( class_exists( '\LearnKit\Modules\InstructorManager' ) ) {
			$courses = \LearnKit\Modules\InstructorManager::get_instructor_courses( $user_id );
			return in_array( (int) $course_id, array_map( 'intval', (array) $courses ), true );
		}
		return false;
	}

	/** Longest question or reply accepted, in characters. */
	const MAX_LENGTH = 5000;

	/**
	 * Whether the current user may read (or post to) a lesson's Q&A: the lesson
	 * must exist and its course must be published, and the user must be enrolled
	 * in the course or be able to manage it. Reading is also allowed on a
	 * published free-preview lesson.
	 *
	 * @param int  $lesson_id
	 * @param bool $write     True for asking or replying.
	 * @return true|\WP_Error
	 */
	private function lesson_access( $lesson_id, $write ) {
		$lesson_id = (int) $lesson_id;
		if ( 'learnkit_lesson' !== get_post_type( $lesson_id ) ) {
			return \LearnKit\Core\Access::not_found( __( 'Lesson not found.', 'learnkit' ) );
		}
		// Reading: whoever may open the lesson (the course password applies to free previews).
		if ( ! \LearnKit\Core\Access::can_view_lesson( $lesson_id ) ) {
			return \LearnKit\Core\Access::deny( __( 'You must be enrolled in this course.', 'learnkit' ) );
		}
		if ( ! $write ) {
			return true;
		}
		// Asking or replying: enrolled students and course managers only (not free-preview visitors).
		$user_id   = get_current_user_id();
		$course_id = \LearnKit\Core\Access::lesson_course( $lesson_id );
		if ( $user_id && ( \LearnKit\Core\Access::can_manage_lesson( $lesson_id, $user_id ) || learnkit_is_enrolled( $user_id, $course_id ) ) ) {
			return true;
		}
		return \LearnKit\Core\Access::deny( __( 'You must be enrolled in this course.', 'learnkit' ) );
	}

	/**
	 * permission_callback: read a lesson's Q&A.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return true|\WP_Error
	 */
	public function permission_read_lesson( \WP_REST_Request $req ) {
		return $this->lesson_access( \LearnKit\Core\Access::url_id( $req, 'lesson_id' ), false );
	}

	/**
	 * permission_callback: ask on a lesson.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return true|\WP_Error
	 */
	public function permission_write_lesson( \WP_REST_Request $req ) {
		return $this->lesson_access( \LearnKit\Core\Access::url_id( $req, 'lesson_id' ), true );
	}

	/**
	 * permission_callback: reply — write access to the question's stored lesson.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return true|\WP_Error
	 */
	public function permission_reply( \WP_REST_Request $req ) {
		$row = $this->get_row( \LearnKit\Core\Access::url_id( $req, 'id' ) );
		if ( ! $row ) {
			return \LearnKit\Core\Access::not_found( __( 'Question not found.', 'learnkit' ) );
		}
		return $this->lesson_access( (int) $row->lesson_id, true );
	}

	/**
	 * permission_callback: delete / resolve — the item's author, or a manager of its lesson's course.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return true|\WP_Error
	 */
	public function permission_moderate( \WP_REST_Request $req ) {
		$row = $this->get_row( \LearnKit\Core\Access::url_id( $req, 'id' ) );
		if ( ! $row ) {
			return \LearnKit\Core\Access::not_found();
		}
		$user = get_current_user_id();
		$ok   = $user && ( (int) $row->user_id === $user || \LearnKit\Core\Access::can_manage_lesson( (int) $row->lesson_id, $user ) );
		return \LearnKit\Core\Access::check( $ok, __( 'Not allowed.', 'learnkit' ) );
	}

	/**
	 * One Q&A row.
	 *
	 * @param int $id Row ID.
	 * @return object|null
	 */
	private function get_row( int $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_lesson_questions WHERE id = %d", $id ) );
	}

	/** Question/reply text: plain text, at most MAX_LENGTH characters. */
	private function clean_content( $raw ) {
		return mb_substr( trim( sanitize_textarea_field( (string) $raw ) ), 0, self::MAX_LENGTH );
	}

	public function rest_list( \WP_REST_Request $req ) {
		if ( ! $this->enabled() ) return new \WP_Error( 'qa_disabled', __( 'Q&A disabled.', 'learnkit' ), [ 'status' => 403 ] );

		global $wpdb;
		$lesson_id = \LearnKit\Core\Access::url_id( $req, 'lesson_id' );
		$access    = $this->lesson_access( $lesson_id, false );
		if ( is_wp_error( $access ) ) {
			return $access;
		}

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT q.*, u.display_name AS author_name
			 FROM {$wpdb->prefix}learnkit_lesson_questions q
			 LEFT JOIN {$wpdb->users} u ON u.ID = q.user_id
			 WHERE q.lesson_id = %d
			 ORDER BY q.parent_id ASC, q.created_at ASC",
			$lesson_id
		) );

		$threads = [];
		$by_id   = [];
		$me      = get_current_user_id();
		foreach ( $rows as $i => $r ) {
			// Public fields only: the author is shown by display name and avatar.
			$rows[ $i ] = $r = (object) [
				'id'            => (int) $r->id,
				'parent_id'     => (int) $r->parent_id,
				'lesson_id'     => (int) $r->lesson_id,
				'content'       => $r->content,
				'is_instructor' => (int) $r->is_instructor,
				'status'        => $r->status,
				'created_at'    => $r->created_at,
				'author_name'   => $r->author_name,
				'author_avatar' => get_avatar_url( (int) $r->user_id, [ 'size' => 48 ] ),
				'is_mine'       => $me && (int) $r->user_id === $me,
				'replies'       => [],
			];
			$by_id[ $r->id ] = $r;
		}
		foreach ( $rows as $r ) {
			if ( (int) $r->parent_id === 0 ) {
				$threads[] = $r;
			} elseif ( isset( $by_id[ (int) $r->parent_id ] ) ) {
				$by_id[ (int) $r->parent_id ]->replies[] = $r;
			}
		}

		usort( $threads, function( $a, $b ) { return strcmp( $b->created_at, $a->created_at ); } );

		return rest_ensure_response( $threads );
	}

	public function rest_ask( \WP_REST_Request $req ) {
		if ( ! $this->enabled() ) return new \WP_Error( 'qa_disabled', __( 'Q&A disabled.', 'learnkit' ), [ 'status' => 403 ] );

		global $wpdb;
		$lesson_id = \LearnKit\Core\Access::url_id( $req, 'lesson_id' );
		$content   = $this->clean_content( $req->get_param( 'content' ) );
		$user_id   = get_current_user_id();

		$access = $this->lesson_access( $lesson_id, true );
		if ( is_wp_error( $access ) ) {
			return $access;
		}
		if ( '' === $content ) return new \WP_Error( 'empty', __( 'Question is empty.', 'learnkit' ), [ 'status' => 400 ] );

		$course_id     = $this->course_for_lesson( $lesson_id );
		$is_instructor = $this->is_instructor_for( $user_id, $course_id ) ? 1 : 0;

		$wpdb->insert( $this->table(), [
			'parent_id'     => 0,
			'course_id'     => $course_id,
			'lesson_id'     => $lesson_id,
			'user_id'       => $user_id,
			'content'       => $content,
			'is_instructor' => $is_instructor,
			'status'        => 'open',
		], [ '%d','%d','%d','%d','%s','%d','%s' ] );

		return rest_ensure_response( [ 'id' => (int) $wpdb->insert_id ] );
	}

	public function rest_reply( \WP_REST_Request $req ) {
		if ( ! $this->enabled() ) return new \WP_Error( 'qa_disabled', __( 'Q&A disabled.', 'learnkit' ), [ 'status' => 403 ] );

		global $wpdb;
		$parent_id = \LearnKit\Core\Access::url_id( $req, 'id' );
		$content   = $this->clean_content( $req->get_param( 'content' ) );
		$user_id   = get_current_user_id();

		if ( '' === $content ) return new \WP_Error( 'empty', __( 'Reply is empty.', 'learnkit' ), [ 'status' => 400 ] );

		$parent = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_lesson_questions WHERE id = %d", $parent_id ) );
		if ( ! $parent ) return new \WP_Error( 'not_found', __( 'Question not found.', 'learnkit' ), [ 'status' => 404 ] );
		$access = $this->lesson_access( (int) $parent->lesson_id, true );
		if ( is_wp_error( $access ) ) {
			return $access;
		}

		$is_instructor = $this->is_instructor_for( $user_id, (int) $parent->course_id ) ? 1 : 0;

		$wpdb->insert( $this->table(), [
			'parent_id'     => $parent_id,
			'course_id'     => (int) $parent->course_id,
			'lesson_id'     => (int) $parent->lesson_id,
			'user_id'       => $user_id,
			'content'       => $content,
			'is_instructor' => $is_instructor,
			'status'        => 'open',
		], [ '%d','%d','%d','%d','%s','%d','%s' ] );

		return rest_ensure_response( [ 'id' => (int) $wpdb->insert_id ] );
	}

	public function rest_delete( \WP_REST_Request $req ) {
		global $wpdb;
		$id   = \LearnKit\Core\Access::url_id( $req, 'id' );
		$user = get_current_user_id();
		$row  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_lesson_questions WHERE id = %d", $id ) );
		if ( ! $row ) return new \WP_Error( 'not_found', __( 'Not found.', 'learnkit' ), [ 'status' => 404 ] );

		if ( (int) $row->user_id !== (int) $user && ! \LearnKit\Core\Access::can_manage_lesson( (int) $row->lesson_id, (int) $user ) ) {
			return \LearnKit\Core\Access::deny( __( 'Not allowed.', 'learnkit' ) );
		}

		$wpdb->delete( $this->table(), [ 'id' => $id ], [ '%d' ] );
		if ( (int) $row->parent_id === 0 ) {
			$wpdb->delete( $this->table(), [ 'parent_id' => $id ], [ '%d' ] );
		}
		return rest_ensure_response( [ 'deleted' => true ] );
	}

	public function rest_resolve( \WP_REST_Request $req ) {
		global $wpdb;
		$id   = \LearnKit\Core\Access::url_id( $req, 'id' );
		$user = get_current_user_id();
		$row  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_lesson_questions WHERE id = %d", $id ) );
		if ( ! $row ) return new \WP_Error( 'not_found', __( 'Not found.', 'learnkit' ), [ 'status' => 404 ] );

		if ( (int) $row->user_id !== (int) $user && ! \LearnKit\Core\Access::can_manage_lesson( (int) $row->lesson_id, (int) $user ) ) {
			return \LearnKit\Core\Access::deny( __( 'Not allowed.', 'learnkit' ) );
		}

		$new_status = ( 'resolved' === $row->status ) ? 'open' : 'resolved';
		$wpdb->update( $this->table(), [ 'status' => $new_status ], [ 'id' => $id ], [ '%s' ], [ '%d' ] );
		return rest_ensure_response( [ 'status' => $new_status ] );
	}
}