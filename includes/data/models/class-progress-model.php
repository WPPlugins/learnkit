<?php
/**
 * ProgressModel — typed object representation of one row in
 * `wp_learnkit_progress` (one row per user per lesson).
 *
 * 7 typed properties matching the verified DB schema.
 *
 * Lifecycle:
 *
 *     // Read with two-tier cache.
 *     $p = ProgressModel::find_by_id( 42 );
 *
 *     // Mutate + save (auto-invalidates 'learnkit_progress' group).
 *     $p->mark_completed();
 *
 *     // Or use the DB-layer UPSERT (preferred for new rows).
 *     $id = ProgressDB::instance()->mark_lesson_complete( 5, 10, 99 );
 *
 * @package LearnKit\Data\Models
 */

namespace LearnKit\Data\Models;

use LearnKit\Data\Databases\ProgressDB;
use LearnKit\Data\Filters\ProgressFilter;
use LearnKit\Data\Model;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProgressModel extends Model {

	// ─── Columns (8 — matches actual `wp_learnkit_progress` schema) ─────

	public int     $id             = 0;
	public int     $user_id        = 0;
	public int     $course_id      = 0;
	public int     $lesson_id      = 0;
	public string  $item_type      = 'lesson'; // lesson | quiz | assignment — lesson_id is a post ID, quiz ID or assignment ID.
	public string  $status         = ProgressFilter::STATUS_INCOMPLETE;
	public int     $video_position = 0;
	public ?string $completed_at   = null;

	// ─── Subclass contract ──────────────────────────────────────────────

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'learnkit_progress';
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
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_progress WHERE id = %d LIMIT 1", $id ) );
	}

	public static function db_class(): string {
		return ProgressDB::class;
	}

	/**
	 * Use the DB's canonical group name (no $wpdb prefix) so Model and
	 * ProgressDB invalidate each other's caches correctly.
	 */
	public static function cache_group(): string {
		return ProgressDB::CACHE_GROUP;
	}

	// ─── Domain methods ─────────────────────────────────────────────────

	public function is_completed(): bool {
		return ProgressFilter::STATUS_COMPLETED === $this->status;
	}

	public function is_incomplete(): bool {
		return ProgressFilter::STATUS_INCOMPLETE === $this->status;
	}

	/**
	 * Transition to completed: status='completed' + completed_at=now(UTC),
	 * then save(). save() calls clean_caches() → Cache::flush_group().
	 *
	 * Idempotent — re-calling on an already-completed row refreshes
	 * the completed_at timestamp.
	 *
	 * @return bool true on successful save
	 */
	public function mark_completed(): bool {
		$this->status       = ProgressFilter::STATUS_COMPLETED;
		$this->completed_at = current_time( 'mysql', true );
		return $this->save() > 0;
	}

	/**
	 * Reset to incomplete: status='incomplete' + completed_at=NULL.
	 * Useful for admin "reset progress" actions or quiz-retry flows.
	 *
	 * @return bool true on successful save
	 */
	public function mark_incomplete(): bool {
		$this->status       = ProgressFilter::STATUS_INCOMPLETE;
		$this->completed_at = null;
		return $this->save() > 0;
	}
}
