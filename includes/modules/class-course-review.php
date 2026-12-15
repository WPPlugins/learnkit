<?php
/**
 * Course Review & Rating system.
 *
 * Reviews stored in {prefix}learnkit_reviews.
 * Ratings 1–5, moderation optional (controlled by setting learnkit_auto_approve_reviews).
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CourseReview {

	public function register_hooks( $loader ) {
		$loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
	}

	public function register_rest_routes() {
		$ns = \LearnKit\Core\RestAPI::NAMESPACE;

		// GET  /courses/{id}/reviews — public by design: approved reviews of a
		// published course (reviewer display name and avatar only).
		register_rest_route( $ns, '/courses/(?P<id>[\d]+)/reviews', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'rest_get_reviews' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'id'      => [ 'validate_callback' => fn( $v ) => is_numeric( $v ) ],
				'page'    => [ 'default' => 1, 'sanitize_callback' => 'absint' ],
				'per_page'=> [ 'default' => 10, 'sanitize_callback' => 'absint' ],
			],
		] );

		// POST /courses/{id}/reviews
		register_rest_route( $ns, '/courses/(?P<id>[\d]+)/reviews', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'rest_submit_review' ],
			'permission_callback' => [ \LearnKit\Core\RestAPI::class, 'require_login' ],
		] );

		// PUT /reviews/{review_id}   (own review)
		register_rest_route( $ns, '/reviews/(?P<review_id>[\d]+)', [
			'methods'             => \WP_REST_Server::EDITABLE,
			'callback'            => [ $this, 'rest_update_review' ],
			'permission_callback' => [ $this, 'can_edit_review' ],
		] );

		// DELETE /reviews/{review_id}
		register_rest_route( $ns, '/reviews/(?P<review_id>[\d]+)', [
			'methods'             => \WP_REST_Server::DELETABLE,
			'callback'            => [ $this, 'rest_delete_review' ],
			'permission_callback' => [ $this, 'can_edit_review' ],
		] );

		// POST /reviews/{review_id}/approve  (admin/instructor)
		register_rest_route( $ns, '/reviews/(?P<review_id>[\d]+)/approve', [
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'rest_approve_review' ],
			'permission_callback' => [ $this, 'can_moderate_review' ],
		] );
	}

	// ── Permissions ──────────────────────────────────────────────────────────

	public function can_edit_review( $request ) {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'learnkit_rest_unauthorized', __( 'You must be logged in.', 'learnkit' ), [ 'status' => 401 ] );
		}
		global $wpdb;
		$review = $wpdb->get_row( $wpdb->prepare(
			"SELECT user_id FROM {$wpdb->prefix}learnkit_reviews WHERE id = %d LIMIT 1",
			absint( \LearnKit\Core\Access::url_id( $request, 'review_id' ) )
		) );
		if ( ! $review ) {
			return new \WP_Error( 'learnkit_rest_not_found', __( 'Review not found.', 'learnkit' ), [ 'status' => 404 ] );
		}
		$user_id = get_current_user_id();
		if ( (int) $review->user_id !== $user_id && ! current_user_can( 'learnkit_manage_lms' ) ) {
			return new \WP_Error( 'learnkit_rest_forbidden', __( 'You cannot edit this review.', 'learnkit' ), [ 'status' => 403 ] );
		}
		return true;
	}

	/**
	 * permission_callback: approve a review — a manager of the review's own (stored) course.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_moderate_review( $request ) {
		if ( ! is_user_logged_in() ) {
			return \LearnKit\Core\Access::deny( __( 'You must be logged in.', 'learnkit' ) );
		}
		global $wpdb;
		$review_id = absint( \LearnKit\Core\Access::url_id( $request, 'review_id' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- existence check on the live row.
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}learnkit_reviews WHERE id = %d", $review_id ) ) ) {
			return \LearnKit\Core\Access::not_found( __( 'Review not found.', 'learnkit' ) );
		}
		return \LearnKit\Core\Access::check( \LearnKit\Core\Access::can_manage_review( $review_id ), __( 'You cannot moderate reviews of this course.', 'learnkit' ) );
	}

	// ── GET reviews ──────────────────────────────────────────────────────────

	public function rest_get_reviews( $request ) {
		global $wpdb;
		$course_id = absint( \LearnKit\Core\Access::url_id( $request, 'id' ) );
		// Published course whose password (if any) is satisfied, or a course the user manages.
		if ( 'learnkit_course' !== get_post_type( $course_id ) || ! \LearnKit\Core\Access::can_view_course_content( $course_id ) ) {
			return \LearnKit\Core\RestAPI::error( 'not_found', __( 'Course not found.', 'learnkit' ), 404 );
		}
		$page      = max( 1, absint( $request->get_param( 'page' ) ) );
		$per_page  = min( 50, max( 1, absint( $request->get_param( 'per_page' ) ) ) );
		$offset    = ( $page - 1 ) * $per_page;

		$total = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_reviews WHERE course_id = %d AND status = 'approved'",
			$course_id
		) );

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT r.id, r.user_id, r.rating, r.title, r.review AS body, r.created_at,
			        u.display_name, um.meta_value AS avatar_id
			 FROM {$wpdb->prefix}learnkit_reviews r
			 INNER JOIN {$wpdb->users} u ON u.ID = r.user_id
			 LEFT JOIN {$wpdb->usermeta} um ON um.user_id = r.user_id AND um.meta_key = 'learnkit_avatar_id'
			 WHERE r.course_id = %d AND r.status = 'approved'
			 ORDER BY r.created_at DESC
			 LIMIT %d OFFSET %d",
			$course_id, $per_page, $offset
		), ARRAY_A );

		$reviews = array_map( function( $row ) {
			return [
				'id'           => (int) $row['id'],
				'user_id'      => (int) $row['user_id'],
				'display_name' => $row['display_name'],
				'avatar'       => get_avatar_url( (int) $row['user_id'], [ 'size' => 48 ] ),
				'rating'       => (int) $row['rating'],
				'title'        => $row['title'],
				'body'         => $row['body'],
				'created_at'   => $row['created_at'],
				'date_human'   => human_time_diff( strtotime( $row['created_at'] ), time() ) . ' ' . __( 'ago', 'learnkit' ),
			];
		}, $rows );

		return \LearnKit\Core\RestAPI::success( [
			'reviews'    => $reviews,
			'total'      => $total,
			'page'       => $page,
			'per_page'   => $per_page,
			'total_pages'=> (int) ceil( $total / $per_page ),
			'summary'    => $this->get_rating_summary( $course_id ),
		] );
	}

	// ── POST review ──────────────────────────────────────────────────────────

	public function rest_submit_review( $request ) {
		global $wpdb;
		$course_id = absint( \LearnKit\Core\Access::url_id( $request, 'id' ) );
		$user_id   = get_current_user_id();

		// Must be enrolled
		if ( ! learnkit_is_enrolled( $user_id, $course_id ) ) {
			return \LearnKit\Core\RestAPI::error( 'not_enrolled', __( 'You must be enrolled to review this course.', 'learnkit' ), 403 );
		}

		// One review per user per course
		$existing = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}learnkit_reviews WHERE user_id = %d AND course_id = %d LIMIT 1",
			$user_id, $course_id
		) );
		if ( $existing ) {
			return \LearnKit\Core\RestAPI::error( 'duplicate', __( 'You have already reviewed this course.', 'learnkit' ), 409 );
		}

		$rating = absint( $request->get_param( 'rating' ) );
		if ( $rating < 1 || $rating > 5 ) {
			return \LearnKit\Core\RestAPI::error( 'invalid_param', __( 'Rating must be 1–5.', 'learnkit' ), 400 );
		}

		$title  = sanitize_text_field( $request->get_param( 'title' ) ?: '' );
		$body   = sanitize_textarea_field( $request->get_param( 'body' ) ?: '' );
		$status = get_option( 'learnkit_review_moderation', 0 ) ? 'pending' : 'approved';

		$wpdb->insert(
			$wpdb->prefix . 'learnkit_reviews',
			[
				'course_id'  => $course_id,
				'user_id'    => $user_id,
				'rating'     => $rating,
				'title'      => $title,
				'review'     => $body,
				'status'     => $status,
				'created_at' => current_time( 'mysql' ),
			],
			[ '%d', '%d', '%d', '%s', '%s', '%s', '%s' ]
		);

		$review_id = $wpdb->insert_id;

		// Update cached average on course
		$this->update_course_rating_cache( $course_id );

		do_action( 'learnkit_review_submitted', $review_id, $course_id, $user_id );

		return \LearnKit\Core\RestAPI::success( [
			'review_id' => $review_id,
			'status'    => $status,
			'message'   => 'approved' === $status
				? __( 'Your review has been published.', 'learnkit' )
				: __( 'Your review is pending moderation.', 'learnkit' ),
		] );
	}

	// ── PUT review ───────────────────────────────────────────────────────────

	public function rest_update_review( $request ) {
		global $wpdb;
		$review_id = absint( \LearnKit\Core\Access::url_id( $request, 'review_id' ) );
		$data   = [];
		$format = [];

		$rating = $request->get_param( 'rating' );
		if ( null !== $rating ) {
			$rating = absint( $rating );
			if ( $rating < 1 || $rating > 5 ) {
				return \LearnKit\Core\RestAPI::error( 'invalid_param', __( 'Rating must be 1–5.', 'learnkit' ), 400 );
			}
			$data['rating']   = $rating;
			$format[]         = '%d';
		}

		$title = $request->get_param( 'title' );
		if ( null !== $title ) {
			$data['title'] = sanitize_text_field( $title );
			$format[]      = '%s';
		}

		$body = $request->get_param( 'body' );
		if ( null !== $body ) {
			$data['review'] = sanitize_textarea_field( $body );
			$format[]     = '%s';
		}

		// Re-pending on edit unless admin
		if ( $data && ! current_user_can( 'learnkit_manage_lms' ) ) {
			if ( get_option( 'learnkit_review_moderation', 0 ) ) {
				$data['status'] = 'pending';
				$format[]       = '%s';
			}
		}

		if ( $data ) {
			$wpdb->update(
				$wpdb->prefix . 'learnkit_reviews',
				$data,
				[ 'id' => $review_id ],
				$format,
				[ '%d' ]
			);

			// Recalculate average
			$course_id = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT course_id FROM {$wpdb->prefix}learnkit_reviews WHERE id = %d LIMIT 1",
				$review_id
			) );
			if ( $course_id ) {
				$this->update_course_rating_cache( $course_id );
			}
		}

		return \LearnKit\Core\RestAPI::success( [ 'review_id' => $review_id ] );
	}

	// ── DELETE review ────────────────────────────────────────────────────────

	public function rest_delete_review( $request ) {
		global $wpdb;
		$review_id = absint( \LearnKit\Core\Access::url_id( $request, 'review_id' ) );
		$course_id = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT course_id FROM {$wpdb->prefix}learnkit_reviews WHERE id = %d LIMIT 1",
			$review_id
		) );

		$wpdb->delete( $wpdb->prefix . 'learnkit_reviews', [ 'id' => $review_id ], [ '%d' ] );

		if ( $course_id ) {
			$this->update_course_rating_cache( $course_id );
		}

		return \LearnKit\Core\RestAPI::success( [ 'deleted' => $review_id ] );
	}

	// ── Approve review (admin/instructor) ────────────────────────────────────

	public function rest_approve_review( $request ) {
		global $wpdb;
		$review_id = absint( \LearnKit\Core\Access::url_id( $request, 'review_id' ) );

		$wpdb->update(
			$wpdb->prefix . 'learnkit_reviews',
			[ 'status' => 'approved' ],
			[ 'id'     => $review_id ],
			[ '%s' ],
			[ '%d' ]
		);

		$course_id = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT course_id FROM {$wpdb->prefix}learnkit_reviews WHERE id = %d LIMIT 1",
			$review_id
		) );
		if ( $course_id ) {
			$this->update_course_rating_cache( $course_id );
		}

		do_action( 'learnkit_review_approved', $review_id );

		return \LearnKit\Core\RestAPI::success( [ 'review_id' => $review_id, 'status' => 'approved' ] );
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	/**
	 * Rating breakdown: avg + count per star.
	 *
	 * @param  int   $course_id
	 * @return array
	 */
	public static function get_rating_summary( $course_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT rating, COUNT(*) AS cnt
			 FROM {$wpdb->prefix}learnkit_reviews
			 WHERE course_id = %d AND status = 'approved'
			 GROUP BY rating",
			$course_id
		), ARRAY_A );

		$counts  = array_fill( 1, 5, 0 );
		$total   = 0;
		$sum     = 0;

		foreach ( $rows as $row ) {
			$star           = (int) $row['rating'];
			$cnt            = (int) $row['cnt'];
			$counts[ $star ]= $cnt;
			$total         += $cnt;
			$sum           += $star * $cnt;
		}

		return [
			'average'  => $total > 0 ? round( $sum / $total, 1 ) : 0,
			'total'    => $total,
			'breakdown'=> $counts, // [ 1 => N, 2 => N, … 5 => N ]
		];
	}

	/**
	 * Cache average rating on course post meta.
	 *
	 * @param int $course_id
	 */
	private function update_course_rating_cache( $course_id ) {
		$summary = self::get_rating_summary( $course_id );
		update_post_meta( $course_id, '_learnkit_avg_rating',    $summary['average'] );
		update_post_meta( $course_id, '_learnkit_review_count',  $summary['total'] );
	}
}