<?php

/**
 * Order Manager
 *
 * Responsibilities:
 *  - Order CRUD (create, get, update status, list, delete)
 *  - Order meta helpers
 *  - Order UID generation (LKO-YYYYMMDD-XXXXXXXX)
 *  - Status transitions + action hooks
 *  - Admin REST API for order management
 *  - Auto-enroll on payment completion
 *
 * Statuses: pending | processing | completed | failed | refunded | cancelled
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class OrderManager {
    const STATUS_PENDING = 'pending';

    const STATUS_PROCESSING = 'processing';

    const STATUS_COMPLETED = 'completed';

    const STATUS_FAILED = 'failed';

    const STATUS_REFUNDED = 'refunded';

    const STATUS_CANCELLED = 'cancelled';

    // -----------------------------------------------------------------------
    // Hook Registration
    // -----------------------------------------------------------------------
    public function register_hooks( \LearnKit\Core\Loader $loader ) {
        $loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
        // Auto-enroll when order transitions to completed
        $loader->add_action(
            'learnkit_order_completed',
            $this,
            'on_order_completed',
            10,
            1
        );
        // Auto-revoke enrollments when order transitions OUT of completed
        $loader->add_action(
            'learnkit_order_status_changed',
            $this,
            'on_status_changed_revoke',
            10,
            3
        );
    }

    // -----------------------------------------------------------------------
    // Order CRUD (static)
    // -----------------------------------------------------------------------
    /**
     * Create a new order.
     *
     * @param array $data {
     *   user_id, course_id, bundle_id, coupon_id, subtotal, discount, tax,
     *   total, currency, gateway, status
     * }
     * @return int|WP_Error  Order ID.
     */
    public static function create( $data ) {
        global $wpdb;
        $uid = self::generate_uid();
        $insert = [
            'order_uid'  => $uid,
            'user_id'    => absint( $data['user_id'] ?? get_current_user_id() ),
            'course_id'  => absint( $data['course_id'] ?? 0 ),
            'bundle_id'  => absint( $data['bundle_id'] ?? 0 ),
            'coupon_id'  => absint( $data['coupon_id'] ?? 0 ),
            'subtotal'   => (float) ($data['subtotal'] ?? 0),
            'discount'   => (float) ($data['discount'] ?? 0),
            'tax'        => (float) ($data['tax'] ?? 0),
            'total'      => (float) ($data['total'] ?? 0),
            'currency'   => strtoupper( sanitize_text_field( $data['currency'] ?? 'USD' ) ),
            'status'     => sanitize_key( $data['status'] ?? self::STATUS_PENDING ),
            'gateway'    => sanitize_text_field( $data['gateway'] ?? '' ),
            'created_at' => current_time( 'mysql' ),
            'updated_at' => current_time( 'mysql' ),
        ];
        $result = $wpdb->insert( $wpdb->prefix . 'learnkit_orders', $insert );
        if ( false === $result ) {
            return new \WP_Error('db_error', $wpdb->last_error);
        }
        $order_id = (int) $wpdb->insert_id;
        do_action( 'learnkit_order_created', $order_id, $insert );
        return $order_id;
    }

    /**
     * Retrieve a single order by ID or UID.
     *
     * @param int|string $id  Order ID (int) or order_uid (string).
     * @return object|null
     */
    public static function get( $id ) {
        global $wpdb;
        if ( is_numeric( $id ) ) {
            return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_orders WHERE id = %d", (int) $id ) );
        }
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_orders WHERE order_uid = %s", $id ) );
    }

    /**
     * Update order status with hooks.
     *
     * @param int    $order_id
     * @param string $new_status
     * @param array  $extra  Additional columns to update (gateway_txn_id, gateway_response, etc.).
     * @return bool
     */
    public static function update_status( $order_id, $new_status, $extra = [] ) {
        global $wpdb;
        $order = self::get( $order_id );
        if ( !$order ) {
            return false;
        }
        $old_status = $order->status;
        $data = array_merge( $extra, [
            'status' => sanitize_key( $new_status ),
        ] );
        $result = $wpdb->update( $wpdb->prefix . 'learnkit_orders', $data, [
            'id' => $order_id,
        ] );
        if ( false === $result ) {
            return false;
        }
        do_action(
            'learnkit_order_status_changed',
            $order_id,
            $new_status,
            $old_status
        );
        do_action( "learnkit_order_{$new_status}", $order_id );
        return true;
    }

    /**
     * List orders with filters.
     *
     * @param array $args { user_id, course_id, status, gateway, per_page, page }
     * @return array { items: [], total: int }
     */
    public static function list( $args = [] ) {
        global $wpdb;
        $user_id = absint( $args['user_id'] ?? 0 );
        $course_id = absint( $args['course_id'] ?? 0 );
        $status = sanitize_key( $args['status'] ?? '' );
        $gateway = sanitize_text_field( $args['gateway'] ?? '' );
        $per_page = max( 1, absint( $args['per_page'] ?? 20 ) );
        $page = max( 1, absint( $args['page'] ?? 1 ) );
        $offset = ($page - 1) * $per_page;
        // Optional filters: 0 or '' switches a filter off ('0' counts as no value, as before).
        $status = ( $status ?: '' );
        $gateway = ( $gateway ?: '' );
        $values = [
            $user_id,
            $user_id,
            $course_id,
            $course_id,
            $status,
            $status,
            $gateway,
            $gateway
        ];
        $items = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}learnkit_orders WHERE ( %d = 0 OR user_id = %d ) AND ( %d = 0 OR course_id = %d ) AND ( %s = '' OR status = %s ) AND ( %s = '' OR gateway = %s ) ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $values[0],
            $values[1],
            $values[2],
            $values[3],
            $values[4],
            $values[5],
            $values[6],
            $values[7],
            $per_page,
            $offset
        ) );
        $total = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_orders WHERE ( %d = 0 OR user_id = %d ) AND ( %d = 0 OR course_id = %d ) AND ( %s = '' OR status = %s ) AND ( %s = '' OR gateway = %s )",
            $values[0],
            $values[1],
            $values[2],
            $values[3],
            $values[4],
            $values[5],
            $values[6],
            $values[7]
        ) );
        return [
            'items' => ( $items ?: [] ),
            'total' => $total,
        ];
    }

    /**
     * Delete an order (and its meta).
     *
     * @param int $order_id
     */
    public static function delete( $order_id ) {
        global $wpdb;
        $wpdb->delete( $wpdb->prefix . 'learnkit_order_meta', [
            'order_id' => $order_id,
        ] );
        $wpdb->delete( $wpdb->prefix . 'learnkit_orders', [
            'id' => $order_id,
        ] );
        do_action( 'learnkit_order_deleted', $order_id );
    }

    // -----------------------------------------------------------------------
    // Order Meta
    // -----------------------------------------------------------------------
    public static function add_meta( $order_id, $key, $value ) {
        global $wpdb;
        $wpdb->insert( $wpdb->prefix . 'learnkit_order_meta', [
            'order_id'   => absint( $order_id ),
            'meta_key'   => sanitize_key( $key ),
            'meta_value' => maybe_serialize( $value ),
        ] );
    }

    public static function get_meta( $order_id, $key ) {
        global $wpdb;
        $value = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->prefix}learnkit_order_meta WHERE order_id = %d AND meta_key = %s LIMIT 1", absint( $order_id ), sanitize_key( $key ) ) );
        return ( $value ? maybe_unserialize( $value ) : null );
    }

    public static function update_meta( $order_id, $key, $value ) {
        global $wpdb;
        $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}learnkit_order_meta WHERE order_id = %d AND meta_key = %s LIMIT 1", absint( $order_id ), sanitize_key( $key ) ) );
        if ( $existing ) {
            $wpdb->update( $wpdb->prefix . 'learnkit_order_meta', [
                'meta_value' => maybe_serialize( $value ),
            ], [
                'order_id' => absint( $order_id ),
                'meta_key' => sanitize_key( $key ),
            ] );
        } else {
            self::add_meta( $order_id, $key, $value );
        }
    }

    // -----------------------------------------------------------------------
    // UID Generation
    // -----------------------------------------------------------------------
    /**
     * Generate a unique order UID: LKO-YYYYMMDD-XXXXXXXX
     */
    public static function generate_uid() {
        global $wpdb;
        do {
            $uid = 'LKO-' . gmdate( 'Ymd' ) . '-' . strtoupper( wp_generate_password( 8, false ) );
            $exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}learnkit_orders WHERE order_uid = %s", $uid ) );
        } while ( $exists );
        return $uid;
    }

    // -----------------------------------------------------------------------
    // Auto-enrollment on Payment Complete
    // -----------------------------------------------------------------------
    public function on_order_completed( $order_id ) {
        $order = self::get( $order_id );
        if ( !$order ) {
            return;
        }
        // Loyalty/batch context — if this order was placed against a specific
        // batch, enroll the student into it so batch-gated content unlocks
        // immediately and the loyalty code is tied to a real purchase.
        $batch_id = (int) self::get_meta( $order_id, '_batch_id' );
        if ( class_exists( '\\LearnKit\\Modules\\Enrollment' ) ) {
            if ( $order->course_id ) {
                \LearnKit\Modules\Enrollment::enroll( $order->user_id, $order->course_id, [
                    'source'   => 'payment',
                    'order_id' => $order_id,
                    'batch_id' => $batch_id,
                ] );
            }
        }
        do_action( 'learnkit_payment_enrollment_complete', $order_id, $order );
    }

    /**
     * Auto-revoke enrollments when an order transitions out of 'completed'.
     *
     * Listens to learnkit_order_status_changed (fired by update_status()).
     * Only acts on the completed → not-completed direction — transitions
     * INTO completed are handled by on_order_completed() above; flips
     * BETWEEN non-completed states are no-ops because no enrollment exists
     * yet for them.
     *
     * Revoke is scoped via source_order_id so only enrollments actually
     * created by THIS order are touched. Legacy / manual / free / gift
     * enrollments (source_order_id IS NULL) are never affected.
     *
     * Fires 'learnkit_enrollment_revoked' per affected row so downstream
     * modules (notifications, gamification, certificates) can react.
     *
     * @param int    $order_id
     * @param string $new_status
     * @param string $old_status
     */
    public function on_status_changed_revoke( $order_id, $new_status, $old_status ) {
        if ( 'completed' !== $old_status ) {
            return;
        }
        $revoke_targets = [
            'pending',
            'processing',
            'failed',
            'refunded',
            'cancelled'
        ];
        if ( !in_array( $new_status, $revoke_targets, true ) ) {
            return;
        }
        $revoked = \LearnKit\Data\Databases\EnrollmentDB::instance()->revoke_by_order( (int) $order_id );
        if ( empty( $revoked ) ) {
            return;
        }
        foreach ( $revoked as $row ) {
            /**
             * Fired for each enrollment that was auto-revoked because its
             * source order moved out of 'completed'. Replaces the legacy
             * learnkit_enrollment_refunded action (RefundManager-only).
             *
             * @param int $user_id
             * @param int $course_id
             * @param int $order_id
             */
            do_action(
                'learnkit_enrollment_revoked',
                (int) $row->user_id,
                (int) $row->course_id,
                (int) $order_id
            );
        }
    }

    // -----------------------------------------------------------------------
    // Pricing Helpers (static)
    // -----------------------------------------------------------------------
    /**
     * Get the active price for a course (respects pricing model).
     *
     * @param int $course_id
     * @return array { price, sale_price, pricing_model, currency }
     */
    public static function get_course_price( $course_id ) {
        $pricing_model = ( get_post_meta( $course_id, '_learnkit_pricing_model', true ) ?: 'free' );
        $price = (float) get_post_meta( $course_id, '_learnkit_price', true );
        $sale_price = (float) get_post_meta( $course_id, '_learnkit_sale_price', true );
        $sale_start = (string) get_post_meta( $course_id, '_learnkit_sale_start_date', true );
        $sale_end = (string) get_post_meta( $course_id, '_learnkit_sale_end_date', true );
        $currency = get_option( 'learnkit_currency', 'USD' );
        $sale_active = false;
        if ( $sale_price > 0 ) {
            $today = current_time( 'Y-m-d' );
            $after_start = '' === $sale_start || $today >= $sale_start;
            $before_end = '' === $sale_end || $today <= $sale_end;
            $sale_active = $after_start && $before_end;
        }
        return [
            'pricing_model'   => $pricing_model,
            'price'           => $price,
            'sale_price'      => $sale_price,
            'sale_start_date' => $sale_start,
            'sale_end_date'   => $sale_end,
            'sale_active'     => $sale_active,
            'active_price'    => ( $sale_active ? $sale_price : $price ),
            'currency'        => $currency,
        ];
    }

    /**
     * Calculate tax for a price.
     *
     * @param float $price
     * @return float  Tax amount.
     */
    public static function calculate_tax( $price ) {
        $rate = (float) get_option( 'learnkit_tax_rate', 0 );
        if ( !$rate ) {
            return 0.0;
        }
        return round( $price * ($rate / 100), 2 );
    }

    // -----------------------------------------------------------------------
    // REST API
    // -----------------------------------------------------------------------
    public function register_rest_routes() {
        $ns = 'learnkit/v1';
        register_rest_route( $ns, '/orders', [[
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_list'],
            'permission_callback' => [$this, 'rest_admin_perm'],
        ]] );
        register_rest_route( $ns, '/orders/(?P<id>\\d+)', [[
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get'],
            'permission_callback' => [$this, 'rest_admin_perm'],
        ], [
            'methods'             => \WP_REST_Server::EDITABLE,
            'callback'            => [$this, 'rest_update_status'],
            'permission_callback' => [$this, 'rest_admin_perm'],
        ], [
            'methods'             => \WP_REST_Server::DELETABLE,
            'callback'            => [$this, 'rest_delete'],
            'permission_callback' => [$this, 'rest_admin_perm'],
        ]] );
        // My orders (student)
        register_rest_route( $ns, '/my-orders', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_my_orders'],
            'permission_callback' => 'is_user_logged_in',
        ] );
    }

    public function rest_admin_perm() {
        return current_user_can( 'learnkit_manage_payments' );
    }

    public function rest_list( $req ) {
        return rest_ensure_response( self::list( $req->get_params() ) );
    }

    public function rest_get( $req ) {
        $order = self::get( \LearnKit\Core\Access::url_id( $req, 'id' ) );
        if ( !$order ) {
            return new \WP_Error('not_found', __( 'Order not found.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        return rest_ensure_response( $order );
    }

    public function rest_update_status( $req ) {
        $status = sanitize_key( $req->get_param( 'status' ) );
        // One of the order statuses only (it also names the learnkit_order_{status} action).
        $known = [
            self::STATUS_PENDING,
            self::STATUS_PROCESSING,
            self::STATUS_COMPLETED,
            self::STATUS_FAILED,
            self::STATUS_REFUNDED,
            self::STATUS_CANCELLED
        ];
        if ( !in_array( $status, $known, true ) ) {
            return new \WP_Error('missing_status', __( 'A valid status is required.', 'learnkit' ), [
                'status' => 400,
            ]);
        }
        if ( !self::get( \LearnKit\Core\Access::url_id( $req, 'id' ) ) ) {
            return new \WP_Error('not_found', __( 'Order not found.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        self::update_status( \LearnKit\Core\Access::url_id( $req, 'id' ), $status );
        return rest_ensure_response( [
            'updated' => true,
        ] );
    }

    public function rest_delete( $req ) {
        self::delete( \LearnKit\Core\Access::url_id( $req, 'id' ) );
        return rest_ensure_response( [
            'deleted' => true,
        ] );
    }

    public function rest_my_orders( $req ) {
        $args = $req->get_params();
        $args['user_id'] = get_current_user_id();
        return rest_ensure_response( self::list( $args ) );
    }

}
