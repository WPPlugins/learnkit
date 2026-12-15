<?php
/**
 * EnrollmentDB — SQL executor for the `wp_learnkit_enrollments` table.
 *
 * Inherits the table-name properties, executors, schema helpers, and
 * migration ledger from \LearnKit\Data\Database. Adds domain-specific
 * convenience selectors (is_enrolled / get_enrollment / get_user_enrollments
 * etc.) and mutation operations (enroll / unenroll / update_status).
 *
 * Caching contract:
 *   • Every read method routes through Cache::remember() under the
 *     'learnkit_enrollments' group.
 *   • Every write method calls Cache::flush_group('learnkit_enrollments')
 *     after a successful mutation — aggressive but correct, because any
 *     find_by-style cached result for this row may now be stale.
 *
 * Singleton lookup: \LearnKit\Data\Databases\EnrollmentDB::instance()
 *
 * @package LearnKit\Data\Databases
 */

namespace LearnKit\Data\Databases;

use Exception;
use LearnKit\Data\Cache;
use LearnKit\Data\Database;
use LearnKit\Data\Filters\EnrollmentFilter;
use LearnKit\Data\Models\EnrollmentModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the data layer reads LearnKit's own tables through LearnKit\Data\Cache (Cache::remember) and flushes the cache group after every write.
class EnrollmentDB extends Database {

	/** Cache group — matches the actual table name for human-debuggability. */
	public const CACHE_GROUP = 'learnkit_enrollments';

	// instance() is inherited from Database — returns EnrollmentDB via late static binding.

	// ─── Convenience selectors (cached reads) ───────────────────────────

	/**
	 * Cheap boolean check: does this user have ANY enrollment row for this course?
	 *
	 * Counts active + completed only by default. Pass $any_status = true to
	 * include cancelled/expired (useful for re-enrollment flows).
	 */
	public function is_enrolled( int $user_id, int $course_id, bool $any_status = false ): bool {
		if ( $user_id <= 0 || $course_id <= 0 ) {
			return false;
		}
		$key = "enrolled:u{$user_id}:c{$course_id}:any" . ( $any_status ? '1' : '0' );

		return (bool) Cache::remember(
			$key,
			function () use ( $user_id, $course_id, $any_status ): bool {
				$wpdb = $this->wpdb;
				if ( $any_status ) {
					$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d AND course_id = %d LIMIT 1", $user_id, $course_id ) );
				} else {
					$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d AND course_id = %d AND status IN ('active', 'completed') LIMIT 1", $user_id, $course_id ) );
				}
				$this->check_execute_has_error();
				return ! empty( $found );
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Hydrated EnrollmentModel for one (user, course) pair, or null if none exists.
	 * Returns whichever row matches first (the table has UNIQUE KEY user_course
	 * so at most one row exists per pair).
	 */
	public function get_enrollment( int $user_id, int $course_id ): ?EnrollmentModel {
		if ( $user_id <= 0 || $course_id <= 0 ) {
			return null;
		}
		$key = "row:u{$user_id}:c{$course_id}";

		return Cache::remember(
			$key,
			function () use ( $user_id, $course_id ): ?EnrollmentModel {
				global $wpdb;
				$row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d AND course_id = %d LIMIT 1",
						$user_id,
						$course_id
					)
				);
				$this->check_execute_has_error();
				return $row ? new EnrollmentModel( $row ) : null;
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * All enrollment rows for a user, optionally filtered by status.
	 *
	 * @param int         $user_id
	 * @param string|null $status  e.g. 'active' | 'completed'. Null = all statuses.
	 *
	 * @return EnrollmentModel[]
	 */
	public function get_user_enrollments( int $user_id, ?string $status = null ): array {
		if ( $user_id <= 0 ) {
			return [];
		}
		$key = "user:{$user_id}:status:" . ( $status ?: 'all' );

		return Cache::remember(
			$key,
			function () use ( $user_id, $status ): array {
				$wpdb = $this->wpdb;
				if ( $status ) {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d AND status = %s ORDER BY enrolled_at DESC", $user_id, sanitize_key( $status ) ) );
				} else {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d ORDER BY enrolled_at DESC", $user_id ) );
				}
				$this->check_execute_has_error();

				return array_map(
					static fn( $row ): EnrollmentModel => new EnrollmentModel( $row ),
					(array) $rows
				);
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * All enrollment rows for a course. $limit = -1 returns all.
	 *
	 * @return EnrollmentModel[]
	 */
	public function get_course_enrollments( int $course_id, int $limit = -1 ): array {
		if ( $course_id <= 0 ) {
			return [];
		}
		$key = "course:{$course_id}:limit:{$limit}";

		return Cache::remember(
			$key,
			function () use ( $course_id, $limit ): array {
				$wpdb = $this->wpdb;
				if ( $limit > 0 ) {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d ORDER BY enrolled_at DESC LIMIT %d", $course_id, $limit ) );
				} else {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d ORDER BY enrolled_at DESC", $course_id ) );
				}
				$this->check_execute_has_error();

				return array_map(
					static fn( $row ): EnrollmentModel => new EnrollmentModel( $row ),
					(array) $rows
				);
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Row count for a course, optionally filtered by status.
	 */
	public function count_by_course( int $course_id, ?string $status = null ): int {
		if ( $course_id <= 0 ) {
			return 0;
		}
		$key = "count:course:{$course_id}:status:" . ( $status ?: 'all' );

		return (int) Cache::remember(
			$key,
			function () use ( $course_id, $status ): int {
				$wpdb = $this->wpdb;
				if ( $status ) {
					$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d AND status = %s", $course_id, sanitize_key( $status ) ) );
				} else {
					$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d", $course_id ) );
				}
				$this->check_execute_has_error();
				return (int) $count;
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Row count for a user across all courses.
	 */
	public function count_by_user( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}
		$key = "count:user:{$user_id}";

		return (int) Cache::remember(
			$key,
			function () use ( $user_id ): int {
				global $wpdb;
				$count = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d",
						$user_id
					)
				);
				$this->check_execute_has_error();
				return (int) $count;
			},
			0,
			self::CACHE_GROUP
		);
	}

	// ─── Expiry cron (NOT cached) ───────────────────────────────────────

	/**
	 * Active enrollments whose expires_at is set and earlier than $before (newest row first).
	 *
	 * @param string $before MySQL DATETIME 'YYYY-MM-DD HH:MM:SS' (UTC).
	 * @return EnrollmentModel[]
	 * @throws Exception
	 */
	public function find_expired( string $before ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}learnkit_enrollments WHERE status = %s AND expires_at IS NOT NULL AND expires_at < %s ORDER BY id DESC",
				EnrollmentFilter::STATUS_ACTIVE,
				$before
			)
		);
		$this->check_execute_has_error();
		return array_map(
			static fn( $row ): EnrollmentModel => new EnrollmentModel( $row ),
			(array) $rows
		);
	}

	// ─── Mutations (flush cache group after success) ────────────────────

	/**
	 * Enroll a user in a course. Strictly idempotent — if a row already
	 * exists for this (user_id, course_id) pair (any status), returns
	 * the existing id without modification. To reactivate a cancelled
	 * enrollment, call update_status() explicitly.
	 *
	 * @param int   $user_id
	 * @param int   $course_id
	 * @param array $extra Optional overrides: batch_id, branch_id, status,
	 *                     delivery_mode, enrolled_at, expires_at,
	 *                     completed_at. Unknown keys are ignored.
	 *
	 * @return int  Enrollment row id (new or existing).
	 * @throws Exception
	 */
	public function enroll( int $user_id, int $course_id, array $extra = [] ): int {
		global $wpdb;
		if ( $user_id <= 0 || $course_id <= 0 ) {
			throw new Exception( 'enroll(): user_id and course_id must both be positive.' );
		}

		// Idempotency: return existing row id if (user, course) pair already exists.
		$existing = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d AND course_id = %d LIMIT 1",
				$user_id,
				$course_id
			)
		);
		$this->check_execute_has_error();
		if ( $existing > 0 ) {
			return $existing;
		}

		// Build the row from defaults + caller overrides.
		$data = array_merge(
			[
				'user_id'       => $user_id,
				'course_id'     => $course_id,
				'batch_id'      => 0,
				'branch_id'     => 0,
				'status'        => EnrollmentFilter::STATUS_ACTIVE,
				'delivery_mode' => 'online',
				'enrolled_at'   => current_time( 'mysql', true ),
				'expires_at'    => null,
				'completed_at'  => null,
			],
			array_intersect_key( $extra, array_flip( ( new EnrollmentFilter() )->all_fields ) )
		);
		unset( $data['id'] );

		$ok = $wpdb->insert( $this->tb_enrollments, $data );
		$this->check_execute_has_error();
		if ( false === $ok ) {
			throw new Exception( 'enroll(): wpdb->insert returned false.' );
		}

		Cache::flush_group( self::CACHE_GROUP );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Reactivate an existing enrollment row in place.
	 *
	 * Used when a previously-cancelled / terminated / expired enrollment
	 * needs to be granted access again — preserves the original row id
	 * (so historical references like certificates, affiliate conversions,
	 * progress rows stay intact) and just flips the status back to active.
	 *
	 * Behavior matrix:
	 *   - No existing row              → throw Exception('no_enrollment')
	 *   - Existing row, status=active  → no-op, return existing id
	 *   - Existing row, other status   → UPDATE status='active',
	 *                                    completed_at=null, return id
	 *
	 * $extra overrides from enroll() are intentionally NOT supported here —
	 * reactivation is narrowly scoped to status + completed_at. Callers
	 * needing to change batch/expiry/etc. on reactivation should call
	 * update_status() separately.
	 *
	 * @return int  The reactivated row's id.
	 * @throws Exception  When no row exists for (user_id, course_id), or on DB error.
	 */
	public function reactivate( int $user_id, int $course_id ): int {
		global $wpdb;
		if ( $user_id <= 0 || $course_id <= 0 ) {
			throw new Exception( 'reactivate(): user_id and course_id must both be positive.' );
		}

		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, status FROM {$wpdb->prefix}learnkit_enrollments
				 WHERE user_id = %d AND course_id = %d LIMIT 1",
				$user_id,
				$course_id
			)
		);
		$this->check_execute_has_error();

		if ( ! $existing ) {
			throw new Exception( 'no_enrollment' );
		}

		$existing_id = (int) $existing->id;

		if ( EnrollmentFilter::STATUS_ACTIVE === $existing->status ) {
			return $existing_id;
		}

		$ok = $wpdb->update(
			$this->tb_enrollments,
			[
				'status'       => EnrollmentFilter::STATUS_ACTIVE,
				'completed_at' => null,
			],
			[ 'id' => $existing_id ],
			[ '%s', '%s' ],
			[ '%d' ]
		);
		$this->check_execute_has_error();
		if ( false === $ok ) {
			throw new Exception( 'reactivate(): wpdb->update returned false.' );
		}

		Cache::flush_group( self::CACHE_GROUP );
		return $existing_id;
	}

	/**
	 * Revoke all enrollments created by a specific order.
	 *
	 * Used by the OrderManager listener when an order transitions out of
	 * 'completed' (refunded / cancelled / failed / back-to-pending). Only
	 * matches enrollments whose source_order_id == $order_id — manual /
	 * free / gift / legacy enrollments (source_order_id IS NULL) are never
	 * touched, even if the same user has them for the same course.
	 *
	 * One bundle order can produce multiple enrollment rows
	 * (OrderManager::on_order_completed() loops bundle courses), so this
	 * is a multi-row UPDATE — all of them get flipped to cancelled together.
	 *
	 * Returns the list of revoked rows (id, user_id, course_id) so callers
	 * can fire per-row events. The two-query implementation (SELECT then
	 * UPDATE) has a tiny window where a concurrent flip-to-cancelled would
	 * exclude the row from the UPDATE — harmless: the end state is still
	 * 'cancelled', and the listener fires once for that row (idempotent).
	 *
	 * @return array<object{id:int,user_id:int,course_id:int}>
	 *         Empty array when no matching row OR all matches were already cancelled.
	 * @throws Exception on DB error.
	 */
	public function revoke_by_order( int $order_id ): array {
		global $wpdb;
		if ( $order_id <= 0 ) {
			return [];
		}

		// Capture rows about to be revoked so the listener has the per-row payload.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, user_id, course_id FROM {$wpdb->prefix}learnkit_enrollments
			  WHERE source_order_id = %d AND status != %s",
			$order_id,
			EnrollmentFilter::STATUS_CANCELLED
		) );
		$this->check_execute_has_error();

		if ( ! $rows ) {
			return [];
		}

		$affected = $wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->prefix}learnkit_enrollments
			    SET status = %s
			  WHERE source_order_id = %d
			    AND status != %s",
			EnrollmentFilter::STATUS_CANCELLED,
			$order_id,
			EnrollmentFilter::STATUS_CANCELLED
		) );
		$this->check_execute_has_error();

		if ( false === $affected ) {
			return [];
		}

		Cache::flush_group( self::CACHE_GROUP );
		return $rows;
	}

	/**
	 * Cancel a user's enrollment.
	 *
	 * Default: soft-delete — sets status='cancelled', preserves the row.
	 * Pass $hard_delete = true to remove the row entirely (use sparingly:
	 * referential history is lost; affiliate conversions / certificates
	 * may reference enrollment ids).
	 *
	 * @return bool true on any successful state change, false if no row matched.
	 * @throws Exception
	 */
	public function unenroll( int $user_id, int $course_id, bool $hard_delete = false ): bool {
		global $wpdb;
		if ( $user_id <= 0 || $course_id <= 0 ) {
			return false;
		}

		if ( $hard_delete ) {
			$rows = $wpdb->delete(
				$this->tb_enrollments,
				[
					'user_id'   => $user_id,
					'course_id' => $course_id,
				],
				[ '%d', '%d' ]
			);
		} else {
			$rows = $wpdb->update(
				$this->tb_enrollments,
				[ 'status' => EnrollmentFilter::STATUS_CANCELLED ],
				[
					'user_id'   => $user_id,
					'course_id' => $course_id,
				],
				[ '%s' ],
				[ '%d', '%d' ]
			);
		}
		$this->check_execute_has_error();

		if ( false === $rows || 0 === $rows ) {
			return false;
		}

		Cache::flush_group( self::CACHE_GROUP );
		return true;
	}

	/**
	 * Update enrollment status by primary key. Optionally write extra
	 * fields in the same UPDATE (e.g., completed_at when status='completed').
	 *
	 * @param int    $enrollment_id
	 * @param string $status   Must be one of EnrollmentFilter::STATUS_*.
	 * @param array  $extra    Optional column overrides. Whitelisted by all_fields.
	 *
	 * @throws Exception
	 */
	public function update_status( int $enrollment_id, string $status, array $extra = [] ): bool {
		global $wpdb;
		if ( $enrollment_id <= 0 ) {
			return false;
		}
		$status = sanitize_key( $status );

		$data = array_merge(
			$extra,
			[ 'status' => $status ]
		);
		// Whitelist + drop the PK so it can't be overridden.
		$data = array_intersect_key( $data, array_flip( ( new EnrollmentFilter() )->all_fields ) );
		unset( $data['id'] );

		$rows = $wpdb->update(
			$this->tb_enrollments,
			$data,
			[ 'id' => $enrollment_id ],
			null,
			[ '%d' ]
		);
		$this->check_execute_has_error();

		if ( false === $rows ) {
			return false;
		}

		Cache::flush_group( self::CACHE_GROUP );
		return true;
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
