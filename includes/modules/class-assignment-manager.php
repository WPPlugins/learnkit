<?php
/**
 * Assignment Manager
 *
 * Responsibilities:
 *  - Assignment CRUD (create / read / update / delete)
 *  - Submission handling (submit, file upload, retakes)
 *  - Grading (manual grade, feedback, grade book)
 *  - Due date enforcement + late submission flag
 *  - REST API: /assignments, /assignments/{id}/submissions
 *  - AJAX: submission upload
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AssignmentManager {

	/** Submission statuses */
	/**
	 * File types a student may submit (extension => MIME). Script-capable types (php, phtml, html, htm, svg,
	 * js, xml, swf…) are never accepted, whatever an assignment lists.
	 */
	const SUBMISSION_MIMES = [
		'pdf'  => 'application/pdf',
		'doc'  => 'application/msword',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'xls'  => 'application/vnd.ms-excel',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'ppt'  => 'application/vnd.ms-powerpoint',
		'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		'txt'  => 'text/plain',
		'csv'  => 'text/csv',
		'odt'  => 'application/vnd.oasis.opendocument.text',
		'rtf'  => 'application/rtf',
		'zip'  => 'application/zip',
		'rar'  => 'application/rar',
		'7z'   => 'application/x-7z-compressed',
		'tar'  => 'application/x-tar',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
		'mp4'  => 'video/mp4',
		'mp3'  => 'audio/mpeg',
		'avi'  => 'video/avi',
		'mov'  => 'video/quicktime',
		'wav'  => 'audio/wav',
		'webm' => 'video/webm',
	];

	const STATUS_PENDING  = 'pending';
	const STATUS_GRADED   = 'graded';
	const STATUS_LATE     = 'late';
	const STATUS_REJECTED = 'rejected';

	// -----------------------------------------------------------------------
	// Hook Registration
	// -----------------------------------------------------------------------

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		$loader->add_action( 'rest_api_init',          $this, 'register_rest_routes' );
		$loader->add_action( 'wp_ajax_learnkit_submit_assignment', $this, 'ajax_submit_assignment' );
	}

	// -----------------------------------------------------------------------
	// Assignment CRUD (static)
	// -----------------------------------------------------------------------

	/**
	 * Create an assignment.
	 *
	 * @param array $data {
	 *   @type int    $course_id
	 *   @type int    $lesson_id
	 *   @type string $title
	 *   @type string $description
	 *   @type string $instructions
	 *   @type string $allowed_file_types  Comma-separated, e.g. 'pdf,docx,zip'
	 *   @type int    $max_file_size       MB
	 *   @type int    $max_files
	 *   @type float  $total_points
	 *   @type float  $passing_points
	 *   @type string $due_date            MySQL datetime or ''
	 *   @type bool   $allow_late_submission
	 *   @type int    $max_attempts        0 = unlimited
	 *   @type bool   $plagiarism_check
	 *   @type string $status              publish|draft
	 * }
	 * @return int|WP_Error
	 */
	public static function create( $data ) {
		global $wpdb;

		$title = sanitize_text_field( $data['title'] ?? '' );
		if ( ! $title ) {
			return new \WP_Error( 'missing_title', __( 'Assignment title is required.', 'learnkit' ) );
		}

		$inserted = $wpdb->insert(
			$wpdb->prefix . 'learnkit_assignments',
			[
				'course_id'             => absint( $data['course_id'] ?? 0 ),
				'lesson_id'             => absint( $data['lesson_id'] ?? 0 ),
				'title'                 => $title,
				'description'           => wp_kses_post( $data['description'] ?? '' ),
				'instructions'          => wp_kses_post( $data['instructions'] ?? '' ),
				'allowed_file_types'    => sanitize_text_field( $data['allowed_file_types'] ?? 'pdf,doc,docx,jpg,jpeg,png,webp' ),
				'max_file_size'         => absint( $data['max_file_size'] ?? 10 ),
				'max_files'             => max( 1, absint( $data['max_files'] ?? 1 ) ),
				'total_points'          => max( 0, (float) ( $data['total_points'] ?? 100 ) ),
				'passing_points'        => max( 0, (float) ( $data['passing_points'] ?? 50 ) ),
				'due_date'              => sanitize_text_field( $data['due_date'] ?? '' ) ?: null,
				'allow_late_submission' => empty( $data['allow_late_submission'] ) ? 0 : 1,
				'max_attempts'          => absint( $data['max_attempts'] ?? 1 ),
				'plagiarism_check'      => empty( $data['plagiarism_check'] ) ? 0 : 1,
				'status'                => in_array( $data['status'] ?? 'publish', [ 'publish', 'draft' ], true ) ? ( $data['status'] ?? 'publish' ) : 'publish',
				'created_by'            => get_current_user_id(),
				'created_at'            => current_time( 'mysql' ),
			],
			[ '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%f', '%f', '%s', '%d', '%d', '%d', '%s', '%d', '%s' ]
		);

		if ( ! $inserted ) {
			return new \WP_Error( 'db_error', __( 'Could not create assignment.', 'learnkit' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Update an assignment.
	 *
	 * @param int   $assignment_id
	 * @param array $data  Same keys as create().
	 * @return bool|WP_Error
	 */
	public static function update( $assignment_id, $data ) {
		global $wpdb;

		if ( ! self::get( $assignment_id ) ) {
			return new \WP_Error( 'not_found', __( 'Assignment not found.', 'learnkit' ) );
		}

		$allowed = [
			'course_id'             => [ '%d', 'absint' ],
			'lesson_id'             => [ '%d', 'absint' ],
			'title'                 => [ '%s', 'sanitize_text_field' ],
			'description'           => [ '%s', 'wp_kses_post' ],
			'instructions'          => [ '%s', 'wp_kses_post' ],
			'allowed_file_types'    => [ '%s', 'sanitize_text_field' ],
			'max_file_size'         => [ '%d', 'absint' ],
			'max_files'             => [ '%d', 'absint' ],
			'total_points'          => [ '%f', 'floatval' ],
			'passing_points'        => [ '%f', 'floatval' ],
			'due_date'              => [ '%s', 'sanitize_text_field' ],
			'allow_late_submission' => [ '%d', 'absint' ],
			'max_attempts'          => [ '%d', 'absint' ],
			'plagiarism_check'      => [ '%d', 'absint' ],
			'status'                => [ '%s', 'sanitize_key' ],
		];

		$fields  = [];
		$formats = [];
		foreach ( $allowed as $key => [ $format, $sanitizer ] ) {
			if ( array_key_exists( $key, $data ) ) {
				$fields[ $key ] = $sanitizer( $data[ $key ] );
				$formats[]      = $format;
			}
		}

		if ( empty( $fields ) ) {
			return true;
		}

		return false !== $wpdb->update(
			$wpdb->prefix . 'learnkit_assignments',
			$fields,
			[ 'id' => (int) $assignment_id ],
			$formats,
			[ '%d' ]
		);
	}

	/**
	 * Get a single assignment row.
	 *
	 * @param int $assignment_id
	 * @return object|null
	 */
	public static function get( $assignment_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}learnkit_assignments WHERE id = %d",
			$assignment_id
		) );
	}

	/**
	 * The assignments a user may see in staff lists.
	 *
	 * null for LMS managers (every assignment). Anyone else: the assignments of the courses they manage
	 * (\LearnKit\Core\Access::managed_course_ids()) plus the unattached assignments they created
	 * themselves, and only those, also when they manage no course at all.
	 *
	 * @param int $user_id User (0 = current user).
	 * @return array{courses:int[],owner:int}|null
	 */
	public static function scope_for( int $user_id = 0 ): ?array {
		$user_id = $user_id ?: get_current_user_id();
		if ( \LearnKit\Core\Access::is_lms_manager( $user_id ) ) {
			return null;
		}
		return [
			'courses' => \LearnKit\Core\Sql::ids( $user_id ? \LearnKit\Core\Access::managed_course_ids( $user_id ) : [] ),
			'owner'   => (int) $user_id,
		];
	}

	/**
	 * List assignments.
	 *
	 * @param array $args { course_id, lesson_id, status, per_page, page, scope_user }
	 * @return array { assignments: object[], total: int }
	 */
	public static function list( $args = [] ) {
		global $wpdb;

		$per_page  = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$page      = max( 1, (int) ( $args['page'] ?? 1 ) );
		$offset    = ( $page - 1 ) * $per_page;
		$course_id = (int) ( $args['course_id'] ?? 0 );
		$lesson_id = (int) ( $args['lesson_id'] ?? 0 );
		$status    = ( ! empty( $args['status'] ) && 'all' !== $args['status'] ? sanitize_key( $args['status'] ) : '' ) ?: '';
		// scope_user: only assignments of courses that user manages, or unattached ones they created.
		$scope = (int) ( $args['scope_user'] ?? 0 ) > 0 ? self::scope_for( (int) $args['scope_user'] ) : null;

		// Optional filters are written as "( %d = 0 OR column = %d )": 0 or '' switches a filter off.
		if ( null === $scope ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignments a WHERE ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR a.lesson_id = %d ) AND ( %s = '' OR a.status = %s )", $course_id, $course_id, $lesson_id, $lesson_id, $status, $status ) );
			$rows  = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT a.*, p.post_title AS course_title,
					        (SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions s WHERE s.assignment_id = a.id) AS submission_count
					 FROM {$wpdb->prefix}learnkit_assignments a
					 LEFT JOIN {$wpdb->posts} p ON p.ID = a.course_id
					 WHERE ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR a.lesson_id = %d ) AND ( %s = '' OR a.status = %s )
					 ORDER BY a.created_at DESC
					 LIMIT %d OFFSET %d",
					$course_id,
					$course_id,
					$lesson_id,
					$lesson_id,
					$status,
					$status,
					$per_page,
					$offset
				)
			);
		} elseif ( $scope['courses'] ) {
			$filters = [ $course_id, $course_id, $lesson_id, $lesson_id, $status, $status ];
			$in      = array_merge( $scope['courses'], [ $scope['owner'] ] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- staff list count, read live.
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignments a WHERE ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR a.lesson_id = %d ) AND ( %s = '' OR a.status = %s ) AND ( a.course_id IN (" . implode( ', ', array_fill( 0, count( $scope['courses'] ), '%d' ) ) . ') OR ( a.course_id = 0 AND a.created_by = %d ) )', array_merge( $filters, $in ) ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- staff list, read live.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.*, p.post_title AS course_title, (SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions s WHERE s.assignment_id = a.id) AS submission_count FROM {$wpdb->prefix}learnkit_assignments a LEFT JOIN {$wpdb->posts} p ON p.ID = a.course_id WHERE ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR a.lesson_id = %d ) AND ( %s = '' OR a.status = %s ) AND ( a.course_id IN (" . implode( ', ', array_fill( 0, count( $scope['courses'] ), '%d' ) ) . ') OR ( a.course_id = 0 AND a.created_by = %d ) ) ORDER BY a.created_at DESC LIMIT %d OFFSET %d', array_merge( $filters, $in, [ $per_page, $offset ] ) ) );
		} else {
			// No managed course: the user's own unattached assignments only.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- staff list count, read live.
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignments a WHERE ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR a.lesson_id = %d ) AND ( %s = '' OR a.status = %s ) AND a.course_id = 0 AND a.created_by = %d", $course_id, $course_id, $lesson_id, $lesson_id, $status, $status, $scope['owner'] ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- staff list, read live.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.*, p.post_title AS course_title, (SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions s WHERE s.assignment_id = a.id) AS submission_count FROM {$wpdb->prefix}learnkit_assignments a LEFT JOIN {$wpdb->posts} p ON p.ID = a.course_id WHERE ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR a.lesson_id = %d ) AND ( %s = '' OR a.status = %s ) AND a.course_id = 0 AND a.created_by = %d ORDER BY a.created_at DESC LIMIT %d OFFSET %d", $course_id, $course_id, $lesson_id, $lesson_id, $status, $status, $scope['owner'], $per_page, $offset ) );
		}

		return [ 'assignments' => $rows ?: [], 'total' => $total ];
	}

	/**
	 * Submission counts by status ('' = all): every submission, or only the submissions to the
	 * assignments in a staff scope (scope_for()).
	 *
	 * @param array|null $scope scope_for() result; null = all.
	 * @return array<string,int>
	 */
	public static function submission_status_counts( ?array $scope = null ): array {
		global $wpdb;
		$statuses = [ 'pending', 'graded', 'returned' ];
		$counts   = array_fill_keys( array_merge( [ '' ], $statuses ), 0 );
		if ( null === $scope ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin list counts, read live.
			$counts[''] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions" );
			foreach ( $statuses as $s ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin list counts, read live.
				$counts[ $s ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions WHERE status = %s", $s ) );
			}
			return $counts;
		}
		$rows = [];
		foreach ( \LearnKit\Core\Sql::chunks( $scope['courses'] ) as $chunk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin list counts, read live.
			$chunk_rows = $wpdb->get_results( $wpdb->prepare( "SELECT s.status, COUNT(*) AS n FROM {$wpdb->prefix}learnkit_assignment_submissions s JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id WHERE a.course_id IN (" . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ') GROUP BY s.status', $chunk ) );
			$rows = array_merge( $rows, (array) $chunk_rows );
		}
		// Plus the submissions to the user's own unattached assignments.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin list counts, read live.
		$chunk_rows = $wpdb->get_results( $wpdb->prepare( "SELECT s.status, COUNT(*) AS n FROM {$wpdb->prefix}learnkit_assignment_submissions s JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id WHERE a.course_id = 0 AND a.created_by = %d GROUP BY s.status", $scope['owner'] ) );
		$rows = array_merge( $rows, (array) $chunk_rows );
		foreach ( $rows as $r ) {
			$counts[''] += (int) $r->n;
			if ( isset( $counts[ $r->status ] ) ) {
				$counts[ $r->status ] += (int) $r->n;
			}
		}
		return $counts;
	}

	/**
	 * Assignments for a filter dropdown (id, title): all, or those in a staff scope (scope_for()).
	 *
	 * @param array|null $scope scope_for() result; null = all.
	 * @return object[]
	 */
	public static function assignment_options( ?array $scope = null ): array {
		global $wpdb;
		if ( null === $scope ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin filter list, read live.
			return (array) $wpdb->get_results( "SELECT id, title FROM {$wpdb->prefix}learnkit_assignments ORDER BY title ASC" );
		}
		$out = [];
		foreach ( \LearnKit\Core\Sql::chunks( $scope['courses'] ) as $chunk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin filter list, read live.
			$chunk_rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, title FROM {$wpdb->prefix}learnkit_assignments WHERE course_id IN (" . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ')', $chunk ) );
			$out = array_merge( $out, (array) $chunk_rows );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin filter list, read live.
		$chunk_rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, title FROM {$wpdb->prefix}learnkit_assignments WHERE course_id = 0 AND created_by = %d", $scope['owner'] ) );
		$out = array_merge( $out, (array) $chunk_rows );
		usort( $out, static fn( $a, $b ) => strcasecmp( (string) $a->title, (string) $b->title ) );
		return $out;
	}

	/**
	 * Delete an assignment (and its submissions).
	 *
	 * @param int $assignment_id
	 * @return bool
	 */
	public static function delete( $assignment_id ) {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'learnkit_assignment_submissions', [ 'assignment_id' => (int) $assignment_id ], [ '%d' ] );
		return (bool) $wpdb->delete( $wpdb->prefix . 'learnkit_assignments', [ 'id' => (int) $assignment_id ], [ '%d' ] );
	}

	// -----------------------------------------------------------------------
	// Submission (static)
	// -----------------------------------------------------------------------

	/**
	 * Submit an assignment.
	 *
	 * @param int    $assignment_id
	 * @param int    $user_id
	 * @param array  $file_urls    Array of uploaded file URLs.
	 * @param string $note         Student note.
	 * @return int|WP_Error  Submission ID.
	 */
	public static function submit( $assignment_id, $user_id, $file_urls = [], $note = '' ) {
		global $wpdb;

		$assignment = self::get( $assignment_id );
		if ( ! $assignment ) {
			return new \WP_Error( 'not_found', __( 'Assignment not found.', 'learnkit' ) );
		}

		// One submission per student — resubmit only allowed if previous was rejected.
		$existing = self::get_user_submission( $assignment_id, $user_id );
		if ( $existing && self::STATUS_REJECTED !== $existing->status ) {
			return new \WP_Error( 'already_submitted', __( 'You have already submitted this assignment.', 'learnkit' ) );
		}

		// Check attempt limit (when max_attempts is explicitly set above 1 by admin)
		if ( $assignment->max_attempts > 0 ) {
			$attempt_count = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions WHERE assignment_id = %d AND user_id = %d",
				$assignment_id,
				$user_id
			) );
			if ( $attempt_count >= $assignment->max_attempts ) {
				return new \WP_Error( 'max_attempts', __( 'You have reached the maximum number of attempts for this assignment.', 'learnkit' ) );
			}
		}

		// Check due date
		$status = self::STATUS_PENDING;
		if ( $assignment->due_date && strtotime( $assignment->due_date ) < time() ) {
			if ( ! $assignment->allow_late_submission ) {
				return new \WP_Error( 'past_due', __( 'The due date for this assignment has passed.', 'learnkit' ) );
			}
			$status = self::STATUS_LATE;
		}

		// Get current attempt number
		$prev_attempts = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions WHERE assignment_id = %d AND user_id = %d",
			$assignment_id,
			$user_id
		) );

		$inserted = $wpdb->insert(
			$wpdb->prefix . 'learnkit_assignment_submissions',
			[
				'assignment_id'  => (int) $assignment_id,
				'user_id'        => (int) $user_id,
				'file_urls'      => wp_json_encode( $file_urls ),
				'note'           => sanitize_textarea_field( $note ),
				'submitted_at'   => current_time( 'mysql' ),
				'status'         => $status,
				'attempt_number' => $prev_attempts + 1,
			],
			[ '%d', '%d', '%s', '%s', '%s', '%s', '%d' ]
		);

		if ( ! $inserted ) {
			return new \WP_Error( 'db_error', __( 'Could not save submission.', 'learnkit' ) );
		}

		$submission_id = (int) $wpdb->insert_id;

		do_action( 'learnkit_assignment_submitted', $submission_id, $assignment_id, $user_id );

		return $submission_id;
	}

	/**
	 * Get submissions for an assignment.
	 *
	 * @param int   $assignment_id
	 * @param array $args { status, per_page, page, user_id }
	 * @return array { submissions: object[], total: int }
	 */
	public static function get_submissions( $assignment_id, $args = [] ) {
		global $wpdb;

		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;
		$user_id  = (int) ( $args['user_id'] ?? 0 );
		$status   = ( ! empty( $args['status'] ) && 'all' !== $args['status'] ? sanitize_key( $args['status'] ) : '' ) ?: '';

		// Optional filters: 0 or '' switches a filter off.
		$total = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions s
			 WHERE s.assignment_id = %d AND ( %d = 0 OR s.user_id = %d ) AND ( %s = '' OR s.status = %s )",
			(int) $assignment_id,
			$user_id,
			$user_id,
			$status,
			$status
		) );

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT s.*, u.display_name, u.user_email
			 FROM {$wpdb->prefix}learnkit_assignment_submissions s
			 LEFT JOIN {$wpdb->users} u ON u.ID = s.user_id
			 WHERE s.assignment_id = %d AND ( %d = 0 OR s.user_id = %d ) AND ( %s = '' OR s.status = %s )
			 ORDER BY s.submitted_at DESC
			 LIMIT %d OFFSET %d",
			(int) $assignment_id,
			$user_id,
			$user_id,
			$status,
			$status,
			$per_page,
			$offset
		) );

		// Decode file_urls JSON for each row
		if ( $rows ) {
			foreach ( $rows as $row ) {
				$row->file_urls = json_decode( $row->file_urls, true ) ?: [];
			}
		}

		return [ 'submissions' => $rows ?: [], 'total' => $total ];
	}

	/**
	 * Get a student's latest submission for an assignment.
	 *
	 * @param int $assignment_id
	 * @param int $user_id
	 * @return object|null
	 */
	public static function get_user_submission( $assignment_id, $user_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}learnkit_assignment_submissions
			 WHERE assignment_id = %d AND user_id = %d
			 ORDER BY attempt_number DESC
			 LIMIT 1",
			$assignment_id,
			$user_id
		) );
		if ( $row ) {
			$row->file_urls = json_decode( $row->file_urls, true ) ?: [];
		}
		return $row;
	}

	/**
	 * Get all submissions by a user (for dashboard).
	 *
	 * @param int   $user_id
	 * @param array $args { per_page, page, status }
	 * @return array { submissions: object[], total: int }
	 */
	public static function get_user_submissions( $user_id, $args = [] ) {
		global $wpdb;

		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;
		$status   = ( ! empty( $args['status'] ) && 'all' !== $args['status'] ? sanitize_key( $args['status'] ) : '' ) ?: '';

		// Optional status filter: '' switches it off.
		$total = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions s WHERE s.user_id = %d AND ( %s = '' OR s.status = %s )",
			(int) $user_id,
			$status,
			$status
		) );

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT s.*, a.title AS assignment_title, a.total_points, a.passing_points, p.post_title AS course_title
			 FROM {$wpdb->prefix}learnkit_assignment_submissions s
			 LEFT JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id
			 LEFT JOIN {$wpdb->posts} p ON p.ID = a.course_id
			 WHERE s.user_id = %d AND ( %s = '' OR s.status = %s )
			 ORDER BY s.submitted_at DESC
			 LIMIT %d OFFSET %d",
			(int) $user_id,
			$status,
			$status,
			$per_page,
			$offset
		) );

		if ( $rows ) {
			foreach ( $rows as $row ) {
				$row->file_urls = json_decode( $row->file_urls, true ) ?: [];
			}
		}

		return [ 'submissions' => $rows ?: [], 'total' => $total ];
	}

	// -----------------------------------------------------------------------
	// Grading (static)
	// -----------------------------------------------------------------------

	/**
	 * Grade a submission.
	 *
	 * @param int    $submission_id
	 * @param float  $grade          Points awarded.
	 * @param string $feedback       Instructor feedback.
	 * @param string $status         'graded' | 'rejected'
	 * @return bool|WP_Error
	 */
	public static function grade_submission( $submission_id, $grade, $feedback = '', $status = 'graded' ) {
		global $wpdb;

		$sub = $wpdb->get_row( $wpdb->prepare(
			"SELECT s.*, a.total_points, a.passing_points, a.course_id, a.lesson_id
			 FROM {$wpdb->prefix}learnkit_assignment_submissions s
			 LEFT JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id
			 WHERE s.id = %d",
			$submission_id
		) );
		if ( ! $sub ) {
			return new \WP_Error( 'not_found', __( 'Submission not found.', 'learnkit' ) );
		}

		$valid_statuses = [ 'graded', 'rejected' ];
		$status         = in_array( $status, $valid_statuses, true ) ? $status : 'graded';

		$updated = $wpdb->update(
			$wpdb->prefix . 'learnkit_assignment_submissions',
			[
				'grade'      => max( 0, (float) $grade ),
				'feedback'   => sanitize_textarea_field( $feedback ),
				'status'     => $status,
				'graded_by'  => get_current_user_id(),
				'graded_at'  => current_time( 'mysql' ),
			],
			[ 'id' => (int) $submission_id ],
			[ '%f', '%s', '%s', '%d', '%s' ],
			[ '%d' ]
		);

		if ( false === $updated ) {
			return new \WP_Error( 'db_error', __( 'Could not save grade.', 'learnkit' ) );
		}

		do_action( 'learnkit_assignment_graded', $submission_id, $sub->assignment_id, $sub->user_id, (float) $grade, $feedback );

		// Fire passed hook if grade >= passing_points
		if ( 'graded' === $status && (float) $grade >= (float) $sub->passing_points ) {
			do_action( 'learnkit_assignment_passed', $submission_id, $sub->assignment_id, $sub->user_id );

			// Write progress so the curriculum tick + course-completion math see it.
			// The curriculum row for an assignment keys against the assignment's own
			// id (NOT its attached-lesson id), so we always write against
			// $sub->assignment_id. Dual-write: if the assignment is also lesson-gated
			// ($sub->lesson_id > 0), mark the lesson complete too so an attached
			// "must-submit-this-assignment" lesson keeps registering as done.
			//
			// Forward-only — assignments passed BEFORE this commit never wrote a
			// progress row and won't backfill. Users with stale data must resubmit
			// (or admin can manually mark the lesson complete).
			$course_id = (int) $sub->course_id;
			if ( $course_id > 0 ) {
				\LearnKit\Modules\ProgressTracker::mark_complete(
					(int) $sub->user_id, (int) $sub->assignment_id, $course_id, 'assignment'
				);
				if ( ! empty( $sub->lesson_id ) ) {
					\LearnKit\Modules\ProgressTracker::mark_complete(
						(int) $sub->user_id, (int) $sub->lesson_id, $course_id, 'lesson'
					);
				}
			}
		}

		return true;
	}

	/**
	 * Get grade book for a course: all students x all assignments.
	 *
	 * @param int $course_id
	 * @return array { assignments: [], students: [] }
	 */
	public static function get_grade_book( $course_id ) {
		global $wpdb;

		$assignments = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, title, total_points, passing_points FROM {$wpdb->prefix}learnkit_assignments WHERE course_id = %d AND status = 'publish' ORDER BY created_at ASC",
			$course_id
		) );

		if ( empty( $assignments ) ) {
			return [ 'assignments' => [], 'students' => [] ];
		}

		$submissions = [];
		foreach ( \LearnKit\Core\Sql::chunks( array_column( $assignments, 'id' ) ) as $chunk ) {
			$submissions = array_merge(
				$submissions,
				(array) $wpdb->get_results( $wpdb->prepare(
					"SELECT s.assignment_id, s.user_id, s.grade, s.status, s.attempt_number, u.display_name, u.user_email
					 FROM {$wpdb->prefix}learnkit_assignment_submissions s
					 LEFT JOIN {$wpdb->users} u ON u.ID = s.user_id
					 WHERE s.assignment_id IN (" . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ')
					 ORDER BY s.user_id, s.assignment_id, s.attempt_number DESC',
					$chunk
				) )
			);
		}
		// One ordered list across chunks: by student, assignment, latest attempt first.
		usort( $submissions, static fn( $a, $b ) => [ (int) $a->user_id, (int) $a->assignment_id, - (int) $a->attempt_number ] <=> [ (int) $b->user_id, (int) $b->assignment_id, - (int) $b->attempt_number ] );

		// Build student map (latest submission per user per assignment)
		$student_map = [];
		foreach ( $submissions as $sub ) {
			$uid = $sub->user_id;
			$aid = $sub->assignment_id;
			if ( ! isset( $student_map[ $uid ] ) ) {
				$student_map[ $uid ] = [
					'user_id'      => $uid,
					'display_name' => $sub->display_name,
					'user_email'   => $sub->user_email,
					'grades'       => [],
				];
			}
			if ( ! isset( $student_map[ $uid ]['grades'][ $aid ] ) ) {
				$student_map[ $uid ]['grades'][ $aid ] = [
					'grade'  => $sub->grade,
					'status' => $sub->status,
				];
			}
		}

		return [
			'assignments' => $assignments,
			'students'    => array_values( $student_map ),
		];
	}

	// -----------------------------------------------------------------------
	// File Upload Helper (static)
	// -----------------------------------------------------------------------

	/**
	 * Handle file upload for assignment submission.
	 *
	 * @param array  $_files  Entry from $_FILES (single file).
	 * @param string $allowed_types  Comma-separated extensions.
	 * @param int    $max_size_mb
	 * @return string|WP_Error  URL of uploaded file.
	 */
	public static function upload_file( $file, $allowed_types = 'pdf,doc,docx,zip', $max_size_mb = 10 ) {
		$ext     = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		// The assignment's list, limited to document/image/audio/video types: never a script-capable type
		// (php, phtml, html, htm, svg, js, xml, swf…), whatever the assignment settings say.
		$allowed = array_values( array_intersect( array_map( 'strtolower', array_map( 'trim', explode( ',', (string) $allowed_types ) ) ), array_keys( self::SUBMISSION_MIMES ) ) );

		if ( ! in_array( $ext, $allowed, true ) ) {
			return new \WP_Error(
				'invalid_type',
				/* translators: %s: allowed extensions */
				sprintf( __( 'File type not allowed. Allowed types: %s', 'learnkit' ), implode( ', ', $allowed ) )
			);
		}

		if ( $file['size'] > $max_size_mb * 1024 * 1024 ) {
			return new \WP_Error(
				'file_too_large',
				/* translators: %d: max MB */
				sprintf( __( 'File is too large. Maximum size: %dMB', 'learnkit' ), $max_size_mb )
			);
		}

		// wp_handle_upload() checks the real file type (wp_check_filetype_and_ext) against exactly these types.
		$uploaded = wp_handle_upload( $file, [ 'test_form' => false, 'mimes' => array_intersect_key( self::SUBMISSION_MIMES, array_flip( $allowed ) ) ] );
		if ( isset( $uploaded['error'] ) ) {
			return new \WP_Error( 'upload_error', $uploaded['error'] );
		}

		return $uploaded['url'];
	}

	// -----------------------------------------------------------------------
	// AJAX
	// -----------------------------------------------------------------------

	/**
	 * AJAX: submit assignment (with file uploads).
	 * Action: learnkit_submit_assignment
	 */
	public function ajax_submit_assignment() {
		check_ajax_referer( 'learnkit_submit_assignment', 'nonce' );

		$user_id       = get_current_user_id();
		$assignment_id = absint( $_POST['assignment_id'] ?? 0 );

		if ( ! $user_id || ! $assignment_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid request.', 'learnkit' ) ] );
		}

		$assignment = self::get( $assignment_id );
		if ( ! $assignment || ( 'publish' !== $assignment->status && ! \LearnKit\Core\Access::can_manage_assignment( $assignment_id ) ) ) {
			wp_send_json_error( [ 'message' => __( 'Assignment not found.', 'learnkit' ) ], 404 );
		}
		// Only students enrolled in the assignment's (stored) course may submit and upload files, and
		// only once its lesson is available to them.
		$course_id = (int) $assignment->course_id;
		if ( ! $course_id || ! learnkit_is_enrolled( $user_id, $course_id ) ) {
			wp_send_json_error( [ 'message' => __( 'You are not enrolled in this course.', 'learnkit' ) ], 403 );
		}
		if ( (int) $assignment->lesson_id && 'learnkit_lesson' === get_post_type( (int) $assignment->lesson_id ) && ! \LearnKit\Core\Access::can_view_lesson( (int) $assignment->lesson_id, $user_id ) ) {
			wp_send_json_error( [ 'message' => __( 'This assignment is not available yet.', 'learnkit' ) ], 403 );
		}

		// Handle file uploads
		$file_urls = [];
		if ( ! empty( $_FILES['assignment_files'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- upload array; each file is checked against the allowed types and size in upload_file().
			$files = $_FILES['assignment_files'];
			$count = is_array( $files['name'] ) ? count( $files['name'] ) : 1;
			$count = min( $count, (int) $assignment->max_files );

			for ( $i = 0; $i < $count; $i++ ) {
				$single = [
					'name'     => is_array( $files['name'] )     ? $files['name'][ $i ]     : $files['name'],
					'type'     => is_array( $files['type'] )     ? $files['type'][ $i ]     : $files['type'],
					'tmp_name' => is_array( $files['tmp_name'] ) ? $files['tmp_name'][ $i ] : $files['tmp_name'],
					'error'    => is_array( $files['error'] )    ? $files['error'][ $i ]    : $files['error'],
					'size'     => is_array( $files['size'] )     ? $files['size'][ $i ]     : $files['size'],
				];

				if ( UPLOAD_ERR_OK !== (int) $single['error'] ) continue;

				$url = self::upload_file( $single, $assignment->allowed_file_types, (int) $assignment->max_file_size );
				if ( is_wp_error( $url ) ) {
					wp_send_json_error( [ 'message' => $url->get_error_message() ] );
				}
				$file_urls[] = $url;
			}
		}

		// File is required — reject submission if no file was uploaded.
		if ( empty( $file_urls ) ) {
			wp_send_json_error( [ 'message' => __( 'Please attach at least one file before submitting.', 'learnkit' ) ] );
		}

		$note   = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		$result = self::submit( $assignment_id, $user_id, $file_urls, $note );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
		}

		wp_send_json_success( [ 'submission_id' => $result, 'message' => __( 'Assignment submitted successfully.', 'learnkit' ) ] );
	}

	// -----------------------------------------------------------------------
	// REST API
	// -----------------------------------------------------------------------

	public function register_rest_routes() {
		$ns = 'learnkit/v1';

		// Assignment CRUD
		register_rest_route( $ns, '/assignments', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_list_assignments' ],
				'permission_callback' => [ $this, 'rest_permission_manage' ],
			],
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_create_assignment' ],
				'permission_callback' => [ $this, 'rest_permission_manage' ],
			],
		] );

		register_rest_route( $ns, '/assignments/(?P<id>\d+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_assignment' ],
				'permission_callback' => [ $this, 'rest_permission_manage' ],
			],
			[
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'rest_update_assignment' ],
				'permission_callback' => [ $this, 'rest_permission_manage' ],
			],
			[
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'rest_delete_assignment' ],
				'permission_callback' => [ $this, 'rest_permission_manage' ],
			],
		] );

		// Submissions
		register_rest_route( $ns, '/assignments/(?P<id>\d+)/submissions', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'rest_get_submissions' ],
			'permission_callback' => [ $this, 'rest_permission_manage' ],
		] );

		register_rest_route( $ns, '/submissions/(?P<id>\d+)/grade', [
			'methods'             => \WP_REST_Server::EDITABLE,
			'callback'            => [ $this, 'rest_grade_submission' ],
			'permission_callback' => [ $this, 'rest_permission_manage' ],
		] );

		// Grade book
		register_rest_route( $ns, '/courses/(?P<id>\d+)/grade-book', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'rest_grade_book' ],
			'permission_callback' => [ $this, 'rest_permission_manage' ],
		] );
	}

	public function rest_permission_manage( $request = null ) {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'learnkit_rest_unauthorized', __( 'You must be logged in.', 'learnkit' ), [ 'status' => 401 ] );
		}
		if ( \LearnKit\Core\Access::is_lms_manager() ) {
			return true;
		}
		if ( ! $request ) {
			return \LearnKit\Core\Access::deny();
		}

		// The owner comes from the stored object; a course_id sent by the client is only ever the
		// parent of a new assignment or the destination of a move, and is checked as such.
		$id     = \LearnKit\Core\Access::url_id( $request, 'id' );
		$route  = (string) $request->get_route();
		$method = $request->get_method();
		$deny   = __( 'You cannot manage this assignment.', 'learnkit' );

		if ( $id && false !== strpos( $route, '/courses/' ) ) {
			// /courses/{id}/grade-book
			return \LearnKit\Core\Access::check( \LearnKit\Core\Access::can_manage_course( $id ), $deny );
		}
		if ( $id && false !== strpos( $route, '/submissions/' ) ) {
			return \LearnKit\Core\Access::check( \LearnKit\Core\Access::can_grade_submission( $id ), $deny );
		}
		if ( $id ) {
			if ( ! self::get( $id ) ) {
				return \LearnKit\Core\Access::not_found( __( 'Assignment not found.', 'learnkit' ) );
			}
			if ( ! \LearnKit\Core\Access::can_manage_assignment( $id ) ) {
				return \LearnKit\Core\Access::deny( $deny );
			}
			if ( 'GET' !== $method ) {
				return $this->check_destination( $request );
			}
			return true;
		}

		// Collection: list (scoped in rest_list_assignments) or create.
		if ( 'POST' === $method ) {
			// Creating an assignment (attached to a course or not) needs the instructor capability.
			if ( ! current_user_can( 'learnkit_edit_own_courses' ) ) {
				return \LearnKit\Core\Access::deny( $deny );
			}
			return $this->check_destination( $request );
		}
		$course_id = \LearnKit\Core\Access::req_id( $request, 'course_id' );
		if ( $course_id < 0 ) {
			return \LearnKit\Core\Access::invalid_id( 'course_id' );
		}
		if ( $course_id ) {
			return \LearnKit\Core\Access::check( \LearnKit\Core\Access::can_manage_course( $course_id ), $deny );
		}
		return \LearnKit\Core\Access::check( current_user_can( 'learnkit_edit_own_courses' ), $deny );
	}

	/**
	 * A course_id / lesson_id the request body sets (new assignment, or a move) must be one the user
	 * manages. The handlers write exactly these values: they read the same body (Access::body()).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	private function check_destination( $request ) {
		$deny = __( 'You cannot move an assignment into this course.', 'learnkit' );
		$body = \LearnKit\Core\Access::body( $request );
		if ( array_key_exists( 'course_id', $body ) ) {
			$dest = \LearnKit\Core\Access::body_id( $request, 'course_id' );
			if ( $dest < 0 ) {
				return \LearnKit\Core\Access::invalid_id( 'course_id' );
			}
			if ( $dest && ! \LearnKit\Core\Access::can_manage_course( $dest ) ) {
				return \LearnKit\Core\Access::deny( $deny );
			}
			if ( ! $dest && ! current_user_can( 'learnkit_edit_own_courses' ) ) {
				return \LearnKit\Core\Access::deny( $deny );
			}
		}
		if ( array_key_exists( 'lesson_id', $body ) ) {
			$lesson = \LearnKit\Core\Access::body_id( $request, 'lesson_id' );
			if ( $lesson < 0 ) {
				return \LearnKit\Core\Access::invalid_id( 'lesson_id' );
			}
			if ( $lesson && ! \LearnKit\Core\Access::can_manage_lesson( $lesson ) ) {
				return \LearnKit\Core\Access::deny( $deny );
			}
		}
		return true;
	}

	public function rest_list_assignments( $req ) {
		$args              = $req->get_query_params();
		$args['course_id'] = max( 0, \LearnKit\Core\Access::req_id( $req, 'course_id' ) );
		if ( ! \LearnKit\Core\Access::is_lms_manager() ) {
			// Instructors see their own courses' assignments and the unattached ones they created.
			$args['scope_user'] = get_current_user_id();
		}
		$result = self::list( $args );
		return rest_ensure_response( $result );
	}

	public function rest_create_assignment( $req ) {
		$result = self::create( \LearnKit\Core\Access::body( $req ) );
		if ( is_wp_error( $result ) ) return $result;
		return rest_ensure_response( [ 'id' => $result ] );
	}

	public function rest_get_assignment( $req ) {
		$a = self::get( \LearnKit\Core\Access::url_id( $req, 'id' ) );
		if ( ! $a ) return new \WP_Error( 'not_found', __( 'Not found.', 'learnkit' ), [ 'status' => 404 ] );
		return rest_ensure_response( $a );
	}

	public function rest_update_assignment( $req ) {
		$result = self::update( \LearnKit\Core\Access::url_id( $req, 'id' ), \LearnKit\Core\Access::body( $req ) );
		if ( is_wp_error( $result ) ) return $result;
		return rest_ensure_response( [ 'updated' => true ] );
	}

	public function rest_delete_assignment( $req ) {
		$result = self::delete( \LearnKit\Core\Access::url_id( $req, 'id' ) );
		return rest_ensure_response( [ 'deleted' => $result ] );
	}

	public function rest_get_submissions( $req ) {
		$result = self::get_submissions( \LearnKit\Core\Access::url_id( $req, 'id' ), $req->get_query_params() );
		return rest_ensure_response( $result );
	}

	public function rest_grade_submission( $req ) {
		$body   = \LearnKit\Core\Access::body( $req );
		$result = self::grade_submission(
			\LearnKit\Core\Access::url_id( $req, 'id' ),
			(float) ( $body['grade'] ?? 0 ),
			$body['feedback'] ?? '',
			$body['status'] ?? 'graded'
		);
		if ( is_wp_error( $result ) ) return $result;
		return rest_ensure_response( [ 'graded' => true ] );
	}

	public function rest_grade_book( $req ) {
		$result = self::get_grade_book( \LearnKit\Core\Access::url_id( $req, 'id' ) );
		return rest_ensure_response( $result );
	}
}