<?php
/**
 * Admin — Payment Confirmations (Offline Payment Verification)
 *
 * List of all verification submissions with filters and action buttons.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( 'learnkit_manage_payments' ) ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'learnkit' ) );
}

// ── Filters from GET ───────────────────────────────────────────────────────
$learnkit_args    = \LearnKit\Admin\Screens::args( 'learnkit-payment-confirmations' );
$filter_status    = $learnkit_args['status'];
$filter_bank      = $learnkit_args['bank'];
$filter_date_from = $learnkit_args['date_from'];
$filter_date_to   = $learnkit_args['date_to'];
$filter_search    = $learnkit_args['s'];
$current_page     = max( 1, $learnkit_args['paged'] );
$per_page         = 20;

// ── Fetch data ─────────────────────────────────────────────────────────────
$result = \LearnKit\Modules\PaymentVerification::list( [
	'status'    => $filter_status,
	'bank_name' => $filter_bank,
	'date_from' => $filter_date_from,
	'date_to'   => $filter_date_to,
	'search'    => $filter_search,
	'per_page'  => $per_page,
	'page'      => $current_page,
] );

$items       = $result['items'];
$total       = $result['total'];
$total_pages = (int) ceil( $total / $per_page );

// ── Bank names for filter dropdown ─────────────────────────────────────────
$bank_options = \LearnKit\Modules\PaymentVerification::get_distinct_banks();

// ── Status labels & badge classes ─────────────────────────────────────────
$status_labels = [
	'pending'   => __( 'Pending',   'learnkit' ),
	'approved'  => __( 'Approved',  'learnkit' ),
	'rejected'  => __( 'Rejected',  'learnkit' ),
	'cancelled' => __( 'Cancelled', 'learnkit' ),
	'failed'    => __( 'Failed',    'learnkit' ),
];

$status_classes = [
	'pending'   => 'lk-badge-warning',
	'approved'  => 'lk-badge-success',
	'rejected'  => 'lk-badge-danger',
	'cancelled' => 'lk-badge-muted',
	'failed'    => 'lk-badge-danger',
];

$base_url = admin_url( 'admin.php?page=learnkit-payment-confirmations' );
?>

<div class="wrap lk-pvc-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Payment Confirmations', 'learnkit' ); ?></h1>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-orders' ) ); ?>" class="page-title-action">
		<span class="dashicons dashicons-arrow-left-alt" style="vertical-align:middle;"></span>
		<?php esc_html_e( 'Back to Orders', 'learnkit' ); ?>
	</a>
	<?php if ( \LearnKit\Core\ModuleRegistry::is_active( 'offline-payment' ) ) : ?>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-offline-payments' ) ); ?>" class="page-title-action">
		<?php esc_html_e( 'View Offline Payments', 'learnkit' ); ?>
	</a>
	<?php endif; ?>
	<span class="lk-pvc-total"><?php
		/* translators: %d: count */
		echo esc_html( sprintf( __( '%d submissions', 'learnkit' ), $total ) );
		?></span>
	<hr class="wp-header-end">

	<?php echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-payment-confirmations' ) ); ?>

	<!-- ── Filters ──────────────────────────────────────────────────────── -->
	<form method="get" id="lk-pvc-filters">
		<?php echo wp_kses( \LearnKit\Admin\Screens::form_fields( 'learnkit-payment-confirmations' ), [ 'input' => [ 'type' => [], 'name' => [], 'value' => [] ] ] ); ?>

		<div class="lk-pvc-filter-bar">
			<!-- Search -->
			<input
				type="search"
				name="s"
				value="<?php echo esc_attr( $filter_search ); ?>"
				placeholder="<?php esc_attr_e( 'Search name, email, order ID…', 'learnkit' ); ?>"
				class="regular-text"
			>

			<!-- Status -->
			<select name="status">
				<option value=""><?php esc_html_e( 'All Statuses', 'learnkit' ); ?></option>
				<?php foreach ( $status_labels as $val => $label ) : ?>
				<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $filter_status, $val ); ?>>
					<?php echo esc_html( $label ); ?>
				</option>
				<?php endforeach; ?>
			</select>

			<!-- Bank -->
			<select name="bank">
				<option value=""><?php esc_html_e( 'All Banks', 'learnkit' ); ?></option>
				<?php foreach ( $bank_options as $bank ) : ?>
				<option value="<?php echo esc_attr( $bank ); ?>" <?php selected( $filter_bank, $bank ); ?>>
					<?php echo esc_html( $bank ); ?>
				</option>
				<?php endforeach; ?>
			</select>

			<!-- Date from/to -->
			<input type="date" name="date_from" value="<?php echo esc_attr( $filter_date_from ); ?>" title="<?php esc_attr_e( 'From date', 'learnkit' ); ?>">
			<span style="line-height:30px;">–</span>
			<input type="date" name="date_to" value="<?php echo esc_attr( $filter_date_to ); ?>" title="<?php esc_attr_e( 'To date', 'learnkit' ); ?>">

			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'learnkit' ); ?></button>
			<?php if ( $filter_status || $filter_bank || $filter_date_from || $filter_date_to || $filter_search ) : ?>
			<a href="<?php echo esc_url( $base_url ); ?>" class="button button-link"><?php esc_html_e( 'Reset', 'learnkit' ); ?></a>
			<?php endif; ?>
		</div>
	</form>

	<!-- ── Table ────────────────────────────────────────────────────────── -->
	<?php if ( empty( $items ) ) : ?>
	<p style="margin-top:24px;color:#888;"><?php esc_html_e( 'No submissions found.', 'learnkit' ); ?></p>
	<?php else : ?>
	<table class="wp-list-table widefat fixed striped lk-pvc-table">
		<thead>
			<tr>
				<th style="width:50px"><?php esc_html_e( '#', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Student', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Order', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Course', 'learnkit' ); ?></th>
				<th style="width:100px"><?php esc_html_e( 'Amount', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Bank', 'learnkit' ); ?></th>
				<th style="width:120px"><?php esc_html_e( 'Payment Date', 'learnkit' ); ?></th>
				<th style="width:80px"><?php esc_html_e( 'Receipt', 'learnkit' ); ?></th>
				<th style="width:90px"><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
				<th style="width:130px"><?php esc_html_e( 'Submitted', 'learnkit' ); ?></th>
				<th style="width:200px"><?php esc_html_e( 'Actions', 'learnkit' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $items as $row ) :
				$badge_class = $status_classes[ $row->status ] ?? 'lk-badge-muted';
				$status_label = $status_labels[ $row->status ] ?? $row->status;
				$course_name  = $row->course_id ? get_the_title( $row->course_id ) : '–';
				$receipt_ext  = $row->receipt_url ? strtolower( pathinfo( $row->receipt_url, PATHINFO_EXTENSION ) ) : '';
				$is_image     = in_array( $receipt_ext, [ 'jpg', 'jpeg', 'png', 'gif', 'webp' ], true );
			?>
			<tr data-id="<?php echo (int) $row->id; ?>" class="lk-pvc-row">
				<td><?php echo (int) $row->id; ?></td>
				<td>
					<strong><?php echo esc_html( $row->student_name ); ?></strong><br>
					<span class="lk-muted"><?php echo esc_html( $row->student_email ); ?></span>
				</td>
				<td><?php echo esc_html( $row->order_uid ?: '–' ); ?></td>
				<td title="<?php echo esc_attr( $course_name ); ?>"><?php echo esc_html( wp_trim_words( $course_name, 5, '…' ) ); ?></td>
				<td><?php echo esc_html( number_format( (float) $row->fee_amount, 2 ) ); ?></td>
				<td><?php echo esc_html( $row->bank_name ?: '–' ); ?></td>
				<td><?php echo $row->payment_date ? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row->payment_date ) ) ) : '–'; ?></td>
				<td class="lk-pvc-receipt-cell">
					<?php if ( $row->receipt_url ) : ?>
						<?php if ( $is_image ) : ?>
						<a href="#" class="lk-pvc-view-receipt" data-url="<?php echo esc_attr( $row->receipt_url ); ?>" data-type="image">
							<img src="<?php echo esc_url( $row->receipt_url ); ?>" alt="<?php esc_attr_e( 'Receipt', 'learnkit' ); ?>" class="lk-pvc-thumb">
						</a>
						<?php else : ?>
						<a href="<?php echo esc_url( $row->receipt_url ); ?>" target="_blank" class="button button-small">
							<?php esc_html_e( 'PDF', 'learnkit' ); ?>
						</a>
						<?php endif; ?>
					<?php else : ?>
					<span class="lk-muted">–</span>
					<?php endif; ?>
				</td>
				<td>
					<span class="lk-badge <?php echo esc_attr( $badge_class ); ?>">
						<?php echo esc_html( $status_label ); ?>
					</span>
				</td>
				<td>
					<?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $row->created_at ) ) ); ?><br>
					<span class="lk-muted"><?php echo esc_html( wp_date( get_option( 'time_format' ), strtotime( $row->created_at ) ) ); ?></span>
				</td>
				<td class="lk-pvc-actions">
					<?php if ( 'approved' !== $row->status ) : ?>
					<button type="button" class="button button-small lk-pvc-act lk-pvc-approve" data-action="approve" data-id="<?php echo (int) $row->id; ?>">
						<?php esc_html_e( 'Approve', 'learnkit' ); ?>
					</button>
					<?php endif; ?>
					<?php if ( 'rejected' !== $row->status && 'approved' !== $row->status ) : ?>
					<button type="button" class="button button-small lk-pvc-act lk-pvc-reject" data-action="reject" data-id="<?php echo (int) $row->id; ?>">
						<?php esc_html_e( 'Reject', 'learnkit' ); ?>
					</button>
					<?php endif; ?>
					<?php if ( ! in_array( $row->status, [ 'cancelled', 'failed', 'approved' ], true ) ) : ?>
					<button type="button" class="button button-small lk-pvc-act lk-pvc-cancel" data-action="cancel" data-id="<?php echo (int) $row->id; ?>">
						<?php esc_html_e( 'Cancel', 'learnkit' ); ?>
					</button>
					<?php endif; ?>
					<?php if ( ! in_array( $row->status, [ 'failed', 'approved' ], true ) ) : ?>
					<button type="button" class="button button-small lk-pvc-act lk-pvc-fail" data-action="fail" data-id="<?php echo (int) $row->id; ?>">
						<?php esc_html_e( 'Fail', 'learnkit' ); ?>
					</button>
					<?php endif; ?>
					<?php if ( ! empty( $row->admin_note ) ) : ?>
					<span class="lk-pvc-note-icon dashicons dashicons-admin-comments" title="<?php echo esc_attr( $row->admin_note ); ?>"></span>
					<?php endif; ?>
				</td>
			</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<!-- ── Pagination ────────────────────────────────────────────────────── -->
	<?php if ( $total_pages > 1 ) :
		$page_args = array_filter( [
			'status'    => $filter_status,
			'bank'      => $filter_bank,
			'date_from' => $filter_date_from,
			'date_to'   => $filter_date_to,
			's'         => $filter_search,
		] );
	?>
	<div class="lk-pvc-pagination">
		<?php for ( $p = 1; $p <= $total_pages; $p++ ) : ?>
		<a
			href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-payment-confirmations', array_merge( $page_args, [ 'paged' => $p ] ) ) ); ?>"
			class="lk-pvc-page-btn <?php echo $p === $current_page ? 'current' : ''; ?>"
		><?php echo (int) $p; ?></a>
		<?php endfor; ?>
	</div>
	<?php endif; ?>
	<?php endif; ?>
</div>

<!-- ── Receipt Lightbox Modal ────────────────────────────────────────────── -->
<div id="lk-pvc-receipt-modal" style="display:none">
	<div class="lk-pvc-modal-overlay"></div>
	<div class="lk-pvc-modal-box">
		<button type="button" class="lk-pvc-modal-close" title="<?php esc_attr_e( 'Close', 'learnkit' ); ?>">&times;</button>
		<img id="lk-pvc-receipt-img" src="" alt="<?php esc_attr_e( 'Payment Receipt', 'learnkit' ); ?>">
	</div>
</div>

<!-- ── Note Modal ────────────────────────────────────────────────────────── -->
<div id="lk-pvc-note-modal" style="display:none">
	<div class="lk-pvc-modal-overlay"></div>
	<div class="lk-pvc-modal-box lk-pvc-note-box">
		<button type="button" class="lk-pvc-modal-close">&times;</button>
		<h3 id="lk-pvc-note-title"></h3>
		<label for="lk-pvc-note-text"><?php esc_html_e( 'Admin Note (optional):', 'learnkit' ); ?></label>
		<textarea id="lk-pvc-note-text" rows="3" style="width:100%;margin-top:6px"></textarea>
		<div style="margin-top:12px;display:flex;gap:8px;justify-content:flex-end">
			<button type="button" id="lk-pvc-note-confirm" class="button button-primary"><?php esc_html_e( 'Confirm', 'learnkit' ); ?></button>
			<button type="button" class="button lk-pvc-modal-close"><?php esc_html_e( 'Cancel', 'learnkit' ); ?></button>
		</div>
	</div>
</div>
