<?php

/**
 * Payment Gateway — Abstract Base + Registry
 *
 * All gateway classes extend LearnKit_Payment_Gateway_Base.
 * The registry (\LearnKit\Modules\PaymentGateway) manages active gateways.
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// ============================================================================
// Abstract Base
// ============================================================================
abstract class LearnKit_Payment_Gateway_Base {
    /** @var string  Unique gateway slug (e.g. 'stripe') */
    public $id = '';

    /** @var string  Admin display name */
    public $name = '';

    /** @var string  Short description shown on checkout */
    public $description = '';

    /** @var bool  Whether the gateway is enabled in settings */
    public $enabled = false;

    /** @var bool  Whether the gateway supports subscriptions */
    public $supports_subscriptions = false;

    /** @var bool  Whether the gateway supports refunds */
    public $supports_refunds = false;

    public function __construct() {
        $this->enabled = (bool) get_option( "learnkit_gateway_{$this->id}_enabled", false );
        $this->init_settings();
    }

    /**
     * Load gateway-specific settings from options.
     * Override in child class to read API keys etc.
     */
    protected function init_settings() {
    }

    /**
     * Process a payment.
     *
     * @param int   $order_id  LearnKit order ID.
     * @param array $data      Gateway-specific data from checkout POST.
     * @return array {
     *   result: 'success'|'failure',
     *   redirect?: string,   // URL to redirect to (e.g. PayPal approval URL)
     *   message?: string,    // Error message on failure
     * }
     */
    public abstract function process_payment( $order_id, $data );

    /**
     * Handle incoming webhook / IPN.
     * Called from the REST endpoint `POST /learnkit/v1/webhook/{gateway}` with its request. Never exits:
     * returns true when the event was accepted, a WP_Error (with an HTTP status) when it was rejected.
     *
     * @param \WP_REST_Request|null $request The webhook request.
     * @return true|\WP_Error
     */
    public function handle_webhook( $request = null ) {
        return true;
    }

    /**
     * The webhook request, checked: it must be the REST request of this gateway's own endpoint
     * (learnkit/v1/webhook/{id}). Anything else (no request, another route, a "gateway" parameter on some other
     * request) is refused with a WP_Error before the payload is read.
     *
     * @param mixed $request Request passed to handle_webhook().
     * @return \WP_REST_Request|\WP_Error
     */
    protected function webhook_request( $request ) {
        if ( !$request instanceof \WP_REST_Request || '/learnkit/v1/webhook/' . $this->id !== untrailingslashit( (string) $request->get_route() ) ) {
            return new \WP_Error('learnkit_webhook_endpoint', __( 'This is not the webhook endpoint of this gateway.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        return $request;
    }

    /**
     * The rejection of a webhook whose signature (or verification) failed.
     *
     * @return \WP_Error
     */
    protected function webhook_invalid_signature() {
        return new \WP_Error('learnkit_webhook_signature', __( 'Invalid signature.', 'learnkit' ), [
            'status' => 400,
        ]);
    }

    /**
     * Process a refund.
     *
     * @param int    $order_id
     * @param float  $amount
     * @param string $reason
     * @return bool|WP_Error
     */
    public function process_refund( $order_id, $amount, $reason = '' ) {
        return new \WP_Error('not_supported', __( 'Refunds not supported by this gateway.', 'learnkit' ));
    }

    /**
     * Render the payment fields on the checkout page.
     * Output raw HTML — called inside the checkout form.
     */
    public function payment_fields() {
    }

    /**
     * Get an option value for this gateway.
     *
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    protected function get_option( $key, $default = '' ) {
        return get_option( "learnkit_gateway_{$this->id}_{$key}", $default );
    }

    /**
     * Whether the gateway is in test/sandbox mode.
     */
    protected function is_test_mode() {
        return (bool) $this->get_option( 'test_mode', true );
    }

    /**
     * Log a gateway message.
     */
    protected function log( $message, $level = 'info' ) {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            learnkit_debug_log( "[LearnKit:{$this->id}] {$message}" );
        }
    }

}

// ============================================================================
// Gateway Registry
// ============================================================================
class PaymentGateway {
    /** @var LearnKit_Payment_Gateway_Base[]  Registered gateway instances. */
    private static $gateways = [];

    // -----------------------------------------------------------------------
    // Hook Registration
    // -----------------------------------------------------------------------
    public function register_hooks( \LearnKit\Core\Loader $loader ) {
        $loader->add_action( 'init', $this, 'load_gateways' );
        $loader->add_action( 'rest_api_init', $this, 'register_webhook_routes' );
    }

    // -----------------------------------------------------------------------
    // Gateway Loading
    // -----------------------------------------------------------------------
    public function load_gateways() {
        // Built-in gateways
        $built_in = [];
        $built_in[] = '\\LearnKit\\Modules\\Gateways\\FreeGateway';
        foreach ( $built_in as $class ) {
            if ( class_exists( $class ) ) {
                self::register( new $class() );
            }
        }
        // Allow add-ons to register custom gateways
        do_action( 'learnkit_register_payment_gateways' );
    }

    /**
     * Register a gateway instance.
     *
     * @param LearnKit_Payment_Gateway_Base $gateway
     */
    public static function register( \LearnKit_Payment_Gateway_Base $gateway ) {
        self::$gateways[$gateway->id] = $gateway;
    }

    /**
     * Get all registered gateways.
     *
     * @return LearnKit_Payment_Gateway_Base[]
     */
    public static function get_all() {
        return self::$gateways;
    }

    /**
     * Get enabled gateways only.
     *
     * @return LearnKit_Payment_Gateway_Base[]
     */
    public static function get_enabled() {
        return array_filter( self::$gateways, fn( $g ) => $g->enabled );
    }

    /**
     * Get a single gateway by slug.
     *
     * @param string $id
     * @return LearnKit_Payment_Gateway_Base|null
     */
    public static function get( $id ) {
        return self::$gateways[$id] ?? null;
    }

    // -----------------------------------------------------------------------
    // Webhook Routing
    // -----------------------------------------------------------------------
    public function register_webhook_routes() {
        // Public by design: payment providers call this URL without a WordPress
        // login. Each gateway authenticates the request in its handle_webhook()
        // before changing any state, and rejects it (HTTP 400) otherwise: Stripe
        // and Paddle verify an HMAC signature header with the webhook secret,
        // Razorpay (HMAC-SHA256) and Paystack (HMAC-SHA512) verify the body
        // signature with the configured secret, PayPal verifies the event through
        // PayPal's verify-webhook-signature API with the webhook ID. All fail
        // closed when the secret is not configured. Gateways without webhooks
        // (free, offline) do nothing. An unknown gateway returns 404.
        register_rest_route( 'learnkit/v1', '/webhook/(?P<gateway>[a-z0-9_]+)', [
            'methods'             => \WP_REST_Server::ALLMETHODS,
            'callback'            => [$this, 'handle_webhook'],
            'permission_callback' => '__return_true',
        ] );
    }

    public function handle_webhook( $req ) {
        $gateway_id = sanitize_key( \LearnKit\Core\Access::url_str( $req, 'gateway' ) );
        $gateway = self::get( $gateway_id );
        if ( !$gateway ) {
            return new \WP_Error('unknown_gateway', 'Unknown gateway.', [
                'status' => 404,
            ]);
        }
        // The gateway answers with true or a WP_Error (400 bad signature, 404 wrong endpoint); it never exits.
        $result = $gateway->handle_webhook( $req );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( [
            'received' => true,
        ] );
    }

}

// Intentional alias — the 6 gateway children extend the global name `\LearnKit_Payment_Gateway_Base`.
// Cannot be removed without renaming the abstract base to a PSR-4 name and updating all child `extends` clauses.
class_alias( __NAMESPACE__ . '\\LearnKit_Payment_Gateway_Base', 'LearnKit_Payment_Gateway_Base', false );