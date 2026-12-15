<?php

/**
 * Admin Orders List
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !current_user_can( 'learnkit_manage_payments' ) ) {
    wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
}
// Route to detail view
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-orders' );
$learnkit_order_id = $learnkit_args['order_id'];
if ( 'view' === $learnkit_args['action'] && $learnkit_order_id ) {
    include __DIR__ . '/order-detail.php';
    return;
}
// NOTE: status-update side effect is handled on `admin_init` in
// \LearnKit\Admin\Admin::handle_order_status_update() — by the time this template
// runs, output has already started and wp_safe_redirect() would silently
// fail, producing the blank-screen bug. The success notice is read from
// `lk_notice` below.
// Show flash notices that admin_init left behind in the query string.
$lk_notice = $learnkit_args['lk_notice'];
$lk_notice_text = '';
if ( 'status_updated' === $lk_notice ) {
    $lk_new_status = $learnkit_args['to'];
    if ( $lk_new_status ) {
        /* translators: %s: new status (e.g. completed) */
        $lk_notice_text = sprintf( esc_html__( 'Order status updated to %s.', 'learnkit' ), esc_html( $lk_new_status ) );
    } else {
        $lk_notice_text = esc_html__( 'Order status updated.', 'learnkit' );
    }
} elseif ( 'status_failed' === $lk_notice ) {
    $lk_notice_text = esc_html__( 'Could not update order status. Please try again.', 'learnkit' );
}
// Filters
$status = $learnkit_args['status'];
$gateway = $learnkit_args['gateway'];
$search = $learnkit_args['s'];
$per_page = 20;
$paged = max( 1, $learnkit_args['paged'] );
$learnkit_page_url = static function ( $n ) use($status, $gateway, $search) {
    return \LearnKit\Admin\Screens::url( 'learnkit-orders', [
        'status'  => $status,
        'gateway' => $gateway,
        's'       => $search,
        'paged'   => $n,
    ] );
};
$result = \LearnKit\Modules\OrderManager::list( [
    'status'   => $status,
    'gateway'  => $gateway,
    'per_page' => $per_page,
    'page'     => $paged,
] );
$orders = $result['items'];
$total = $result['total'];
$num_pages = (int) ceil( $total / $per_page );
global $wpdb;
$status_counts = $wpdb->get_results( "SELECT status, COUNT(*) as cnt FROM {$wpdb->prefix}learnkit_orders GROUP BY status", OBJECT_K );
$total_all = array_sum( array_column( (array) $status_counts, 'cnt' ) );
$statuses = [
    ''           => __( 'All', 'learnkit' ),
    'pending'    => __( 'Pending', 'learnkit' ),
    'processing' => __( 'Processing', 'learnkit' ),
    'completed'  => __( 'Completed', 'learnkit' ),
    'failed'     => __( 'Failed', 'learnkit' ),
    'refunded'   => __( 'Refunded', 'learnkit' ),
    'cancelled'  => __( 'Cancelled', 'learnkit' ),
];
$status_pill_map = [
    'pending'    => 'lk-status-pill--pending',
    'processing' => 'lk-status-pill--private',
    'completed'  => 'lk-status-pill--published',
    'failed'     => 'lk-status-pill--trash',
    'refunded'   => 'lk-status-pill--draft',
    'cancelled'  => 'lk-status-pill--draft',
];
$currency_symbol = get_option( 'learnkit_currency_symbol', '$' );
$gateways_list = [
    'stripe',
    'paypal',
    'razorpay',
    'paystack',
    'paddle',
    'free',
    'offline'
];
?>
<div class="wrap learnkit-page">
<?php 
echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-orders' ) );
if ( $lk_notice_text ) {
    ?>
<div class="lk-flash-notice lk-flash-notice--<?php 
    echo ( 'status_failed' === $lk_notice ? 'error' : 'success' );
    ?>" role="status"
	style="display:flex;align-items:center;gap:10px;padding:12px 16px;border-radius:8px;margin-bottom:14px;font-size:13.5px;<?php 
    echo ( 'status_failed' === $lk_notice ? 'background:#fee2e2;border-left:3px solid #dc2626;color:#991b1b;' : 'background:#ecfdf5;border-left:3px solid #10b981;color:#065f46;' );
    ?>">
	<span class="dashicons dashicons-<?php 
    echo ( 'status_failed' === $lk_notice ? 'warning' : 'yes-alt' );
    ?>" aria-hidden="true"></span>
	<span><?php 
    echo esc_html( $lk_notice_text );
    ?></span>
</div>
<?php 
}
?>
<div class="lk-main-card">

	<div class="lk-card-page-header">
		<div class="lk-card-page-header-main">
			<h1 class="lk-page-title"><?php 
esc_html_e( 'Orders', 'learnkit' );
?></h1>
		</div>
		<div class="lk-card-page-header-actions">
			<button type="button" id="lk-add-payment-btn" class="button button-primary">
				<span class="dashicons dashicons-plus-alt"></span>
				<?php 
esc_html_e( 'Add Payment', 'learnkit' );
?>
			</button>
		</div>
	</div>

	<div class="lk-card-toolbar">
		<nav class="lk-tabs">
			<?php 
foreach ( $statuses as $slug => $label ) {
    $cnt = ( $slug ? (int) ($status_counts[$slug]->cnt ?? 0) : $total_all );
    $active = ( $status === $slug ? 'active' : '' );
    $url = \LearnKit\Admin\Screens::url( 'learnkit-orders', [
        'status' => $slug,
    ] );
    ?>
			<a href="<?php 
    echo esc_url( $url );
    ?>" class="lk-tab-link <?php 
    echo esc_attr( $active );
    ?>">
				<?php 
    echo esc_html( $label );
    ?>
				<span class="lk-tab-count"><?php 
    echo (int) $cnt;
    ?></span>
			</a>
			<?php 
}
?>
		</nav>
		<div class="lk-toolbar-right">
			<form method="get" action="<?php 
echo esc_url( admin_url( 'admin.php' ) );
?>" style="display:flex;gap:8px;align-items:center;">
				<?php 
echo wp_kses( \LearnKit\Admin\Screens::form_fields( 'learnkit-orders' ), [
    'input' => [
        'type'  => [],
        'name'  => [],
        'value' => [],
    ],
] );
?>
				<?php 
if ( $status ) {
    ?><input type="hidden" name="status" value="<?php 
    echo esc_attr( $status );
    ?>"><?php 
}
?>
				<select name="gateway" class="lk-modal-select" style="width:130px;">
					<option value=""><?php 
esc_html_e( 'All Gateways', 'learnkit' );
?></option>
					<?php 
foreach ( $gateways_list as $g ) {
    ?>
					<option value="<?php 
    echo esc_attr( $g );
    ?>" <?php 
    selected( $gateway, $g );
    ?>><?php 
    echo esc_html( ucfirst( $g ) );
    ?></option>
					<?php 
}
?>
				</select>
				<div class="lk-search-box">
					<span class="dashicons dashicons-search"></span>
					<input type="search" name="s" value="<?php 
echo esc_attr( $search );
?>"
					       placeholder="<?php 
esc_attr_e( 'Order ID or email…', 'learnkit' );
?>">
				</div>
			</form>
		</div>
	</div>

	<table class="lk-data-table">
		<thead>
			<tr>
				<th><input type="checkbox" id="lk-select-all"></th>
				<th><?php 
esc_html_e( 'Order', 'learnkit' );
?></th>
				<th><?php 
esc_html_e( 'Student', 'learnkit' );
?></th>
				<th><?php 
$lk_item_col = __( 'Course', 'learnkit' );
echo esc_html( $lk_item_col );
?></th>
				<th><?php 
esc_html_e( 'Total', 'learnkit' );
?></th>
				<th><?php 
esc_html_e( 'Gateway', 'learnkit' );
?></th>
				<th><?php 
esc_html_e( 'Date', 'learnkit' );
?></th>
				<th><?php 
esc_html_e( 'Status', 'learnkit' );
?></th>
				<th><?php 
esc_html_e( 'Action', 'learnkit' );
?></th>
			</tr>
		</thead>
		<tbody>
		<?php 
if ( $orders ) {
    foreach ( $orders as $order ) {
        $student = get_userdata( $order->user_id );
        $pill_cls = $status_pill_map[$order->status] ?? 'lk-status-pill--draft';
        $item_title = '';
        if ( $order->course_id ) {
            $item_title = get_the_title( $order->course_id );
        }
        $view_url = \LearnKit\Admin\Screens::url( 'learnkit-orders', [
            'action'   => 'view',
            'order_id' => $order->id,
        ] );
        $complete_url = wp_nonce_url( add_query_arg( [
            'update_status' => 'completed',
            'order_id'      => $order->id,
        ] ), 'learnkit_order_status_' . $order->id );
        $refund_url = wp_nonce_url( add_query_arg( [
            'update_status' => 'refunded',
            'order_id'      => $order->id,
        ] ), 'learnkit_order_status_' . $order->id );
        ?>
		<tr>
			<td><input type="checkbox" class="lk-row-check" value="<?php 
        echo (int) $order->id;
        ?>"></td>
			<td class="lk-cell-title">
				<a href="<?php 
        echo esc_url( $view_url );
        ?>"><?php 
        echo esc_html( $order->order_uid );
        ?></a>
			</td>
			<td>
				<?php 
        if ( $student ) {
            ?>
				<span style="font-size:13px;font-weight:500;"><?php 
            echo esc_html( $student->display_name );
            ?></span>
				<div style="font-size:11px;color:var(--lk-text-muted);"><?php 
            echo esc_html( $student->user_email );
            ?></div>
				<?php 
        } else {
            ?>—<?php 
        }
        ?>
			</td>
			<td style="font-size:13px;"><?php 
        echo ( $item_title ? esc_html( $item_title ) : '—' );
        ?></td>
			<td>
				<strong><?php 
        echo esc_html( $currency_symbol . number_format( (float) $order->total, 2 ) );
        ?></strong>
				<?php 
        if ( (float) $order->discount > 0 ) {
            ?>
				<div style="font-size:11px;color:var(--lk-success);">-<?php 
            echo esc_html( $currency_symbol . number_format( (float) $order->discount, 2 ) );
            ?></div>
				<?php 
        }
        ?>
			</td>
			<td style="font-size:13px;"><?php 
        echo esc_html( ucfirst( ( $order->gateway ?: '—' ) ) );
        ?></td>
			<td style="font-size:12px;color:var(--lk-text-muted);"><?php 
        echo esc_html( mysql2date( get_option( 'date_format' ), $order->created_at ) );
        ?></td>
			<td>
				<span class="lk-status-pill <?php 
        echo esc_attr( $pill_cls );
        ?>" style="cursor:default;">
					<?php 
        echo esc_html( ucfirst( $order->status ) );
        ?>
				</span>
			</td>
			<td>
				<div class="lk-action-cell">
					<a href="<?php 
        echo esc_url( $view_url );
        ?>" class="lk-action-icon-btn" title="<?php 
        esc_attr_e( 'View', 'learnkit' );
        ?>">
						<span class="dashicons dashicons-visibility"></span>
					</a>
					<div class="lk-dots-wrap">
						<button type="button" class="lk-dots-btn">•••</button>
						<div class="lk-dots-menu">
							<a href="<?php 
        echo esc_url( $view_url );
        ?>">
								<span class="dashicons dashicons-visibility"></span>
								<?php 
        esc_html_e( 'View Order', 'learnkit' );
        ?>
							</a>
							<?php 
        if ( 'completed' !== $order->status ) {
            ?>
							<a href="<?php 
            echo esc_url( $complete_url );
            ?>"
							   data-lk-confirm="<?php 
            esc_attr_e( 'The student will be enrolled and gain immediate access to the course.', 'learnkit' );
            ?>"
							   data-lk-confirm-title="<?php 
            esc_attr_e( 'Mark order as completed?', 'learnkit' );
            ?>"
							   data-lk-confirm-ok="<?php 
            esc_attr_e( 'Mark Completed', 'learnkit' );
            ?>">
								<span class="dashicons dashicons-yes-alt"></span>
								<?php 
            esc_html_e( 'Mark Completed', 'learnkit' );
            ?>
							</a>
							<?php 
        }
        ?>
							<?php 
        if ( 'refunded' !== $order->status && 'completed' === $order->status ) {
            ?>
							<a href="<?php 
            echo esc_url( $refund_url );
            ?>"
							   data-lk-confirm="<?php 
            esc_attr_e( 'The order will be marked refunded. Course access for this student will be revoked.', 'learnkit' );
            ?>"
							   data-lk-confirm-title="<?php 
            esc_attr_e( 'Refund this order?', 'learnkit' );
            ?>"
							   data-lk-confirm-ok="<?php 
            esc_attr_e( 'Refund', 'learnkit' );
            ?>"
							   data-lk-confirm-danger="1">
								<span class="dashicons dashicons-undo"></span>
								<?php 
            esc_html_e( 'Refund', 'learnkit' );
            ?>
							</a>
							<?php 
        }
        ?>
						</div>
					</div>
				</div>
			</td>
		</tr>
		<?php 
    }
} else {
    ?>
		<tr class="lk-empty-table">
			<td colspan="9">
				<div class="lk-empty-state">
					<span class="dashicons dashicons-cart" style="font-size:48px;width:48px;height:48px;color:#d1d5db;"></span>
					<h3><?php 
    esc_html_e( 'No Orders Found', 'learnkit' );
    ?></h3>
					<p><?php 
    esc_html_e( 'Orders will appear here once students start purchasing courses.', 'learnkit' );
    ?></p>
				</div>
			</td>
		</tr>
		<?php 
}
?>
		</tbody>
	</table>

	<div class="lk-table-footer">
		<span><?php 
/* translators: 1: number shown, 2: total */
echo esc_html( sprintf( __( 'Showing %1$d out of %2$d', 'learnkit' ), count( $orders ), (int) $total ) );
?></span>
		<div class="lk-table-footer-right">
			<?php 
if ( $num_pages > 1 ) {
    ?>
			<div class="lk-pagination">
				<?php 
    if ( $paged > 1 ) {
        ?>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( 1 ) );
        ?>">&laquo;</a>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( $paged - 1 ) );
        ?>">&lsaquo;</a>
				<?php 
    }
    ?>
				<?php 
    for ($i = max( 1, $paged - 2 ); $i <= min( $num_pages, $paged + 2 ); $i++) {
        ?>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( $i ) );
        ?>" class="<?php 
        echo ( $i === $paged ? 'lk-page-active' : '' );
        ?>"><?php 
        echo (int) $i;
        ?></a>
				<?php 
    }
    ?>
				<?php 
    if ( $paged < $num_pages ) {
        ?>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( $paged + 1 ) );
        ?>">&rsaquo;</a>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( $num_pages ) );
        ?>">&raquo;</a>
				<?php 
    }
    ?>
			</div>
			<?php 
}
?>
		</div>
	</div>

</div><!-- .lk-main-card -->
</div><!-- .wrap -->

<?php 
// Students + courses for the Add Payment modal selects.
$_lk_students = get_users( [
    'role__in' => ['learnkit_student', 'subscriber'],
    'number'   => 500,
    'fields'   => ['ID', 'display_name', 'user_email'],
] );
$_lk_courses = get_posts( [
    'post_type'   => 'learnkit_course',
    'numberposts' => 500,
    'post_status' => 'publish',
    'orderby'     => 'title',
    'order'       => 'ASC',
] );
$_lk_add_nonce = wp_create_nonce( 'learnkit_add_manual_payment' );
?>
<div id="lk-add-payment-modal" class="lk-ap-backdrop" style="display:none;">
	<div class="lk-ap-modal" role="dialog" aria-modal="true">
		<div class="lk-ap-header">
			<div>
				<h2><?php 
esc_html_e( 'Add Manual Payment', 'learnkit' );
?></h2>
				<p><?php 
esc_html_e( 'Record an offline enrollment and optionally grant course access immediately.', 'learnkit' );
?></p>
			</div>
			<button type="button" class="lk-ap-close lk-modal-close" aria-label="<?php 
esc_attr_e( 'Close', 'learnkit' );
?>">&times;</button>
		</div>
		<form id="lk-add-payment-form" class="lk-ap-form">
			<input type="hidden" name="_nonce" value="<?php 
echo esc_attr( $_lk_add_nonce );
?>">

			<div class="lk-ap-grid">
				<div class="lk-ap-field lk-ap-col-2">
					<label><?php 
esc_html_e( 'Student', 'learnkit' );
?> <span>*</span></label>
					<select name="user_id" required>
						<option value=""><?php 
esc_html_e( 'Select a student…', 'learnkit' );
?></option>
						<?php 
foreach ( $_lk_students as $u ) {
    ?>
						<option value="<?php 
    echo (int) $u->ID;
    ?>"><?php 
    echo esc_html( $u->display_name . ' — ' . $u->user_email );
    ?></option>
						<?php 
}
?>
					</select>
				</div>

				<div class="lk-ap-field lk-ap-col-2">
					<label><?php 
esc_html_e( 'Course', 'learnkit' );
?> <span>*</span></label>
					<select name="course_id" required>
						<option value=""><?php 
esc_html_e( 'Select a course…', 'learnkit' );
?></option>
						<?php 
foreach ( $_lk_courses as $c ) {
    ?>
						<option value="<?php 
    echo (int) $c->ID;
    ?>"><?php 
    echo esc_html( $c->post_title );
    ?></option>
						<?php 
}
?>
					</select>
				</div>

				<div class="lk-ap-field">
					<label><?php 
esc_html_e( 'Amount', 'learnkit' );
?> <span>*</span></label>
					<div class="lk-ap-amount">
						<span class="lk-ap-currency"><?php 
echo esc_html( get_option( 'learnkit_currency_symbol', '$' ) );
?></span>
						<input type="number" name="total" step="0.01" min="0" placeholder="0.00" required>
					</div>
				</div>

				<div class="lk-ap-field">
					<label><?php 
esc_html_e( 'Payment Method', 'learnkit' );
?></label>
					<select name="gateway">
						<option value="offline"><?php 
esc_html_e( 'Offline / Bank Transfer', 'learnkit' );
?></option>
						<option value="cash"><?php 
esc_html_e( 'Cash', 'learnkit' );
?></option>
						<option value="stripe">Stripe</option>
						<option value="paypal">PayPal</option>
						<option value="razorpay">Razorpay</option>
						<option value="free"><?php 
esc_html_e( 'Free / Complimentary', 'learnkit' );
?></option>
					</select>
				</div>

				<div class="lk-ap-field lk-ap-col-2">
					<label><?php 
esc_html_e( 'Order Status', 'learnkit' );
?></label>
					<div class="lk-ap-status-group">
						<label class="lk-ap-radio">
							<input type="radio" name="status" value="pending">
							<span><strong><?php 
esc_html_e( 'Pending', 'learnkit' );
?></strong><em><?php 
esc_html_e( 'Awaiting payment', 'learnkit' );
?></em></span>
						</label>
						<label class="lk-ap-radio">
							<input type="radio" name="status" value="processing">
							<span><strong><?php 
esc_html_e( 'Processing', 'learnkit' );
?></strong><em><?php 
esc_html_e( 'Payment received', 'learnkit' );
?></em></span>
						</label>
						<label class="lk-ap-radio">
							<input type="radio" name="status" value="completed" checked>
							<span><strong><?php 
esc_html_e( 'Completed', 'learnkit' );
?></strong><em><?php 
esc_html_e( 'Enroll student now', 'learnkit' );
?></em></span>
						</label>
					</div>
				</div>
			</div>

			<p id="lk-add-payment-msg" class="lk-ap-msg"></p>

			<div class="lk-ap-footer">
				<button type="button" class="button lk-modal-close"><?php 
esc_html_e( 'Cancel', 'learnkit' );
?></button>
				<button type="submit" class="button button-primary"><?php 
esc_html_e( 'Save Payment', 'learnkit' );
?></button>
			</div>
		</form>
	</div>
</div>
<?php 
wp_enqueue_script( 'learnkit-order-list' );
wp_add_inline_script( 'learnkit-order-list', 'var learnkitOrderList = ' . wp_json_encode( [
    'i18n' => [
        'saving'              => __( 'Saving…', 'learnkit' ),
        'couldNotSavePayment' => __( 'Could not save payment.', 'learnkit' ),
        'savePayment'         => __( 'Save Payment', 'learnkit' ),
        'serverError'         => __( 'Server error.', 'learnkit' ),
    ],
] ) . ';', 'before' );