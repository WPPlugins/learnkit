<?php
/**
 * Filter — base of the per-table Filter classes.
 *
 * Pure data, no methods. Subclasses hold their table's status constants
 * and the $all_fields column whitelist used to sanitize insert/update data.
 * No SQL is assembled from these objects: the DB classes run literal SQL.
 *
 * @package LearnKit\Data
 */

namespace LearnKit\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Filter {

	const ORDER_DESC = 'DESC';
	const ORDER_ASC  = 'ASC';

	/** @var string Default sort column of the table. */
	public string $order_by = 'id';

	/** @var string The table ($wpdb->prefix included), set by the subclass constructor. */
	public string $collection = '';
	/** @var string The table alias used in this class's documentation. */
	public string $collection_alias = 't';

	/** @var array Legal columns, used to sanitize insert / update data. */
	public array $all_fields = [];
}
