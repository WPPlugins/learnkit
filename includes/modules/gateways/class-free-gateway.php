<?php
/**
 * Free Enrollment Gateway
 *
 * Handles zero-total orders (free courses) — completes immediately with no payment step.
 *
 * @package LearnKit\Modules\Gateways
 */

namespace LearnKit\Modules\Gateways;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FreeGateway extends \LearnKit_Payment_Gateway_Base {

	public $id          = 'free';
	public $name        = 'Free Enrollment';
	public $description = '';
	public $enabled     = true; // always enabled

	protected function init_settings() {
		// Always enabled — no keys needed.
		$this->enabled = true;
	}

	public function process_payment( $order_id, $data ) {
		\LearnKit\Modules\OrderManager::update_status( $order_id, 'completed', [
			'gateway' => 'free',
		] );

		$order = \LearnKit\Modules\OrderManager::get( $order_id );

		return [
			'result'   => 'success',
			'redirect' => \LearnKit\Modules\Checkout::confirmation_url( $order->order_uid ?? '', 'success' ),
		];
	}
}