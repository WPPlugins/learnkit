<?php
/**
 * Frontend — Payment Verification Form
 *
 * Rendered by the [learnkit_payment_verification] shortcode.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$banks        = \LearnKit\Modules\OfflinePayment::get_banks();
$instructions = wp_kses_post( get_option( 'learnkit_offline_payment_instructions', '' ) );
?>
<div class="lk-pv-wrap" id="lk-pv-form-wrap">

	<h2 class="lk-pv-title"><?php esc_html_e( 'Payment Verification', 'learnkit' ); ?></h2>

	<?php if ( $instructions ) : ?>
	<div class="lk-pv-instructions"><?php echo wp_kses_post( $instructions ); ?></div>
	<?php endif; ?>

	<!-- ── Success state (hidden until submit) ──────────────────────────── -->
	<div id="lk-pv-success" class="lk-pv-notice lk-pv-notice-success" style="display:none"></div>

	<!-- ── Error notice ─────────────────────────────────────────────────── -->
	<div id="lk-pv-error" class="lk-pv-notice lk-pv-notice-error" style="display:none"></div>

	<form id="lk-pv-form" enctype="multipart/form-data" novalidate>
		<?php wp_nonce_field( 'learnkit_pv_submit', 'lk_pv_nonce' ); ?>

		<!-- ── Order ID lookup ────────────────────────────────────────── -->
		<div class="lk-pv-field-group">
			<label class="lk-pv-label" for="lk-pv-order-uid">
				<?php esc_html_e( 'Order ID', 'learnkit' ); ?> <span class="lk-required">*</span>
			</label>
			<div class="lk-pv-input-row">
				<input
					type="text"
					id="lk-pv-order-uid"
					name="order_uid"
					class="lk-pv-input"
					placeholder="<?php esc_attr_e( 'e.g. LK-2025-XXXXXXXX', 'learnkit' ); ?>"
					required
				>
				<button type="button" id="lk-pv-lookup-btn" class="lk-pv-btn lk-pv-btn-secondary">
					<?php esc_html_e( 'Look Up', 'learnkit' ); ?>
				</button>
			</div>
			<p id="lk-pv-lookup-msg" class="lk-pv-hint"></p>
		</div>

		<!-- ── Auto-filled order info (shown after lookup) ──────────── -->
		<div id="lk-pv-order-info" class="lk-pv-order-info" style="display:none">
			<table class="lk-pv-info-table">
				<tr>
					<th><?php esc_html_e( 'Course', 'learnkit' ); ?></th>
					<td id="lk-pv-course-name"></td>
				</tr>
			</table>
		</div>

		<!-- ── Amount (auto-filled, read-only) ───────────────────────── -->
		<div class="lk-pv-field-group">
			<label class="lk-pv-label" for="lk-pv-amount">
				<?php esc_html_e( 'Amount', 'learnkit' ); ?>
			</label>
			<input
				type="text"
				id="lk-pv-amount"
				class="lk-pv-input"
				value=""
				placeholder="<?php esc_attr_e( 'Auto-filled after order lookup', 'learnkit' ); ?>"
				readonly
			>
			<span id="lk-pv-fee-amount" style="display:none"></span>
		</div>

		<!-- ── Student details ────────────────────────────────────────── -->
		<div class="lk-pv-field-group">
			<label class="lk-pv-label" for="lk-pv-student-name">
				<?php esc_html_e( 'Your Full Name', 'learnkit' ); ?> <span class="lk-required">*</span>
			</label>
			<input
				type="text"
				id="lk-pv-student-name"
				name="student_name"
				class="lk-pv-input"
				value="<?php echo is_user_logged_in() ? esc_attr( wp_get_current_user()->display_name ) : ''; ?>"
				required
			>
		</div>

		<div class="lk-pv-field-group">
			<label class="lk-pv-label" for="lk-pv-student-email">
				<?php esc_html_e( 'Email Address', 'learnkit' ); ?> <span class="lk-required">*</span>
			</label>
			<input
				type="email"
				id="lk-pv-student-email"
				name="student_email"
				class="lk-pv-input"
				value="<?php echo is_user_logged_in() ? esc_attr( wp_get_current_user()->user_email ) : ''; ?>"
				required
			>
		</div>

		<!-- ── Hidden fields populated by lookup ──────────────────────── -->
		<input type="hidden" name="course_id"   id="lk-pv-course-id">
		<input type="hidden" name="fee_amount"  id="lk-pv-fee-input">

		<!-- ── Bank selection ────────────────────────────────────────── -->
		<div class="lk-pv-field-group">
			<label class="lk-pv-label" for="lk-pv-bank-name">
				<?php esc_html_e( 'Bank Transferred To', 'learnkit' ); ?> <span class="lk-required">*</span>
			</label>
			<?php if ( ! empty( $banks ) ) : ?>
			<select id="lk-pv-bank-name" name="bank_name" class="lk-pv-input" required>
				<option value=""><?php esc_html_e( '— Select Bank —', 'learnkit' ); ?></option>
				<?php foreach ( $banks as $bank ) : ?>
				<option value="<?php echo esc_attr( $bank['bank_name'] ); ?>">
					<?php
					$label = $bank['bank_name'];
					if ( ! empty( $bank['account_number'] ) ) {
						$label .= ' – ' . $bank['account_number'];
					}
					echo esc_html( $label );
					?>
				</option>
				<?php endforeach; ?>
			</select>
			<?php else : ?>
			<input type="text" id="lk-pv-bank-name" name="bank_name" class="lk-pv-input" placeholder="<?php esc_attr_e( 'Enter bank name', 'learnkit' ); ?>" required>
			<?php endif; ?>
		</div>

		<!-- ── Payment date/time ─────────────────────────────────────── -->
		<div class="lk-pv-field-group">
			<label class="lk-pv-label" for="lk-pv-payment-date">
				<?php esc_html_e( 'Payment Date & Time', 'learnkit' ); ?> <span class="lk-required">*</span>
			</label>
			<input
				type="datetime-local"
				id="lk-pv-payment-date"
				name="payment_date"
				class="lk-pv-input"
				required
			>
		</div>

		<!-- ── Receipt upload ─────────────────────────────────────────── -->
		<div class="lk-pv-field-group">
			<label class="lk-pv-label" for="lk-pv-receipt">
				<?php esc_html_e( 'Payment Receipt', 'learnkit' ); ?> <span class="lk-required">*</span>
			</label>
			<div class="lk-pv-file-area" id="lk-pv-file-area">
				<input type="file" id="lk-pv-receipt" name="receipt_file" accept="image/*,.pdf" required>
				<div class="lk-pv-file-label">
					<span class="lk-pv-file-icon">&#128206;</span>
					<span id="lk-pv-file-name"><?php esc_html_e( 'Click to upload or drag & drop', 'learnkit' ); ?></span>
				</div>
			</div>
			<p class="lk-pv-hint"><?php esc_html_e( 'JPG, PNG, or PDF — max 5 MB', 'learnkit' ); ?></p>
			<div id="lk-pv-receipt-preview" style="display:none;margin-top:8px"></div>
		</div>

		<!-- ── Submit ────────────────────────────────────────────────── -->
		<div class="lk-pv-field-group">
			<button type="submit" id="lk-pv-submit-btn" class="lk-pv-btn lk-pv-btn-primary">
				<?php esc_html_e( 'Submit Verification', 'learnkit' ); ?>
			</button>
		</div>

	</form>
</div>
