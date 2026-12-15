<?php
/**
 * EnrollmentFilter — status constants and the column whitelist ($all_fields) of its table.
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

class EnrollmentFilter extends Filter {

	/** Column whitelist for insert/update sanitization. Matches actual table schema. */
	public array $all_fields = [
		'id',
		'user_id',
		'course_id',
		'batch_id',
		'status',
		'delivery_mode',
		'branch_id',
		'enrolled_at',
		'expires_at',
		'completed_at',
		'source_order_id',
	];

	/** Status constants — single source of truth for valid status values. */
	public const STATUS_ACTIVE    = 'active';
	public const STATUS_COMPLETED = 'completed';
	public const STATUS_CANCELLED = 'cancelled';
	public const STATUS_EXPIRED   = 'expired';
	public const STATUS_SUSPENDED = 'suspended';   // admin-set hold, distinct from 'cancelled'

	public function __construct() {
		$db                     = Database::instance();
		$this->collection       = $db->tb_enrollments;
		$this->collection_alias = 'e';
		$this->order_by         = 'id';
	}
}
