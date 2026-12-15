<?php
/**
 * CurriculumFilter — status constants and the column whitelist ($all_fields) of its table.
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

class CurriculumFilter extends Filter {

	/** Column whitelist for insert/update sanitization. Matches actual schema. */
	public array $all_fields = [
		'id',
		'course_id',
		'section_id',
		'lesson_id',
		'lesson_type',
		'sort_order',
		'is_free_preview',
	];

	public function __construct() {
		$db                     = Database::instance();
		$this->collection       = $db->tb_curriculum;
		$this->collection_alias = 'c';
		$this->order_by         = 'id';
	}
}
