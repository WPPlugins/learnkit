<?php
/**
 * NotificationFilter — status constants and the column whitelist ($all_fields) of its table.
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

class NotificationFilter extends Filter {

	/** Column whitelist for insert/update sanitization. Matches actual schema. */
	public array $all_fields = [
		'id',
		'user_id',
		'type',
		'title',
		'message',
		'action_url',
		'is_read',
		'read_at',
		'created_at',
	];

	public function __construct() {
		$db                     = Database::instance();
		$this->collection       = $db->tb_notifications;
		$this->collection_alias = 'n';
		$this->order_by         = 'id';
	}
}
