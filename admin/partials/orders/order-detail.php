<?php

/**
 * Admin Order Detail
 *
 * Included from order-list.php when action=view&order_id=N
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$order = \LearnKit\Modules\OrderManager::get( $learnkit_order_id );
if ( !$order ) {
    echo '<div class="notice notice-error"><p>' . esc_html__( 'Order not found.', 'learnkit' ) . '</p></div>';
    return;
}
// The status and refund forms below are processed on admin_init (admin/class-admin.php),
// which redirects back here with `lk_notice`.
$learnkit_detail_notice = \LearnKit\Admin\Screens::args( 'learnkit-orders' )['lk_notice'];
if ( 'status_updated' === $learnkit_detail_notice ) {
    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Order status updated.', 'learnkit' ) . '</p></div>';
} elseif ( 'refunded' === $learnkit_detail_notice ) {
    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Refund processed.', 'learnkit' ) . '</p></div>';
} elseif ( 'refund_failed' === $learnkit_detail_notice ) {
    echo '<div class="notice notice-error"><p>' . esc_html__( 'The refund could not be processed.', 'learnkit' ) . '</p></div>';
} elseif ( 'refund_unsupported' === $learnkit_detail_notice ) {
    echo '<div class="notice notice-error"><p>' . esc_html__( 'This gateway does not support refunds.', 'learnkit' ) . '</p></div>';
}
$student = get_userdata( $order->user_id );
$currency = esc_html( get_option( 'learnkit_currency_symbol', '$' ) );
$back_url = admin_url( 'admin.php?page=learnkit-orders' );
$status_colors = [
    'pending'    => '#f59e0b',
    'processing' => '#3b82f6',
    'completed'  => '#16a34a',
    'failed'     => '#dc2626',
    'refunded'   => '#6b7280',
    'cancelled'  => '#6b7280',
];
$color = $status_colors[$order->status] ?? '#6b7280';
$item_title = '';
$item_link = '';
if ( $order->course_id ) {
    $item_title = get_the_title( $order->course_id );
    $item_link = get_edit_post_link( $order->course_id );
}
$gateway_obj = \LearnKit\Modules\PaymentGateway::get( $order->gateway );
?>

<div class="wrap lk-order-detail">

	<h1>
		<a href="<?php 
echo esc_url( $back_url );
?>" style="text-decoration:none;color:inherit;">&larr;</a>
		<?php 
/* translators: %s = order UID */
printf( esc_html__( 'Order %s', 'learnkit' ), '<code>' . esc_html( $order->order_uid ) . '</code>' );
?>
		<span style="display:inline-block;margin-left:10px;padding:4px 12px;border-radius:14px;background:<?php 
echo esc_attr( $color );
?>22;color:<?php 
echo esc_attr( $color );
?>;font-size:14px;font-weight:600;text-transform:capitalize;">
			<?php 
echo esc_html( $order->status );
?>
		</span>
	</h1>

	<hr class="wp-header-end">

	<div style="display:grid;grid-template-columns:1fr 320px;gap:20px;margin-top:16px;">

		<!-- ---------------------------------------------------------------- -->
		<!-- Left column                                                       -->
		<!-- ---------------------------------------------------------------- -->
		<div>

			<!-- Order Summary -->
			<div style="background:#fff;border:1px solid #e0e0e0;border-radius:6px;padding:20px;margin-bottom:16px;">
				<h2 style="margin:0 0 16px;font-size:15px;"><?php 
esc_html_e( 'Order Summary', 'learnkit' );
?></h2>

				<table class="widefat" style="border:none;">
					<tbody>
						<tr>
							<th style="width:160px;"><?php 
esc_html_e( 'Order UID', 'learnkit' );
?></th>
							<td><code><?php 
echo esc_html( $order->order_uid );
?></code></td>
						</tr>
						<tr>
							<th><?php 
esc_html_e( 'Item', 'learnkit' );
?></th>
							<td>
								<?php 
if ( $item_link ) {
    ?>
									<a href="<?php 
    echo esc_url( $item_link );
    ?>"><?php 
    echo esc_html( $item_title );
    ?></a>
								<?php 
} else {
    ?>
									<?php 
    echo esc_html( ( $item_title ?: '—' ) );
    ?>
								<?php 
}
?>
							</td>
						</tr>
						<tr>
							<th><?php 
esc_html_e( 'Subtotal', 'learnkit' );
?></th>
							<td><?php 
echo esc_html( $currency . number_format( (float) $order->subtotal, 2 ) );
?></td>
						</tr>
<?php 
?>
						<?php 
if ( (float) $order->tax > 0 ) {
    ?>
						<tr>
							<th><?php 
    esc_html_e( 'Tax', 'learnkit' );
    ?></th>
							<td><?php 
    echo esc_html( $currency . number_format( (float) $order->tax, 2 ) );
    ?></td>
						</tr>
						<?php 
}
?>
						<tr>
							<th><strong><?php 
esc_html_e( 'Total', 'learnkit' );
?></strong></th>
							<td><strong><?php 
echo esc_html( $currency . number_format( (float) $order->total, 2 ) );
?> <?php 
echo esc_html( $order->currency );
?></strong></td>
						</tr>
						<tr>
							<th><?php 
esc_html_e( 'Gateway', 'learnkit' );
?></th>
							<td><?php 
echo esc_html( ( $gateway_obj ? $gateway_obj->name : ucfirst( $order->gateway ) ) );
?></td>
						</tr>
						<?php 
if ( $order->gateway_txn_id ) {
    ?>
						<tr>
							<th><?php 
    esc_html_e( 'Transaction ID', 'learnkit' );
    ?></th>
							<td><code><?php 
    echo esc_html( $order->gateway_txn_id );
    ?></code></td>
						</tr>
						<?php 
}
?>
						<tr>
							<th><?php 
esc_html_e( 'Created', 'learnkit' );
?></th>
							<td><?php 
echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $order->created_at ) );
?></td>
						</tr>
						<tr>
							<th><?php 
esc_html_e( 'Updated', 'learnkit' );
?></th>
							<td><?php 
echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $order->updated_at ) );
?></td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Gateway Response (collapsed) -->
			<?php 
if ( $order->gateway_response ) {
    ?>
			<details style="background:#fff;border:1px solid #e0e0e0;border-radius:6px;padding:12px 16px;">
				<summary style="cursor:pointer;font-weight:600;font-size:13px;"><?php 
    esc_html_e( 'Gateway Response', 'learnkit' );
    ?></summary>
				<pre style="background:#f5f5f5;padding:10px;margin-top:10px;border-radius:4px;font-size:11px;overflow:auto;max-height:200px;"><?php 
    echo esc_html( $order->gateway_response );
    ?></pre>
			</details>
			<?php 
}
?>

		</div>

		<!-- ---------------------------------------------------------------- -->
		<!-- Right column                                                      -->
		<!-- ---------------------------------------------------------------- -->
		<div>

			<!-- Student Info -->
			<div style="background:#fff;border:1px solid #e0e0e0;border-radius:6px;padding:16px;margin-bottom:14px;">
				<h3 style="margin:0 0 12px;font-size:14px;"><?php 
esc_html_e( 'Student', 'learnkit' );
?></h3>
				<?php 
if ( $student ) {
    ?>
					<div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
						<?php 
    echo get_avatar(
        $student->ID,
        40,
        '',
        '',
        [
            'style' => 'border-radius:50%',
        ]
    );
    ?>
						<div>
							<strong><?php 
    echo esc_html( $student->display_name );
    ?></strong><br>
							<small><?php 
    echo esc_html( $student->user_email );
    ?></small>
						</div>
					</div>
					<a href="<?php 
    echo esc_url( get_edit_user_link( $student->ID ) );
    ?>" class="button button-small">
						<?php 
    esc_html_e( 'Edit User', 'learnkit' );
    ?>
					</a>
				<?php 
} else {
    ?>
					<p style="margin:0;color:#888;"><?php 
    esc_html_e( 'User not found.', 'learnkit' );
    ?></p>
				<?php 
}
?>
			</div>

			<!-- Update Status -->
			<div style="background:#fff;border:1px solid #e0e0e0;border-radius:6px;padding:16px;margin-bottom:14px;">
				<h3 style="margin:0 0 12px;font-size:14px;"><?php 
esc_html_e( 'Update Status', 'learnkit' );
?></h3>
				<form method="post">
					<?php 
wp_nonce_field( 'learnkit_update_order_' . $learnkit_order_id, 'lk_order_nonce' );
?>
					<select name="lk_order_new_status" style="width:100%;margin-bottom:8px;">
						<?php 
foreach ( [
    'pending',
    'processing',
    'completed',
    'failed',
    'refunded',
    'cancelled'
] as $s ) {
    ?>
							<option value="<?php 
    echo esc_attr( $s );
    ?>" <?php 
    selected( $order->status, $s );
    ?>>
								<?php 
    echo esc_html( ucfirst( $s ) );
    ?>
							</option>
						<?php 
}
?>
					</select>
					<button type="submit" class="button button-primary" style="width:100%;">
						<?php 
esc_html_e( 'Update Status', 'learnkit' );
?>
					</button>
				</form>
			</div>

			<!-- Refund -->
<?php 
?>

		</div>

	</div><!-- grid -->

</div><!-- .wrap -->
