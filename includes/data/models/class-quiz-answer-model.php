<?php
/**
 * QuizAnswerModel — typed object representation of one row in
 * `wp_learnkit_quiz_answers` (one row per (attempt, question) by
 * application convention; the DB does not enforce uniqueness).
 *
 * 10 typed properties matching the verified DB schema. Three legacy
 * duplicate columns are preserved (see PHPDoc on each).
 *
 * @package LearnKit\Data\Models
 */

namespace LearnKit\Data\Models;

use LearnKit\Data\Databases\QuizAnswerDB;
use LearnKit\Data\Model;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QuizAnswerModel extends Model {

	// ─── Columns (10 — matches actual `wp_learnkit_quiz_answers` schema) ─

	public int    $id          = 0;
	public int    $attempt_id  = 0;
	public int    $question_id = 0;

	/**
	 * Legacy duplicate of $answer. Newer code writes $answer only.
	 * Do not remove until legacy module audit.
	 */
	public ?string $given_answer = null;

	/**
	 * Tri-state grading flag:
	 *   1    = correct
	 *   0    = incorrect
	 *   null = ungraded (pending manual review or never evaluated)
	 *
	 * Use is_correct() (strict bool — only true when 1) and
	 * is_graded() (true when not null) for safe access. Direct comparison
	 * to true/false is unsafe because of the nullable third state.
	 */
	public ?int $is_correct = null;

	/**
	 * Legacy duplicate of $points_earned. decimal(10,2) for precision.
	 * Stored as string here so the model's value round-trips byte-for-byte
	 * with the DB. Prefer $points_earned for calculations.
	 */
	public string $score = '0.00';

	/**
	 * Legacy duplicate of $instructor_notes. Do not remove until audit.
	 */
	public ?string $instructor_feedback = null;

	/**
	 * JSON-encoded student response. Use get_answer() / set_answer()
	 * for type-safe access — direct assignment requires caller to encode.
	 */
	public ?string $answer = null;

	public float   $points_earned    = 0.0;
	public ?string $instructor_notes = null;

	// ─── Subclass contract ──────────────────────────────────────────────

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'learnkit_quiz_answers';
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
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_quiz_answers WHERE id = %d LIMIT 1", $id ) );
	}

	public static function db_class(): string {
		return QuizAnswerDB::class;
	}

	/**
	 * Use the DB's canonical group name (no $wpdb prefix) so Model and
	 * QuizAnswerDB invalidate each other's caches correctly.
	 */
	public static function cache_group(): string {
		return QuizAnswerDB::CACHE_GROUP;
	}

	// ─── Tri-state grading predicates ───────────────────────────────────

	/**
	 * Strict bool: was this answer graded as correct?
	 * Returns true ONLY when is_correct is exactly 1.
	 * An ungraded row (is_correct = null) returns false.
	 */
	public function is_correct(): bool {
		return 1 === $this->is_correct;
	}

	/**
	 * True if this answer has been graded (correct or incorrect).
	 * False if is_correct is null (pending review).
	 */
	public function is_graded(): bool {
		return null !== $this->is_correct;
	}

	// ─── JSON answer accessors ──────────────────────────────────────────

	/**
	 * Decode the JSON-stored answer field.
	 * Returns null if the field is empty/null or JSON is invalid.
	 *
	 * Return type is mixed because student responses are polymorphic —
	 * a string for short-answer, array for multiple-select, int for
	 * single-choice index, etc. Callers must validate shape themselves.
	 */
	public function get_answer(): mixed {
		if ( null === $this->answer || '' === $this->answer ) {
			return null;
		}
		return json_decode( $this->answer, true );
	}

	/**
	 * JSON-encode and assign to $this->answer. Accepts any JSON-encodable
	 * value (string, int, array, bool, null).
	 */
	public function set_answer( mixed $value ): void {
		$this->answer = wp_json_encode( $value );
	}
}
