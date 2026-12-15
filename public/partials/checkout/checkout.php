<?php

/**
 * Checkout Page
 *
 * Shown when cart has an item. Displays order summary + payment gateway fields.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
learnkit_get_header();
$cart = \LearnKit\Modules\Checkout::get_cart();
$gateways = \LearnKit\Modules\PaymentGateway::get_enabled();
$currency = get_option( 'learnkit_currency_symbol', '$' );
$nonce = wp_create_nonce( 'learnkit_checkout' );
$is_free = (float) $cart['total'] <= 0;
// "Free" gateway is only for zero-total orders; exclude it from paid checkouts.
if ( $is_free ) {
    $gateways = array_filter( $gateways, fn( $g ) => 'free' === $g->id );
} else {
    $gateways = array_filter( $gateways, fn( $g ) => 'free' !== $g->id );
}
?>

<div class="lk-checkout-page" style="max-width:960px;margin:40px auto;padding:0 16px;">

	<h1 style="font-size:26px;margin-bottom:24px;"><?php 
esc_html_e( 'Checkout', 'learnkit' );
?></h1>

	<?php 
if ( !is_user_logged_in() ) {
    ?>
	<!-- ── Guest account panel ──────────────────────────────────────────── -->
	<div id="lk-guest-account" data-mode="register" style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:22px;margin-bottom:20px;box-shadow:0 1px 2px rgba(0,0,0,.03);">
		<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;gap:10px;flex-wrap:wrap;">
			<h2 id="lk-guest-heading" style="margin:0;font-size:16px;font-weight:600;"><?php 
    esc_html_e( 'Create Your Account', 'learnkit' );
    ?></h2>
			<p style="margin:0;font-size:13px;color:#6b7280;">
				<span id="lk-guest-toggle-prompt"><?php 
    esc_html_e( 'Already have an account?', 'learnkit' );
    ?></span>
				<a href="#" id="lk-guest-toggle-mode" style="text-decoration:underline;color:#2563eb;font-weight:500;"><?php 
    esc_html_e( 'Sign in', 'learnkit' );
    ?></a>
			</p>
		</div>

		<?php 
    \LearnKit\Modules\AuthPages::render_social_buttons( 'checkout' );
    ?>

		<div id="lk-guest-name-row" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
			<div>
				<label for="lk-guest-first" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php 
    esc_html_e( 'First Name', 'learnkit' );
    ?></label>
				<input type="text" id="lk-guest-first" autocomplete="given-name" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<div>
				<label for="lk-guest-last" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php 
    esc_html_e( 'Last Name', 'learnkit' );
    ?></label>
				<input type="text" id="lk-guest-last" autocomplete="family-name" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
		</div>

		<div style="margin-bottom:12px;">
			<label for="lk-guest-email" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php 
    esc_html_e( 'Email Address', 'learnkit' );
    ?> <span style="color:#dc2626;">*</span></label>
			<input type="email" id="lk-guest-email" autocomplete="email" required
				style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
		</div>

		<?php 
    if ( class_exists( '\\LearnKit\\Modules\\ManualEnrollment' ) ) {
        ?>
		<div style="margin-bottom:12px;">
			<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php 
        esc_html_e( 'Contact Number', 'learnkit' );
        ?></label>
			<?php 
        \LearnKit\Modules\ManualEnrollment::render_phone_field( 'lk_guest_phone' );
        ?>
		</div>
		<?php 
        \LearnKit\Modules\ManualEnrollment::print_phone_assets();
        ?>
		<?php 
    }
    ?>

		<div style="margin-bottom:10px;">
			<label for="lk-guest-password" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;">
				<span id="lk-guest-pwd-label"><?php 
    esc_html_e( 'Create Password', 'learnkit' );
    ?></span> <span style="color:#dc2626;">*</span>
			</label>
			<input type="password" id="lk-guest-password" autocomplete="new-password" required minlength="6"
				placeholder="<?php 
    esc_attr_e( 'Min. 6 characters', 'learnkit' );
    ?>"
				style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			<p id="lk-guest-pwd-hint" style="margin:6px 0 0;font-size:11px;color:#6b7280;">
				<?php 
    esc_html_e( 'An account will be created for you so you can access your course.', 'learnkit' );
    ?>
			</p>
		</div>

		<!-- Inline sign-in submit (shown in login mode only) -->
		<button type="button" id="lk-guest-login-btn" style="display:none;width:100%;margin-top:6px;padding:10px;background:#111827;color:#fff;border:none;border-radius:6px;font-size:14px;font-weight:600;cursor:pointer;">
			<?php 
    esc_html_e( 'Sign In', 'learnkit' );
    ?>
		</button>
		<p id="lk-guest-login-msg" style="margin:8px 0 0;font-size:12px;color:#b91c1c;display:none;"></p>
	</div>
	<?php 
}
?>

	<div style="display:grid;grid-template-columns:1fr 360px;gap:24px;">

		<!-- ---------------------------------------------------------------- -->
		<!-- Left: Payment                                                     -->
		<!-- ---------------------------------------------------------------- -->
		<div>

			<?php 
if ( $is_free ) {
    ?>

				<!-- Free enrollment -->
				<div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:24px;text-align:center;">
					<span class="dashicons dashicons-yes-alt" style="font-size:48px;width:48px;height:48px;color:#16a34a;display:block;margin:0 auto 12px;"></span>
					<h2 style="margin:0 0 8px;"><?php 
    esc_html_e( 'Free Enrollment', 'learnkit' );
    ?></h2>
					<p style="color:#666;"><?php 
    esc_html_e( 'This course is free. Click the button below to enroll instantly.', 'learnkit' );
    ?></p>
					<button id="lk-free-enroll" class="button button-primary button-large" style="font-size:16px;padding:10px 40px;margin-top:8px;">
						<?php 
    esc_html_e( 'Enroll Now', 'learnkit' );
    ?>
					</button>
				</div>

			<?php 
} else {
    ?>

				<!-- Gateway selector -->
				<div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:24px;margin-bottom:16px;">
					<h2 style="margin:0 0 16px;font-size:16px;"><?php 
    esc_html_e( 'Payment Method', 'learnkit' );
    ?></h2>

					<?php 
    if ( empty( $gateways ) ) {
        ?>
						<p style="color:#b91c1c;"><?php 
        esc_html_e( 'No payment methods available. Please contact support.', 'learnkit' );
        ?></p>
					<?php 
    } else {
        ?>

						<div class="lk-gateway-list" style="display:flex;flex-direction:column;gap:10px;">
							<?php 
        foreach ( $gateways as $gw ) {
            ?>
							<label class="lk-gateway-option" style="display:flex;align-items:flex-start;gap:10px;padding:12px 16px;border:2px solid #e0e0e0;border-radius:6px;cursor:pointer;transition:border-color .2s;">
								<input type="radio" name="lk_gateway" value="<?php 
            echo esc_attr( $gw->id );
            ?>" <?php 
            checked( true, true );
            ?> style="margin-top:2px;flex-shrink:0;">
								<div>
									<strong><?php 
            echo esc_html( $gw->name );
            ?></strong>
									<?php 
            if ( $gw->description ) {
                ?>
										<p style="margin:3px 0 0;font-size:13px;color:#666;"><?php 
                echo esc_html( $gw->description );
                ?></p>
									<?php 
            }
            ?>
								</div>
							</label>
							<?php 
        }
        ?>
						</div>

						<!-- Dynamic gateway fields -->
						<div id="lk-gateway-fields" style="margin-top:16px;">
							<?php 
        foreach ( $gateways as $gw ) {
            ?>
							<div id="lk-gw-fields-<?php 
            echo esc_attr( $gw->id );
            ?>" class="lk-gw-fields" style="display:none;">
								<?php 
            $gw->payment_fields();
            ?>
							</div>
							<?php 
        }
        ?>
						</div>

					<?php 
    }
    ?>
				</div>

				<!-- Error area -->
				<div id="lk-checkout-error" style="display:none;padding:12px 16px;background:#ffebee;border:1px solid #ef9a9a;border-radius:6px;color:#b71c1c;margin-bottom:12px;font-size:14px;"></div>

				<!-- Submit -->
				<?php 
    $lk_total_formatted = $currency . number_format( (float) $cart['total'], 2 ) . ' ' . $cart['currency'];
    $lk_pay_label = sprintf( 
        /* translators: %s = formatted total */
        __( 'Pay %s', 'learnkit' ),
        $lk_total_formatted
     );
    $lk_enroll_label = __( 'Enroll Now', 'learnkit' );
    ?>
				<button id="lk-checkout-submit"
				        data-pay-label="<?php 
    echo esc_attr( $lk_pay_label );
    ?>"
				        data-enroll-label="<?php 
    echo esc_attr( $lk_enroll_label );
    ?>"
				        class="button button-primary button-large"
				        style="width:100%;font-size:16px;padding:13px;height:auto;">
					<?php 
    echo esc_html( $lk_pay_label );
    ?>
				</button>

				<p style="text-align:center;margin-top:10px;font-size:12px;color:#999;">
					<span class="dashicons dashicons-lock" style="font-size:13px;width:13px;height:13px;"></span>
					<?php 
    esc_html_e( 'Secure, encrypted checkout.', 'learnkit' );
    ?>
				</p>

			<?php 
}
?>

		</div>

		<!-- ---------------------------------------------------------------- -->
		<!-- Right: Order Summary                                             -->
		<!-- ---------------------------------------------------------------- -->
		<div>

			<div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:20px;position:sticky;top:20px;">
				<h2 style="margin:0 0 16px;font-size:15px;"><?php 
esc_html_e( 'Order Summary', 'learnkit' );
?></h2>

				<!-- Item -->
				<div style="display:flex;align-items:center;gap:12px;padding-bottom:14px;border-bottom:1px solid #f0f0f0;">
					<?php 
$thumb = get_the_post_thumbnail( $cart['item_id'], [60, 45] );
if ( $thumb ) {
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $thumb is get_the_post_thumbnail() markup, built and escaped by WordPress core.
    echo '<div style="width:60px;height:45px;overflow:hidden;border-radius:4px;flex-shrink:0;">' . $thumb . '</div>';
}
?>
					<div>
						<p style="margin:0;font-weight:600;font-size:14px;"><?php 
echo esc_html( $cart['title'] );
?></p>
					</div>
				</div>

<?php 
?>

				<!-- Line items -->
				<div style="padding-top:14px;">
					<div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:13px;">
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
					<div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:13px;">
						<span><?php 
    esc_html_e( 'Tax', 'learnkit' );
    ?></span>
						<span id="lk-tax"><?php 
    echo esc_html( $currency . number_format( (float) $cart['tax'], 2 ) );
    ?></span>
					</div>
					<?php 
}
?>
					<div style="display:flex;justify-content:space-between;font-size:16px;font-weight:700;margin-top:10px;border-top:1px solid #e0e0e0;padding-top:10px;">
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

			</div><!-- sticky card -->

		</div><!-- right col -->

	</div><!-- grid -->

</div>

<?php 
wp_enqueue_script( 'learnkit-checkout' );
wp_add_inline_script( 'learnkit-checkout', 'var learnkitCheckout = ' . wp_json_encode( [
    'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
    'nonce'    => (string) $nonce,
    'currency' => (string) $currency,
    'isGuest'  => !is_user_logged_in(),
    'i18n'     => [
        'signIn'                    => __( 'Sign In', 'learnkit' ),
        'donTHaveAn'                => __( 'Don\'t have an account?', 'learnkit' ),
        'createOne'                 => __( 'Create one', 'learnkit' ),
        'password'                  => __( 'Password', 'learnkit' ),
        'enterThePasswordFor'       => __( 'Enter the password for your existing account.', 'learnkit' ),
        'createYourAccount'         => __( 'Create Your Account', 'learnkit' ),
        'alreadyHaveAnAccount'      => __( 'Already have an account?', 'learnkit' ),
        'signIn2'                   => __( 'Sign in', 'learnkit' ),
        'createPassword'            => __( 'Create Password', 'learnkit' ),
        'anAccountWillBe'           => __( 'An account will be created for you so you can access your course.', 'learnkit' ),
        'min6Characters'            => __( 'Min. 6 characters', 'learnkit' ),
        'enterYourEmailAnd'         => __( 'Enter your email and password.', 'learnkit' ),
        'signingIn'                 => __( 'Signing in…', 'learnkit' ),
        'invalidEmailOrPassword'    => __( 'Invalid email or password.', 'learnkit' ),
        'networkError'              => __( 'Network error.', 'learnkit' ),
        'pleaseEnterAValid'         => __( 'Please enter a valid email.', 'learnkit' ),
        'passwordMustBeAt'          => __( 'Password must be at least 6 characters.', 'learnkit' ),
        'firstNameIsRequired'       => __( 'First name is required.', 'learnkit' ),
        'enrolling'                 => __( 'Enrolling...', 'learnkit' ),
        'enrollNow'                 => __( 'Enroll Now', 'learnkit' ),
        'enrollmentFailedPleaseTry' => __( 'Enrollment failed. Please try again.', 'learnkit' ),
        'networkErrorPleaseTry'     => __( 'Network error. Please try again.', 'learnkit' ),
        'pleaseSelectAPayment'      => __( 'Please select a payment method.', 'learnkit' ),
        'processing'                => __( 'Processing...', 'learnkit' ),
        'requestTimedOutPlease'     => __( 'Request timed out. Please try again.', 'learnkit' ),
        'paymentFailedPleaseTry'    => __( 'Payment failed. Please try again.', 'learnkit' ),
    ],
] ) . ';', 'before' );
?>

<?php 
learnkit_get_footer();