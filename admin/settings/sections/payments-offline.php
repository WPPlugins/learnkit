<?php
/**
 * Settings section: Payments → Offline / Bank Transfer
 *
 * Manages: multi-bank table, instructions, QR codes, payment-verification page.
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// ── Current saved values ──────────────────────────────────────────────────
$banks        = learnkit_decode_json_by_schema( get_option( 'learnkit_offline_banks', '[]' ), learnkit_offline_banks_schema() );
if ( ! is_array( $banks ) ) $banks = [];
$instructions = get_option( 'learnkit_offline_payment_instructions', '' );

// Verification page
$pv_page_id   = (int) get_option( 'learnkit_payment_verification_page_id' );
$pv_page_url  = $pv_page_id ? get_permalink( $pv_page_id ) : '';
$pv_page_title= $pv_page_id ? get_the_title( $pv_page_id ) : '';

learnkit_heading( __( 'Offline / Bank Transfer Payment', 'learnkit' ) );
?>

<?php if ( ! get_option( 'learnkit_gateway_offline_enabled' ) ) : ?>
<div class="lk-inline-notice lk-inline-notice--warning" style="margin:0 0 18px;padding:10px 14px;border-left:4px solid #dba617;background:#fcf9e8;">
	<?php
	/* translators: %s: URL of the eCommerce Engine settings */
	$learnkit_off_hint = __( 'Offline payment is not offered at checkout yet. Switch it on under <a href="%s">Payments &gt; eCommerce Engine</a>.', 'learnkit' );
	echo wp_kses( sprintf( $learnkit_off_hint, esc_url( \LearnKit\Admin\Screens::url( 'learnkit-settings', [ 'section' => 'payments', 'sub' => 'engine' ] ) ) ), [ 'a' => [ 'href' => [] ] ] );
	?>
</div>
<?php endif; ?>

<div id="lk-offline-fields-wrap">

<!-- Bank Accounts ───────────────────────────────────────────────────────── -->
<div style="margin-bottom:24px;">
	<h3 style="margin:0 0 12px;font-size:14px;font-weight:600;"><?php esc_html_e( 'Bank Accounts', 'learnkit' ); ?></h3>

	<div style="overflow-x:auto;">
		<table style="width:100%;border-collapse:collapse;font-size:13px;">
			<thead>
				<tr style="background:#f3f4f6;">
					<th style="padding:8px 10px;text-align:left;border:1px solid #e5e7eb;white-space:nowrap;"><?php esc_html_e( 'Bank Name', 'learnkit' ); ?> <span style="color:#ef4444;">*</span></th>
					<th style="padding:8px 10px;text-align:left;border:1px solid #e5e7eb;white-space:nowrap;"><?php esc_html_e( 'Account Title', 'learnkit' ); ?> <span style="color:#ef4444;">*</span></th>
					<th style="padding:8px 10px;text-align:left;border:1px solid #e5e7eb;white-space:nowrap;"><?php esc_html_e( 'Account Number', 'learnkit' ); ?> <span style="color:#ef4444;">*</span></th>
					<th style="padding:8px 10px;text-align:left;border:1px solid #e5e7eb;white-space:nowrap;"><?php esc_html_e( 'SWIFT / IFSC', 'learnkit' ); ?></th>
					<th style="padding:8px 10px;text-align:left;border:1px solid #e5e7eb;white-space:nowrap;"><?php esc_html_e( 'IBAN', 'learnkit' ); ?></th>
					<th style="padding:8px 10px;text-align:left;border:1px solid #e5e7eb;white-space:nowrap;"><?php esc_html_e( 'QR Code', 'learnkit' ); ?></th>
					<th style="padding:8px 10px;border:1px solid #e5e7eb;width:36px;"></th>
				</tr>
			</thead>
			<tbody id="lk-banks-tbody">
				<?php

				// Reusable PHP helper to render a bank row
				$render_bank_row = function( $bank = [] ) {
					$qr_url = $bank['qr_code_url'] ?? '';
					?>
					<tr class="lk-bank-row">
						<td style="padding:6px;border:1px solid #e5e7eb;"><input type="text" class="lk-bank-field lk-input" style="width:100%;min-width:120px;" data-field="bank_name"       value="<?php echo esc_attr( $bank['bank_name']       ?? '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. HBL', 'learnkit' ); ?>" required></td>
						<td style="padding:6px;border:1px solid #e5e7eb;"><input type="text" class="lk-bank-field lk-input" style="width:100%;min-width:120px;" data-field="account_title"  value="<?php echo esc_attr( $bank['account_title']  ?? '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. John Doe', 'learnkit' ); ?>" required></td>
						<td style="padding:6px;border:1px solid #e5e7eb;"><input type="text" class="lk-bank-field lk-input" style="width:100%;min-width:130px;" data-field="account_number" value="<?php echo esc_attr( $bank['account_number'] ?? '' ); ?>" placeholder="<?php esc_attr_e( '0000-0000-0000', 'learnkit' ); ?>" required></td>
						<td style="padding:6px;border:1px solid #e5e7eb;"><input type="text" class="lk-bank-field lk-input" style="width:100%;min-width:100px;" data-field="swift"          value="<?php echo esc_attr( $bank['swift']          ?? '' ); ?>" placeholder="XXXXXX"></td>
						<td style="padding:6px;border:1px solid #e5e7eb;"><input type="text" class="lk-bank-field lk-input" style="width:100%;min-width:100px;" data-field="iban"           value="<?php echo esc_attr( $bank['iban']           ?? '' ); ?>" placeholder="XX00…"></td>
						<td class="lk-bank-qr-cell" style="padding:6px;border:1px solid #e5e7eb;text-align:center;min-width:100px;">
							<input type="hidden" class="lk-bank-field" data-field="qr_code_url" value="<?php echo esc_attr( $qr_url ); ?>">
							<input type="hidden" class="lk-bank-field" data-field="qr_code_id"  value="<?php echo esc_attr( $bank['qr_code_id'] ?? 0 ); ?>">
							<img class="lk-bank-qr-thumb" src="<?php echo esc_url( $qr_url ); ?>" alt="" style="<?php echo $qr_url ? '' : 'display:none;'; ?>width:48px;height:48px;object-fit:contain;display:<?php echo $qr_url ? 'block' : 'none'; ?>;margin:0 auto 4px;">
							<div class="lk-bank-qr-btns" style="display:flex;flex-direction:column;gap:4px;align-items:center;">
								<button type="button" class="button button-small lk-bank-qr-upload"><?php esc_html_e( 'Upload QR', 'learnkit' ); ?></button>
								<button type="button" class="button button-small lk-bank-qr-remove<?php echo $qr_url ? '' : ' hidden'; ?>"><?php esc_html_e( 'Remove', 'learnkit' ); ?></button>
							</div>
						</td>
						<td style="padding:6px;border:1px solid #e5e7eb;text-align:center;">
							<button type="button" class="button button-small lk-bank-delete-row" title="<?php esc_attr_e( 'Delete row', 'learnkit' ); ?>">&#x2715;</button>
						</td>
					</tr>
					<?php
				};

				if ( ! empty( $banks ) ) {
					foreach ( $banks as $bank ) {
						$render_bank_row( $bank );
					}
				} else {
					$render_bank_row();
				}
				?>
			</tbody>
			<tfoot>
				<tr>
					<td colspan="7" style="padding:0;border:1px solid #e5e7eb;border-top:2px dashed #d1d5db;">
						<button type="button" id="lk-banks-add-row"
						        style="width:100%;padding:10px;background:#f9fafb;border:none;cursor:pointer;font-size:13px;color:#6366f1;font-weight:600;display:flex;align-items:center;justify-content:center;gap:6px;transition:background .15s;"
						        onmouseover="this.style.background='#f0ebff'" onmouseout="this.style.background='#f9fafb'">
							<span style="font-size:18px;line-height:1;">＋</span>
							<?php esc_html_e( 'Add Another Bank Account', 'learnkit' ); ?>
						</button>
					</td>
				</tr>
			</tfoot>
		</table>
	</div>
	<!-- Serialised JSON sent with form -->
	<input type="hidden" name="learnkit_offline_banks" id="lk-banks-json" value="<?php echo esc_attr( wp_json_encode( $banks ) ); ?>">
	<p style="font-size:12px;color:#6b7280;margin:6px 0 0;"><?php esc_html_e( 'Fields marked * are required.', 'learnkit' ); ?></p>
</div>

<!-- Payment Instructions ─────────────────────────────────────────────────── -->
<div style="margin-bottom:24px;">
	<h3 style="margin:0 0 8px;font-size:14px;font-weight:600;"><?php esc_html_e( 'Payment Instructions', 'learnkit' ); ?></h3>
	<p style="margin:0 0 10px;font-size:12px;color:#6b7280;"><?php esc_html_e( 'Displayed to the student on the checkout page after selecting offline payment.', 'learnkit' ); ?></p>
	<textarea name="learnkit_offline_payment_instructions" rows="5" style="width:100%;font-size:13px;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;resize:vertical;"><?php echo esc_textarea( $instructions ); ?></textarea>
</div>

<!-- Payment Verification Page ───────────────────────────────────────────── -->
<?php
$lk_pv_module_active = \LearnKit\Core\ModuleRegistry::is_active( 'payment-verification' );
$lk_pv_addons_url    = admin_url( 'admin.php?page=learnkit-addons#payment-verification' );
?>
<div style="margin-bottom:8px;">
	<h3 style="margin:0 0 8px;font-size:14px;font-weight:600;"><?php esc_html_e( 'Payment Verification Page', 'learnkit' ); ?></h3>
	<p style="margin:0 0 10px;font-size:12px;color:#6b7280;"><?php esc_html_e( 'A public page where students can submit proof of their offline payment for admin review.', 'learnkit' ); ?></p>

	<?php if ( ! $lk_pv_module_active ) : ?>
		<?php if ( $pv_page_id && $pv_page_url ) : ?>
		<div style="display:flex;align-items:center;gap:10px;padding:10px 14px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;margin-bottom:10px;">
			<span class="dashicons dashicons-yes-alt" style="color:#16a34a;font-size:20px;width:20px;height:20px;"></span>
			<div>
				<strong style="font-size:13px;"><?php echo esc_html( $pv_page_title ); ?></strong>
				<a href="<?php echo esc_url( $pv_page_url ); ?>" target="_blank" style="margin-left:8px;font-size:12px;"><?php echo esc_url( $pv_page_url ); ?></a>
			</div>
		</div>
		<?php endif; ?>
		<div style="padding:12px 14px;background:#fef3c7;border:1px solid #fcd34d;border-radius:6px;">
			<p style="margin:0 0 6px;font-size:13px;color:#92400e;font-weight:600;">
				<?php esc_html_e( 'Payment Verification add-on is disabled.', 'learnkit' ); ?>
			</p>
			<p style="margin:0 0 10px;font-size:12px;color:#92400e;">
				<?php esc_html_e( 'Enable the Payment Verification add-on to let students submit their offline payment proof on a public page and sync bank details to it.', 'learnkit' ); ?>
			</p>
			<a href="<?php echo esc_url( $lk_pv_addons_url ); ?>" class="lk-btn lk-btn-primary lk-btn-sm">
				<?php esc_html_e( 'Enable Payment Verification Add-on →', 'learnkit' ); ?>
			</a>
		</div>
	<?php elseif ( $pv_page_id && $pv_page_url ) : ?>
	<div style="display:flex;align-items:center;gap:10px;padding:10px 14px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;margin-bottom:10px;">
		<span class="dashicons dashicons-yes-alt" style="color:#16a34a;font-size:20px;width:20px;height:20px;"></span>
		<div>
			<strong style="font-size:13px;"><?php echo esc_html( $pv_page_title ); ?></strong>
			<a href="<?php echo esc_url( $pv_page_url ); ?>" target="_blank" style="margin-left:8px;font-size:12px;"><?php echo esc_url( $pv_page_url ); ?></a>
		</div>
	</div>
	<div style="display:flex;gap:8px;align-items:center;">
		<button type="button" id="lk-pv-sync-banks" class="lk-btn lk-btn-ghost lk-btn-sm"><?php esc_html_e( 'Sync Banks to Page', 'learnkit' ); ?></button>
		<span id="lk-pv-sync-msg" style="font-size:12px;"></span>
	</div>
	<?php else : ?>
	<div style="display:flex;gap:8px;align-items:center;">
		<button type="button" id="lk-pv-create-page" class="lk-btn lk-btn-primary lk-btn-sm"><?php esc_html_e( 'Generate Verification Page', 'learnkit' ); ?></button>
		<span id="lk-pv-create-msg" style="font-size:12px;"></span>
	</div>
	<p style="font-size:12px;color:#6b7280;margin:6px 0 0;"><?php esc_html_e( 'Automatically creates a page with the payment verification shortcode.', 'learnkit' ); ?></p>
	<?php endif; ?>
</div>

</div><!-- #lk-offline-fields-wrap -->

<!-- Review Pending Payments link ─────────────────────────────────────────── -->
<?php
global $wpdb;
$pending_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_orders WHERE gateway = 'offline' AND status = 'processing'" ); // phpcs:ignore
?>
<div style="margin-top:20px;padding:14px 16px;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
	<div style="display:flex;align-items:center;gap:10px;">
		<span class="dashicons dashicons-clock" style="font-size:22px;width:22px;height:22px;color:#d97706;"></span>
		<div>
			<strong style="font-size:13px;color:#92400e;"><?php esc_html_e( 'Pending Offline Payments', 'learnkit' ); ?></strong>
			<p style="margin:2px 0 0;font-size:12px;color:#78350f;">
				<?php
				/* translators: %d: number of orders */
				echo esc_html( sprintf( __( '%d order(s) awaiting your review and approval.', 'learnkit' ), $pending_count ) );
				?>
			</p>
		</div>
	</div>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-offline-payments' ) ); ?>" class="lk-btn lk-btn-primary lk-btn-sm">
		<?php esc_html_e( 'Review Payments →', 'learnkit' ); ?>
	</a>
</div>

