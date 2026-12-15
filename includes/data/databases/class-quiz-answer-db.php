<?php
/**
 * QuizAnswerDB — SQL executor for the `wp_learnkit_quiz_answers` table.
 *
 * One row per (attempt_id, question_id) by application convention —
 * save_answer() UPSERTs on that pair. The DB has NO UNIQUE constraint
 * enforcing this, so application code must always go through this
 * class's save_answer() (never raw INSERT) to keep the invariant.
 *
 * Caching contract:
 *   • Every read routes through Cache::remember() under group 'learnkit_quiz_answers'.
 *   • Every write calls Cache::flush_group(...) after success.
 *
 * Singleton lookup: \LearnKit\Data\Databases\QuizAnswerDB::instance()
 *
 * @package LearnKit\Data\Databases
 */

namespace LearnKit\Data\Databases;

use Exception;
use LearnKit\Data\Cache;
use LearnKit\Data\Database;
use LearnKit\Data\Filters\QuizAnswerFilter;
use LearnKit\Data\Models\QuizAnswerModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the data layer reads LearnKit's own tables through LearnKit\Data\Cache (Cache::remember) and flushes the cache group after every write.
class QuizAnswerDB extends Database {

	public const CACHE_GROUP = 'learnkit_quiz_answers';

	// instance() inherited from Database — late static binding returns QuizAnswerDB.

	// ─── Convenience selectors (cached reads) ───────────────────────────

	/**
	 * All answers for one attempt, ordered by id ASC.
	 * The natural "render the student's responses" query.
	 *
	 * @return QuizAnswerModel[]
	 */
	public function get_attempt_answers( int $attempt_id ): array {
		if ( $attempt_id <= 0 ) {
			return [];
		}
		$key = "attempt:{$attempt_id}";

		return Cache::remember(
			$key,
			function () use ( $attempt_id ): array {
				global $wpdb;
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->prefix}learnkit_quiz_answers
						 WHERE attempt_id = %d
						 ORDER BY id ASC",
						$attempt_id
					)
				);
				$this->check_execute_has_error();
				return array_map(
					static fn( $row ): QuizAnswerModel => new QuizAnswerModel( $row ),
					(array) $rows
				);
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Single answer row for one (attempt, question) pair, hydrated.
	 * Returns null if save_answer() hasn't been called for this pair yet.
	 */
	public function get_answer( int $attempt_id, int $question_id ): ?QuizAnswerModel {
		if ( $attempt_id <= 0 || $question_id <= 0 ) {
			return null;
		}
		$key = "row:a{$attempt_id}:q{$question_id}";

		return Cache::remember(
			$key,
			function () use ( $attempt_id, $question_id ): ?QuizAnswerModel {
				global $wpdb;
				$row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->prefix}learnkit_quiz_answers
						 WHERE attempt_id = %d AND question_id = %d
						 ORDER BY id ASC LIMIT 1",
						$attempt_id,
						$question_id
					)
				);
				$this->check_execute_has_error();
				return $row ? new QuizAnswerModel( $row ) : null;
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Count of answer rows for one question across all attempts, optionally
	 * filtered by the tri-state is_correct value.
	 *
	 * @param int      $question_id
	 * @param int|null $is_correct  1 = correct only, 0 = incorrect only,
	 *                              null = all (correct + incorrect + ungraded)
	 */
	public function count_by_question( int $question_id, ?int $is_correct = null ): int {
		if ( $question_id <= 0 ) {
			return 0;
		}
		$key = "count:q{$question_id}:correct:" . ( null === $is_correct ? 'any' : (string) $is_correct );

		return (int) Cache::remember(
			$key,
			function () use ( $question_id, $is_correct ): int {
				global $wpdb;
				if ( null === $is_correct ) {
					$count = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_answers WHERE question_id = %d",
							$question_id
						)
					);
				} else {
					$count = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_answers
							 WHERE question_id = %d AND is_correct = %d",
							$question_id,
							$is_correct
						)
					);
				}
				$this->check_execute_has_error();
				return (int) $count;
			},
			0,
			self::CACHE_GROUP
		);
	}

	// ─── Mutations (flush cache group after success) ────────────────────

	/**
	 * UPSERT one answer row keyed by (attempt_id, question_id).
	 *
	 * Looks up the existing row; UPDATEs in place if found, INSERTs fresh
	 * otherwise. All values in $data are whitelisted against the actual
	 * columns — unknown keys are silently dropped. attempt_id, question_id
	 * and id are force-set/excluded (caller cannot override the key pair
	 * or the auto-increment via $data).
	 *
	 * Typical use:
	 *
	 *     // Student submits an answer
	 *     QuizAnswerDB::instance()->save_answer( $attempt, $q, [
	 *         'answer' => wp_json_encode( $payload ),
	 *     ] );
	 *
	 *     // Auto-grader marks it
	 *     QuizAnswerDB::instance()->save_answer( $attempt, $q, [
	 *         'is_correct'    => 1,
	 *         'points_earned' => 5.0,
	 *     ] );
	 *
	 *     // Instructor reviews
	 *     QuizAnswerDB::instance()->save_answer( $attempt, $q, [
	 *         'is_correct'       => 1,
	 *         'instructor_notes' => 'Partial credit for showing work.',
	 *     ] );
	 *
	 * @return int Row id (new or existing).
	 * @throws Exception
	 */
	public function save_answer( int $attempt_id, int $question_id, array $data ): int {
		global $wpdb;
		if ( $attempt_id <= 0 || $question_id <= 0 ) {
			throw new Exception( 'save_answer(): attempt_id and question_id must both be positive.' );
		}

		// Whitelist + scrub the key pair from $data (force-set below).
		$data = array_intersect_key(
			$data,
			array_flip( ( new QuizAnswerFilter() )->all_fields )
		);
		unset( $data['id'], $data['attempt_id'], $data['question_id'] );

		// Find existing row by the application-enforced (attempt, question) key.
		$existing = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}learnkit_quiz_answers
				 WHERE attempt_id = %d AND question_id = %d
				 ORDER BY id ASC LIMIT 1",
				$attempt_id,
				$question_id
			)
		);
		$this->check_execute_has_error();

		if ( $existing > 0 ) {
			if ( empty( $data ) ) {
				// Nothing to update — return existing id without touching the row.
				return $existing;
			}
			$ok = $wpdb->update(
				$this->tb_quiz_answers,
				$data,
				[ 'id' => $existing ],
				null,
				[ '%d' ]
			);
			$this->check_execute_has_error();
			if ( false === $ok ) {
				throw new Exception( 'save_answer(): UPDATE returned false.' );
			}
			Cache::flush_group( self::CACHE_GROUP );
			return $existing;
		}

		// Fresh insert — re-add key pair.
		$data['attempt_id']  = $attempt_id;
		$data['question_id'] = $question_id;
		$ok = $wpdb->insert( $this->tb_quiz_answers, $data );
		$this->check_execute_has_error();
		if ( false === $ok ) {
			throw new Exception( 'save_answer(): INSERT returned false.' );
		}

		Cache::flush_group( self::CACHE_GROUP );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Bulk-delete all answer rows for an attempt.
	 *
	 * Used during quiz retake/reset flows — the new attempt creates fresh
	 * answer rows so the prior set must be cleared.
	 *
	 * @return int Number of rows deleted (0 = no rows matched).
	 * @throws Exception
	 */
	public function delete_attempt_answers( int $attempt_id ): int {
		global $wpdb;
		if ( $attempt_id <= 0 ) {
			return 0;
		}
		$rows = $wpdb->delete(
			$this->tb_quiz_answers,
			[ 'attempt_id' => $attempt_id ],
			[ '%d' ]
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
	 * Update a single answer row by primary key with whitelisted $data.
	 *
	 * Used by grading workflows that have an answer row id directly (e.g.
	 * the instructor manual-grade UI). For UPSERT-by-(attempt,question)
	 * semantics use save_answer() instead.
	 *
	 * $data is whitelisted against all_fields. The id column is force-
	 * stripped so it cannot be overridden via $data.
	 *
	 * @return bool true on successful UPDATE (rows affected),
	 *              false on not-found / no whitelisted fields / DB error.
	 * @throws Exception on DB error.
	 */
	public function update_by_id( int $answer_id, array $data ): bool {
		global $wpdb;
		if ( $answer_id <= 0 ) {
			return false;
		}

		// Whitelist + scrub the PK from $data.
		$data = array_intersect_key(
			$data,
			array_flip( ( new QuizAnswerFilter() )->all_fields )
		);
		unset( $data['id'] );

		if ( empty( $data ) ) {
			return false;
		}

		$rows = $wpdb->update(
			$this->tb_quiz_answers,
			$data,
			[ 'id' => $answer_id ],
			null,
			[ '%d' ]
		);
		$this->check_execute_has_error();

		if ( false === $rows || 0 === $rows ) {
			return false;
		}

		Cache::flush_group( self::CACHE_GROUP );
		return true;
	}

	/**
	 * Sum of points_earned across all answer rows for one attempt.
	 *
	 * Returns 0.0 for attempts with no answer rows OR all answer rows ungraded
	 * (SUM over null/empty set is NULL, coalesced to 0). Used by the grader
	 * to compute the attempt's running total.
	 *
	 * Cached under group 'learnkit_quiz_answers' — any save_answer() /
	 * update_by_id() / delete_attempt_answers() call flushes this.
	 */
	public function get_attempt_score( int $attempt_id ): float {
		if ( $attempt_id <= 0 ) {
			return 0.0;
		}
		$key = "score:a{$attempt_id}";

		return (float) Cache::remember(
			$key,
			function () use ( $attempt_id ): float {
				global $wpdb;
				$sum = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COALESCE(SUM(points_earned), 0) FROM {$wpdb->prefix}learnkit_quiz_answers WHERE attempt_id = %d",
						$attempt_id
					)
				);
				$this->check_execute_has_error();
				return (float) $sum;
			},
			0,
			self::CACHE_GROUP
		);
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
