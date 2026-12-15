<?php
/**
 * CurriculumModel — typed object representation of one row in
 * `wp_learnkit_curriculum`.
 *
 * Each row maps a (course, section, lesson) triple plus rendering and
 * gating metadata (sort_order, free preview flag, drip config). The
 * curriculum is read-heavy and rarely mutated (only by the admin
 * CurriculumBuilder UI).
 *
 * @package LearnKit\Data\Models
 */

namespace LearnKit\Data\Models;

use LearnKit\Data\Databases\CurriculumDB;
use LearnKit\Data\Model;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CurriculumModel extends Model {

	// ─── Columns (7 — matches the free `wp_learnkit_curriculum` schema) ───

	public int     $id              = 0;
	public int     $course_id       = 0;
	public int     $section_id      = 0;
	public int     $lesson_id       = 0;
	public string  $lesson_type     = 'text';
	public int     $sort_order      = 0;
	/** tinyint(1) — int storage; use is_preview() for bool semantics. */
	public int     $is_free_preview = 0;
	/** Nullable per schema (Null=YES). DB default 'none' is a DB-level concern,
	 *  not a PHP-level one — leave PHP default null. */

	// ─── Subclass contract ──────────────────────────────────────────────

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'learnkit_curriculum';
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
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_curriculum WHERE id = %d LIMIT 1", $id ) );
	}

	public static function db_class(): string {
		return CurriculumDB::class;
	}

	/**
	 * Use the DB's canonical group name (no $wpdb prefix) so Model and
	 * CurriculumDB invalidate each other's caches correctly.
	 */
	public static function cache_group(): string {
		return CurriculumDB::CACHE_GROUP;
	}

	// ─── Domain methods ─────────────────────────────────────────────────

	/**
	 * Strict bool wrapper for the int-stored tinyint(1) flag.
	 */
	public function is_preview(): bool {
		return 1 === $this->is_free_preview;
	}
}
