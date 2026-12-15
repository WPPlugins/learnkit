<?php
/**
 * QuizAttemptFilter — status constants and the column whitelist ($all_fields) of its table.
 *
 * The matching DB class (LearnKit\Data\Databases) runs literal SQL with $wpdb->prepare()
 * placeholders for every value; this class assembles no SQL.
 *
 * @package LearnKit\Data\Filters
 */

namespace LearnKit\Data\Filters;

use LearnKit\Data\Database;
use LearnKit\Data\Filter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QuizAttemptFilter extends Filter {

	/** Column whitelist for insert/update sanitization. Matches actual 16-column schema. */
	public array $all_fields = [
		'id',
		'user_id',
		'quiz_id',
		'course_id',
		'score',
		'total_marks',
		'pass_percentage',
		'status',
		'started_at',
		'completed_at',
		'time_spent',
		'attempt_number',
		'question_ids',
		'max_score',
		'score_pct',
		'submitted_at',
	];

	/** Status values — per legacy class-quiz-attempt.php / class-quiz-grader.php. */
	public const STATUS_IN_PROGRESS    = 'in_progress';
	public const STATUS_PASSED         = 'passed';
	public const STATUS_FAILED         = 'failed';
	public const STATUS_PENDING_REVIEW = 'pending_review';

	public function __construct() {
		$db                     = Database::instance();
		$this->collection       = $db->tb_quiz_attempts;
		$this->collection_alias = 'qa';
		$this->order_by         = 'id';
	}
}
