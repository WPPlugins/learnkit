<?php
/**
 * ProgressFilter — status constants and the column whitelist ($all_fields) of its table.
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

class ProgressFilter extends Filter {

	/** Column whitelist for insert/update sanitization. Matches actual schema. */
	public array $all_fields = [
		'id',
		'user_id',
		'course_id',
		'lesson_id',
		'item_type',
		'status',
		'video_position',
		'completed_at',
	];

	/** Status values — full words per legacy class-progress-tracker.php convention. */
	public const STATUS_COMPLETED  = 'completed';
	public const STATUS_INCOMPLETE = 'incomplete';

	public function __construct() {
		$db                     = Database::instance();
		$this->collection       = $db->tb_progress;
		$this->collection_alias = 'p';
		$this->order_by         = 'id';
	}
}
