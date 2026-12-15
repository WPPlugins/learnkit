<?php
/**
 * QuizAttemptModel — typed object representation of one row in
 * `wp_learnkit_quiz_attempts`.
 *
 * 16 typed properties matching the verified DB schema. Multiple
 * attempts per (user, quiz) are expected — `attempt_number`
 * disambiguates.
 *
 * @package LearnKit\Data\Models
 */

namespace LearnKit\Data\Models;

use LearnKit\Data\Databases\QuizAttemptDB;
use LearnKit\Data\Filters\QuizAttemptFilter;
use LearnKit\Data\Model;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QuizAttemptModel extends Model {

	// ─── Columns (16 — matches actual `wp_learnkit_quiz_attempts` schema) ─

	public int     $id              = 0;
	public int     $user_id         = 0;
	public int     $quiz_id         = 0;
	public int     $course_id       = 0;
	public float   $score           = 0.0;

	/**
	 * Legacy note: total_marks and max_score appear to store the same value.
	 * total_marks is decimal(10,2) (precision-safe — stored as string here
	 * so the model's value round-trips byte-for-byte with the DB).
	 * max_score is float (rounding-prone).
	 * Prefer total_marks for calculations.
	 * Do not remove either until legacy module audit confirms call-sites.
	 */
	public string  $total_marks     = '0.00';

	/** decimal(5,2) — same precision-preserving rationale as total_marks. */
	public string  $pass_percentage = '0.00';

	public string  $status          = QuizAttemptFilter::STATUS_IN_PROGRESS;
	public ?string $started_at      = null;
	public ?string $completed_at    = null;
	public int     $time_spent      = 0;
	public int     $attempt_number  = 1;

	/**
	 * Raw JSON-encoded array of question IDs presented in this attempt
	 * (typically a randomized subset of the quiz's question bank).
	 *
	 * Use get_question_ids() / set_question_ids() for type-safe access.
	 * Direct assignment is supported but caller is responsible for
	 * matching the JSON shape `[id, id, ...]`.
	 */
	public ?string $question_ids    = null;

	/** Legacy duplicate of total_marks — see total_marks PHPDoc. */
	public float   $max_score       = 0.0;

	public float   $score_pct       = 0.0;

	/** Legacy duplicate of completed_at — see is_finished() for safe check. */
	public ?string $submitted_at    = null;

	// ─── Subclass contract ──────────────────────────────────────────────

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'learnkit_quiz_attempts';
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
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_quiz_attempts WHERE id = %d LIMIT 1", $id ) );
	}

	public static function db_class(): string {
		return QuizAttemptDB::class;
	}

	/**
	 * Use the DB's canonical group name (no $wpdb prefix) so Model and
	 * QuizAttemptDB invalidate each other's caches correctly.
	 */
	public static function cache_group(): string {
		return QuizAttemptDB::CACHE_GROUP;
	}

	// ─── Status predicates ──────────────────────────────────────────────

	public function is_in_progress(): bool {
		return QuizAttemptFilter::STATUS_IN_PROGRESS === $this->status;
	}

	public function is_passed(): bool {
		return QuizAttemptFilter::STATUS_PASSED === $this->status;
	}

	public function is_failed(): bool {
		return QuizAttemptFilter::STATUS_FAILED === $this->status;
	}

	public function is_pending_review(): bool {
		return QuizAttemptFilter::STATUS_PENDING_REVIEW === $this->status;
	}

	/**
	 * True if the attempt is no longer in-progress.
	 *
	 * Defensive: checks BOTH completed_at and submitted_at because the
	 * legacy modules write to different columns at different points
	 * (see total_marks/max_score PHPDoc). Either being set means the
	 * student is done with this attempt.
	 */
	public function is_finished(): bool {
		return null !== $this->submitted_at
			|| null !== $this->completed_at;
	}

	// ─── question_ids JSON accessors ────────────────────────────────────

	/**
	 * Decode the JSON-stored question_ids field into a typed int[].
	 * Returns [] on empty/null/invalid JSON.
	 *
	 * @return int[]
	 */
	public function get_question_ids(): array {
		if ( empty( $this->question_ids ) ) {
			return [];
		}
		return array_map(
			'intval',
			(array) json_decode( $this->question_ids, true )
		);
	}

	/**
	 * Set question_ids by encoding an int[] to JSON.
	 * Sanitizes each id via absint() before encoding.
	 *
	 * @param int[] $ids
	 */
	public function set_question_ids( array $ids ): void {
		$this->question_ids = wp_json_encode(
			array_map( 'absint', $ids )
		);
	}
}
