<?php
/**
 * NotificationModel — typed object representation of one row in
 * `wp_learnkit_notifications` (in-app bell notification).
 *
 * 9 typed properties matching the verified DB schema. No legacy
 * duplicates — clean table.
 *
 * Lifecycle:
 *
 *     // Read with two-tier cache.
 *     $n = NotificationModel::find_by_id( 42 );
 *
 *     // Mark single notification read (auto-flushes 'learnkit_notifications').
 *     $n->mark_read();
 *
 *     // Bulk operations stay on the DB layer:
 *     NotificationDB::instance()->mark_all_read( $user_id );
 *     NotificationDB::instance()->create_notification( $user_id, 'enrollment_confirmed', [
 *         'title'      => 'You are enrolled in Course X',
 *         'message'    => 'Welcome! Start learning now.',
 *         'action_url' => get_permalink( $course_id ),
 *     ] );
 *
 * @package LearnKit\Data\Models
 */

namespace LearnKit\Data\Models;

use LearnKit\Data\Databases\NotificationDB;
use LearnKit\Data\Model;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NotificationModel extends Model {

	// ─── Columns (9 — matches actual `wp_learnkit_notifications` schema) ─

	public int     $id         = 0;
	public int     $user_id    = 0;
	public string  $type       = '';
	public string  $title      = '';
	public ?string $message    = null;
	public ?string $action_url = null;

	/**
	 * Stored as tinyint(1). Use is_read() / is_unread() for strict bool
	 * access rather than direct comparison.
	 */
	public int     $is_read    = 0;

	public ?string $read_at    = null;
	public ?string $created_at = null;

	// ─── Subclass contract ──────────────────────────────────────────────

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'learnkit_notifications';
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
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_notifications WHERE id = %d LIMIT 1", $id ) );
	}

	public static function db_class(): string {
		return NotificationDB::class;
	}

	/**
	 * Use the DB's canonical group name (no $wpdb prefix) so Model and
	 * NotificationDB invalidate each other's caches correctly.
	 */
	public static function cache_group(): string {
		return NotificationDB::CACHE_GROUP;
	}

	// ─── Domain methods ─────────────────────────────────────────────────

	/** Strict bool: tinyint(1) flag = 1. */
	public function is_read(): bool {
		return 1 === $this->is_read;
	}

	/** Convenience inverse. */
	public function is_unread(): bool {
		return ! $this->is_read();
	}

	/**
	 * Mark this notification as read.
	 *
	 * Sets is_read=1 + read_at=now(UTC) atomically (both in the same
	 * save() call) so the (is_read=1, read_at=NULL) corrupt state cannot
	 * persist. save() auto-invalidates the 'learnkit_notifications'
	 * cache group.
	 *
	 * Idempotent: re-calling on an already-read notification refreshes
	 * the read_at timestamp.
	 *
	 * @return bool true on successful save
	 */
	public function mark_read(): bool {
		$this->is_read = 1;
		$this->read_at = current_time( 'mysql', true );
		return $this->save() > 0;
	}
}
