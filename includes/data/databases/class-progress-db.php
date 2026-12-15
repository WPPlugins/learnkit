<?php
/**
 * ProgressDB — SQL executor for the `wp_learnkit_progress` table.
 *
 * One row per (user_id, lesson_id, course_id, item_type) — enforced by UNIQUE
 * KEY user_item_course. lesson_id is a lesson post ID, a quiz ID or an
 * assignment ID; item_type ('lesson', 'quiz', 'assignment') says which, so
 * lesson post 7, quiz 7 and assignment 7 keep separate progress.
 * Tracks item-level completion, plus optional video resume position.
 *
 * Caching contract:
 *   • Every read routes through Cache::remember() under group 'learnkit_progress'.
 *   • Every write calls Cache::flush_group('learnkit_progress') after success.
 *
 * Singleton lookup: \LearnKit\Data\Databases\ProgressDB::instance()
 *
 * @package LearnKit\Data\Databases
 */

namespace LearnKit\Data\Databases;

use Exception;
use LearnKit\Data\Cache;
use LearnKit\Data\Database;
use LearnKit\Data\Filters\ProgressFilter;
use LearnKit\Data\Models\ProgressModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the data layer reads LearnKit's own tables through LearnKit\Data\Cache (Cache::remember) and flushes the cache group after every write.
class ProgressDB extends Database {

	public const CACHE_GROUP = 'learnkit_progress';

	// instance() inherited from Database — late static binding returns ProgressDB.

	/**
	 * Item kind of a progress row: 'quiz', 'assignment' or 'lesson'.
	 *
	 * @param string $type Kind or curriculum lesson_type.
	 */
	public static function kind( string $type ): string {
		return in_array( $type, [ 'quiz', 'assignment' ], true ) ? $type : 'lesson';
	}

	// ─── Convenience selectors (cached) ─────────────────────────────────

	/**
	 * All progress rows for one user in one course.
	 *
	 * @return ProgressModel[]
	 */
	public function get_user_progress( int $user_id, int $course_id ): array {
		if ( $user_id <= 0 || $course_id <= 0 ) {
			return [];
		}
		$key = "user:{$user_id}:course:{$course_id}";

		return Cache::remember(
			$key,
			function () use ( $user_id, $course_id ): array {
				global $wpdb;
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->prefix}learnkit_progress WHERE user_id = %d AND course_id = %d ORDER BY lesson_id ASC",
						$user_id,
						$course_id
					)
				);
				$this->check_execute_has_error();
				return array_map(
					static fn( $row ): ProgressModel => new ProgressModel( $row ),
					(array) $rows
				);
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * One item's progress row hydrated as a model.
	 *
	 * @param int    $user_id   User.
	 * @param int    $lesson_id Lesson post ID, quiz ID or assignment ID.
	 * @param int    $course_id Course (0 = the item's first row in any course).
	 * @param string $type      'lesson', 'quiz' or 'assignment'.
	 */
	public function get_lesson_progress( int $user_id, int $lesson_id, int $course_id = 0, string $type = 'lesson' ): ?ProgressModel {
		if ( $user_id <= 0 || $lesson_id <= 0 ) {
			return null;
		}
		$type = self::kind( $type );
		$key  = "row:u{$user_id}:{$type}{$lesson_id}:c{$course_id}";

		return Cache::remember(
			$key,
			function () use ( $user_id, $lesson_id, $course_id, $type ): ?ProgressModel {
				global $wpdb;
				$row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->prefix}learnkit_progress
						 WHERE user_id = %d AND lesson_id = %d AND item_type = %s AND ( %d = 0 OR course_id = %d )
						 ORDER BY id ASC LIMIT 1",
						$user_id,
						$lesson_id,
						$type,
						$course_id,
						$course_id
					)
				);
				$this->check_execute_has_error();
				return $row ? new ProgressModel( $row ) : null;
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Strict bool: is this item marked completed for this user?
	 *
	 * Status must equal 'completed' — any other value (incomplete, missing
	 * row, NULL) returns false.
	 *
	 * @param int    $user_id   User.
	 * @param int    $lesson_id Lesson post ID, quiz ID or assignment ID.
	 * @param int    $course_id Course (0 = any course).
	 * @param string $type      'lesson', 'quiz' or 'assignment'.
	 */
	public function is_lesson_complete( int $user_id, int $lesson_id, int $course_id = 0, string $type = 'lesson' ): bool {
		if ( $user_id <= 0 || $lesson_id <= 0 ) {
			return false;
		}
		$type = self::kind( $type );
		$key  = "complete:u{$user_id}:{$type}{$lesson_id}:c{$course_id}";

		return (bool) Cache::remember(
			$key,
			function () use ( $user_id, $lesson_id, $course_id, $type ): bool {
				global $wpdb;
				$status = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT status FROM {$wpdb->prefix}learnkit_progress
						 WHERE user_id = %d AND lesson_id = %d AND item_type = %s AND status = %s AND ( %d = 0 OR course_id = %d )
						 LIMIT 1",
						$user_id,
						$lesson_id,
						$type,
						ProgressFilter::STATUS_COMPLETED,
						$course_id,
						$course_id
					)
				);
				$this->check_execute_has_error();
				return ProgressFilter::STATUS_COMPLETED === $status;
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Completion percentage (0.0–100.0) for a user in a course.
	 *
	 * Numerator   = curriculum items of the course with a completed progress row of the same item type
	 * Denominator = COUNT(curriculum rows WHERE course_id=$c)
	 *
	 * Returns 0.0 if the course has no curriculum (avoids divide-by-zero
	 * and surfaces an "empty course" state rather than throwing).
	 */
	public function get_completion_percentage( int $user_id, int $course_id ): float {
		if ( $user_id <= 0 || $course_id <= 0 ) {
			return 0.0;
		}
		$key = "pct:u{$user_id}:c{$course_id}";

		return (float) Cache::remember(
			$key,
			function () use ( $user_id, $course_id ): float {
				global $wpdb;
				$completed = $this->count_completed( $user_id, $course_id );

				$total = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_curriculum WHERE course_id = %d",
						$course_id
					)
				);
				$this->check_execute_has_error();

				if ( $total <= 0 ) {
					return 0.0;
				}
				return round( ( min( $completed, $total ) / $total ) * 100, 2 );
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * IDs of the items this user has marked completed in one course (lesson post IDs, quiz IDs and
	 * assignment IDs together — use get_completed_item_keys() to tell them apart).
	 *
	 * @return int[]
	 */
	public function get_completed_lesson_ids( int $user_id, int $course_id ): array {
		if ( $user_id <= 0 || $course_id <= 0 ) {
			return [];
		}
		$key = "completed_ids:u{$user_id}:c{$course_id}";

		return Cache::remember(
			$key,
			function () use ( $user_id, $course_id ): array {
				global $wpdb;
				$rows = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT DISTINCT lesson_id FROM {$wpdb->prefix}learnkit_progress
						 WHERE user_id = %d AND course_id = %d AND status = %s",
						$user_id,
						$course_id,
						ProgressFilter::STATUS_COMPLETED
					)
				);
				$this->check_execute_has_error();
				return array_map( 'intval', (array) $rows );
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Items this user has marked completed in one course, as "{kind}:{id}" keys
	 * (see learnkit_item_key()), e.g. [ 'lesson:7', 'quiz:7' ].
	 *
	 * @return string[]
	 */
	public function get_completed_item_keys( int $user_id, int $course_id ): array {
		if ( $user_id <= 0 || $course_id <= 0 ) {
			return [];
		}
		$key = "completed_keys:u{$user_id}:c{$course_id}";

		return Cache::remember(
			$key,
			function () use ( $user_id, $course_id ): array {
				global $wpdb;
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT item_type, lesson_id FROM {$wpdb->prefix}learnkit_progress
						 WHERE user_id = %d AND course_id = %d AND status = %s",
						$user_id,
						$course_id,
						ProgressFilter::STATUS_COMPLETED
					)
				);
				$this->check_execute_has_error();
				$keys = [];
				foreach ( (array) $rows as $row ) {
					$keys[] = self::kind( (string) $row->item_type ) . ':' . (int) $row->lesson_id;
				}
				return array_values( array_unique( $keys ) );
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Number of completed curriculum items for one user in one course: curriculum rows of the
	 * course that have a completed progress row of the same item type (a quiz pass never counts
	 * for the lesson post or assignment with the same number).
	 */
	public function count_completed( int $user_id, int $course_id ): int {
		if ( $user_id <= 0 || $course_id <= 0 ) {
			return 0;
		}
		$key = "count_completed:u{$user_id}:c{$course_id}";

		return (int) Cache::remember(
			$key,
			function () use ( $user_id, $course_id ): int {
				global $wpdb;
				$count = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_curriculum c
						 WHERE c.course_id = %d AND EXISTS (
							SELECT 1 FROM {$wpdb->prefix}learnkit_progress p
							WHERE p.user_id = %d AND p.course_id = c.course_id AND p.lesson_id = c.lesson_id
							  AND p.item_type = ( CASE WHEN c.lesson_type IN ('quiz','assignment') THEN c.lesson_type ELSE 'lesson' END )
							  AND p.status = %s
						 )",
						$course_id,
						$user_id,
						ProgressFilter::STATUS_COMPLETED
					)
				);
				$this->check_execute_has_error();
				return (int) $count;
			},
			0,
			self::CACHE_GROUP
		);
	}

	// ─── Mutations (flush cache group after success) ────────────────────

	/**
	 * UPSERT: mark an item as completed for a user in a course.
	 *
	 * The table's UNIQUE KEY user_item_course means a (user, item, course,
	 * type) can have at most one row. If a row exists we UPDATE it (sets
	 * completed_at = now). If not, we INSERT a fresh "completed" row.
	 *
	 * Idempotent: re-calling on an already-completed item refreshes
	 * the completed_at timestamp.
	 *
	 * @param int    $user_id   User.
	 * @param int    $lesson_id Lesson post ID, quiz ID or assignment ID.
	 * @param int    $course_id Course.
	 * @param string $type      'lesson', 'quiz' or 'assignment'.
	 * @return int  Progress row id (new or existing).
	 * @throws Exception
	 */
	public function mark_lesson_complete( int $user_id, int $lesson_id, int $course_id, string $type = 'lesson' ): int {
		global $wpdb;
		if ( $user_id <= 0 || $lesson_id <= 0 || $course_id <= 0 ) {
			throw new Exception( 'mark_lesson_complete(): user_id, lesson_id and course_id must all be positive.' );
		}
		$type = self::kind( $type );
		$now  = current_time( 'mysql', true );

		// Look up existing row.
		$existing = $this->find_row_id( $user_id, $lesson_id, $course_id, $type );

		if ( $existing > 0 ) {
			$ok = $wpdb->update(
				$this->tb_progress,
				[
					'status'       => ProgressFilter::STATUS_COMPLETED,
					'completed_at' => $now,
				],
				[ 'id' => $existing ],
				[ '%s', '%s' ],
				[ '%d' ]
			);
			$this->check_execute_has_error();
			if ( false === $ok ) {
				throw new Exception( 'mark_lesson_complete(): UPDATE returned false.' );
			}
			Cache::flush_group( self::CACHE_GROUP );
			return $existing;
		}

		// Insert fresh row.
		$ok = $wpdb->insert(
			$this->tb_progress,
			[
				'user_id'      => $user_id,
				'course_id'    => $course_id,
				'lesson_id'    => $lesson_id,
				'item_type'    => $type,
				'status'       => ProgressFilter::STATUS_COMPLETED,
				'completed_at' => $now,
			],
			[ '%d', '%d', '%d', '%s', '%s', '%s' ]
		);
		$this->check_execute_has_error();
		if ( false === $ok ) {
			throw new Exception( 'mark_lesson_complete(): INSERT returned false.' );
		}

		Cache::flush_group( self::CACHE_GROUP );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Reset an item's progress for a user (status='incomplete', completed_at=NULL).
	 * No-op (returns false) if no row exists.
	 *
	 * @param int    $user_id   User.
	 * @param int    $lesson_id Lesson post ID, quiz ID or assignment ID.
	 * @param int    $course_id Course (0 = every course).
	 * @param string $type      'lesson', 'quiz' or 'assignment'.
	 * @throws Exception
	 */
	public function mark_lesson_incomplete( int $user_id, int $lesson_id, int $course_id = 0, string $type = 'lesson' ): bool {
		global $wpdb;
		if ( $user_id <= 0 || $lesson_id <= 0 ) {
			return false;
		}
		$where = [
			'user_id'   => $user_id,
			'lesson_id' => $lesson_id,
			'item_type' => self::kind( $type ),
		];
		$where_format = [ '%d', '%d', '%s' ];
		if ( $course_id > 0 ) {
			$where['course_id'] = $course_id;
			$where_format[]     = '%d';
		}
		$rows = $wpdb->update(
			$this->tb_progress,
			[
				'status'       => ProgressFilter::STATUS_INCOMPLETE,
				'completed_at' => null,
			],
			$where,
			[ '%s', '%s' ],
			$where_format
		);
		$this->check_execute_has_error();
		if ( false === $rows || 0 === $rows ) {
			return false;
		}
		Cache::flush_group( self::CACHE_GROUP );
		return true;
	}

	/**
	 * Update only the video_position field of a lesson's row. Used by the video player to
	 * checkpoint playback so the next session resumes where they left off.
	 *
	 * Inserts a row (status='incomplete') if none exists yet.
	 *
	 * @throws Exception
	 */
	public function save_video_position( int $user_id, int $lesson_id, int $course_id, int $position ): int {
		global $wpdb;
		if ( $user_id <= 0 || $lesson_id <= 0 || $course_id <= 0 || $position < 0 ) {
			throw new Exception( 'save_video_position(): invalid arguments.' );
		}

		$existing = $this->find_row_id( $user_id, $lesson_id, $course_id, 'lesson' );

		if ( $existing > 0 ) {
			$wpdb->update(
				$this->tb_progress,
				[ 'video_position' => $position ],
				[ 'id' => $existing ],
				[ '%d' ],
				[ '%d' ]
			);
			$this->check_execute_has_error();
			Cache::flush_group( self::CACHE_GROUP );
			return $existing;
		}

		$wpdb->insert(
			$this->tb_progress,
			[
				'user_id'        => $user_id,
				'course_id'      => $course_id,
				'lesson_id'      => $lesson_id,
				'item_type'      => 'lesson',
				'status'         => ProgressFilter::STATUS_INCOMPLETE,
				'video_position' => $position,
			],
			[ '%d', '%d', '%d', '%s', '%s', '%d' ]
		);
		$this->check_execute_has_error();

		Cache::flush_group( self::CACHE_GROUP );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete every progress row for a user in a course.
	 *
	 * Used by "reset progress" / quiz-retake / admin-recourse flows. Lessons
	 * across other courses for the same user are NOT touched.
	 *
	 * @return int Number of rows deleted (0 = no rows matched).
	 * @throws Exception
	 */
	public function delete_user_course_progress( int $user_id, int $course_id ): int {
		global $wpdb;
		if ( $user_id <= 0 || $course_id <= 0 ) {
			return 0;
		}
		$rows = $wpdb->delete(
			$this->tb_progress,
			[
				'user_id'   => $user_id,
				'course_id' => $course_id,
			],
			[ '%d', '%d' ]
		);
		$this->check_execute_has_error();
		if ( false === $rows ) {
			return 0;
		}
		if ( $rows > 0 ) {
			Cache::flush_group( self::CACHE_GROUP );
		}
		return (int) $rows;
	}

	/**
	 * ID of the progress row of one item in one course (0 = none).
	 */
	private function find_row_id( int $user_id, int $lesson_id, int $course_id, string $type ): int {
		global $wpdb;
		$id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}learnkit_progress
				 WHERE user_id = %d AND lesson_id = %d AND course_id = %d AND item_type = %s
				 LIMIT 1",
				$user_id,
				$lesson_id,
				$course_id,
				$type
			)
		);
		$this->check_execute_has_error();
		return $id;
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
