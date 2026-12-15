<?php
/**
 * Payment Verification Add-on
 *
 * Provides a frontend form ([learnkit_payment_verification]) where students can
 * submit their offline payment receipts for admin review.
 *
 * DB table: {prefix}learnkit_payment_verifications
 *
 * AJAX actions (public):
 *   learnkit_pv_get_order   — look up order by UID to auto-fill the form
 *   learnkit_pv_submit      — submit a verification with receipt upload
 *
 * AJAX actions (admin):
 *   learnkit_pv_action      — approve / reject / cancel / fail a submission
 *   learnkit_pv_create_page — generate the verification page
 *   learnkit_pv_sync_banks  — sync bank list (no-op, banks read live)
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PaymentVerification {

	const TABLE = 'learnkit_payment_verifications';

	// ── Module Active Check ────────────────────────────────────────────────

	public static function is_module_active() {
		return \LearnKit\Core\ModuleRegistry::is_active( 'payment-verification' );
	}

	// ── Hook Registration ─────────────────────────────────────────────────

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		// Shortcode.
		add_shortcode( 'learnkit_payment_verification', [ $this, 'render_shortcode' ] );

		// Enqueue frontend assets
		$loader->add_action( 'wp_enqueue_scripts', $this, 'enqueue_frontend_assets' );

		// Student AJAX: logged-in only. Every order belongs to a user (checkout requires an
		// account), so a visitor never has an order of their own to look up or verify.
		$loader->add_action( 'wp_ajax_learnkit_pv_get_order',        $this, 'ajax_get_order' );
		$loader->add_action( 'wp_ajax_learnkit_pv_submit',            $this, 'ajax_submit' );

		// Admin AJAX
		$loader->add_action( 'wp_ajax_learnkit_pv_action',       $this, 'ajax_admin_action' );
		$loader->add_action( 'wp_ajax_learnkit_pv_create_page',  $this, 'ajax_create_page' );
		$loader->add_action( 'wp_ajax_learnkit_pv_sync_banks',   $this, 'ajax_sync_banks' );

		// Enqueue admin assets on payment confirmations page
		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_admin_assets' );

		// Track bank list changes so we can nudge admin to sync the verification page.
		$loader->add_action( 'update_option_learnkit_offline_banks', $this, 'on_banks_updated', 10, 2 );
		$loader->add_action( 'add_option_learnkit_offline_banks',    $this, 'on_banks_added',   10, 2 );

		// Render the "sync required" admin notice on LearnKit screens.
		$loader->add_action( 'admin_notices', $this, 'maybe_render_sync_notice' );
	}

	// ── Bank change tracking ─────────────────────────────────────────────

	const SYNC_FLAG_OPTION  = 'learnkit_offline_banks_needs_sync';
	const SYNC_HASH_OPTION  = 'learnkit_offline_banks_synced_hash';

	/**
	 * Stable hash of the current bank list (order + fields matter).
	 */
	private static function banks_hash( $raw ) {
		if ( ! is_string( $raw ) ) {
			$raw = wp_json_encode( $raw );
		}
		$decoded = json_decode( $raw, true );
		return md5( wp_json_encode( is_array( $decoded ) ? $decoded : [] ) );
	}

	public function on_banks_updated( $old_value, $new_value ) {
		if ( self::banks_hash( $old_value ) === self::banks_hash( $new_value ) ) {
			return;
		}
		update_option( self::SYNC_FLAG_OPTION, 1 );
	}

	public function on_banks_added( $option, $value ) {
		update_option( self::SYNC_FLAG_OPTION, 1 );
	}

	/**
	 * Show a "banks changed — sync required" notice on LearnKit admin pages
	 * when Payment Verification is active and the bank list has changed
	 * since the last sync.
	 */
	public function maybe_render_sync_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! self::is_module_active() ) {
			return;
		}
		if ( ! get_option( self::SYNC_FLAG_OPTION, 0 ) ) {
			return;
		}
		// Only show on LearnKit screens to avoid noise elsewhere.
		$page = \LearnKit\Admin\Screens::current();
		if ( '' === $page || 0 !== strpos( $page, 'learnkit' ) ) {
			return;
		}

		$settings_url = \LearnKit\Admin\Screens::url( 'learnkit-settings', [ 'section' => 'payments', 'sub' => 'offline' ] );
		$nonce        = wp_create_nonce( 'learnkit_pv_admin' );
		?>
		<div class="notice notice-warning is-dismissible lk-pv-sync-notice" style="border-left-color:#f59e0b;">
			<p style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:8px 0;">
				<span class="dashicons dashicons-update" style="color:#f59e0b;"></span>
				<strong><?php esc_html_e( 'Bank list changed', 'learnkit' ); ?></strong>
				<span><?php esc_html_e( 'Sync the Payment Confirmation page so the form shows the latest bank accounts.', 'learnkit' ); ?></span>
				<button type="button" class="button button-primary lk-pv-sync-now" data-nonce="<?php echo esc_attr( $nonce ); ?>">
					<?php esc_html_e( 'Sync Now', 'learnkit' ); ?>
				</button>
				<a href="<?php echo esc_url( $settings_url ); ?>" class="button button-secondary">
					<?php esc_html_e( 'Review Banks', 'learnkit' ); ?>
				</a>
			</p>
		</div>
		<?php
		wp_enqueue_script( 'learnkit-pv-sync-notice' );
		wp_add_inline_script(
			'learnkit-pv-sync-notice',
			'var learnkitPvSyncNotice = ' . wp_json_encode(
				[
					'i18n' => [
						'syncing'    => __( 'Syncing…', 'learnkit' ),
						'syncNow'    => __( 'Sync Now', 'learnkit' ),
						'syncFailed' => __( 'Sync failed.', 'learnkit' ),
					],
				]
			) . ';',
			'before'
		);
	}

	// ── Asset Enqueue ─────────────────────────────────────────────────────

	public function enqueue_frontend_assets() {
		$page_id = (int) get_option( 'learnkit_payment_verify_page_id', 0 );
		if ( ! $page_id || ! is_page( $page_id ) ) {
			return;
		}

		wp_enqueue_style(
			'learnkit-payment-verify',
			LEARNKIT_PLUGIN_URL . 'public/css/learnkit-payment-verify.css',
			[],
			LEARNKIT_VERSION
		);

		wp_enqueue_script(
			'learnkit-payment-verify',
			LEARNKIT_PLUGIN_URL . 'public/js/learnkit-payment-verify.js',
			[ 'jquery' ],
			LEARNKIT_VERSION,
			true
		);

		wp_localize_script( 'learnkit-payment-verify', 'learnkitPV', [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'learnkit_pv_submit' ),
			'i18n'    => [
				'lookingUp'      => __( 'Looking up order…',            'learnkit' ),
				'submitting'     => __( 'Submitting…',                  'learnkit' ),
				'submitted'      => __( 'Verification submitted! We will review and confirm your enrollment shortly.', 'learnkit' ),
				'orderNotFound'  => __( 'Order not found.',             'learnkit' ),
				'fileTooLarge'   => __( 'File is too large. Max 5 MB.', 'learnkit' ),
				'invalidFile'    => __( 'Only JPG, PNG, or PDF allowed.','learnkit' ),
				'requiredFields' => __( 'Please fill all required fields.', 'learnkit' ),
				'error'          => __( 'Something went wrong. Please try again.', 'learnkit' ),
			],
		] );
	}

	public function enqueue_admin_assets( $hook ) {
		// "Bank list changed" notice script: enqueued by maybe_render_sync_notice() on LearnKit screens.
		if ( false !== strpos( $hook, 'learnkit' ) ) {
			wp_register_script( 'learnkit-pv-sync-notice', LEARNKIT_PLUGIN_URL . 'admin/js/learnkit-pv-sync-notice.js', [ 'jquery' ], LEARNKIT_VERSION, true );
		}

		// Load only on the Payment Confirmations sub-menu page
		if ( strpos( $hook, 'learnkit-payment-confirmations' ) === false ) {
			return;
		}

		wp_enqueue_style(
			'learnkit-payment-confirmations',
			LEARNKIT_PLUGIN_URL . 'admin/css/learnkit-payment-confirmations.css',
			[],
			LEARNKIT_VERSION
		);

		wp_enqueue_script(
			'learnkit-payment-confirmations',
			LEARNKIT_PLUGIN_URL . 'admin/js/learnkit-payment-confirmations.js',
			[ 'jquery' ],
			LEARNKIT_VERSION,
			true
		);

		wp_localize_script( 'learnkit-payment-confirmations', 'learnkitPVAdmin', [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'learnkit_pv_admin' ),
			'i18n'    => [
				'processing'   => __( 'Processing…',              'learnkit' ),
				'confirmAct'   => __( 'Are you sure?',            'learnkit' ),
				'approved'     => __( 'Approved.',                'learnkit' ),
				'rejected'     => __( 'Rejected.',                'learnkit' ),
				'cancelled'    => __( 'Cancelled.',               'learnkit' ),
				'failed'       => __( 'Marked as failed.',        'learnkit' ),
				'error'        => __( 'Action failed.',           'learnkit' ),
				'noteLabel'    => __( 'Admin note (optional):',   'learnkit' ),
			],
		] );
	}

	// ── Shortcode ─────────────────────────────────────────────────────────

	public function render_shortcode( $atts ) {
		if ( ! self::is_module_active() ) {
			return '';
		}

		ob_start();
		include LEARNKIT_PLUGIN_DIR . 'public/partials/payment-verify-form.php';
		return ob_get_clean();
	}

	/**
	 * The order with this UID if the current user is its buyer or a payments manager; otherwise
	 * the request ends with the same "not found" either way (no way to probe other orders).
	 *
	 * @param string $uid Order UID.
	 * @return object Order row.
	 */
	private function own_order_or_exit( string $uid ) {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( __( 'Please log in to verify your payment.', 'learnkit' ), 401 );
		}
		global $wpdb;
		$order = $uid ? $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}learnkit_orders WHERE order_uid = %s LIMIT 1",
				$uid
			)
		) : null;
		if ( ! $order || ( (int) $order->user_id !== get_current_user_id() && ! current_user_can( 'learnkit_manage_payments' ) ) ) {
			wp_send_json_error( __( 'Order not found.', 'learnkit' ), 404 );
		}
		return $order;
	}

	// ── AJAX: Get Order (the buyer's own order — auto-fill) ───────────────

	public function ajax_get_order() {
		check_ajax_referer( 'learnkit_pv_submit', 'nonce' );

		$uid = sanitize_text_field( wp_unslash( $_POST['order_uid'] ?? '' ) );
		if ( ! $uid ) {
			wp_send_json_error( __( 'Order ID is required.', 'learnkit' ) );
		}

		$order   = $this->own_order_or_exit( $uid );
		$student = get_userdata( $order->user_id );
		$data    = [
			'order_uid'      => $order->order_uid,
			'course_id'      => (int) $order->course_id,
			'course_name'    => $order->course_id ? get_the_title( $order->course_id ) : '',
			'fee_amount'     => number_format( (float) $order->total, 2, '.', '' ),
			'currency'       => $order->currency,
			'student_name'   => $student ? $student->display_name : '',
			'student_email'  => $student ? $student->user_email   : '',
			'order_status'   => $order->status,
		];

		wp_send_json_success( $data );
	}

	// ── AJAX: Submit Verification (public) ───────────────────────────────

	public function ajax_submit() {
		check_ajax_referer( 'learnkit_pv_submit', 'nonce' );

		// Required fields
		$order_uid    = sanitize_text_field( wp_unslash( $_POST['order_uid']     ?? '' ) );
		$student_name = sanitize_text_field( wp_unslash( $_POST['student_name']  ?? '' ) );
		$student_email= sanitize_email(      wp_unslash( $_POST['student_email'] ?? '' ) );
		$bank_name    = sanitize_text_field( wp_unslash( $_POST['bank_name']     ?? '' ) );
		$payment_date = sanitize_text_field( wp_unslash( $_POST['payment_date']  ?? '' ) );

		if ( ! $order_uid || ! $bank_name || ! $payment_date ) {
			wp_send_json_error( __( 'Please fill all required fields.', 'learnkit' ) );
		}

		// The buyer's own order (or a payments manager), and only while it awaits payment:
		// a completed, refunded or cancelled order is never moved back to "processing".
		global $wpdb;
		$order = $this->own_order_or_exit( $order_uid );
		if ( ! in_array( $order->status, [ 'pending', 'processing' ], true ) ) {
			wp_send_json_error( __( 'This order is not awaiting payment.', 'learnkit' ), 409 );
		}

		// Handle receipt upload
		$receipt_url           = '';
		$receipt_attachment_id = 0;

		if ( ! empty( $_FILES['receipt_file']['name'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- upload array; size and type are checked and the file goes through wp_handle_upload().
			$file     = $_FILES['receipt_file'];
			$max_size = 5 * 1024 * 1024;

			if ( $file['size'] > $max_size ) {
				wp_send_json_error( __( 'File too large. Maximum 5 MB.', 'learnkit' ) );
			}

			$allowed_mimes = [ 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf' ];
			$uploaded      = wp_handle_upload( $file, [ 'test_form' => false, 'mimes' => $allowed_mimes ] );

			if ( isset( $uploaded['error'] ) ) {
				wp_send_json_error( $uploaded['error'] );
			}

			$receipt_url = $uploaded['url'];

			// Save as media attachment if user is logged in
			if ( is_user_logged_in() ) {
				$attachment_id = media_handle_upload( 'receipt_file', 0 );
				if ( ! is_wp_error( $attachment_id ) ) {
					$receipt_attachment_id = $attachment_id;
					$receipt_url           = wp_get_attachment_url( $attachment_id );
				}
			}
		}

		// Parse payment datetime
		$payment_datetime = '';
		if ( $payment_date ) {
			$ts               = strtotime( $payment_date );
			$payment_datetime = $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : '';
		}

		// Insert verification record
		$fee_amount = $order ? (float) $order->total : (float) sanitize_text_field( wp_unslash( $_POST['fee_amount'] ?? '0' ) );
		$course_id  = $order ? (int) $order->course_id : 0;
		$order_id   = $order ? (int) $order->id : null;

		$inserted = $wpdb->insert(
			$wpdb->prefix . self::TABLE,
			[
				'order_id'             => $order_id,
				'order_uid'            => $order_uid,
				'student_name'         => $student_name,
				'student_email'        => $student_email,
				'course_id'            => $course_id,
				'fee_amount'           => $fee_amount,
				'bank_name'            => $bank_name,
				'payment_date'         => $payment_datetime,
				'receipt_url'          => $receipt_url,
				'receipt_attachment_id'=> $receipt_attachment_id,
				'status'               => 'pending',
				'created_at'           => current_time( 'mysql' ),
				'updated_at'           => current_time( 'mysql' ),
			],
			[ '%d', '%s', '%s', '%s', '%d', '%f', '%s', '%s', '%s', '%d', '%s', '%s', '%s' ]
		);

		if ( ! $inserted ) {
			wp_send_json_error( __( 'Could not save verification. Please try again.', 'learnkit' ) );
		}

		// Bump the linked order from "pending" to "processing" (Payment Received).
		if ( $order_id && 'pending' === $order->status ) {
			\LearnKit\Modules\OrderManager::update_status( $order_id, 'processing' );
		}
		if ( $order_id ) {
			\LearnKit\Modules\OrderManager::update_meta( $order_id, '_pv_submission_id', $wpdb->insert_id );
		}

		do_action( 'learnkit_payment_verification_submitted', $wpdb->insert_id );

		wp_send_json_success( [
			'message' => __( 'Verification submitted! We will review and confirm your enrollment shortly.', 'learnkit' ),
		] );
	}

	// ── AJAX: Admin Action (approve / reject / cancel / fail) ─────────────

	public function ajax_admin_action() {
		check_ajax_referer( 'learnkit_pv_admin', 'nonce' );

		if ( ! current_user_can( 'learnkit_manage_payments' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'learnkit' ) );
		}

		$id         = absint( $_POST['id']     ?? 0 );
		$action_key = sanitize_key( $_POST['pv_action'] ?? '' );
		$note       = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );

		if ( ! $id || ! $action_key ) {
			wp_send_json_error( __( 'Invalid request.', 'learnkit' ) );
		}

		$allowed = [ 'approve', 'reject', 'cancel', 'fail' ];
		if ( ! in_array( $action_key, $allowed, true ) ) {
			wp_send_json_error( __( 'Invalid action.', 'learnkit' ) );
		}

		$status_map = [
			'approve' => 'approved',
			'reject'  => 'rejected',
			'cancel'  => 'cancelled',
			'fail'    => 'failed',
		];
		$new_status = $status_map[ $action_key ];

		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}learnkit_payment_verifications WHERE id = %d",
			$id
		) );

		if ( ! $row ) {
			wp_send_json_error( __( 'Record not found.', 'learnkit' ) );
		}

		$wpdb->update(
			$wpdb->prefix . self::TABLE,
			[
				'status'     => $new_status,
				'admin_note' => $note,
				'updated_at' => current_time( 'mysql' ),
			],
			[ 'id' => $id ],
			[ '%s', '%s', '%s' ],
			[ '%d' ]
		);

		// On approve: complete the linked order (triggers auto-enroll)
		if ( 'approve' === $action_key && $row->order_id ) {
			\LearnKit\Modules\OfflinePayment::approve( (int) $row->order_id );
		}

		// On reject: reject the linked order
		if ( 'reject' === $action_key && $row->order_id ) {
			\LearnKit\Modules\OfflinePayment::reject( (int) $row->order_id, $note );
		}

		// On cancel / fail: mirror the status on the linked order so admins see a consistent state.
		if ( in_array( $action_key, [ 'cancel', 'fail' ], true ) && $row->order_id ) {
			\LearnKit\Modules\OrderManager::update_status( (int) $row->order_id, 'cancel' === $action_key ? 'cancelled' : 'failed' );
		}

		do_action( 'learnkit_payment_verification_status_changed', $id, $new_status, $row );

		wp_send_json_success( [
			'status'  => $new_status,
			'message' => sprintf( /* translators: 1: submission id, 2: status */ __( 'Submission #%1$d marked as %2$s.', 'learnkit' ), $id, $new_status ),
		] );
	}

	// ── AJAX: Generate Verification Page ─────────────────────────────────

	public function ajax_create_page() {
		check_ajax_referer( 'learnkit_pv_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'learnkit' ) );
		}

		// Check if page already exists
		$existing = (int) get_option( 'learnkit_payment_verify_page_id', 0 );
		if ( $existing && get_post( $existing ) ) {
			wp_send_json_success( [
				'message' => __( 'Page already exists.', 'learnkit' ),
				'page_id' => $existing,
			] );
		}

		$page_id = wp_insert_post( [
			'post_title'   => __( 'Payment Verification', 'learnkit' ),
			'post_name'    => 'payment-verification',
			'post_content' => '[learnkit_payment_verification]',
			'post_status'  => 'publish',
			'post_type'    => 'page',
			'post_author'  => get_current_user_id(),
		] );

		if ( is_wp_error( $page_id ) ) {
			wp_send_json_error( $page_id->get_error_message() );
		}

		update_option( 'learnkit_payment_verify_page_id', $page_id );

		wp_send_json_success( [
			'message' => __( 'Verification page created successfully.', 'learnkit' ),
			'page_id' => $page_id,
		] );
	}

	// ── AJAX: Sync Banks (no-op — banks read live from option) ────────────

	public function ajax_sync_banks() {
		check_ajax_referer( 'learnkit_pv_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'learnkit' ) );
		}

		// Banks are read from learnkit_offline_banks on every page load.
		// "Sync" clears the change flag + records the current hash.
		$banks = \LearnKit\Modules\OfflinePayment::get_banks();
		update_option( self::SYNC_HASH_OPTION, self::banks_hash( $banks ) );
		delete_option( self::SYNC_FLAG_OPTION );

		wp_send_json_success( sprintf(
			/* translators: %d: count */ _n( 'Bank list synced. %d bank account configured.', 'Bank list synced. %d bank accounts configured.', count( $banks ), 'learnkit' ),
			count( $banks )
		) );
	}

	// ── List Submissions (used by admin page) ─────────────────────────────

	/**
	 * Get paginated list of verification submissions.
	 *
	 * @param array $args {
	 *   status    string|''  Filter by status (pending/approved/rejected/cancelled/failed)
	 *   bank_name string|''  Filter by bank name
	 *   date_from string|''  MySQL date start (YYYY-MM-DD)
	 *   date_to   string|''  MySQL date end
	 *   search    string|''  Search student name/email/order UID
	 *   per_page  int        Default 20
	 *   page      int        Default 1
	 * }
	 * @return array { items: array, total: int }
	 */
	public static function list( $args = [] ) {
		global $wpdb;

		$status    = sanitize_key( $args['status']    ?? '' );
		$bank      = sanitize_text_field( $args['bank_name'] ?? '' );
		$date_from = \LearnKit\Core\Sql::ymd( sanitize_text_field( (string) ( $args['date_from'] ?? '' ) ) );
		$date_to   = \LearnKit\Core\Sql::ymd( sanitize_text_field( (string) ( $args['date_to'] ?? '' ) ) );
		$search    = sanitize_text_field( $args['search']    ?? '' );
		$per_page  = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$page      = max( 1, (int) ( $args['page']     ?? 1  ) );
		$offset    = ( $page - 1 ) * $per_page;

		// Optional filters: '' switches a filter off ('0' counts as no value, as before).
		$like   = $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';
		// Dates are real Y-m-d dates or off; the bound is always a valid DATE literal (MySQL 8 strict mode).
		$values = [ $status ?: '', $status ?: '', $bank ?: '', $bank ?: '', '' !== $date_from ? 1 : 0, \LearnKit\Core\Sql::date_bound( $date_from, 'from' ), '' !== $date_to ? 1 : 0, \LearnKit\Core\Sql::date_bound( $date_to, 'to' ), $like, $like, $like, $like ];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin list count, read live.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_payment_verifications WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR bank_name = %s ) AND ( %d = 0 OR DATE(created_at) >= %s ) AND ( %d = 0 OR DATE(created_at) <= %s ) AND ( %s = '' OR student_name LIKE %s OR student_email LIKE %s OR order_uid LIKE %s )", $values[0], $values[1], $values[2], $values[3], $values[4], $values[5], $values[6], $values[7], $values[8], $values[9], $values[10], $values[11] ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin list, read live.
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_payment_verifications WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR bank_name = %s ) AND ( %d = 0 OR DATE(created_at) >= %s ) AND ( %d = 0 OR DATE(created_at) <= %s ) AND ( %s = '' OR student_name LIKE %s OR student_email LIKE %s OR order_uid LIKE %s ) ORDER BY created_at DESC LIMIT %d OFFSET %d", $values[0], $values[1], $values[2], $values[3], $values[4], $values[5], $values[6], $values[7], $values[8], $values[9], $values[10], $values[11], $per_page, $offset ) );

		return compact( 'items', 'total' );
	}

	// ── Get distinct bank names for filter dropdown ───────────────────────

	public static function get_distinct_banks() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin filter list, read live.
		return $wpdb->get_col( "SELECT DISTINCT bank_name FROM {$wpdb->prefix}learnkit_payment_verifications WHERE bank_name != '' ORDER BY bank_name ASC" );
	}
}