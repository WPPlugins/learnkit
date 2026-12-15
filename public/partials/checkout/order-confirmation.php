<?php
/**
 * Order Confirmation Page
 *
 * Shown after a successful or failed payment.
 * URL: ?learnkit_order={order_uid}&learnkit_order_status=success|failed|cancelled (older lk_order / lk_status links are mapped)
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

learnkit_get_header();

// Public query vars (see \LearnKit\Modules\Checkout::confirmation_url()); the order is shown only to its owner below.
$order_uid = sanitize_text_field( (string) get_query_var( 'learnkit_order' ) );
$lk_status = sanitize_key( (string) get_query_var( 'learnkit_order_status' ) );

$order    = $order_uid ? \LearnKit\Modules\OrderManager::get( $order_uid ) : null;
$currency = get_option( 'learnkit_currency_symbol', '$' );

$is_owner = $order && is_user_logged_in() && ( (int) $order->user_id === get_current_user_id() || current_user_can( 'learnkit_manage_payments' ) );
?>

<div class="lk-confirmation-page" style="max-width:640px;margin:60px auto;padding:0 16px;text-align:center;">

	<?php if ( ! $order || ! $is_owner ) : ?>

		<!-- Invalid / unauthorised -->
		<div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:40px 32px;">
			<span class="dashicons dashicons-warning" style="font-size:48px;width:48px;height:48px;color:#f59e0b;display:block;margin:0 auto 16px;"></span>
			<h1 style="font-size:22px;margin-bottom:8px;"><?php esc_html_e( 'Order not found', 'learnkit' ); ?></h1>
			<p style="color:#666;"><?php esc_html_e( 'We could not find the order you are looking for.', 'learnkit' ); ?></p>
			<a href="<?php echo esc_url( home_url() ); ?>" class="button button-primary" style="margin-top:12px;"><?php esc_html_e( 'Go Home', 'learnkit' ); ?></a>
		</div>

	<?php elseif ( 'success' === $lk_status || 'completed' === $order->status ) : ?>

		<!-- Success -->
		<div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:40px 32px;">
			<div style="width:72px;height:72px;border-radius:50%;background:#dcfce7;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;">
				<span class="dashicons dashicons-yes-alt" style="font-size:36px;width:36px;height:36px;color:#16a34a;"></span>
			</div>
			<h1 style="font-size:24px;margin-bottom:6px;"><?php esc_html_e( 'Payment Successful!', 'learnkit' ); ?></h1>
			<p style="color:#555;margin-bottom:24px;">
				<?php esc_html_e( 'Thank you for your purchase. You are now enrolled and ready to start learning.', 'learnkit' ); ?>
			</p>

			<!-- Order summary box -->
			<div style="background:#f9fafb;border:1px solid #e0e0e0;border-radius:6px;padding:16px 20px;text-align:left;margin-bottom:24px;">
				<div style="display:flex;justify-content:space-between;margin-bottom:8px;">
					<span style="color:#888;font-size:13px;"><?php esc_html_e( 'Order', 'learnkit' ); ?></span>
					<code><?php echo esc_html( $order->order_uid ); ?></code>
				</div>
				<div style="display:flex;justify-content:space-between;margin-bottom:8px;">
					<span style="color:#888;font-size:13px;"><?php esc_html_e( 'Date', 'learnkit' ); ?></span>
					<span><?php echo esc_html( mysql2date( get_option( 'date_format' ), $order->created_at ) ); ?></span>
				</div>
				<div style="display:flex;justify-content:space-between;margin-bottom:8px;">
					<span style="color:#888;font-size:13px;"><?php esc_html_e( 'Amount', 'learnkit' ); ?></span>
					<strong><?php echo esc_html( $currency . number_format( (float) $order->total, 2 ) . ' ' . $order->currency ); ?></strong>
				</div>
				<?php if ( $order->course_id || $order->bundle_id ) :
					$item_id    = $order->course_id ?: $order->bundle_id;
					$item_title = get_the_title( $item_id );
				?>
				<div style="display:flex;justify-content:space-between;">
					<span style="color:#888;font-size:13px;"><?php esc_html_e( 'Course', 'learnkit' ); ?></span>
					<span><?php echo esc_html( $item_title ); ?></span>
				</div>
				<?php endif; ?>
			</div>

			<!-- Actions -->
			<div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;">
				<?php if ( $order->course_id ) : ?>
				<a href="<?php echo esc_url( get_permalink( $order->course_id ) ); ?>" class="button button-primary button-large">
					<?php esc_html_e( 'Start Learning', 'learnkit' ); ?>
				</a>
				<?php endif; ?>
				<a href="<?php echo esc_url( get_permalink( get_option( 'learnkit_dashboard_page_id' ) ) ); ?>" class="button button-large">
					<?php esc_html_e( 'My Dashboard', 'learnkit' ); ?>
				</a>
			</div>
		</div>

	<?php elseif ( 'failed' === $lk_status || 'failed' === $order->status ) : ?>

		<!-- Failed -->
		<div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:40px 32px;">
			<div style="width:72px;height:72px;border-radius:50%;background:#fee2e2;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;">
				<span class="dashicons dashicons-dismiss" style="font-size:36px;width:36px;height:36px;color:#dc2626;"></span>
			</div>
			<h1 style="font-size:24px;margin-bottom:6px;"><?php esc_html_e( 'Payment Failed', 'learnkit' ); ?></h1>
			<p style="color:#555;margin-bottom:24px;">
				<?php esc_html_e( 'Your payment could not be processed. Please try again or use a different payment method.', 'learnkit' ); ?>
			</p>
			<div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;">
				<a href="<?php echo esc_url( get_the_permalink( get_option( 'learnkit_checkout_page_id' ) ) ); ?>" class="button button-primary button-large">
					<?php esc_html_e( 'Try Again', 'learnkit' ); ?>
				</a>
				<a href="<?php echo esc_url( home_url() ); ?>" class="button button-large">
					<?php esc_html_e( 'Go Home', 'learnkit' ); ?>
				</a>
			</div>
		</div>

	<?php else : ?>

		<!-- Offline order awaiting proof (pending) or review (processing): bank details + proof upload -->
		<?php if ( 'offline' === $order->gateway && in_array( $order->status, [ 'pending', 'processing' ], true ) ) : ?>

			<?php include LEARNKIT_PLUGIN_DIR . 'public/partials/checkout/offline-payment-instructions.php'; ?>

		<?php else : ?>

		<!-- Cancelled / pending -->
		<div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:40px 32px;">
			<div style="width:72px;height:72px;border-radius:50%;background:#fef9c3;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;">
				<span class="dashicons dashicons-clock" style="font-size:36px;width:36px;height:36px;color:#ca8a04;"></span>
			</div>
			<h1 style="font-size:24px;margin-bottom:6px;"><?php esc_html_e( 'Payment Pending', 'learnkit' ); ?></h1>
			<p style="color:#555;margin-bottom:24px;">
				<?php esc_html_e( 'Your order has been placed. We are waiting for payment confirmation.', 'learnkit' ); ?>
			</p>
			<p style="font-size:13px;color:#888;">
				<?php
				/* translators: %s: value */
				echo wp_kses( sprintf( esc_html__( 'Order ID: %s', 'learnkit' ), '<code>' . esc_html( $order->order_uid ) . '</code>' ), [ 'code' => [] ] );
				?>
			</p>
			<a href="<?php echo esc_url( get_permalink( get_option( 'learnkit_dashboard_page_id' ) ) ); ?>" class="button button-primary button-large" style="margin-top:12px;">
				<?php esc_html_e( 'My Dashboard', 'learnkit' ); ?>
			</a>
		</div>

		<?php endif; ?>

	<?php endif; ?>

</div>

<?php learnkit_get_footer();
