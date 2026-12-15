<?php

/**
 * Checkout Manager
 *
 * Responsibilities:
 *  - Cart (session-based, single course/bundle at a time)
 *  - Coupon validation and application
 *  - Tax calculation
 *  - Order creation and gateway routing
 *  - AJAX handlers for cart, coupon apply, checkout submit
 *  - Frontend page registration (cart, checkout, order-confirmation)
 *  - Handle PayPal return URL capture
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class Checkout {
    const CART_SESSION_KEY = 'learnkit_cart';

    // -----------------------------------------------------------------------
    // Hook Registration
    // -----------------------------------------------------------------------
    public function register_hooks( \LearnKit\Core\Loader $loader ) {
        $loader->add_filter( 'template_include', $this, 'template_include' );
        $loader->add_action( 'template_redirect', $this, 'handle_lk_action' );
        // Order confirmation page: public query vars (gateway return URLs), legacy names mapped.
        $loader->add_filter( 'query_vars', $this, 'register_query_vars' );
        $loader->add_filter( 'request', $this, 'map_legacy_query_vars' );
        // AJAX
        $loader->add_action( 'wp_ajax_learnkit_add_to_cart', $this, 'ajax_add_to_cart' );
        $loader->add_action( 'wp_ajax_nopriv_learnkit_add_to_cart', $this, 'ajax_add_to_cart' );
        $loader->add_action( 'wp_ajax_learnkit_checkout_submit', $this, 'ajax_checkout_submit' );
        $loader->add_action( 'wp_ajax_learnkit_get_cart', $this, 'ajax_get_cart' );
        $loader->add_action( 'wp_ajax_nopriv_learnkit_get_cart', $this, 'ajax_get_cart' );
        // Guest checkout: email existence check
        // Guest checkout: inline sign-in from the checkout panel
        $loader->add_action( 'wp_ajax_nopriv_learnkit_inline_login', $this, 'ajax_inline_login' );
        // Guest checkout: allow nopriv submission
        $loader->add_action( 'wp_ajax_nopriv_learnkit_checkout_submit', $this, 'ajax_checkout_submit' );
    }

    /**
     * AJAX: sign a guest in from the checkout page without leaving it.
     */
    public function ajax_inline_login() {
        check_ajax_referer( 'learnkit_checkout', 'nonce' );
        $email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- password is used exactly as typed, as WordPress core does; sanitizing or unslashing would change it.
        $pwd = (string) ($_POST['password'] ?? '');
        if ( !$email || !is_email( $email ) ) {
            wp_send_json_error( [
                'message' => __( 'Please enter a valid email.', 'learnkit' ),
            ] );
        }
        if ( '' === $pwd ) {
            wp_send_json_error( [
                'message' => __( 'Please enter your password.', 'learnkit' ),
            ] );
        }
        // Guest checkout sign-in: wp_signon() runs core's authenticate filters
        // (it accepts an email address as the login). One message for an unknown
        // email and a wrong password, so accounts cannot be discovered here.
        $user = wp_signon( [
            'user_login'    => $email,
            'user_password' => $pwd,
            'remember'      => true,
        ], is_ssl() );
        if ( is_wp_error( $user ) ) {
            wp_send_json_error( [
                'message' => __( 'Invalid email or password.', 'learnkit' ),
            ] );
        }
        wp_send_json_success( [
            'user_id' => (int) $user->ID,
        ] );
    }

    // -----------------------------------------------------------------------
    // Session Cart
    // -----------------------------------------------------------------------
    /**
     * Validate a cart (one course or bundle item plus its totals) against
     * the cart structure built by add_item(). Unknown keys are dropped;
     * a cart without a valid item id and type is treated as empty.
     *
     * @param mixed $cart Cart read from or written to the session.
     * @return array Clean cart, or [] when invalid.
     */
    private static function clean_cart( $cart ) {
        $text = [
            'type' => 'text',
            'max'  => 200,
        ];
        $amount = [
            'type' => 'number',
            'min'  => 0,
        ];
        $fields = [
            'item_id'       => [
                'type' => 'int',
                'min'  => 0,
            ],
            'item_type'     => [
                'type'   => 'enum',
                'values' => ['course'],
            ],
            'title'         => [
                'type' => 'text',
                'max'  => 500,
            ],
            'pricing_model' => [
                'type' => 'key',
            ],
            'subtotal'      => $amount,
            'currency'      => [
                'type'    => 'text',
                'max'     => 10,
                'pattern' => '/^[A-Za-z]{0,10}$/',
            ],
            'discount'      => $amount,
            'tax'           => $amount,
            'total'         => $amount,
        ];
        $clean = learnkit_sanitize_by_schema( $cart, [
            'type'   => 'object',
            'fields' => $fields,
        ] );
        if ( empty( $clean['item_id'] ) || empty( $clean['item_type'] ) ) {
            return [];
        }
        return $clean;
    }

    /**
     * Open the PHP session that holds the cart. Only cart, checkout and add-to-cart requests call this
     * (never every page load, REST or loopback requests). Returns false when sessions are disabled or
     * output has already started; the session data read earlier in the request stays in $_SESSION.
     */
    private static function open_cart_session() : bool {
        if ( !function_exists( 'session_status' ) ) {
            return false;
            // PHP without the session extension: no cart (see Environment::notices()).
        }
        if ( PHP_SESSION_ACTIVE === session_status() ) {
            return true;
        }
        if ( PHP_SESSION_DISABLED === session_status() || headers_sent() ) {
            return false;
        }
        return session_start();
    }

    /**
     * Write the session and release its lock right away, so other requests of the same visitor
     * (AJAX, other tabs) are not blocked and no session stays open for the rest of the request.
     */
    private static function close_cart_session() : void {
        if ( function_exists( 'session_status' ) && PHP_SESSION_ACTIVE === session_status() ) {
            session_write_close();
        }
    }

    public static function get_cart() {
        self::open_cart_session();
        // Text-sanitized here; clean_cart() then validates the structure and each field's type and range.
        $cart = ( isset( $_SESSION[self::CART_SESSION_KEY] ) ? map_deep( $_SESSION[self::CART_SESSION_KEY], 'sanitize_text_field' ) : [] );
        self::close_cart_session();
        return self::clean_cart( $cart );
    }

    public static function set_cart( $cart ) {
        if ( !self::open_cart_session() ) {
            return;
        }
        $_SESSION[self::CART_SESSION_KEY] = self::clean_cart( $cart );
        self::close_cart_session();
    }

    public static function clear_cart() {
        if ( !self::open_cart_session() ) {
            return;
        }
        unset($_SESSION[self::CART_SESSION_KEY]);
        self::close_cart_session();
    }

    /**
     * Add a course or bundle to the cart (replaces previous item).
     *
     * @param int    $id    Course or bundle ID.
     * @param string $type  'course' | 'bundle'
     */
    /**
     * Whether the current visitor may put this item in the cart: a LearnKit course whose content they
     * may see (published, course password satisfied or enrolled — Access::can_view_course_content), or
     * in the premium edition a published course bundle.
     *
     * @param int    $id   Item ID.
     * @param string $type 'course' or 'bundle'.
     */
    public static function can_buy( $id, $type = 'course' ) : bool {
        $id = absint( $id );
        return 'learnkit_course' === get_post_type( $id ) && \LearnKit\Core\Access::can_view_course_content( $id );
    }

    public static function add_item( $id, $type = 'course', $batch_id = 0 ) {
        if ( !self::can_buy( $id, $type ) ) {
            return new \WP_Error('learnkit_not_purchasable', __( 'This course is not available.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        $price_data = null;
        if ( null === $price_data ) {
            $type = 'course';
            $price_data = \LearnKit\Modules\OrderManager::get_course_price( $id );
        }
        $subtotal = (float) ($price_data['active_price'] ?? 0);
        $cart = [
            'item_id'       => absint( $id ),
            'item_type'     => $type,
            'title'         => get_the_title( $id ),
            'pricing_model' => $price_data['pricing_model'] ?? 'free',
            'subtotal'      => $subtotal,
            'currency'      => $price_data['currency'] ?? get_option( 'learnkit_currency', 'USD' ),
            'discount'      => 0,
            'tax'           => 0,
            'total'         => $subtotal,
        ];
        $cart['tax'] = \LearnKit\Modules\OrderManager::calculate_tax( $cart['subtotal'] - $cart['discount'] );
        $cart['total'] = round( $cart['subtotal'] - $cart['discount'] + $cart['tax'], 2 );
        self::set_cart( $cart );
        return $cart;
    }

    // -----------------------------------------------------------------------
    // Checkout Submission
    // -----------------------------------------------------------------------
    /**
     * Build order from cart and process via selected gateway.
     *
     * @param string $gateway_id
     * @param array  $gateway_data  POST data for the gateway.
     * @return array|WP_Error  Gateway result array or error.
     */
    public static function process_checkout( $gateway_id, $gateway_data = [] ) {
        if ( !is_user_logged_in() ) {
            return new \WP_Error('not_logged_in', __( 'You must be logged in to checkout.', 'learnkit' ));
        }
        $cart = self::get_cart();
        if ( empty( $cart ) ) {
            return new \WP_Error('empty_cart', __( 'Your cart is empty.', 'learnkit' ));
        }
        // The cart item is checked again: it may have been unpublished or password-protected since.
        if ( !self::can_buy( (int) $cart['item_id'], (string) $cart['item_type'] ) ) {
            self::clear_cart();
            return new \WP_Error('learnkit_not_purchasable', __( 'This course is not available.', 'learnkit' ), [
                'status' => 403,
            ]);
        }
        $gateway = \LearnKit\Modules\PaymentGateway::get( $gateway_id );
        // Fall back to free gateway for zero-total orders
        if ( !$gateway || !$gateway->enabled ) {
            if ( (float) $cart['total'] <= 0 ) {
                $gateway = \LearnKit\Modules\PaymentGateway::get( 'free' );
            } else {
                return new \WP_Error('invalid_gateway', __( 'Payment method not available.', 'learnkit' ));
            }
        }
        // Use free gateway automatically for zero-total
        if ( (float) $cart['total'] <= 0 ) {
            $gateway = \LearnKit\Modules\PaymentGateway::get( 'free' );
        }
        // Create order
        $order_data = [
            'user_id'  => get_current_user_id(),
            'subtotal' => $cart['subtotal'],
            'discount' => $cart['discount'],
            'tax'      => $cart['tax'],
            'total'    => $cart['total'],
            'currency' => $cart['currency'],
            'gateway'  => $gateway->id,
            'status'   => \LearnKit\Modules\OrderManager::STATUS_PENDING,
        ];
        if ( 'course' === $cart['item_type'] ) {
            $order_data['course_id'] = $cart['item_id'];
        }
        $order_id = \LearnKit\Modules\OrderManager::create( $order_data );
        if ( is_wp_error( $order_id ) ) {
            return $order_id;
        }
        // Process payment
        $result = $gateway->process_payment( $order_id, $gateway_data );
        if ( 'success' === ($result['result'] ?? '') ) {
            self::clear_cart();
        }
        return $result;
    }

    // -----------------------------------------------------------------------
    // Order confirmation URL + query vars
    // -----------------------------------------------------------------------
    /**
     * Order confirmation page for an order (gateways and checkout redirect here).
     *
     * @param string $order_uid Order UID.
     * @param string $status    success|failed|cancelled|pending.
     * @return string Unescaped URL.
     */
    public static function confirmation_url( $order_uid, $status ) {
        $page_id = (int) get_option( 'learnkit_checkout_page_id', 0 );
        $base = ( $page_id ? get_permalink( $page_id ) : home_url( '/lk-checkout/' ) );
        return add_query_arg( [
            'learnkit_order'        => rawurlencode( (string) $order_uid ),
            'learnkit_order_status' => sanitize_key( (string) $status ),
        ], $base );
    }

    /**
     * Public query vars of the order confirmation page, and the names used before (lk_order, lk_status).
     *
     * @param string[] $vars Public query vars.
     * @return string[]
     */
    public function register_query_vars( $vars ) {
        return array_merge( (array) $vars, [
            'learnkit_order',
            'learnkit_order_status',
            'lk_order',
            'lk_status'
        ] );
    }

    /**
     * Confirmation links made before the rename (?lk_order=…&lk_status=…), e.g. in gateway sessions
     * still open, keep working: the old names are moved to the new ones.
     *
     * @param array $query_vars Parsed query vars.
     * @return array
     */
    public function map_legacy_query_vars( $query_vars ) {
        foreach ( [
            'lk_order'  => 'learnkit_order',
            'lk_status' => 'learnkit_order_status',
        ] as $old => $new ) {
            if ( isset( $query_vars[$old] ) ) {
                if ( !isset( $query_vars[$new] ) ) {
                    $query_vars[$new] = $query_vars[$old];
                }
                unset($query_vars[$old]);
            }
        }
        return $query_vars;
    }

    // -----------------------------------------------------------------------
    // Cart links: ?lk_action=checkout|add_to_cart&course_id=NN&lk_nonce=…
    // -----------------------------------------------------------------------
    /** Cart actions a link may carry. */
    const LINK_ACTIONS = ['checkout', 'add_to_cart'];

    /**
     * Link that puts a course in the cart (and goes to checkout or the cart), signed for this
     * action and course.
     *
     * @param string $action    'checkout' or 'add_to_cart'.
     * @param int    $course_id Course (or bundle) ID.
     * @param array  $extra     More arguments (premium: batch_id, type).
     * @return string Unescaped URL.
     */
    public static function action_url( $action, $course_id, array $extra = [] ) {
        // Unescaped (escape on output): wp_nonce_url() would return an HTML-escaped "&amp;" URL.
        return add_query_arg( array_merge( [
            'lk_action' => $action,
            'course_id' => (int) $course_id,
        ], $extra, [
            'lk_nonce' => wp_create_nonce( 'learnkit_' . $action . '_' . (int) $course_id ),
        ] ), home_url( '/' ) );
    }

    /**
     * The cart action of this request, its nonce verified before anything else is read:
     * null when the request carries none; 'action' => '' when its nonce is missing, wrong or expired.
     *
     * @return array{action:string,course_id:int,batch_id:int,type:string}|null
     */
    public static function requested_action() {
        static $result = false;
        if ( false !== $result ) {
            return $result;
        }
        if ( !isset( $_GET['lk_action'] ) ) {
            $result = null;
            return $result;
        }
        $result = [
            'action'    => '',
            'course_id' => 0,
            'batch_id'  => 0,
            'type'      => 'course',
        ];
        foreach ( self::LINK_ACTIONS as $action ) {
            $valid = wp_verify_nonce( ( isset( $_GET['lk_nonce'] ) ? sanitize_key( wp_unslash( $_GET['lk_nonce'] ) ) : '' ), 'learnkit_' . $action . '_' . (( isset( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : 0 )) );
            if ( !$valid ) {
                continue;
            }
            $result['action'] = $action;
            $result['course_id'] = ( isset( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : 0 );
            break;
        }
        return $result;
    }

    public function handle_lk_action() {
        $request = self::requested_action();
        if ( null === $request ) {
            return;
        }
        if ( '' === $request['action'] ) {
            // Missing, wrong or expired nonce (e.g. a page served from cache): nothing is added; back to where
            // the visitor came from, whose fresh link they can use. Without a referrer: the Courses page, the course
            // archive, or the home page. (The archive alone answered false when a Courses page is set, so the
            // redirect never happened and the visitor got an empty page.)
            $back = wp_get_referer();
            if ( !$back ) {
                $back = learnkit_courses_url();
            }
            wp_safe_redirect( ( $back ? $back : home_url( '/' ) ) );
            exit;
        }
        $action = $request['action'];
        $course_id = $request['course_id'];
        if ( 'checkout' === $action ) {
            $batch_id = $request['batch_id'];
            $type = $request['type'];
            if ( $course_id ) {
                self::add_item( $course_id, $type, $batch_id );
            }
            $checkout_page_id = (int) get_option( 'learnkit_checkout_page_id', 0 );
            $target = ( $checkout_page_id ? get_permalink( $checkout_page_id ) : '' );
            if ( !$target ) {
                $target = home_url( '/lk-checkout/' );
            }
            wp_safe_redirect( $target );
            exit;
        }
        if ( 'add_to_cart' === $action ) {
            $batch_id = $request['batch_id'];
            if ( $course_id ) {
                self::add_item( $course_id, 'course', $batch_id );
            }
            $cart_page_id = (int) get_option( 'learnkit_cart_page_id', 0 );
            $target = ( $cart_page_id ? get_permalink( $cart_page_id ) : home_url( '/lk-cart/' ) );
            wp_safe_redirect( $target );
            exit;
        }
    }

    // -----------------------------------------------------------------------
    // Template Routing
    // -----------------------------------------------------------------------
    public function template_include( $template ) {
        $page_id = (int) get_option( 'learnkit_checkout_page_id' );
        if ( !$page_id || !is_page( $page_id ) ) {
            return $template;
        }
        $lk_order = sanitize_text_field( (string) get_query_var( 'learnkit_order' ) );
        if ( $lk_order ) {
            // Confirmation page
            return LEARNKIT_PLUGIN_DIR . 'public/partials/checkout/order-confirmation.php';
        }
        $cart = self::get_cart();
        if ( !empty( $cart ) ) {
            return LEARNKIT_PLUGIN_DIR . 'public/partials/checkout/checkout.php';
        }
        return LEARNKIT_PLUGIN_DIR . 'public/partials/checkout/cart.php';
    }

    // -----------------------------------------------------------------------
    // AJAX Handlers
    // -----------------------------------------------------------------------
    public function ajax_add_to_cart() {
        check_ajax_referer( 'learnkit_checkout', 'nonce' );
        $item_id = absint( $_POST['item_id'] ?? 0 );
        $item_type = sanitize_key( $_POST['item_type'] ?? 'course' );
        $batch_id = 0;
        if ( !$item_id ) {
            wp_send_json_error( [
                'message' => __( 'Invalid item.', 'learnkit' ),
            ] );
        }
        $cart = self::add_item( $item_id, $item_type, $batch_id );
        if ( is_wp_error( $cart ) ) {
            wp_send_json_error( [
                'message' => $cart->get_error_message(),
            ], 404 );
        }
        wp_send_json_success( [
            'cart'         => $cart,
            'checkout_url' => get_permalink( get_option( 'learnkit_checkout_page_id' ) ),
        ] );
    }

    public function ajax_get_cart() {
        // Read-only: the visitor's own session cart (guests included), behind the checkout nonce.
        check_ajax_referer( 'learnkit_checkout', 'nonce' );
        wp_send_json_success( self::get_cart() );
    }

    public function ajax_checkout_submit() {
        check_ajax_referer( 'learnkit_checkout', 'nonce' );
        // Guest flow: resolve the user (login existing / create new) before processing.
        if ( !is_user_logged_in() ) {
            $email = sanitize_email( wp_unslash( $_POST['guest_email'] ?? '' ) );
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- password is used exactly as typed, as WordPress core does; sanitizing or unslashing would change it.
            $password = (string) ($_POST['guest_password'] ?? '');
            $first_name = mb_substr( sanitize_text_field( wp_unslash( $_POST['guest_first_name'] ?? '' ) ), 0, 60 );
            $last_name = mb_substr( sanitize_text_field( wp_unslash( $_POST['guest_last_name'] ?? '' ) ), 0, 60 );
            if ( !$email || !is_email( $email ) ) {
                wp_send_json_error( [
                    'message' => __( 'Please enter a valid email address.', 'learnkit' ),
                ] );
            }
            if ( !$password ) {
                wp_send_json_error( [
                    'message' => __( 'Password is required.', 'learnkit' ),
                ] );
            }
            $existing_id = email_exists( $email );
            if ( $existing_id ) {
                // Guest checkout with an existing account: sign in through wp_signon()
                // so core's authenticate filters run.
                $user = wp_signon( [
                    'user_login'    => get_userdata( $existing_id )->user_login,
                    'user_password' => $password,
                    'remember'      => true,
                ], is_ssl() );
                if ( is_wp_error( $user ) ) {
                    wp_send_json_error( [
                        'message' => __( 'Invalid email or password.', 'learnkit' ),
                    ] );
                }
            } else {
                // Create a student account.
                if ( !get_option( 'users_can_register' ) ) {
                    wp_send_json_error( [
                        'message' => __( 'Registration is disabled. Please contact the administrator.', 'learnkit' ),
                    ] );
                }
                if ( strlen( $password ) < 6 ) {
                    wp_send_json_error( [
                        'message' => __( 'Password must be at least 6 characters.', 'learnkit' ),
                    ] );
                }
                $username = \LearnKit\Modules\AuthPages::unique_username_from_email( $email );
                if ( '' === $username ) {
                    wp_send_json_error( [
                        'message' => __( 'We could not create an account with these details.', 'learnkit' ),
                    ] );
                }
                // Guest checkout account creation: always the student role, never one
                // from the request.
                $new_user_id = wp_insert_user( [
                    'user_login'   => $username,
                    'user_pass'    => $password,
                    'user_email'   => $email,
                    'first_name'   => $first_name,
                    'last_name'    => $last_name,
                    'display_name' => ( trim( $first_name . ' ' . $last_name ) ?: $username ),
                    'role'         => ( get_role( 'learnkit_student' ) ? 'learnkit_student' : 'subscriber' ),
                ] );
                if ( is_wp_error( $new_user_id ) ) {
                    wp_send_json_error( [
                        'message' => __( 'We could not create an account with these details.', 'learnkit' ),
                    ] );
                }
                // Log the new student in so the order belongs to them; only right
                // after the account was created in this request.
                $new_user = get_userdata( $new_user_id );
                wp_set_current_user( $new_user_id );
                wp_set_auth_cookie( $new_user_id, true );
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook, fired after a programmatic login.
                do_action( 'wp_login', $new_user->user_login, $new_user );
                do_action( 'learnkit_student_registered', $new_user_id, 'automatic' );
            }
        }
        $gateway_id = sanitize_key( $_POST['gateway'] ?? '' );
        $gateway_data = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['gateway_data'] ?? [] ) );
        $result = self::process_checkout( $gateway_id, $gateway_data );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [
                'message' => $result->get_error_message(),
            ] );
        }
        if ( 'success' === ($result['result'] ?? '') ) {
            wp_send_json_success( [
                'redirect' => $result['redirect'] ?? '',
            ] );
        }
        wp_send_json_error( [
            'message' => $result['message'] ?? __( 'Payment failed.', 'learnkit' ),
        ] );
    }

}
