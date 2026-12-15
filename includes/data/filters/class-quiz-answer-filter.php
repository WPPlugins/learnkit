<?php
/**
 * QuizAnswerFilter — status constants and the column whitelist ($all_fields) of its table.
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

class QuizAnswerFilter extends Filter {

	/** Column whitelist for insert/update sanitization. Matches actual 10-column schema. */
	public array $all_fields = [
		'id',
		'attempt_id',
		'question_id',
		'given_answer',
		'is_correct',
		'score',
		'instructor_feedback',
		'answer',
		'points_earned',
		'instructor_notes',
	];

	public function __construct() {
		$db                     = Database::instance();
		$this->collection       = $db->tb_quiz_answers;
		$this->collection_alias = 'a';
		$this->order_by         = 'id';
	}
}
