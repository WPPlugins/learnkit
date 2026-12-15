<?php
/**
 * CurriculumDB — SQL executor for the `wp_learnkit_curriculum` table.
 *
 * The curriculum table maps a course → ordered list of (section, lesson)
 * pairs. Read-heavy: hit on every single-course render, every lesson view,
 * every progress-percentage calculation.
 *
 * Read-only at this stage. Mutations are still owned by the legacy
 * CurriculumBuilder module (admin "drag lessons into sections" UI) and
 * will migrate in a later phase.
 *
 * Caching contract:
 *   • Every read routes through Cache::remember() under group 'learnkit_curriculum'.
 *   • No mutations here yet — invalidation will plug in when migrations land.
 *     The CurriculumBuilder module SHOULD call
 *     `Cache::flush_group(CurriculumDB::CACHE_GROUP)` after its writes
 *     until it migrates to this layer. (See migration note in DEVELOPMENT_PHASES.md.)
 *
 * Singleton lookup: \LearnKit\Data\Databases\CurriculumDB::instance()
 *
 * @package LearnKit\Data\Databases
 */

namespace LearnKit\Data\Databases;

use Exception;
use LearnKit\Data\Cache;
use LearnKit\Data\Database;
use LearnKit\Data\Filters\CurriculumFilter;
use LearnKit\Data\Models\CurriculumModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the data layer reads LearnKit's own tables through LearnKit\Data\Cache (Cache::remember) and flushes the cache group after every write.
class CurriculumDB extends Database {

	public const CACHE_GROUP = 'learnkit_curriculum';

	// instance() inherited from Database — late static binding returns CurriculumDB.

	// ─── Convenience selectors (cached reads) ───────────────────────────

	/**
	 * Full curriculum for one course in canonical render order:
	 * section_id ASC → sort_order ASC → id ASC.
	 *
	 * @return CurriculumModel[]
	 */
	public function get_course_curriculum( int $course_id ): array {
		if ( $course_id <= 0 ) {
			return [];
		}
		$key = "course:{$course_id}:order:default";

		return Cache::remember(
			$key,
			function () use ( $course_id ): array {
				global $wpdb;
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->prefix}learnkit_curriculum
						 WHERE course_id = %d
						 ORDER BY section_id ASC, sort_order ASC, id ASC",
						$course_id
					)
				);
				$this->check_execute_has_error();
				return array_map(
					static fn( $row ): CurriculumModel => new CurriculumModel( $row ),
					(array) $rows
				);
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Just the lesson_id values for a course, in canonical render order.
	 * Cheaper than get_course_curriculum() when callers only need IDs
	 * (e.g. for ProgressDB::get_completion_percentage()'s denominator
	 * or for prev/next navigation).
	 *
	 * @return int[]
	 */
	public function get_lesson_ids( int $course_id ): array {
		if ( $course_id <= 0 ) {
			return [];
		}
		$key = "lesson_ids:course:{$course_id}";

		return Cache::remember(
			$key,
			function () use ( $course_id ): array {
				global $wpdb;
				$ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT lesson_id FROM {$wpdb->prefix}learnkit_curriculum
						 WHERE course_id = %d
						 ORDER BY section_id ASC, sort_order ASC, id ASC",
						$course_id
					)
				);
				$this->check_execute_has_error();
				return array_map( 'intval', (array) $ids );
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Total curriculum-item count for a course. The denominator in
	 * "percentage complete" calculations.
	 */
	public function get_item_count( int $course_id ): int {
		if ( $course_id <= 0 ) {
			return 0;
		}
		$key = "count:course:{$course_id}";

		return (int) Cache::remember(
			$key,
			function () use ( $course_id ): int {
				global $wpdb;
				$count = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_curriculum WHERE course_id = %d",
						$course_id
					)
				);
				$this->check_execute_has_error();
				return (int) $count;
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Reverse lookup: which course does this lesson belong to?
	 *
	 * Returns the course_id, or 0 if the lesson isn't in any curriculum.
	 *
	 * If the lesson is somehow in multiple courses (the schema allows it
	 * — no UNIQUE on lesson_id), returns the first match by curriculum id.
	 */
	public function get_course_id_for_lesson( int $lesson_id ): int {
		if ( $lesson_id <= 0 ) {
			return 0;
		}
		$key = "course_for_lesson:{$lesson_id}";

		return (int) Cache::remember(
			$key,
			function () use ( $lesson_id ): int {
				global $wpdb;
				$course_id = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT course_id FROM {$wpdb->prefix}learnkit_curriculum
						 WHERE lesson_id = %d AND lesson_type NOT IN ( 'quiz', 'assignment' )
						 ORDER BY id ASC
						 LIMIT 1",
						$lesson_id
					)
				);
				$this->check_execute_has_error();
				return (int) $course_id;
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Is this lesson marked as a free preview within the given course?
	 *
	 * Returns false if the lesson isn't in the course's curriculum at all
	 * (so anonymous visitors don't get a "preview" for lessons that
	 * legitimately don't exist for this course).
	 */
	public function is_free_preview( int $lesson_id, int $course_id ): bool {
		if ( $lesson_id <= 0 || $course_id <= 0 ) {
			return false;
		}
		$key = "preview:c{$course_id}:l{$lesson_id}";

		return (bool) Cache::remember(
			$key,
			function () use ( $lesson_id, $course_id ): bool {
				global $wpdb;
				$is_preview = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT is_free_preview FROM {$wpdb->prefix}learnkit_curriculum
						 WHERE lesson_id = %d AND course_id = %d AND lesson_type NOT IN ( 'quiz', 'assignment' )
						 LIMIT 1",
						$lesson_id,
						$course_id
					)
				);
				$this->check_execute_has_error();
				return 1 === (int) $is_preview;
			},
			0,
			self::CACHE_GROUP
		);
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
