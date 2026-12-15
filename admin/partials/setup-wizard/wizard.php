<?php
/**
 * Admin — Setup Wizard (3 steps).
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$admin_email    = get_option( 'learnkit_admin_email', get_option( 'admin_email' ) );
$institute_name = get_option( 'learnkit_institute_name', get_bloginfo( 'name' ) );
$currency       = get_option( 'learnkit_currency', 'USD' );
$cur_symbol     = get_option( 'learnkit_currency_symbol', '$' );
$cur_position   = learnkit_get_currency_position();
$reg_open       = (int) get_option( 'users_can_register', 1 );

$page_defs      = \LearnKit\Modules\AuthPages::get_all_page_definitions();

// Group pages: core (always shown) + one group per active module that owns pages
$core_pages   = [];
$module_pages = [];
foreach ( $page_defs as $opt_key => $def ) {
	$req = $def['requires_module'] ?? null;
	$pid = (int) get_option( $opt_key, 0 );
	$row = [
		'option_key' => $opt_key,
		'title'      => $def['title'],
		'desc'       => $def['desc'] ?? '',
		'icon'       => $def['icon'] ?? '📄',
		'page_id'    => ( $pid && get_post( $pid ) && 'publish' === get_post_status( $pid ) ) ? $pid : 0,
		'edit_url'   => $pid ? get_edit_post_link( $pid, 'url' ) : '',
		'view_url'   => $pid ? get_permalink( $pid ) : '',
	];
	if ( $req === null ) {
		$core_pages[] = $row;
	} elseif ( \LearnKit\Core\ModuleRegistry::is_active( $req ) ) {
		$module_pages[ $req ][] = $row;
	}
}

// Friendly module labels (lookup from registry)
$registry_labels = [];
if ( class_exists( '\LearnKit\Core\ModuleRegistry' ) ) {
	foreach ( \LearnKit\Core\ModuleRegistry::labels() as $learnkit_module_id => $learnkit_module_label ) {
		$registry_labels[ $learnkit_module_id ] = $learnkit_module_label['name'];
	}
}

// $nonce / $create_nonce / $ajax_url are passed to JS via wp_localize_script
// (see \LearnKit\Admin\Admin::enqueue_scripts → `learnkitSetupWizard`).
//
// Critical CSS is now emitted inside <head> via admin_print_styles
// (\LearnKit\Admin\Admin::print_wizard_critical_css). Inlining it here in the body
// worked in practice but violated the "CSS must be in <head>" contract —
// move along, nothing to inline here.
$wizard_done     = (string) get_option( 'learnkit_setup_wizard_completed', '' );
?>
<div class="wrap learnkit-page lk-wizard-page">
	<div class="lk-main-card" style="max-width:920px;margin:24px auto;">

		<div class="lk-card-page-header">
			<div class="lk-card-page-header-main">
				<h1 class="lk-page-title"><?php esc_html_e( 'Setup Wizard', 'learnkit' ); ?></h1>
				<?php if ( $wizard_done ) : ?>
				<span class="lk-status-pill lk-status-pill--published" style="margin-left:8px;">
					<?php esc_html_e( 'Already completed — re-running won’t overwrite existing pages', 'learnkit' ); ?>
				</span>
				<?php endif; ?>
			</div>
		</div>

		<!-- Stepper -->
		<div class="lk-wizard-stepper">
			<div class="lk-wizard-step lk-wizard-step--active" data-step="1">
				<span class="lk-wizard-step-num">1</span>
				<span class="lk-wizard-step-label"><?php esc_html_e( 'Identity', 'learnkit' ); ?></span>
			</div>
			<div class="lk-wizard-step-sep"></div>
			<div class="lk-wizard-step" data-step="2">
				<span class="lk-wizard-step-num">2</span>
				<span class="lk-wizard-step-label"><?php esc_html_e( 'Basic Settings', 'learnkit' ); ?></span>
			</div>
			<div class="lk-wizard-step-sep"></div>
			<div class="lk-wizard-step" data-step="3">
				<span class="lk-wizard-step-num">3</span>
				<span class="lk-wizard-step-label"><?php esc_html_e( 'Pages', 'learnkit' ); ?></span>
			</div>
		</div>

		<!-- Step 1 -->
		<div class="lk-wizard-pane" data-pane="1">
			<h2 style="margin-top:0;"><?php esc_html_e( 'Tell us about your institute', 'learnkit' ); ?></h2>
			<p style="color:#6b7280;"><?php esc_html_e( 'We’ll use this for system emails and student-facing labels.', 'learnkit' ); ?></p>

			<label class="lk-wizard-label"><?php esc_html_e( 'Institute Name', 'learnkit' ); ?></label>
			<input type="text" id="lk-wiz-institute" class="regular-text" value="<?php echo esc_attr( $institute_name ); ?>" placeholder="<?php esc_attr_e( 'e.g. Acme Academy', 'learnkit' ); ?>">

			<label class="lk-wizard-label" style="margin-top:14px;"><?php esc_html_e( 'Admin Email', 'learnkit' ); ?></label>
			<input type="email" id="lk-wiz-email" class="regular-text" value="<?php echo esc_attr( $admin_email ); ?>" placeholder="admin@example.com">

			<div class="lk-wizard-actions">
				<span></span>
				<button type="button" class="button button-primary lk-wiz-next" data-from="1"><?php esc_html_e( 'Next', 'learnkit' ); ?> →</button>
			</div>
		</div>

		<!-- Step 2 -->
		<div class="lk-wizard-pane" data-pane="2" style="display:none;">
			<h2 style="margin-top:0;"><?php esc_html_e( 'Basic Settings', 'learnkit' ); ?></h2>
			<p style="color:#6b7280;"><?php esc_html_e( 'You can fine-tune everything later from Settings.', 'learnkit' ); ?></p>

			<div class="lk-wizard-grid">
				<div>
					<label class="lk-wizard-label"><?php esc_html_e( 'Currency', 'learnkit' ); ?></label>
					<select id="lk-wiz-currency">
						<?php
						$currencies = [
							'USD' => 'USD — US Dollar ($)',
							'EUR' => 'EUR — Euro (€)',
							'GBP' => 'GBP — British Pound (£)',
							'JPY' => 'JPY — Japanese Yen (¥)',
							'CNY' => 'CNY — Chinese Yuan (¥)',
							'HKD' => 'HKD — Hong Kong Dollar (HK$)',
							'SGD' => 'SGD — Singapore Dollar (S$)',
							'AUD' => 'AUD — Australian Dollar (A$)',
							'NZD' => 'NZD — New Zealand Dollar (NZ$)',
							'CAD' => 'CAD — Canadian Dollar (C$)',
							'CHF' => 'CHF — Swiss Franc (Fr)',
							'SEK' => 'SEK — Swedish Krona (kr)',
							'NOK' => 'NOK — Norwegian Krone (kr)',
							'DKK' => 'DKK — Danish Krone (kr)',
							'PLN' => 'PLN — Polish Złoty (zł)',
							'CZK' => 'CZK — Czech Koruna (Kč)',
							'HUF' => 'HUF — Hungarian Forint (Ft)',
							'RON' => 'RON — Romanian Leu (lei)',
							'BGN' => 'BGN — Bulgarian Lev (лв)',
							'RUB' => 'RUB — Russian Ruble (₽)',
							'UAH' => 'UAH — Ukrainian Hryvnia (₴)',
							'TRY' => 'TRY — Turkish Lira (₺)',
							'ILS' => 'ILS — Israeli Shekel (₪)',
							'AED' => 'AED — UAE Dirham (د.إ)',
							'SAR' => 'SAR — Saudi Riyal (﷼)',
							'QAR' => 'QAR — Qatari Riyal (ر.ق)',
							'KWD' => 'KWD — Kuwaiti Dinar (د.ك)',
							'BHD' => 'BHD — Bahraini Dinar (.د.ب)',
							'OMR' => 'OMR — Omani Rial (ر.ع.)',
							'EGP' => 'EGP — Egyptian Pound (E£)',
							'ZAR' => 'ZAR — South African Rand (R)',
							'NGN' => 'NGN — Nigerian Naira (₦)',
							'KES' => 'KES — Kenyan Shilling (KSh)',
							'GHS' => 'GHS — Ghanaian Cedi (₵)',
							'MAD' => 'MAD — Moroccan Dirham (د.م.)',
							'INR' => 'INR — Indian Rupee (₹)',
							'PKR' => 'PKR — Pakistani Rupee (₨)',
							'BDT' => 'BDT — Bangladeshi Taka (৳)',
							'LKR' => 'LKR — Sri Lankan Rupee (Rs)',
							'NPR' => 'NPR — Nepalese Rupee (Rs)',
							'IDR' => 'IDR — Indonesian Rupiah (Rp)',
							'MYR' => 'MYR — Malaysian Ringgit (RM)',
							'THB' => 'THB — Thai Baht (฿)',
							'VND' => 'VND — Vietnamese Đồng (₫)',
							'PHP' => 'PHP — Philippine Peso (₱)',
							'KRW' => 'KRW — South Korean Won (₩)',
							'TWD' => 'TWD — Taiwan Dollar (NT$)',
							'BRL' => 'BRL — Brazilian Real (R$)',
							'MXN' => 'MXN — Mexican Peso ($)',
							'ARS' => 'ARS — Argentine Peso ($)',
							'CLP' => 'CLP — Chilean Peso ($)',
							'COP' => 'COP — Colombian Peso ($)',
							'PEN' => 'PEN — Peruvian Sol (S/)',
							'ISK' => 'ISK — Icelandic Króna (kr)',
						];
						if ( ! isset( $currencies[ $currency ] ) && $currency ) {
							$currencies[ $currency ] = $currency;
						}
						foreach ( $currencies as $code => $label ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $currency, $code ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div>
					<label class="lk-wizard-label"><?php esc_html_e( 'Currency Symbol', 'learnkit' ); ?></label>
					<input type="text" id="lk-wiz-symbol" class="regular-text" value="<?php echo esc_attr( $cur_symbol ); ?>" maxlength="4">
				</div>
				<div>
					<label class="lk-wizard-label"><?php esc_html_e( 'Symbol Position', 'learnkit' ); ?></label>
					<select id="lk-wiz-position">
						<option value="before" <?php selected( $cur_position, 'before' ); ?>><?php esc_html_e( 'Left (e.g. $99)', 'learnkit' ); ?></option>
						<option value="after"  <?php selected( $cur_position, 'after' ); ?>><?php esc_html_e( 'Right (e.g. 99$)', 'learnkit' ); ?></option>
					</select>
				</div>
			</div>

			<label class="lk-wiz-toggle-row">
				<input type="checkbox" id="lk-wiz-reg" <?php checked( $reg_open, 1 ); ?>>
				<span>
					<strong><?php esc_html_e( 'Allow public student registration', 'learnkit' ); ?></strong>
					<span style="display:block;font-size:12px;color:#6b7280;margin-top:2px;">
						<?php esc_html_e( 'When off, only admins can create accounts.', 'learnkit' ); ?>
					</span>
				</span>
			</label>

			<div class="lk-wizard-actions">
				<button type="button" class="button lk-wiz-back" data-from="2"><?php esc_html_e( '← Back', 'learnkit' ); ?></button>
				<button type="button" class="button button-primary lk-wiz-next" data-from="2"><?php esc_html_e( 'Next', 'learnkit' ); ?> →</button>
			</div>
		</div>

		<!-- Step 3 -->
		<div class="lk-wizard-pane" data-pane="3" style="display:none;">
			<h2 style="margin-top:0;"><?php esc_html_e( 'Create Required Pages', 'learnkit' ); ?></h2>
			<p style="color:#6b7280;">
				<?php esc_html_e( 'Pages already linked are marked as done and cannot be re-created. Use "Create All Missing Pages" for one-click setup, or create individual ones.', 'learnkit' ); ?>
			</p>

			<!-- One-click bulk creation -->
			<div class="lk-wiz-bulk-row">
				<div class="lk-wiz-bulk-row__info">
					<strong><?php esc_html_e( 'Create All Missing Pages', 'learnkit' ); ?></strong>
					<span><?php esc_html_e( 'Bulk-generate every required page in one click. Already-linked pages are skipped automatically.', 'learnkit' ); ?></span>
				</div>
				<button type="button" class="button button-primary lk-wiz-create-all">
					<span class="dashicons dashicons-superhero" aria-hidden="true"></span>
					<?php esc_html_e( 'Create All Pages', 'learnkit' ); ?>
				</button>
			</div>

			<!-- Inline progress (shown only while / after Create All Pages runs) -->
			<div id="lk-wiz-create-progress" hidden>
				<div class="lk-wiz-prog-header">
					<span id="lk-wiz-prog-label"></span>
					<span id="lk-wiz-prog-count"></span>
				</div>
				<div class="lk-wiz-prog-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="lk-wiz-prog-track">
					<div class="lk-wiz-prog-fill" id="lk-wiz-prog-fill"></div>
				</div>
			</div>

			<?php
			$render_rows = function( $rows ) {
				foreach ( $rows as $p ) :
					$done = ! empty( $p['page_id'] );
				?>
				<div class="lk-page-modal-row<?php echo $done ? ' lk-page-modal-row--done' : ''; ?>" data-opt="<?php echo esc_attr( $p['option_key'] ); ?>">
					<div class="lk-page-modal-icon"><?php echo esc_html( $p['icon'] ); ?></div>
					<div class="lk-page-modal-meta">
						<div class="lk-page-modal-title"><?php echo esc_html( $p['title'] ); ?></div>
						<div class="lk-page-modal-desc"><?php echo esc_html( $p['desc'] ); ?></div>
					</div>
					<?php if ( $done ) : ?>
						<span class="lk-wiz-done-badge">✓ <?php esc_html_e( 'Created', 'learnkit' ); ?></span>
						<a target="_blank" class="lk-page-modal-link" href="<?php echo esc_url( $p['edit_url'] ); ?>"><?php esc_html_e( 'Edit', 'learnkit' ); ?></a>
					<?php else : ?>
						<button type="button" class="button button-primary lk-wiz-create-btn"><?php esc_html_e( 'Create Page', 'learnkit' ); ?></button>
					<?php endif; ?>
				</div>
				<?php endforeach;
			};
			?>

			<h3 class="lk-wiz-group-heading"><?php esc_html_e( 'Core Pages', 'learnkit' ); ?></h3>
			<div class="lk-page-modal-rows"><?php $render_rows( $core_pages ); ?></div>

			<?php if ( $module_pages ) : foreach ( $module_pages as $mod_id => $rows ) : ?>
			<h3 class="lk-wiz-group-heading">
				<?php echo esc_html( $registry_labels[ $mod_id ] ?? ucwords( str_replace( '-', ' ', $mod_id ) ) ); ?>
				<span style="font-weight:400;color:#6b7280;font-size:12px;">— <?php esc_html_e( 'active module', 'learnkit' ); ?></span>
			</h3>
			<div class="lk-page-modal-rows"><?php $render_rows( $rows ); ?></div>
			<?php endforeach; endif; ?>

			<div class="lk-wizard-actions">
				<button type="button" class="button lk-wiz-back" data-from="3"><?php esc_html_e( '← Back', 'learnkit' ); ?></button>
				<button type="button" class="button button-primary lk-wiz-finish"><?php esc_html_e( 'Finish', 'learnkit' ); ?></button>
			</div>
		</div>

	</div>
</div>
