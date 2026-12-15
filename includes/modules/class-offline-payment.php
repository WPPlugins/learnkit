<?php
/**
 * Offline Payment Gateway
 *
 * Students choose "Bank Transfer / Manual Payment", receive bank details,
 * and upload a payment proof (image or PDF). Admin reviews and
 * approves (auto-enroll) or rejects (notifies student).
 *
 * Settings (wp_options):
 *   learnkit_offline_bank_name
 *   learnkit_offline_account_name
 *   learnkit_offline_account_number
 *   learnkit_offline_ifsc           (India / SWIFT / routing etc.)
 *   learnkit_offline_instructions   (freeform HTML)
 *   learnkit_gateway_offline_enabled
 *
 * Order proof stored in:
 *   orders.payment_proof_url
 *   order_meta: _offline_proof_attachment_id
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OfflinePayment extends \LearnKit_Payment_Gateway_Base {

	public $id          = 'offline';
	public $name        = 'Bank Transfer / Manual Payment';
	public $description = 'Pay via bank transfer or cash. Upload your payment proof and we will confirm your enrollment.';

	/** Largest accepted proof file, in bytes (the server's upload limit applies when lower). */
	const PROOF_MAX_BYTES = 5 * 1024 * 1024;

	/** Accepted proof types, in the extension => MIME format wp_handle_upload() expects. */
	const PROOF_MIMES = [
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'pdf'          => 'application/pdf',
	];

	/** Proof folder under wp-content/uploads/. */
	const PROOF_DIR = 'learnkit-payment-proofs';

	// -----------------------------------------------------------------------
	// Hook Registration
	// -----------------------------------------------------------------------

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		// Register this gateway with the payment registry
		$loader->add_action( 'learnkit_register_payment_gateways', $this, 'register_self' );

		// AJAX: proof upload (frontend)
		$loader->add_action( 'wp_ajax_learnkit_upload_payment_proof', $this, 'ajax_upload_proof' );

		// AJAX: admin approve / reject
		$loader->add_action( 'wp_ajax_learnkit_approve_offline_payment', $this, 'ajax_approve' );
		$loader->add_action( 'wp_ajax_learnkit_reject_offline_payment',  $this, 'ajax_reject' );
		$loader->add_action( 'wp_ajax_learnkit_cancel_offline_payment',  $this, 'ajax_cancel' );

		// REST
		$loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
	}

	public function register_self() {
		// Gateway is tied to the Offline Payment add-on — do not expose it
		// when the module is inactive, regardless of the enabled toggle.
		$module_active = \LearnKit\Core\ModuleRegistry::is_active( 'offline-payment' );
		if ( ! $module_active ) {
			$this->enabled = false;
			return;
		}
		\LearnKit\Modules\PaymentGateway::register( $this );
	}

	// -----------------------------------------------------------------------
	// Payment Fields (checkout page)
	// -----------------------------------------------------------------------

	public function payment_fields() {
		$banks        = self::get_banks();
		$instructions = wp_kses_post( get_option( 'learnkit_offline_payment_instructions', '' ) );
		?>
		<div class="lk-offline-payment-fields">
			<?php if ( ! empty( $banks ) ) : ?>
			<div style="background:#f8fafc;border:1px solid #e0e0e0;border-radius:6px;padding:14px 16px;margin-bottom:14px;">
				<p style="font-weight:600;margin:0 0 10px;"><?php esc_html_e( 'Bank Details', 'learnkit' ); ?></p>

				<?php if ( count( $banks ) > 1 ) : ?>
				<p style="font-size:13px;margin:0 0 10px;color:#555;"><?php esc_html_e( 'Select the bank you transferred to:', 'learnkit' ); ?></p>
				<?php endif; ?>

				<?php foreach ( $banks as $idx => $bank ) : ?>
				<div style="margin-bottom:<?php echo count( $banks ) > 1 ? '12px' : '0'; ?>;<?php echo count( $banks ) > 1 ? 'padding:10px;border:1px solid #ddd;border-radius:4px;' : ''; ?>">
					<?php if ( count( $banks ) > 1 ) : ?>
					<label style="font-weight:600;font-size:13px;cursor:pointer;">
						<input type="radio" name="offline_selected_bank" value="<?php echo esc_attr( $bank['bank_name'] ); ?>" <?php echo 0 === $idx ? 'checked' : ''; ?>>
						&nbsp;<?php echo esc_html( $bank['bank_name'] ?: __( 'Bank', 'learnkit' ) ); ?>
					</label>
					<div style="margin-top:8px;padding-left:22px;">
					<?php endif; ?>

					<table style="font-size:13px;width:100%;">
						<?php if ( ! empty( $bank['bank_name'] ) && count( $banks ) === 1 ) : ?>
						<tr><th style="text-align:left;padding:3px 0;width:130px;color:#666;"><?php esc_html_e( 'Bank', 'learnkit' ); ?></th><td><?php echo esc_html( $bank['bank_name'] ); ?></td></tr>
						<?php endif; ?>
						<?php if ( ! empty( $bank['account_title'] ) ) : ?>
						<tr><th style="text-align:left;padding:3px 0;color:#666;"><?php esc_html_e( 'Account Title', 'learnkit' ); ?></th><td><?php echo esc_html( $bank['account_title'] ); ?></td></tr>
						<?php endif; ?>
						<?php if ( ! empty( $bank['account_number'] ) ) : ?>
						<tr><th style="text-align:left;padding:3px 0;color:#666;"><?php esc_html_e( 'Account Number', 'learnkit' ); ?></th><td><strong><?php echo esc_html( $bank['account_number'] ); ?></strong></td></tr>
						<?php endif; ?>
						<?php if ( ! empty( $bank['swift'] ) ) : ?>
						<tr><th style="text-align:left;padding:3px 0;color:#666;"><?php esc_html_e( 'SWIFT / BIC', 'learnkit' ); ?></th><td><?php echo esc_html( $bank['swift'] ); ?></td></tr>
						<?php endif; ?>
						<?php if ( ! empty( $bank['iban'] ) ) : ?>
						<tr><th style="text-align:left;padding:3px 0;color:#666;"><?php esc_html_e( 'IBAN', 'learnkit' ); ?></th><td><?php echo esc_html( $bank['iban'] ); ?></td></tr>
						<?php endif; ?>
					</table>
					<?php if ( ! empty( $bank['qr_code_url'] ) ) : ?>
					<img src="<?php echo esc_url( $bank['qr_code_url'] ); ?>" alt="<?php esc_attr_e( 'QR Code', 'learnkit' ); ?>" style="max-width:100px;margin-top:8px;">
					<?php endif; ?>

					<?php if ( count( $banks ) > 1 ) : ?>
					</div>
					<?php endif; ?>
				</div>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>

			<?php if ( $instructions ) : ?>
			<div style="font-size:13px;margin-bottom:14px;"><?php echo wp_kses_post( $instructions ); ?></div>
			<?php endif; ?>

			<?php if ( is_user_logged_in() ) : // The proof upload needs an account; guests can send it after the order. ?>
			<div>
				<label for="lk-offline-proof" style="display:block;font-weight:600;font-size:13px;margin-bottom:6px;">
					<?php esc_html_e( 'Upload Payment Proof (optional)', 'learnkit' ); ?>
				</label>
				<?php // No name attribute: the checkout script uploads the file and sends back only the token. ?>
				<input type="file" id="lk-offline-proof" accept="image/*,.pdf" style="font-size:13px;">
				<p style="margin:4px 0 0;font-size:12px;color:#888;"><?php esc_html_e( 'Accepted: JPG, PNG, PDF. Max 5 MB.', 'learnkit' ); ?></p>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	// -----------------------------------------------------------------------
	// Helper: Get Banks Array
	// -----------------------------------------------------------------------

	/**
	 * Return the parsed array of configured bank accounts.
	 *
	 * @return array
	 */
	public static function get_banks() {
		$banks = learnkit_decode_json_by_schema( get_option( 'learnkit_offline_banks', '[]' ), learnkit_offline_banks_schema() );
		return is_array( $banks ) ? $banks : [];
	}

	// -----------------------------------------------------------------------
	// Process Payment — create order in pending state
	// -----------------------------------------------------------------------

	public function process_payment( $order_id, $data ) {
		// Start pending — will move to "processing" once the student submits the
		// Payment Verification form (or immediately if they upload proof here).
		\LearnKit\Modules\OrderManager::update_status( $order_id, 'pending' );
		\LearnKit\Modules\OrderManager::add_meta( $order_id, '_offline_submitted_at', current_time( 'mysql' ) );

		// A proof uploaded just before submitting arrives as the token ajax_upload_proof() returned; the
		// file and its URL come from the server-side record of that token, never from the request.
		$proof_token = (string) ( $data['offline_proof_token'] ?? '' );
		if ( '' !== $proof_token ) {
			// An unknown token only means no proof: the order still waits for one.
			self::attach_proof( (int) $order_id, $proof_token, get_current_user_id() );
		}

		$order = \LearnKit\Modules\OrderManager::get( $order_id );

		do_action( 'learnkit_offline_payment_submitted', $order_id, $order );

		return [
			'result'   => 'success',
			'redirect' => \LearnKit\Modules\Checkout::confirmation_url( $order->order_uid, 'pending' ),
		];
	}

	// -----------------------------------------------------------------------
	// Admin: Approve Payment
	// -----------------------------------------------------------------------

	/**
	 * Approve an offline payment: complete the order (triggers auto-enroll).
	 *
	 * @param int $order_id
	 */
	/**
	 * Whether an order is an offline-payment order still awaiting review (pending or processing).
	 * Approve / reject requests for any other order are refused.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function is_reviewable( $order_id ): bool {
		$order = \LearnKit\Modules\OrderManager::get( (int) $order_id );
		return $order && 'offline' === $order->gateway && in_array( $order->status, [ 'pending', 'processing' ], true );
	}

	public static function approve( $order_id ) {
		\LearnKit\Modules\OrderManager::update_status( $order_id, 'completed' );
		\LearnKit\Modules\OrderManager::update_meta( $order_id, '_offline_approved_at', current_time( 'mysql' ) );
		\LearnKit\Modules\OrderManager::update_meta( $order_id, '_offline_approved_by', get_current_user_id() );

		$order = \LearnKit\Modules\OrderManager::get( $order_id );

		do_action( 'learnkit_offline_payment_approved', $order_id, $order );

		// Send approval notification email
		if ( $order ) {
			$student = get_userdata( $order->user_id );
			if ( $student ) {
				$course_title = $order->course_id ? get_the_title( $order->course_id ) : '';
				$subject      = sprintf( /* translators: %s: value */ __( 'Payment Approved: %s', 'learnkit' ), $course_title );
				$message      = sprintf(
					/* translators: 1: user display name, 2: course title, 3: course URL */
					__( "Hi %1\$s,\n\nYour payment has been approved and you are now enrolled in %2\$s.\n\nStart learning: %3\$s", 'learnkit' ),
					$student->display_name,
					$course_title,
					$order->course_id ? get_permalink( $order->course_id ) : get_permalink( get_option( 'learnkit_dashboard_page_id' ) )
				);
				learnkit_send_email( $student->user_email, $subject, $message );
			}
		}
	}

	/**
	 * Reject an offline payment.
	 *
	 * @param int    $order_id
	 * @param string $reason
	 */
	public static function reject( $order_id, $reason = '' ) {
		\LearnKit\Modules\OrderManager::update_status( $order_id, 'cancelled' );
		\LearnKit\Modules\OrderManager::update_meta( $order_id, '_offline_rejected_at', current_time( 'mysql' ) );
		\LearnKit\Modules\OrderManager::update_meta( $order_id, '_offline_rejection_reason', sanitize_textarea_field( $reason ) );

		$order = \LearnKit\Modules\OrderManager::get( $order_id );

		do_action( 'learnkit_offline_payment_rejected', $order_id, $order );

		// Send rejection notification email
		if ( $order ) {
			$student = get_userdata( $order->user_id );
			if ( $student ) {
				$course_title = $order->course_id ? get_the_title( $order->course_id ) : '';
				$subject      = sprintf( /* translators: %s: value */ __( 'Payment Not Approved: %s', 'learnkit' ), $course_title );
				$message      = sprintf(
					/* translators: 1: user display name, 2: course title, 3: rejection reason */
					__( "Hi %1\$s,\n\nWe could not verify your payment for %2\$s.\n\nReason: %3\$s\n\nPlease contact us if you believe this is an error.", 'learnkit' ),
					$student->display_name,
					$course_title,
					$reason ?: __( 'No reason provided.', 'learnkit' )
				);
				learnkit_send_email( $student->user_email, $subject, $message );
			}
		}
	}

	/**
	 * Cancel an offline order (for example one that never received a proof). The student is told by email.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function cancel( $order_id ) {
		\LearnKit\Modules\OrderManager::update_status( $order_id, 'cancelled' );
		\LearnKit\Modules\OrderManager::update_meta( $order_id, '_offline_cancelled_at', current_time( 'mysql' ) );
		\LearnKit\Modules\OrderManager::update_meta( $order_id, '_offline_cancelled_by', get_current_user_id() );

		$order = \LearnKit\Modules\OrderManager::get( $order_id );

		do_action( 'learnkit_offline_payment_cancelled', $order_id, $order );

		if ( $order ) {
			$student = get_userdata( $order->user_id );
			if ( $student ) {
				$course_title = $order->course_id ? get_the_title( $order->course_id ) : '';
				/* translators: %s: course title */
				$subject = __( 'Order Cancelled: %s', 'learnkit' );
				$subject = sprintf( $subject, $course_title );
				/* translators: 1: user display name, 2: order ID, 3: course title */
				$format  = __( "Hi %1\$s,\n\nYour order %2\$s for %3\$s has been cancelled.\n\nPlease contact us if you believe this is an error.", 'learnkit' );
				$message = sprintf(
					$format,
					$student->display_name,
					$order->order_uid,
					$course_title
				);
				learnkit_send_email( $student->user_email, $subject, $message );
			}
		}
	}

	// -----------------------------------------------------------------------
	// Proof List (for admin panel)
	// -----------------------------------------------------------------------

	/**
	 * List orders pending offline payment review.
	 *
	 * @param array $args { status, per_page, page }
	 * @return array { items, total }
	 */
	public static function list_pending( $args = [] ) {
		$args['gateway'] = 'offline';
		$args['status']  = $args['status'] ?? 'processing';

		return \LearnKit\Modules\OrderManager::list( $args );
	}

	/** Admin list views: view => [ order status ('' = any), rejected flag (1 = rejected only, -1 = not rejected, 0 = either) ]. */
	const VIEWS = [
		'all'       => [ '', 0 ],
		'awaiting'  => [ 'pending', 0 ],
		'review'    => [ 'processing', 0 ],
		'approved'  => [ 'completed', 0 ],
		'rejected'  => [ 'cancelled', 1 ],
		'cancelled' => [ 'cancelled', -1 ],
	];

	/**
	 * Every offline order for the admin list, filtered by view: awaiting proof (pending), pending review
	 * (processing), approved (completed), rejected (cancelled after a rejection) and cancelled.
	 *
	 * @param array $args { view, per_page, page }
	 * @return array { items, total }
	 */
	public static function list_orders( $args = [] ) {
		global $wpdb;
		$view     = isset( self::VIEWS[ $args['view'] ?? '' ] ) ? $args['view'] : 'all';
		$per_page = max( 1, absint( $args['per_page'] ?? 20 ) );
		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;
		list( $status, $rejected ) = self::VIEWS[ $view ];
		$values   = [ $status, $status, 1 === $rejected ? 1 : 0, '_offline_rejected_at', -1 === $rejected ? 1 : 0, '_offline_rejected_at' ];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin list, read live.
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT o.* FROM {$wpdb->prefix}learnkit_orders o WHERE o.gateway = 'offline' AND ( %s = '' OR o.status = %s ) AND ( %d = 0 OR EXISTS ( SELECT 1 FROM {$wpdb->prefix}learnkit_order_meta m WHERE m.order_id = o.id AND m.meta_key = %s ) ) AND ( %d = 0 OR NOT EXISTS ( SELECT 1 FROM {$wpdb->prefix}learnkit_order_meta m2 WHERE m2.order_id = o.id AND m2.meta_key = %s ) ) ORDER BY o.created_at DESC, o.id DESC LIMIT %d OFFSET %d", $values[0], $values[1], $values[2], $values[3], $values[4], $values[5], $per_page, $offset ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin list count, read live.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_orders o WHERE o.gateway = 'offline' AND ( %s = '' OR o.status = %s ) AND ( %d = 0 OR EXISTS ( SELECT 1 FROM {$wpdb->prefix}learnkit_order_meta m WHERE m.order_id = o.id AND m.meta_key = %s ) ) AND ( %d = 0 OR NOT EXISTS ( SELECT 1 FROM {$wpdb->prefix}learnkit_order_meta m2 WHERE m2.order_id = o.id AND m2.meta_key = %s ) )", $values[0], $values[1], $values[2], $values[3], $values[4], $values[5] ) );

		return [ 'items' => $items ?: [], 'total' => $total ];
	}

	/**
	 * Number of offline orders in each admin view.
	 *
	 * @return array<string,int> view => count.
	 */
	public static function view_counts() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin list counts, read live.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS c_all, COALESCE( SUM( o.status = 'pending' ), 0 ) AS c_awaiting, COALESCE( SUM( o.status = 'processing' ), 0 ) AS c_review, COALESCE( SUM( o.status = 'completed' ), 0 ) AS c_approved, COALESCE( SUM( o.status = 'cancelled' AND r.order_id IS NOT NULL ), 0 ) AS c_rejected, COALESCE( SUM( o.status = 'cancelled' AND r.order_id IS NULL ), 0 ) AS c_cancelled FROM {$wpdb->prefix}learnkit_orders o LEFT JOIN ( SELECT DISTINCT order_id FROM {$wpdb->prefix}learnkit_order_meta WHERE meta_key = %s ) r ON r.order_id = o.id WHERE o.gateway = 'offline'", '_offline_rejected_at' ), ARRAY_A );
		$out = [];
		foreach ( array_keys( self::VIEWS ) as $view ) {
			$out[ $view ] = (int) ( $row[ 'c_' . $view ] ?? 0 );
		}
		return $out;
	}

	/**
	 * The admin view an order belongs to ('' for failed / refunded orders, which only "All" lists).
	 *
	 * @param object $order Order row.
	 */
	public static function view_of( $order ) {
		switch ( (string) ( $order->status ?? '' ) ) {
			case 'pending':
				return 'awaiting';
			case 'processing':
				return 'review';
			case 'completed':
				return 'approved';
			case 'cancelled':
				return \LearnKit\Modules\OrderManager::get_meta( (int) $order->id, '_offline_rejected_at' ) ? 'rejected' : 'cancelled';
		}
		return '';
	}

	// -----------------------------------------------------------------------
	// AJAX: Proof Upload
	// -----------------------------------------------------------------------

	public function ajax_upload_proof() {
		check_ajax_referer( 'learnkit_checkout', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( [ 'message' => __( 'Not logged in.', 'learnkit' ) ] );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- upload array; the PHP upload status, is_uploaded_file(), size, name and real file type are checked below and the file goes through wp_handle_upload().
		$file     = isset( $_FILES['offline_proof_file'] ) && is_array( $_FILES['offline_proof_file'] ) ? $_FILES['offline_proof_file'] : [];
		$status   = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		$tmp_name = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		$name     = isset( $file['name'] ) && is_string( $file['name'] ) ? $file['name'] : '';
		$max_size = min( self::PROOF_MAX_BYTES, wp_max_upload_size() );
		$too_big  = sprintf(
			/* translators: %s: maximum file size, for example "5 MB" */
			__( 'File too large. Maximum %s.', 'learnkit' ),
			size_format( $max_size )
		);

		if ( UPLOAD_ERR_NO_FILE === $status || '' === $tmp_name ) {
			wp_send_json_error( [ 'message' => __( 'No file was uploaded. Choose a JPG, PNG or PDF file and try again.', 'learnkit' ) ] );
		}

		if ( UPLOAD_ERR_INI_SIZE === $status || UPLOAD_ERR_FORM_SIZE === $status ) {
			wp_send_json_error( [ 'message' => $too_big ] );
		}

		if ( UPLOAD_ERR_OK !== $status || ! is_uploaded_file( $tmp_name ) ) {
			wp_send_json_error( [ 'message' => __( 'The file could not be uploaded. Please try again.', 'learnkit' ) ] );
		}

		$size = (int) filesize( $tmp_name );
		if ( $size <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'The uploaded file is empty.', 'learnkit' ) ] );
		}
		if ( $size > $max_size ) {
			wp_send_json_error( [ 'message' => $too_big ] );
		}

		// The extension and the file contents must both be JPG, PNG or PDF, and no
		// part of the name may be a script extension ("shell.php.jpg").
		$check = wp_check_filetype_and_ext( $tmp_name, $name, self::PROOF_MIMES );
		if ( self::is_blocked_proof_name( $name ) || empty( $check['ext'] ) || empty( $check['type'] ) ) {
			wp_send_json_error( [ 'message' => __( 'Only JPG, PNG and PDF files are accepted.', 'learnkit' ) ] );
		}

		// A random prefix keeps proof URLs from being guessed; the client name is shortened (keeping its
		// extension) so the stored URL always fits orders.payment_proof_url (varchar 255).
		$clean        = sanitize_file_name( $name );
		$file['name'] = strtolower( wp_generate_password( 12, false ) ) . '-' . ( strlen( $clean ) > 60 ? substr( $clean, -60 ) : $clean );

		add_filter( 'upload_dir', [ __CLASS__, 'proof_upload_dir' ] );
		self::protect_proof_dir();
		$uploaded = wp_handle_upload( $file, [ 'test_form' => false, 'mimes' => self::PROOF_MIMES ] );
		remove_filter( 'upload_dir', [ __CLASS__, 'proof_upload_dir' ] );

		if ( isset( $uploaded['error'] ) ) {
			wp_send_json_error( [ 'message' => $uploaded['error'] ] );
		}

		$user_id = get_current_user_id();
		$token   = self::remember_proof( $user_id, $uploaded['file'] );
		if ( '' === $token ) {
			wp_send_json_error( [ 'message' => __( 'The file could not be uploaded. Please try again.', 'learnkit' ) ] );
		}

		// From the instructions page: attach to the student's own pending order right away.
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		if ( $order_id ) {
			$attached = self::attach_proof( $order_id, $token, $user_id );
			if ( is_wp_error( $attached ) ) {
				wp_send_json_error( [ 'message' => $attached->get_error_message() ], (int) ( $attached->get_error_data()['status'] ?? 400 ) );
			}
			wp_send_json_success( [ 'file' => basename( $uploaded['file'] ) ] );
		}

		// From checkout: the token goes back with the checkout form (process_payment()).
		wp_send_json_success( [
			'token' => $token,
			'file'  => basename( $uploaded['file'] ),
		] );
	}

	/** User meta holding the proofs a user uploaded but has not attached yet: token => [ path, time ]. */
	const PROOF_TOKENS_META = '_learnkit_payment_proof_tokens';

	/** Unattached proof tokens expire after this many seconds. */
	const PROOF_TOKEN_TTL = DAY_IN_SECONDS;

	/**
	 * Record an uploaded proof for its uploader and return the opaque token that
	 * stands for it ('' if the file is not inside the proof folder).
	 *
	 * @param int    $user_id Uploader.
	 * @param string $file    Absolute path wp_handle_upload() returned.
	 * @return string
	 */
	private static function remember_proof( $user_id, $file ) {
		$base = trailingslashit( wp_normalize_path( wp_upload_dir()['basedir'] ) );
		$file = wp_normalize_path( (string) $file );
		if ( ! $user_id || ! str_starts_with( $file, $base ) ) {
			return '';
		}
		$relative = substr( $file, strlen( $base ) );
		if ( ! self::is_proof_path( $relative ) ) {
			return '';
		}
		$now    = time();
		$tokens = get_user_meta( $user_id, self::PROOF_TOKENS_META, true );
		$tokens = is_array( $tokens ) ? $tokens : [];
		// Drop expired tokens, keep the newest few.
		$tokens = array_filter( $tokens, static fn( $t ) => is_array( $t ) && ( $now - (int) ( $t['time'] ?? 0 ) ) < self::PROOF_TOKEN_TTL );
		$tokens = array_slice( $tokens, -9, null, true );
		$token  = wp_generate_password( 32, false );
		$tokens[ $token ] = [ 'path' => $relative, 'time' => $now ];
		update_user_meta( $user_id, self::PROOF_TOKENS_META, $tokens );
		return $token;
	}

	/**
	 * A path (relative to the uploads folder) of a file the proof upload stored:
	 * inside learnkit-payment-proofs/, plain file-name characters only, no "..".
	 *
	 * @param string $relative Path relative to wp-content/uploads/.
	 * @return bool
	 */
	private static function is_proof_path( $relative ) {
		$relative = (string) $relative;
		return str_starts_with( $relative, self::PROOF_DIR . '/' )
			&& ! str_contains( $relative, '..' )
			&& (bool) preg_match( '#^[A-Za-z0-9/_.\-]+$#', $relative );
	}

	/**
	 * Attach an uploaded proof to an order: the token must have been issued to
	 * the order's own student, the order must be an offline payment still
	 * awaiting review, and the file must still exist in the proof folder. The
	 * stored URL is built here from that record. The token is used up.
	 *
	 * @param int    $order_id Order.
	 * @param string $token    Token from ajax_upload_proof().
	 * @param int    $user_id  Current user.
	 * @return true|\WP_Error
	 */
	public static function attach_proof( $order_id, $token, $user_id ) {
		$order = \LearnKit\Modules\OrderManager::get( (int) $order_id );
		if ( ! $order || ! $user_id || (int) $order->user_id !== (int) $user_id ) {
			return new \WP_Error( 'learnkit_order_not_found', __( 'Order not found.', 'learnkit' ), [ 'status' => 404 ] );
		}
		if ( 'offline' !== $order->gateway || ! in_array( $order->status, [ 'pending', 'processing' ], true ) ) {
			return new \WP_Error( 'learnkit_not_reviewable', __( 'This order is not an offline payment awaiting review.', 'learnkit' ), [ 'status' => 409 ] );
		}

		$token  = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
		$tokens = get_user_meta( $user_id, self::PROOF_TOKENS_META, true );
		$tokens = is_array( $tokens ) ? $tokens : [];
		$entry  = ( '' !== $token && isset( $tokens[ $token ] ) && is_array( $tokens[ $token ] ) ) ? $tokens[ $token ] : null;
		if ( ! $entry || ( time() - (int) ( $entry['time'] ?? 0 ) ) >= self::PROOF_TOKEN_TTL ) {
			return new \WP_Error( 'learnkit_invalid_proof', __( 'The uploaded proof was not found. Please upload it again.', 'learnkit' ), [ 'status' => 400 ] );
		}
		unset( $tokens[ $token ] );
		update_user_meta( $user_id, self::PROOF_TOKENS_META, $tokens );

		$relative = (string) ( $entry['path'] ?? '' );
		$uploads  = wp_upload_dir();
		if ( ! self::is_proof_path( $relative ) || ! is_file( $uploads['basedir'] . '/' . $relative ) ) {
			return new \WP_Error( 'learnkit_invalid_proof', __( 'The uploaded proof was not found. Please upload it again.', 'learnkit' ), [ 'status' => 400 ] );
		}

		global $wpdb;
		$stored = $wpdb->update(
			$wpdb->prefix . 'learnkit_orders',
			[ 'payment_proof_url' => $uploads['baseurl'] . '/' . $relative ],
			[ 'id' => (int) $order->id ],
			[ '%s' ],
			[ '%d' ]
		);
		if ( false === $stored ) {
			return new \WP_Error( 'learnkit_proof_not_saved', __( 'The uploaded proof could not be saved. Please try again.', 'learnkit' ), [ 'status' => 500 ] );
		}
		\LearnKit\Modules\OrderManager::update_meta( (int) $order->id, '_offline_proof_uploaded_at', current_time( 'mysql' ) );
		// Proof attached — the order moves to "processing" (Payment Received).
		if ( 'processing' !== $order->status ) {
			\LearnKit\Modules\OrderManager::update_status( (int) $order->id, 'processing' );
		}
		return true;
	}

	/**
	 * The proof link of an order, for display: only a URL inside the proof
	 * folder of this site's uploads, otherwise '' (no link).
	 *
	 * @param object|null $order Order row.
	 * @return string
	 */
	public static function proof_url( $order ) {
		$url = is_object( $order ) ? (string) ( $order->payment_proof_url ?? '' ) : '';
		if ( '' === $url ) {
			return '';
		}
		// Only the part from the proof folder on is used, and the link is rebuilt under this site's
		// current uploads URL: a proof stored as http:// (or under an older host) still shows on an
		// https:// admin, and nothing outside the proof folder can ever be linked.
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$pos  = strpos( $path, '/' . self::PROOF_DIR . '/' );
		if ( false === $pos ) {
			return '';
		}
		$relative = substr( $path, $pos + 1 );
		$uploads  = wp_upload_dir( null, false );
		if ( ! self::is_proof_path( $relative ) || ! is_file( $uploads['basedir'] . '/' . $relative ) ) {
			return '';
		}
		return trailingslashit( $uploads['baseurl'] ) . $relative;
	}

	/**
	 * Whether any part of a proof file name after the first dot is a script or
	 * markup extension, so "shell.php.jpg" is refused as well as "shell.php".
	 *
	 * @param string $name Client file name.
	 * @return bool
	 */
	private static function is_blocked_proof_name( $name ) {
		$segments = array_slice( explode( '.', strtolower( basename( $name ) ) ), 1 );
		foreach ( $segments as $segment ) {
			if ( preg_match( '/^(php\d*|phtml|pht|phar|phps|phpt|s?html?|xhtml|svgz?|m?js|cgi|pl|py|sh|asp|aspx|jsp|exe|htaccess|ini)$/', $segment ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Store proofs in uploads/learnkit-payment-proofs/ instead of the media folders.
	 *
	 * @param array $dirs wp_upload_dir() values.
	 * @return array
	 */
	public static function proof_upload_dir( $dirs ) {
		$subdir         = '/' . self::PROOF_DIR . $dirs['subdir'];
		$dirs['path']   = $dirs['basedir'] . $subdir;
		$dirs['url']    = $dirs['baseurl'] . $subdir;
		$dirs['subdir'] = $subdir;
		return $dirs;
	}

	/**
	 * Write .htaccess + index.php guards to the proof folder if missing, so the
	 * web server never runs a script or lists files there.
	 */
	private static function protect_proof_dir() {
		global $wp_filesystem;
		$uploads = wp_upload_dir();
		$root    = $uploads['basedir'] . '/' . self::PROOF_DIR;
		if ( ! wp_mkdir_p( $uploads['path'] ) || ! WP_Filesystem() ) {
			return;
		}

		$guards = [
			$root . '/.htaccess'            => implode(
				"\n",
				[
					'# LearnKit: payment proofs are images and PDFs only; never run scripts here.',
					'<FilesMatch "(?i)\.(php[0-9]?|phtml|pht|phar|phps|phpt|pl|py|cgi|sh|asp|aspx|jsp|shtml|html?|svgz?|js)(\.|$)">',
					"\t<IfModule mod_authz_core.c>",
					"\t\tRequire all denied",
					"\t</IfModule>",
					"\t<IfModule !mod_authz_core.c>",
					"\t\tOrder allow,deny",
					"\t\tDeny from all",
					"\t</IfModule>",
					'</FilesMatch>',
					'',
				]
			),
			$root . '/index.php'            => "<?php // Silence is golden.\n",
			$uploads['path'] . '/index.php' => "<?php // Silence is golden.\n",
		];

		foreach ( $guards as $path => $contents ) {
			if ( ! $wp_filesystem->exists( $path ) ) {
				$wp_filesystem->put_contents( $path, $contents, FS_CHMOD_FILE );
			}
		}
	}

	// -----------------------------------------------------------------------
	// AJAX: Admin Approve / Reject
	// -----------------------------------------------------------------------

	public function ajax_approve() {
		check_ajax_referer( 'learnkit_offline_review', 'nonce' );

		if ( ! current_user_can( 'learnkit_manage_payments' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'learnkit' ) ] );
		}

		$order_id = absint( $_POST['order_id'] ?? 0 );
		if ( ! $order_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid order.', 'learnkit' ) ] );
		}
		if ( ! self::is_reviewable( $order_id ) ) {
			wp_send_json_error( [ 'message' => __( 'This order is not an offline payment awaiting review.', 'learnkit' ) ], 409 );
		}

		self::approve( $order_id );
		wp_send_json_success( [ 'message' => __( 'Payment approved. Student enrolled.', 'learnkit' ) ] );
	}

	public function ajax_cancel() {
		check_ajax_referer( 'learnkit_offline_review', 'nonce' );

		if ( ! current_user_can( 'learnkit_manage_payments' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'learnkit' ) ], 403 );
		}

		$order_id = absint( $_POST['order_id'] ?? 0 );
		if ( ! $order_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid order.', 'learnkit' ) ] );
		}
		if ( ! self::is_reviewable( $order_id ) ) {
			wp_send_json_error( [ 'message' => __( 'This order is not an offline payment awaiting review.', 'learnkit' ) ], 409 );
		}

		self::cancel( $order_id );
		wp_send_json_success( [ 'message' => __( 'Order cancelled. Student notified.', 'learnkit' ) ] );
	}

	public function ajax_reject() {
		check_ajax_referer( 'learnkit_offline_review', 'nonce' );

		if ( ! current_user_can( 'learnkit_manage_payments' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'learnkit' ) ] );
		}

		$order_id = absint( $_POST['order_id'] ?? 0 );
		$reason   = sanitize_textarea_field( wp_unslash( $_POST['reason'] ?? '' ) );

		if ( ! $order_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid order.', 'learnkit' ) ] );
		}
		if ( ! self::is_reviewable( $order_id ) ) {
			wp_send_json_error( [ 'message' => __( 'This order is not an offline payment awaiting review.', 'learnkit' ) ], 409 );
		}

		self::reject( $order_id, $reason );
		wp_send_json_success( [ 'message' => __( 'Payment rejected. Student notified.', 'learnkit' ) ] );
	}

	// -----------------------------------------------------------------------
	// REST API
	// -----------------------------------------------------------------------

	public function register_rest_routes() {
		$ns = 'learnkit/v1';

		register_rest_route( $ns, '/offline-payments', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'rest_list' ],
			'permission_callback' => fn() => current_user_can( 'learnkit_manage_payments' ),
		] );

		register_rest_route( $ns, '/offline-payments/(?P<id>\d+)/approve', [
			'methods'             => \WP_REST_Server::EDITABLE,
			'callback'            => [ $this, 'rest_approve' ],
			'permission_callback' => fn() => current_user_can( 'learnkit_manage_payments' ),
		] );

		register_rest_route( $ns, '/offline-payments/(?P<id>\d+)/cancel', [
			'methods'             => \WP_REST_Server::EDITABLE,
			'callback'            => [ $this, 'rest_cancel' ],
			'permission_callback' => fn() => current_user_can( 'learnkit_manage_payments' ),
		] );

		register_rest_route( $ns, '/offline-payments/(?P<id>\d+)/reject', [
			'methods'             => \WP_REST_Server::EDITABLE,
			'callback'            => [ $this, 'rest_reject' ],
			'permission_callback' => fn() => current_user_can( 'learnkit_manage_payments' ),
		] );
	}

	public function rest_list( $req ) {
		return rest_ensure_response( self::list_pending( $req->get_params() ) );
	}

	public function rest_approve( $req ) {
		if ( ! self::is_reviewable( \LearnKit\Core\Access::url_id( $req, 'id' ) ) ) {
			return new \WP_Error( 'learnkit_not_reviewable', __( 'This order is not an offline payment awaiting review.', 'learnkit' ), [ 'status' => 409 ] );
		}
		self::approve( \LearnKit\Core\Access::url_id( $req, 'id' ) );
		return rest_ensure_response( [ 'approved' => true ] );
	}

	public function rest_cancel( $req ) {
		if ( ! self::is_reviewable( \LearnKit\Core\Access::url_id( $req, 'id' ) ) ) {
			return new \WP_Error( 'learnkit_not_reviewable', __( 'This order is not an offline payment awaiting review.', 'learnkit' ), [ 'status' => 409 ] );
		}
		self::cancel( \LearnKit\Core\Access::url_id( $req, 'id' ) );
		return rest_ensure_response( [ 'cancelled' => true ] );
	}

	public function rest_reject( $req ) {
		if ( ! self::is_reviewable( \LearnKit\Core\Access::url_id( $req, 'id' ) ) ) {
			return new \WP_Error( 'learnkit_not_reviewable', __( 'This order is not an offline payment awaiting review.', 'learnkit' ), [ 'status' => 409 ] );
		}
		self::reject( \LearnKit\Core\Access::url_id( $req, 'id' ), sanitize_text_field( $req->get_param( 'reason' ) ?? '' ) );
		return rest_ensure_response( [ 'rejected' => true ] );
	}
}