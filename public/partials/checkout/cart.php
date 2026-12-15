<?php

/**
 * Cart Page
 *
 * Shown when a user visits the checkout page with no item in cart.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Read the cart (it may start the PHP session) before any output is sent.
$cart = \LearnKit\Modules\Checkout::get_cart();
learnkit_get_header();
?>

<div class="lk-checkout-page lk-cart-page" style="max-width:720px;margin:40px auto;padding:0 16px;">

	<h1 style="font-size:26px;margin-bottom:24px;"><?php 
esc_html_e( 'Your Cart', 'learnkit' );
?></h1>

	<?php 
if ( empty( $cart ) ) {
    ?>

		<div style="text-align:center;padding:60px 20px;background:#fff;border:1px solid #e0e0e0;border-radius:8px;">
			<span class="dashicons dashicons-cart" style="font-size:48px;width:48px;height:48px;color:#ccc;display:block;margin:0 auto 16px;"></span>
			<p style="font-size:16px;color:#666;"><?php 
    esc_html_e( 'Your cart is empty.', 'learnkit' );
    ?></p>
			<a href="<?php 
    echo esc_url( learnkit_courses_url() );
    ?>" class="button">
				<?php 
    esc_html_e( 'Browse Courses', 'learnkit' );
    ?>
			</a>
		</div>

	<?php 
} else {
    $currency = get_option( 'learnkit_currency_symbol', '$' );
    ?>

		<div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:24px;margin-bottom:20px;">

			<!-- Item row -->
			<div style="display:flex;align-items:center;gap:16px;padding-bottom:16px;border-bottom:1px solid #f0f0f0;">
				<?php 
    $thumb = get_the_post_thumbnail( $cart['item_id'], 'thumbnail' );
    if ( $thumb ) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $thumb is get_the_post_thumbnail() markup, built and escaped by WordPress core.
        echo '<div style="width:80px;height:60px;overflow:hidden;border-radius:4px;flex-shrink:0;">' . $thumb . '</div>';
    }
    ?>
				<div style="flex:1;">
					<h2 style="margin:0 0 4px;font-size:17px;"><?php 
    echo esc_html( $cart['title'] );
    ?></h2>
					<p style="margin:0;font-size:13px;color:#777;">
						<?php 
    echo esc_html( ucfirst( $cart['item_type'] ) );
    ?>
					</p>
				</div>
				<div style="text-align:right;">
					<strong style="font-size:18px;"><?php 
    echo esc_html( $currency . number_format( (float) $cart['subtotal'], 2 ) );
    ?></strong>
				</div>
			</div>

			<?php 
    ?>

<?php 
    ?>

			<!-- Totals -->
			<div style="margin-top:20px;border-top:1px solid #f0f0f0;padding-top:16px;">
				<div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:14px;">
					<span><?php 
    esc_html_e( 'Subtotal', 'learnkit' );
    ?></span>
					<span id="lk-subtotal"><?php 
    echo esc_html( $currency . number_format( (float) $cart['subtotal'], 2 ) );
    ?></span>
				</div>
<?php 
    ?>
				<?php 
    if ( (float) $cart['tax'] > 0 ) {
        ?>
				<div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:14px;" id="lk-tax-row">
					<span><?php 
        esc_html_e( 'Tax', 'learnkit' );
        ?></span>
					<span><?php 
        echo esc_html( $currency . number_format( (float) $cart['tax'], 2 ) );
        ?></span>
				</div>
				<?php 
    }
    ?>
				<div style="display:flex;justify-content:space-between;font-size:18px;font-weight:700;margin-top:10px;border-top:1px solid #e0e0e0;padding-top:12px;">
					<span><?php 
    esc_html_e( 'Total', 'learnkit' );
    ?></span>
					<span id="lk-total"><?php 
    echo esc_html( $currency . number_format( (float) $cart['total'], 2 ) );
    ?> <?php 
    echo esc_html( $cart['currency'] );
    ?></span>
				</div>
			</div>

		</div>

		<div style="text-align:center;">
			<a href="<?php 
    echo esc_url( get_the_permalink() );
    ?>" class="button button-primary button-large" style="font-size:16px;padding:12px 40px;">
				<?php 
    esc_html_e( 'Proceed to Checkout', 'learnkit' );
    ?>
			</a>
		</div>

	<?php 
}
?>

</div>

<?php 
?>

<?php 
learnkit_get_footer();