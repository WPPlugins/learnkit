<?php
/**
 * Admin Offline Payments Review Panel
 *
 * Lists every order paid with the "offline" gateway: awaiting proof (pending), pending review
 * (processing, proof uploaded), approved, rejected and cancelled. Orders awaiting proof can be
 * approved, rejected (with a reason) or cancelled just like orders with a proof.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( 'learnkit_manage_payments' ) ) {
	wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
}

$review_nonce = wp_create_nonce( 'learnkit_offline_review' );

// Filters (older links used order status names as the tab; they map to the views).
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-offline-payments' );
$tab           = [
	'processing' => 'review',
	'pending'    => 'awaiting',
	'completed'  => 'approved',
	'failed'     => 'all',
][ $learnkit_args['tab'] ] ?? $learnkit_args['tab'];
$tab           = isset( \LearnKit\Modules\OfflinePayment::VIEWS[ $tab ] ) ? $tab : 'all';
$per_page      = 20;
$page          = max( 1, $learnkit_args['paged'] );

$result = \LearnKit\Modules\OfflinePayment::list_orders( [
	'view'     => $tab,
	'per_page' => $per_page,
	'page'     => $page,
] );

$orders     = $result['items'];
$total      = $result['total'];
$page_count = (int) ceil( $total / $per_page );
$counts     = \LearnKit\Modules\OfflinePayment::view_counts();

$tabs = [
	'all'       => __( 'All', 'learnkit' ),
	'awaiting'  => __( 'Awaiting proof', 'learnkit' ),
	'review'    => __( 'Pending review', 'learnkit' ),
	'approved'  => __( 'Approved', 'learnkit' ),
	'rejected'  => __( 'Rejected', 'learnkit' ),
	'cancelled' => __( 'Cancelled', 'learnkit' ),
];
$learnkit_view_labels = [
	'awaiting'  => [ __( 'Awaiting proof', 'learnkit' ), '#92400e', '#fef3c7' ],
	'review'    => [ __( 'Pending review', 'learnkit' ), '#1e40af', '#dbeafe' ],
	'approved'  => [ __( 'Approved', 'learnkit' ), '#065f46', '#d1fae5' ],
	'rejected'  => [ __( 'Rejected', 'learnkit' ), '#991b1b', '#fee2e2' ],
	'cancelled' => [ __( 'Cancelled', 'learnkit' ), '#374151', '#e5e7eb' ],
];

$currency = get_option( 'learnkit_currency_symbol', '$' );
?>

<div class="wrap lk-offline-payments">

	<h1 style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
		<?php esc_html_e( 'Offline Payments', 'learnkit' ); ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-orders' ) ); ?>" class="page-title-action">
			<span class="dashicons dashicons-arrow-left-alt" style="vertical-align:middle;"></span>
			<?php esc_html_e( 'Back to Orders', 'learnkit' ); ?>
		</a>
		<?php if ( \LearnKit\Core\ModuleRegistry::is_active( 'payment-verification' ) ) : ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-payment-confirmations' ) ); ?>" class="page-title-action">
			<?php esc_html_e( 'View Payment Confirmations', 'learnkit' ); ?>
		</a>
		<?php endif; ?>
	</h1>
	<hr class="wp-header-end">

	<?php echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-offline-payments' ) ); ?>

	<!-- View filters -->
	<ul class="subsubsub">
		<?php
		$links = [];
		foreach ( $tabs as $slug => $label ) {
			$cnt     = (int) ( $counts[ $slug ] ?? 0 );
			$class   = ( $tab === $slug ) ? 'current' : '';
			$url     = \LearnKit\Admin\Screens::url( 'learnkit-offline-payments', [ 'tab' => $slug, 'paged' => 1 ] );
			$links[] = '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $class ) . '" data-lk-view="' . esc_attr( $slug ) . '">'
				. esc_html( $label ) . ' <span class="count">(' . $cnt . ')</span></a>';
		}
		echo wp_kses_post( implode( ' | ', $links ) );
		?>
	</ul>

	<?php if ( empty( $orders ) ) : ?>
		<p style="clear:both;color:#777;padding-top:20px;"><?php esc_html_e( 'No offline payment orders found.', 'learnkit' ); ?></p>
	<?php else : ?>

	<table class="wp-list-table widefat fixed striped" style="margin-top:10px;clear:both;">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Order', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Student', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Course', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Amount', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Submitted', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Proof', 'learnkit' ); ?></th>
				<th style="width:200px;"><?php esc_html_e( 'Actions', 'learnkit' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $orders as $order ) :
			$student      = get_userdata( $order->user_id );
			$course_title = $order->course_id ? get_the_title( $order->course_id ) : '—';
			$submitted    = \LearnKit\Modules\OrderManager::get_meta( $order->id, '_offline_submitted_at' );
			$learnkit_view         = \LearnKit\Modules\OfflinePayment::view_of( $order );
			$learnkit_reviewable   = in_array( $order->status, [ 'pending', 'processing' ], true );
			$learnkit_reason       = 'rejected' === $learnkit_view ? (string) \LearnKit\Modules\OrderManager::get_meta( $order->id, '_offline_rejection_reason' ) : '';
		?>
			<tr data-order-id="<?php echo esc_attr( $order->id ); ?>" data-lk-view="<?php echo esc_attr( $learnkit_view ); ?>">
				<td>
					<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-orders', [ 'action' => 'view', 'order_id' => $order->id ] ) ); ?>">
						<code><?php echo esc_html( $order->order_uid ); ?></code>
					</a>
				</td>
				<td>
					<?php if ( $student ) : ?>
						<?php echo get_avatar( $student->ID, 24 ); ?>
						<strong><?php echo esc_html( $student->display_name ); ?></strong>
						<br><small><?php echo esc_html( $student->user_email ); ?></small>
					<?php else : ?>
						&mdash;
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( $course_title ); ?></td>
				<td><strong><?php echo esc_html( $currency . number_format( (float) $order->total, 2 ) ); ?></strong></td>
				<td>
					<?php echo $submitted ? esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $submitted ) ) : esc_html( mysql2date( get_option( 'date_format' ), $order->created_at ) ); ?>
				</td>
				<td class="lk-offline-status">
					<?php if ( isset( $learnkit_view_labels[ $learnkit_view ] ) ) : ?>
						<span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:600;color:<?php echo esc_attr( $learnkit_view_labels[ $learnkit_view ][1] ); ?>;background:<?php echo esc_attr( $learnkit_view_labels[ $learnkit_view ][2] ); ?>;"><?php echo esc_html( $learnkit_view_labels[ $learnkit_view ][0] ); ?></span>
					<?php else : ?>
						<span style="font-size:12px;"><?php echo esc_html( ucfirst( (string) $order->status ) ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $learnkit_reason ) : ?>
						<br><small style="color:#666;"><?php echo esc_html( $learnkit_reason ); ?></small>
					<?php endif; ?>
				</td>
				<td class="lk-offline-proof">
					<?php
					// Only a file inside this site's proof folder is linked (see OfflinePayment::proof_url()).
					$learnkit_proof_url = \LearnKit\Modules\OfflinePayment::proof_url( $order );
					if ( $learnkit_proof_url ) :
						$ext = strtolower( pathinfo( (string) wp_parse_url( $learnkit_proof_url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
						if ( 'pdf' === $ext ) : ?>
							<a href="<?php echo esc_url( $learnkit_proof_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-small lk-proof-link">
								<span class="dashicons dashicons-media-document" style="vertical-align:middle;"></span>
								<?php esc_html_e( 'View PDF', 'learnkit' ); ?>
							</a>
						<?php else : ?>
							<a href="<?php echo esc_url( $learnkit_proof_url ); ?>" target="_blank" rel="noopener noreferrer" class="lk-proof-link">
								<img src="<?php echo esc_url( $learnkit_proof_url ); ?>" alt="<?php esc_attr_e( 'Payment proof', 'learnkit' ); ?>"
									style="max-width:80px;max-height:60px;border-radius:3px;border:1px solid #e0e0e0;cursor:zoom-in;">
							</a>
						<?php endif; ?>
					<?php else : ?>
						<span style="color:#aaa;font-size:12px;"><?php esc_html_e( 'None uploaded', 'learnkit' ); ?></span>
					<?php endif; ?>
				</td>
				<td>
					<?php if ( $learnkit_reviewable ) : ?>
					<div style="display:flex;flex-direction:column;gap:6px;">
						<!-- Approve -->
						<button
							type="button"
							class="button button-primary lk-offline-approve"
							data-order-id="<?php echo esc_attr( $order->id ); ?>"
							data-nonce="<?php echo esc_attr( $review_nonce ); ?>"
						>
							<span class="dashicons dashicons-yes" style="vertical-align:middle;"></span>
							<?php esc_html_e( 'Approve', 'learnkit' ); ?>
						</button>

						<!-- Reject (expandable) -->
						<button type="button" class="button lk-offline-reject-toggle" data-id="<?php echo esc_attr( $order->id ); ?>">
							<span class="dashicons dashicons-dismiss" style="vertical-align:middle;color:#b91c1c;"></span>
							<?php esc_html_e( 'Reject', 'learnkit' ); ?>
						</button>

						<div id="lk-reject-form-<?php echo esc_attr( $order->id ); ?>" style="display:none;">
							<textarea class="lk-reject-reason" placeholder="<?php esc_attr_e( 'Rejection reason (sent to student)...', 'learnkit' ); ?>"
								rows="2" style="width:100%;font-size:12px;margin-bottom:4px;"></textarea>
							<button
								type="button"
								class="button lk-offline-reject-confirm"
								data-order-id="<?php echo esc_attr( $order->id ); ?>"
								data-nonce="<?php echo esc_attr( $review_nonce ); ?>"
								style="color:#b91c1c;border-color:#b91c1c;width:100%;"
							><?php esc_html_e( 'Confirm Reject', 'learnkit' ); ?></button>
						</div>

						<!-- Cancel (for example an order that never received a proof) -->
						<button
							type="button"
							class="button-link lk-offline-cancel"
							data-order-id="<?php echo esc_attr( $order->id ); ?>"
							data-nonce="<?php echo esc_attr( $review_nonce ); ?>"
							style="color:#6b7280;text-align:left;"
						><?php esc_html_e( 'Cancel order', 'learnkit' ); ?></button>
					</div>
					<?php else : ?>
						<span style="color:#6b7280;font-size:12px;">&mdash;</span>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<!-- Pagination -->
	<?php if ( $page_count > 1 ) : ?>
	<div class="tablenav bottom" style="margin-top:8px;">
		<div class="tablenav-pages">
			<?php echo wp_kses_post( paginate_links( [
				'base'      => str_replace( '999999999', '%#%', esc_url( \LearnKit\Admin\Screens::url( 'learnkit-offline-payments', [ 'tab' => $tab, 'paged' => 999999999 ] ) ) ),
				'format'    => '',
				'current'   => $page,
				'total'     => $page_count,
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
			] ) ); ?>
		</div>
	</div>
	<?php endif; ?>

	<?php endif; ?>

</div>

<?php
wp_enqueue_script( 'learnkit-offline-payments' );
wp_add_inline_script(
	'learnkit-offline-payments',
	'var learnkitOfflinePayments = ' . wp_json_encode(
		[
			'i18n' => [
				'approvePayment'        => __( 'Approve payment?', 'learnkit' ),
				'approveThisPaymentAnd' => __( 'Approve this payment and enroll the student?', 'learnkit' ),
				'approve'               => __( 'Approve', 'learnkit' ),
				'approving'             => __( 'Approving...', 'learnkit' ),
				'approving2'            => __( 'Approving…', 'learnkit' ),
				'paymentApproved'       => __( 'Payment approved', 'learnkit' ),
				'approvalFailed'        => __( 'Approval failed', 'learnkit' ),
				'pleaseTryAgain'        => __( 'Please try again.', 'learnkit' ),
				'networkError'          => __( 'Network error', 'learnkit' ),
				'rejecting'             => __( 'Rejecting...', 'learnkit' ),
				'rejecting2'            => __( 'Rejecting…', 'learnkit' ),
				'paymentRejected'       => __( 'Payment rejected', 'learnkit' ),
				'rejectionFailed'       => __( 'Rejection failed', 'learnkit' ),
				'confirmReject'         => __( 'Confirm Reject', 'learnkit' ),
				'cancelOrder'           => __( 'Cancel order?', 'learnkit' ),
				'cancelOrderMessage'    => __( 'Cancel this offline order? The student is told by email and is not enrolled.', 'learnkit' ),
				'cancelOrderButton'     => __( 'Cancel order', 'learnkit' ),
				'cancelling'            => __( 'Cancelling…', 'learnkit' ),
				'orderCancelled'        => __( 'Order cancelled', 'learnkit' ),
				'cancelFailed'          => __( 'Cancellation failed', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
