<?php

/**
 * Dashboard tab — Orders (engine-aware, WC-6).
 *
 * Native engine    → LearnKit orders table (learnkit_orders for this user).
 * WooCommerce mode → cards linking to WC My Account order history (+ shop),
 *                    since WooCommerce owns payment history.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$lk_user_id = get_current_user_id();
?>
<div class="lk-dash-tab" id="lk-tab-orders">
	<div class="lk-dash-tab-header">
		<h2><?php 
esc_html_e( 'My Orders', 'learnkit' );
?></h2>
	</div>

	<?php 
$lk_wc_mode = false;
?>
	<?php 
if ( !$lk_wc_mode ) {
    ?>

		<?php 
    // ── Native engine — this user's LearnKit orders ──────────────────────
    $lk_orders = ( class_exists( '\\LearnKit\\Modules\\OrderManager' ) ? \LearnKit\Modules\OrderManager::list( [
        'user_id'  => $lk_user_id,
        'per_page' => 50,
    ] ) : [
        'items' => [],
    ] );
    $lk_items = $lk_orders['items'] ?? [];
    // Status → pill colour [ text, background ].
    $lk_status_colours = [
        'completed'  => ['#065f46', '#d1fae5'],
        'processing' => ['#92400e', '#fef3c7'],
        'pending'    => ['#92400e', '#fef3c7'],
        'refunded'   => ['#991b1b', '#fee2e2'],
        'cancelled'  => ['#991b1b', '#fee2e2'],
        'failed'     => ['#991b1b', '#fee2e2'],
    ];
    // Translatable status labels (the raw status keys are English).
    $lk_status_labels = [
        'completed'  => __( 'Completed', 'learnkit' ),
        'processing' => __( 'Processing', 'learnkit' ),
        'pending'    => __( 'Pending', 'learnkit' ),
        'refunded'   => __( 'Refunded', 'learnkit' ),
        'cancelled'  => __( 'Cancelled', 'learnkit' ),
        'failed'     => __( 'Failed', 'learnkit' ),
    ];
    ?>

		<?php 
    if ( empty( $lk_items ) ) {
        ?>
		<div class="lk-dash-empty">
			<span class="dashicons dashicons-cart"></span>
			<p><?php 
        esc_html_e( 'You have no orders yet.', 'learnkit' );
        ?></p>
		</div>
		<?php 
    } else {
        ?>
		<div class="lk-dash-table-wrap">
			<table class="lk-dash-table">
				<thead>
					<tr>
						<th><?php 
        esc_html_e( 'Date', 'learnkit' );
        ?></th>
						<th><?php 
        esc_html_e( 'Course', 'learnkit' );
        ?></th>
						<th><?php 
        esc_html_e( 'Amount', 'learnkit' );
        ?></th>
						<th><?php 
        esc_html_e( 'Status', 'learnkit' );
        ?></th>
						<th><span class="screen-reader-text"><?php 
        esc_html_e( 'Actions', 'learnkit' );
        ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php 
        foreach ( $lk_items as $o ) {
            $o_status = sanitize_key( $o->status );
            $o_title = ( $o->course_id ? get_the_title( (int) $o->course_id ) : '' );
            $o_date = ( $o->created_at ? date_i18n( get_option( 'date_format' ), strtotime( $o->created_at ) ) : '' );
            $c = $lk_status_colours[$o_status] ?? ['#334155', '#e2e8f0'];
            ?>
					<tr>
						<td><?php 
            echo esc_html( $o_date );
            ?></td>
						<td><?php 
            echo esc_html( ( $o_title ?: '—' ) );
            ?></td>
						<td><?php 
            echo esc_html( learnkit_format_price( (float) $o->total ) );
            ?></td>
						<td><span style="display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:600;color:<?php 
            echo esc_attr( $c[0] );
            ?>;background:<?php 
            echo esc_attr( $c[1] );
            ?>;"><?php 
            echo esc_html( $lk_status_labels[$o_status] ?? ucfirst( $o_status ) );
            ?></span></td>
						<td>
							<?php 
            // Pending offline orders: the order page holds the bank details and the proof upload form.
            if ( 'offline' === $o->gateway && in_array( $o_status, ['pending', 'processing'], true ) && class_exists( '\\LearnKit\\Modules\\Checkout' ) ) {
                $learnkit_o_has_proof = '' !== \LearnKit\Modules\OfflinePayment::proof_url( $o );
                ?>
							<a class="lk-btn lk-btn-sm lk-upload-proof-link" href="<?php 
                echo esc_url( \LearnKit\Modules\Checkout::confirmation_url( $o->order_uid, 'pending' ) );
                ?>"><?php 
                echo esc_html( ( $learnkit_o_has_proof ? __( 'View / replace proof', 'learnkit' ) : __( 'Upload Payment Proof', 'learnkit' ) ) );
                ?></a>
							<?php 
            }
            ?>
						</td>
					</tr>
					<?php 
        }
        ?>
				</tbody>
			</table>
		</div>
		<?php 
    }
    ?>

	<?php 
}
?>
</div>
