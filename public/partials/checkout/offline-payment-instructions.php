<?php
/**
 * Offline Payment Instructions Page
 *
 * Shown after a student places an offline payment order.
 * Displays bank details, order summary, and proof upload form.
 * Included from order-confirmation.php when order gateway = 'offline' and status is 'pending' (no proof yet)
 * or 'processing' (proof uploaded, awaiting review).
 *
 * Expects: $order (object from \LearnKit\Modules\OrderManager::get())
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $order ) ) {
	return;
}

// Bank accounts and instructions as saved under Settings > Offline Payment (the same data the checkout shows).
$learnkit_banks = \LearnKit\Modules\OfflinePayment::get_banks();
$instructions   = get_option( 'learnkit_offline_payment_instructions', '' );
$currency       = get_option( 'learnkit_currency_symbol', '$' );

$nonce      = wp_create_nonce( 'learnkit_checkout' );
// Only a file inside the proof folder of this site is linked (see OfflinePayment::proof_url()).
$learnkit_proof_url  = \LearnKit\Modules\OfflinePayment::proof_url( $order );
$has_proof  = '' !== $learnkit_proof_url;
?>

<div class="lk-offline-instructions" style="max-width:680px;margin:0 auto;">

	<!-- Status banner -->
	<div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:16px 20px;margin-bottom:24px;display:flex;align-items:flex-start;gap:14px;">
		<span class="dashicons dashicons-clock" style="font-size:28px;width:28px;height:28px;color:#ca8a04;flex-shrink:0;margin-top:2px;"></span>
		<div>
			<?php if ( $has_proof ) : ?>
			<p style="margin:0 0 4px;font-weight:700;font-size:15px;"><?php esc_html_e( 'Payment Proof Received', 'learnkit' ); ?></p>
			<p style="margin:0;font-size:13px;color:#78716c;">
				<?php esc_html_e( 'Thank you. We are reviewing your payment proof and will enroll you once the payment is confirmed.', 'learnkit' ); ?>
			</p>
			<?php else : ?>
			<h1 style="margin:0 0 4px;font-weight:700;font-size:18px;"><?php esc_html_e( 'Payment Pending', 'learnkit' ); ?></h1>
			<p style="margin:0;font-size:13px;color:#78716c;">
				<?php esc_html_e( 'Your order has been placed. Please complete your bank transfer and upload the payment receipt below. We will enroll you once the payment is confirmed.', 'learnkit' ); ?>
			</p>
			<?php endif; ?>
		</div>
	</div>

	<!-- Order Summary -->
	<div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:20px;margin-bottom:20px;">
		<h3 style="margin:0 0 12px;font-size:14px;text-transform:uppercase;letter-spacing:.04em;color:#888;"><?php esc_html_e( 'Order Summary', 'learnkit' ); ?></h3>
		<div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:14px;">
			<span style="color:#666;"><?php esc_html_e( 'Order ID', 'learnkit' ); ?></span>
			<code><?php echo esc_html( $order->order_uid ); ?></code>
		</div>
		<?php if ( $order->course_id ) : ?>
		<div style="display:flex;justify-content:space-between;margin-bottom:6px;font-size:14px;">
			<span style="color:#666;"><?php esc_html_e( 'Course', 'learnkit' ); ?></span>
			<span><?php echo esc_html( get_the_title( $order->course_id ) ); ?></span>
		</div>
		<?php endif; ?>
		<div style="display:flex;justify-content:space-between;font-size:16px;font-weight:700;border-top:1px solid #f0f0f0;padding-top:10px;margin-top:10px;">
			<span><?php esc_html_e( 'Amount Due', 'learnkit' ); ?></span>
			<span><?php echo esc_html( $currency . number_format( (float) $order->total, 2 ) . ' ' . $order->currency ); ?></span>
		</div>
	</div>

	<!-- Bank Details -->
	<?php if ( $learnkit_banks || $instructions ) : ?>
	<div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:20px;margin-bottom:20px;">
		<h3 style="margin:0 0 14px;font-size:14px;text-transform:uppercase;letter-spacing:.04em;color:#888;"><?php esc_html_e( 'Bank Details', 'learnkit' ); ?></h3>

		<?php
		$learnkit_bank_fields = [
			'bank_name'      => __( 'Bank Name', 'learnkit' ),
			'account_title'  => __( 'Account Title', 'learnkit' ),
			'account_number' => __( 'Account Number', 'learnkit' ),
			'iban'           => __( 'IBAN', 'learnkit' ),
			'swift'          => __( 'SWIFT / BIC', 'learnkit' ),
		];
		foreach ( $learnkit_banks as $learnkit_bank ) :
		?>
		<div style="display:grid;gap:8px;margin-bottom:14px;">
			<?php foreach ( $learnkit_bank_fields as $learnkit_key => $learnkit_label ) :
				$learnkit_value = (string) ( $learnkit_bank[ $learnkit_key ] ?? '' );
				if ( '' === $learnkit_value ) {
					continue;
				}
			?>
			<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 14px;background:#f9fafb;border-radius:6px;">
				<span style="font-size:13px;color:#666;"><?php echo esc_html( $learnkit_label ); ?></span>
				<div style="display:flex;align-items:center;gap:8px;">
					<strong><?php echo esc_html( $learnkit_value ); ?></strong>
					<?php if ( in_array( $learnkit_key, [ 'account_number', 'iban', 'swift' ], true ) ) : ?>
					<button type="button" class="lk-copy-text" data-text="<?php echo esc_attr( $learnkit_value ); ?>"
						style="background:none;border:1px solid #ccc;border-radius:3px;padding:2px 6px;font-size:11px;cursor:pointer;">
						<?php esc_html_e( 'Copy', 'learnkit' ); ?>
					</button>
					<?php endif; ?>
				</div>
			</div>
			<?php endforeach; ?>
			<?php if ( ! empty( $learnkit_bank['qr_code_url'] ) ) : ?>
			<img src="<?php echo esc_url( $learnkit_bank['qr_code_url'] ); ?>" alt="<?php esc_attr_e( 'QR Code', 'learnkit' ); ?>" style="max-width:120px;">
			<?php endif; ?>
		</div>
		<?php endforeach; ?>

		<?php if ( $instructions ) : ?>
		<div style="margin-top:14px;padding:12px 14px;background:#eff6ff;border-radius:6px;font-size:13px;color:#1e40af;">
			<?php echo wp_kses_post( $instructions ); ?>
		</div>
		<?php endif; ?>
	</div>
	<?php endif; ?>

	<!-- Proof Upload -->
	<div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:20px;margin-bottom:20px;">
		<h3 style="margin:0 0 12px;font-size:14px;text-transform:uppercase;letter-spacing:.04em;color:#888;"><?php esc_html_e( 'Upload Payment Proof', 'learnkit' ); ?></h3>

		<?php if ( $has_proof ) : ?>
		<div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;padding:10px 14px;background:#f0fdf4;border-radius:6px;">
			<span class="dashicons dashicons-yes-alt" style="color:#16a34a;font-size:20px;"></span>
			<div>
				<p style="margin:0;font-size:13px;font-weight:600;color:#166534;"><?php esc_html_e( 'Proof uploaded', 'learnkit' ); ?></p>
				<a href="<?php echo esc_url( $learnkit_proof_url ); ?>" target="_blank" rel="noopener noreferrer" style="font-size:12px;">
					<?php esc_html_e( 'View uploaded file', 'learnkit' ); ?>
				</a>
			</div>
		</div>
		<?php endif; ?>

		<div id="lk-proof-dropzone"
			style="border:2px dashed #d0d0d0;border-radius:6px;padding:28px 16px;text-align:center;cursor:pointer;transition:all .2s;">
			<span class="dashicons dashicons-upload" style="font-size:32px;width:32px;height:32px;color:#ccc;display:block;margin:0 auto 8px;"></span>
			<p style="margin:0 0 4px;font-size:14px;font-weight:600;"><?php echo esc_html( $has_proof ? __( 'Upload new proof', 'learnkit' ) : __( 'Drag & drop or click to upload', 'learnkit' ) ); ?></p>
			<p style="margin:0;font-size:12px;color:#999;"><?php esc_html_e( 'JPG, PNG, or PDF — max 5 MB', 'learnkit' ); ?></p>
			<input type="file" id="lk-proof-file" accept="image/*,.pdf" style="display:none;">
		</div>

		<p id="lk-proof-name" style="margin:8px 0 0;font-size:13px;color:#555;display:none;"></p>
		<div id="lk-proof-progress" style="display:none;margin-top:10px;">
			<div style="background:#f0f0f0;border-radius:4px;height:6px;overflow:hidden;">
				<div id="lk-proof-bar" style="height:100%;background:#3b82f6;width:0%;transition:width .2s;border-radius:4px;"></div>
			</div>
		</div>
		<p id="lk-proof-msg" style="margin:8px 0 0;font-size:13px;"></p>

		<button type="button" id="lk-proof-submit" class="button button-primary" style="margin-top:12px;display:none;">
			<?php esc_html_e( 'Upload Proof', 'learnkit' ); ?>
		</button>
	</div>

	<!-- What's Next -->
	<div style="background:#f9fafb;border:1px solid #e0e0e0;border-radius:8px;padding:16px 20px;font-size:13px;color:#555;">
		<p style="margin:0 0 6px;font-weight:600;"><?php esc_html_e( 'What happens next?', 'learnkit' ); ?></p>
		<ol style="margin:0;padding-left:18px;line-height:1.8;">
			<li><?php esc_html_e( 'Complete your bank transfer for the amount shown above.', 'learnkit' ); ?></li>
			<li><?php esc_html_e( 'Upload your payment receipt or screenshot above.', 'learnkit' ); ?></li>
			<li><?php esc_html_e( 'Our team reviews and confirms your payment (usually within 24 hours).', 'learnkit' ); ?></li>
			<li><?php esc_html_e( 'You receive an email confirmation and get instant access to the course.', 'learnkit' ); ?></li>
		</ol>
	</div>

</div>

<?php
wp_enqueue_script( 'learnkit-offline-proof' );
wp_add_inline_script(
	'learnkit-offline-proof',
	'var learnkitOfflineProof = ' . wp_json_encode(
		[
			'nonce'   => (string) $nonce,
			'id'      => (string) $order->id,
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'i18n'    => [
				'uploading'                   => __( 'Uploading...', 'learnkit' ),
				'proofUploadedSuccessfullyWe' => __( 'Proof uploaded successfully. We will review it shortly.', 'learnkit' ),
				'uploadFailed'                => __( 'Upload failed.', 'learnkit' ),
				'uploadProof'                 => __( 'Upload Proof', 'learnkit' ),
				'copied'                      => __( 'Copied!', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
