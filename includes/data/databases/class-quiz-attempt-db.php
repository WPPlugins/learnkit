<?php
/**
 * QuizAttemptDB — SQL executor for the `wp_learnkit_quiz_attempts` table.
 *
 * Multiple attempts per (user, quiz) are allowed and expected —
 * `attempt_number` disambiguates. There is no UNIQUE constraint on
 * (user_id, quiz_id), so the attempt-number auto-increment is computed
 * application-side via MAX()+1.
 *
 * Caching contract:
 *   • Every read routes through Cache::remember() under group 'learnkit_quiz_attempts'.
 *   • Every write calls Cache::flush_group(...) after success.
 *
 * Singleton lookup: \LearnKit\Data\Databases\QuizAttemptDB::instance()
 *
 * @package LearnKit\Data\Databases
 */

namespace LearnKit\Data\Databases;

use Exception;
use LearnKit\Data\Cache;
use LearnKit\Data\Database;
use LearnKit\Data\Filters\QuizAttemptFilter;
use LearnKit\Data\Models\QuizAttemptModel;
// Used by delete_attempt() to cascade answer-row cleanup before deleting the attempt.
use LearnKit\Data\Databases\QuizAnswerDB;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the data layer reads LearnKit's own tables through LearnKit\Data\Cache (Cache::remember) and flushes the cache group after every write.
class QuizAttemptDB extends Database {

	public const CACHE_GROUP = 'learnkit_quiz_attempts';

	// instance() inherited from Database — late static binding returns QuizAttemptDB.

	// ─── Convenience selectors (cached reads) ───────────────────────────

	/**
	 * Most-recent attempt for a (user, quiz) pair.
	 *
	 * Returns null if the user has never attempted this quiz.
	 * Ordering: attempt_number DESC, id DESC (deterministic tie-break).
	 */
	public function get_latest_attempt( int $user_id, int $quiz_id ): ?QuizAttemptModel {
		if ( $user_id <= 0 || $quiz_id <= 0 ) {
			return null;
		}
		$key = "latest:u{$user_id}:q{$quiz_id}";

		return Cache::remember(
			$key,
			function () use ( $user_id, $quiz_id ): ?QuizAttemptModel {
				global $wpdb;
				$row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->prefix}learnkit_quiz_attempts
						 WHERE user_id = %d AND quiz_id = %d
						 ORDER BY attempt_number DESC, id DESC
						 LIMIT 1",
						$user_id,
						$quiz_id
					)
				);
				$this->check_execute_has_error();
				return $row ? new QuizAttemptModel( $row ) : null;
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * All attempts for a (user, quiz) pair, oldest first.
	 *
	 * @return QuizAttemptModel[]
	 */
	public function get_user_attempts( int $user_id, int $quiz_id ): array {
		if ( $user_id <= 0 || $quiz_id <= 0 ) {
			return [];
		}
		$key = "attempts:u{$user_id}:q{$quiz_id}";

		return Cache::remember(
			$key,
			function () use ( $user_id, $quiz_id ): array {
				global $wpdb;
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->prefix}learnkit_quiz_attempts
						 WHERE user_id = %d AND quiz_id = %d
						 ORDER BY attempt_number ASC, id ASC",
						$user_id,
						$quiz_id
					)
				);
				$this->check_execute_has_error();
				return array_map(
					static fn( $row ): QuizAttemptModel => new QuizAttemptModel( $row ),
					(array) $rows
				);
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Number of passed attempts for a quiz across all users.
	 * Used by quiz analytics ("X students passed this quiz").
	 */
	public function get_pass_count( int $quiz_id ): int {
		if ( $quiz_id <= 0 ) {
			return 0;
		}
		$key = "pass_count:q{$quiz_id}";

		return (int) Cache::remember(
			$key,
			function () use ( $quiz_id ): int {
				global $wpdb;
				$count = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_attempts
						 WHERE quiz_id = %d AND status = %s",
						$quiz_id,
						QuizAttemptFilter::STATUS_PASSED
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
	 * Count of attempts for a (user, quiz) pair — how many tries so far.
	 */
	public function count_attempts( int $user_id, int $quiz_id ): int {
		if ( $user_id <= 0 || $quiz_id <= 0 ) {
			return 0;
		}
		$key = "count:u{$user_id}:q{$quiz_id}";

		return (int) Cache::remember(
			$key,
			function () use ( $user_id, $quiz_id ): int {
				global $wpdb;
				$count = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quiz_attempts
						 WHERE user_id = %d AND quiz_id = %d",
						$user_id,
						$quiz_id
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
	 * Strict bool: has this user ever passed this quiz (any attempt)?
	 */
	public function has_passed( int $user_id, int $quiz_id ): bool {
		if ( $user_id <= 0 || $quiz_id <= 0 ) {
			return false;
		}
		$key = "has_passed:u{$user_id}:q{$quiz_id}";

		return (bool) Cache::remember(
			$key,
			function () use ( $user_id, $quiz_id ): bool {
				global $wpdb;
				$found = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT 1 FROM {$wpdb->prefix}learnkit_quiz_attempts
						 WHERE user_id = %d AND quiz_id = %d AND status = %s
						 LIMIT 1",
						$user_id,
						$quiz_id,
						QuizAttemptFilter::STATUS_PASSED
					)
				);
				$this->check_execute_has_error();
				return ! empty( $found );
			},
			0,
			self::CACHE_GROUP
		);
	}

	// ─── Mutations (flush cache group after success) ────────────────────

	/**
	 * Create a new attempt row with auto-incremented attempt_number.
	 *
	 * Unlike enroll(), this is NOT idempotent — every call creates a new
	 * row. Each quiz attempt is a separate row by design (attempt history
	 * is preserved). To reuse an in-progress attempt, the caller should
	 * call get_latest_attempt() first and inspect status.
	 *
	 * Race-condition note: the MAX(attempt_number) + 1 computation is
	 * application-side and not protected by a row lock. Two simultaneous
	 * create_attempt() calls from the same user can both compute the same
	 * number and both succeed (no UNIQUE constraint enforces uniqueness).
	 * In practice this is rare — quiz starts are user-initiated and
	 * sequential — and the resulting duplicate attempt_number is benign
	 * (analytics still count two rows; the user just sees "attempt 3"
	 * twice in their history).
	 *
	 * @param array $extra Optional overrides for any whitelisted column:
	 *                     course_id, score, total_marks, pass_percentage,
	 *                     status, time_spent, question_ids, max_score, etc.
	 *                     Unknown keys ignored.
	 *
	 * @return int  New attempt row id.
	 * @throws Exception
	 */
	public function create_attempt( int $user_id, int $quiz_id, array $extra = [] ): int {
		global $wpdb;
		if ( $user_id <= 0 || $quiz_id <= 0 ) {
			throw new Exception( 'create_attempt(): user_id and quiz_id must both be positive.' );
		}

		// Compute next attempt_number = MAX(existing) + 1, default 1.
		$prev_max = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(MAX(attempt_number), 0) FROM {$wpdb->prefix}learnkit_quiz_attempts
				 WHERE user_id = %d AND quiz_id = %d",
				$user_id,
				$quiz_id
			)
		);
		$this->check_execute_has_error();
		$next_number = $prev_max + 1;

		// Build row from defaults + caller overrides.
		$data = array_merge(
			[
				'user_id'         => $user_id,
				'quiz_id'         => $quiz_id,
				'course_id'       => 0,
				'score'           => 0,
				'total_marks'     => '0.00',
				'pass_percentage' => '0.00',
				'status'          => QuizAttemptFilter::STATUS_IN_PROGRESS,
				'started_at'      => current_time( 'mysql', true ),
				'completed_at'    => null,
				'time_spent'      => 0,
				'attempt_number'  => $next_number,
				'question_ids'    => null,
				'max_score'       => 0,
				'score_pct'       => 0,
				'submitted_at'    => null,
			],
			array_intersect_key(
				$extra,
				array_flip( ( new QuizAttemptFilter() )->all_fields )
			)
		);
		// Force the auto-incremented value — caller can't override it via $extra.
		$data['attempt_number'] = $next_number;
		$data['user_id']        = $user_id;
		$data['quiz_id']        = $quiz_id;
		unset( $data['id'] );

		$ok = $wpdb->insert( $this->tb_quiz_attempts, $data );
		$this->check_execute_has_error();
		if ( false === $ok ) {
			throw new Exception( 'create_attempt(): wpdb->insert returned false.' );
		}

		Cache::flush_group( self::CACHE_GROUP );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update an attempt row by primary key. Whitelisted columns only.
	 * Typical use: submit/grade an in-progress attempt (status, score,
	 * score_pct, completed_at, submitted_at, time_spent, ...).
	 *
	 * @return bool true on any change, false on no-match or empty $data.
	 * @throws Exception
	 */
	public function update_attempt( int $attempt_id, array $data ): bool {
		global $wpdb;
		if ( $attempt_id <= 0 || empty( $data ) ) {
			return false;
		}

		$data = array_intersect_key(
			$data,
			array_flip( ( new QuizAttemptFilter() )->all_fields )
		);
		unset( $data['id'] );
		if ( empty( $data ) ) {
			return false;
		}

		$rows = $wpdb->update(
			$this->tb_quiz_attempts,
			$data,
			[ 'id' => $attempt_id ],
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

	/**
	 * Cascade-delete an attempt and all its answer rows.
	 *
	 * Always delete answers before the attempt to avoid orphaned answer rows.
	 * QuizAnswerDB::delete_attempt_answers() is called first, then the
	 * attempt row itself. Both layers flush their own cache groups —
	 * 'learnkit_quiz_answers' (from QuizAnswerDB) and 'learnkit_quiz_attempts'
	 * (here on success).
	 *
	 * @return bool true on success, false on not-found or invalid id.
	 * @throws Exception on DB error.
	 */
	public function delete_attempt( int $attempt_id ): bool {
		global $wpdb;
		if ( $attempt_id <= 0 ) {
			return false;
		}

		// Cascade: dependent answer rows FIRST.
		QuizAnswerDB::instance()->delete_attempt_answers( $attempt_id );

		// Then the attempt itself.
		$rows = $wpdb->delete(
			$this->tb_quiz_attempts,
			[ 'id' => $attempt_id ],
			[ '%d' ]
		);
		$this->check_execute_has_error();
		if ( false === $rows || 0 === $rows ) {
			return false;
		}

		Cache::flush_group( self::CACHE_GROUP );
		return true;
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
