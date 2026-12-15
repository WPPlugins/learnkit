<?php
/**
 * EnrollmentModel — typed object representation of one row in
 * `wp_learnkit_enrollments`.
 *
 * 10 typed properties matching the verified DB schema (price/currency
 * from the original spec were NOT in the actual table — removed).
 *
 * Lifecycle:
 *
 *     // Read with two-tier cache.
 *     $e = EnrollmentModel::find_by_id( 42 );
 *
 *     // Mutate + persist + invalidate cache group.
 *     $e->mark_completed();
 *
 *     // Direct field updates work too.
 *     $e->expires_at = '2026-12-31 23:59:59';
 *     $e->save();
 *
 * @package LearnKit\Data\Models
 */

namespace LearnKit\Data\Models;

use LearnKit\Data\Databases\EnrollmentDB;
use LearnKit\Data\Filters\EnrollmentFilter;
use LearnKit\Data\Model;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EnrollmentModel extends Model {

	// ─── Columns (10 — matches actual `wp_learnkit_enrollments` schema) ─

	public int     $id              = 0;
	public int     $user_id         = 0;
	public int     $course_id       = 0;
	public int     $batch_id        = 0;
	public string  $status          = EnrollmentFilter::STATUS_ACTIVE;
	public string  $delivery_mode   = 'online';
	public int     $branch_id       = 0;
	public ?string $enrolled_at     = null;
	public ?string $expires_at      = null;
	public ?string $completed_at    = null;
	public ?int    $source_order_id = null;

	// ─── Subclass contract ──────────────────────────────────────────────

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'learnkit_enrollments';
	}

	public static function primary_key(): string {
		return 'id';
	}

	/**
	 * The raw row with this ID (Model::find_by_id() caches it).
	 *
	 * @param int $id Row ID.
	 * @return object|null
	 */
	protected static function select_by_id( int $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Model::find_by_id() caches the row through LearnKit\Data\Cache.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_enrollments WHERE id = %d LIMIT 1", $id ) );
	}

	public static function db_class(): string {
		return EnrollmentDB::class;
	}

	/**
	 * Override the base default (which would derive from table_name and
	 * include the $wpdb prefix). We want a stable, prefix-free group
	 * name so Model and EnrollmentDB invalidate each other's caches.
	 */
	public static function cache_group(): string {
		return EnrollmentDB::CACHE_GROUP;
	}

	// ─── Domain methods ─────────────────────────────────────────────────

	public function is_active(): bool {
		return EnrollmentFilter::STATUS_ACTIVE === $this->status;
	}

	public function is_completed(): bool {
		return EnrollmentFilter::STATUS_COMPLETED === $this->status;
	}

	public function is_cancelled(): bool {
		return EnrollmentFilter::STATUS_CANCELLED === $this->status;
	}

	public function is_expired(): bool {
		return EnrollmentFilter::STATUS_EXPIRED === $this->status;
	}

	/**
	 * Transition this enrollment to completed.
	 * Sets status + completed_at (UTC) then save()s — which calls
	 * clean_caches() and flushes the 'learnkit_enrollments' cache group.
	 *
	 * Idempotent: calling on an already-completed enrollment refreshes
	 * the completed_at timestamp. To prevent that, guard at call site:
	 *
	 *     if ( ! $e->is_completed() ) { $e->mark_completed(); }
	 *
	 * @return bool true on successful save
	 */
	public function mark_completed(): bool {
		$this->status       = EnrollmentFilter::STATUS_COMPLETED;
		$this->completed_at = current_time( 'mysql', true );
		return $this->save() > 0;
	}
}
