<?php
/**
 * Request parameters of the LearnKit admin screens.
 *
 * One schema per admin page (filters, pagination, routing `action`, object IDs,
 * post-redirect notice flags). Screens read them only through args(); links,
 * pagination, filter forms and redirects to a screen are built with url() /
 * form_fields(), which add the page's `_lknonce` (see \LearnKit\Core\ViewRequest).
 * A request carrying one of the page's `detail` parameters is a detail screen:
 * a missing or invalid nonce stops it with a 403 that links back to the list;
 * on list screens the parameters are dropped and notice() explains why.
 *
 * @package LearnKit\Admin
 */

namespace LearnKit\Admin;

use LearnKit\Core\ViewRequest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Screens {

	/**
	 * Schemas: page slug => [ 'schema' => ViewRequest schema, 'detail' => detail parameters ].
	 */
	const PAGES = [
		'learnkit-courses'               => [
			'schema' => [
				'action'     => [ 'enum', '', [ 'edit', 'report' ] ],
				'course_id'  => 'int',
				's'          => 'text',
				'status'     => [ 'key', 'any' ],
				'paged'      => [ 'int', 1 ],
				'per_page'   => [ 'int', 10 ],
				'deleted'    => 'bool',
				'duplicated' => 'bool',
				'lk_notice'  => 'key',
			],
			'detail' => [ 'course_id' ],
		],
		'learnkit-course-new'            => [
			'schema' => [ 'lk_notice' => 'key' ],
		],
		'learnkit-categories'            => [
			'schema' => [ 'tab' => [ 'enum', 'categories', [ 'categories', 'tags' ] ] ],
		],
		'learnkit-lessons'               => [
			'schema' => [
				's'         => 'text',
				'status'    => [ 'key', 'any' ],
				'course_id' => 'int',
				'paged'     => [ 'int', 1 ],
				'per_page'  => [ 'int', 10 ],
				'deleted'   => 'bool',
			],
		],
		'learnkit-quizzes'               => [
			'schema' => [
				'action'       => [ 'enum', '', [ 'edit', 'manual-grading', 'review-attempt', 'question-bank' ] ],
				'quiz_id'      => 'int',
				'attempt_id'   => 'int',
				'course_id'    => 'int',
				'status'       => 'key',
				's'            => 'text',
				'paged'        => [ 'int', 1 ],
				'per_page'     => [ 'int', 10 ],
				'deleted'      => 'bool',
				'saved'        => 'bool',
				'duplicated'   => 'bool',
				'graded'       => 'bool',
				'bank_id'      => 'int',
				'type'         => 'key',
				'bank_created' => 'bool',
				'bank_deleted' => 'bool',
			],
			'detail' => [ 'attempt_id' ],
		],
		'learnkit-quiz-attempts'         => [
			'schema' => [
				's'        => 'text',
				'quiz_id'  => 'int',
				'status'   => 'key',
				'paged'    => [ 'int', 1 ],
				'per_page' => [ 'int', 10 ],
				'export'   => [ 'enum', '', [ 'csv' ] ],
			],
		],
		'learnkit-assignments'           => [
			'schema' => [
				'action'     => [ 'enum', '', [ 'submissions' ] ],
				'id'         => 'int',
				'sub_id'     => 'int',
				'sub_status' => [ 'key', 'all' ],
				'status'     => [ 'key', 'all' ],
				'course_id'  => 'int',
				'paged'      => [ 'int', 1 ],
				'deleted'    => 'bool',
				'graded'     => 'bool',
			],
			'detail' => [ 'id', 'sub_id' ],
		],
		'learnkit-submitted-assignments' => [
			'schema' => [
				's'             => 'text',
				'status'        => 'key',
				'assignment_id' => 'int',
				'course_id'     => 'int',
				'paged'         => [ 'int', 1 ],
				'per_page'      => [ 'int', 10 ],
				'export'        => [ 'enum', '', [ 'csv' ] ],
			],
		],
		'learnkit-students'              => [
			'schema' => [
				'action'           => [ 'enum', '', [ 'view' ] ],
				'student_id'       => 'int',
				's'                => 'text',
				'status'           => 'key',
				'course_id'        => 'int',
				'enrollment_state' => 'key',
				'date_from'        => 'date',
				'date_to'          => 'date',
				'paged'            => [ 'int', 1 ],
				'per_page'         => [ 'int', 20 ],
				// CSV import result (premium import redirects here).
				'imported'         => [ 'int', -1 ], // -1: no import result in this request.
				'skipped'          => 'int',
				'skip_invalid'     => 'int',
				'skip_dupes'       => 'int',
				'skip_failed'      => 'int',
			],
			'detail' => [ 'student_id' ],
		],
		'learnkit-enrollments'           => [
			'schema' => [
				's'         => 'text',
				'status'    => 'key',
				'course_id' => 'int',
				'date_from' => 'date',
				'date_to'   => 'date',
				'paged'     => [ 'int', 1 ],
				'per_page'  => [ 'int', 20 ],
			],
		],
		'learnkit-instructors'           => [
			'schema' => [
				'status' => [ 'enum', 'pending', [ 'pending', 'approved', 'rejected' ] ],
				's'      => 'text',
				'paged'  => [ 'int', 1 ],
			],
		],
		'learnkit-orders'                => [
			'schema' => [
				'action'    => [ 'enum', '', [ 'view' ] ],
				'order_id'  => 'int',
				'status'    => 'key',
				'gateway'   => 'key',
				's'         => 'text',
				'paged'     => [ 'int', 1 ],
				'lk_notice' => 'key',
				'to'        => 'key',
			],
			'detail' => [ 'order_id' ],
		],
		'learnkit-offline-payments'      => [
			'schema' => [
				// 1.4.7 views (every offline order); the older status names still map to them in the screen.
				'tab'   => [ 'enum', 'all', [ 'all', 'awaiting', 'review', 'approved', 'rejected', 'cancelled', 'processing', 'pending', 'completed', 'failed' ] ],
				'paged' => [ 'int', 1 ],
			],
		],
		'learnkit-payment-confirmations' => [
			'schema' => [
				'status'    => 'key',
				'bank'      => 'text',
				'date_from' => 'date',
				'date_to'   => 'date',
				's'         => 'text',
				'paged'     => [ 'int', 1 ],
			],
		],
		'learnkit-qa'                    => [
			'schema' => [
				'status'    => 'key',
				'course_id' => 'int',
				'paged'     => [ 'int', 1 ],
			],
		],
		'learnkit-announcements'         => [
			'schema' => [
				'action' => [ 'enum', '', [ 'new', 'edit' ] ],
				'id'     => 'int',
				'saved'  => 'bool',
				'error'  => 'key',
			],
			'detail' => [ 'id' ],
		],
		'learnkit-notifications'         => [
			'schema' => [
				'ntab'    => [ 'key', 'log' ],
				'user_id' => 'int',
				'event'   => 'key',
				'unread'  => 'bool',
				'paged'   => [ 'int', 1 ],
				'edit'    => 'key',
				'saved'   => 'bool',
			],
		],
		'learnkit-reports'               => [
			'schema' => [
				'atab'      => [ 'key', 'overview' ],
				'from'      => 'date',
				'to'        => 'date',
				'course_id' => 'int',
				's'         => 'text',
				'user_id'   => 'int',
			],
		],
		'learnkit-settings'              => [
			'schema' => [
				'section' => [ 'key', 'general' ],
				'sub'     => 'key',
				'edit'    => 'key',
			],
		],
		'learnkit-tools'                 => [
			// Result of the "Retry database setup" button (\LearnKit\Core\SchemaStatus::RESULT_ARG).
			'schema' => [ 'learnkit_db_setup' => [ 'enum', '', [ 'ok', 'failed' ] ] ],
		],
	];

	/** @var array<string,array> Memoized args per page for this request. */
	private static $args = [];

	/**
	 * Current admin page slug (core's $plugin_page; '' outside an admin page).
	 *
	 * @return string
	 */
	public static function current(): string {
		global $plugin_page;
		return is_string( $plugin_page ) ? sanitize_key( $plugin_page ) : '';
	}

	/**
	 * Verified, sanitized parameters of an admin page (defaults when none).
	 *
	 * @param string $page Page slug.
	 * @return array
	 */
	public static function args( string $page ): array {
		if ( isset( self::$args[ $page ] ) ) {
			return self::$args[ $page ];
		}
		$def = self::PAGES[ $page ] ?? [ 'schema' => [] ];
		// A detail parameter (e.g. course_id) makes the request a detail view: 403 on a bad nonce.
		self::$args[ $page ] = ViewRequest::args( $def['schema'], $page, 'filter', admin_url( 'admin.php?page=' . $page ), (array) ( $def['detail'] ?? [] ) );
		return self::$args[ $page ];
	}

	/**
	 * One verified parameter of the current admin page ('' / default when not on that page).
	 *
	 * @param string $name Parameter.
	 * @return mixed
	 */
	public static function arg( string $name ) {
		$page = self::current();
		if ( '' === $page || ! isset( self::PAGES[ $page ]['schema'][ $name ] ) ) {
			return '';
		}
		return self::args( $page )[ $name ];
	}

	/**
	 * Link to an admin page with parameters (carries the page nonce).
	 *
	 * @param string $page Page slug.
	 * @param array  $args Parameters (empty values are dropped).
	 * @return string Unescaped URL.
	 */
	public static function url( string $page, array $args = [] ): string {
		return ViewRequest::url( admin_url( 'admin.php?page=' . $page ), $args, $page );
	}

	/**
	 * Hidden fields for a GET filter form on an admin page.
	 *
	 * @param string $page Page slug.
	 * @return string HTML.
	 */
	public static function form_fields( string $page ): string {
		return ViewRequest::form_fields( $page, [ 'page' => $page ] );
	}

	/**
	 * "Link expired" notice of a page whose parameters were dropped.
	 *
	 * @param string $page Page slug.
	 * @return string HTML.
	 */
	public static function notice( string $page ): string {
		return ViewRequest::notice( $page );
	}
}
