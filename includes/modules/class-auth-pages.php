<?php

/**
 * Auth Pages — Custom Login, Register & Forgot Password
 *
 * Provides plugin-branded auth pages using WordPress auth functions.
 *
 * Options:
 *   learnkit_login_page_id        — WP page ID of the login page
 *   learnkit_register_page_id     — WP page ID of the register page
 *   learnkit_lostpassword_page_id — WP page ID of the forgot-password page
 *
 * AJAX actions (nopriv):
 *   learnkit_ajax_login          — process login form
 *   learnkit_ajax_register       — process register form
 *   learnkit_ajax_lostpassword   — send password-reset email
 *
 * Admin AJAX:
 *   learnkit_generate_pages      — create all missing plugin pages
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class AuthPages {
    // ── Hook Registration ─────────────────────────────────────────────────
    public function register_hooks( \LearnKit\Core\Loader $loader ) {
        // Public AJAX: login, register, lost password. Each handler checks the learnkit_auth_nonce nonce.
        // Guests: logging in is what a logged-out visitor does on the login page.
        $loader->add_action( 'wp_ajax_nopriv_learnkit_ajax_login', $this, 'ajax_login' );
        $loader->add_action( 'wp_ajax_learnkit_ajax_login', $this, 'ajax_login' );
        // Guests: creating an account is only meaningful while logged out.
        $loader->add_action( 'wp_ajax_nopriv_learnkit_ajax_register', $this, 'ajax_register' );
        $loader->add_action( 'wp_ajax_learnkit_ajax_register', $this, 'ajax_register' );
        // Guests: a user who forgot the password cannot log in to ask for a reset link.
        $loader->add_action( 'wp_ajax_nopriv_learnkit_ajax_lostpassword', $this, 'ajax_lostpassword' );
        $loader->add_action( 'wp_ajax_learnkit_ajax_lostpassword', $this, 'ajax_lostpassword' );
        // Admin AJAX: auto-generate all pages
        $loader->add_action( 'wp_ajax_learnkit_generate_pages', $this, 'ajax_generate_pages' );
        // Admin AJAX: create one page (used by module-activation popup)
        $loader->add_action( 'wp_ajax_learnkit_create_page', $this, 'ajax_create_page' );
        // Redirect logged-in users away from auth pages
        $loader->add_action( 'template_redirect', $this, 'redirect_logged_in' );
        // Send logged-out users back to the homepage instead of wp-login.php.
        // Filter wins when the caller passes through `wp_logout_url()` /
        // `wp_safe_redirect( $redirect_to )`; the action covers raw `wp_logout()` calls.
        $loader->add_filter(
            'logout_redirect',
            $this,
            'filter_logout_redirect',
            10,
            3
        );
        $loader->add_action( 'wp_logout', $this, 'force_logout_redirect' );
        // Point WP's built-in lostpassword_url to our custom page
        $loader->add_filter(
            'lostpassword_url',
            $this,
            'filter_lostpassword_url',
            10,
            2
        );
        // Rewrite the reset-password URL embedded in the WP "Password Reset"
        // email so users land on our custom forgot-password page (which now
        // handles the rp/key state) instead of wp-login.php?action=rp.
        $loader->add_filter(
            'retrieve_password_message',
            $this,
            'filter_retrieve_password_message',
            10,
            4
        );
        // Role-based post-auth redirect. Students / subscribers / affiliates
        // must never land on wp-admin; admins / editors / instructors keep
        // their normal workflow.
        $loader->add_filter(
            'login_redirect',
            $this,
            'filter_login_redirect',
            10,
            3
        );
        // Block non-staff users from rendering wp-admin pages. AJAX, REST,
        // cron, and admin-post.php endpoints are explicitly excluded so the
        // plugin's own AJAX (enroll, progress, etc.) continues to work for
        // students.
        $loader->add_action(
            'admin_init',
            $this,
            'gate_admin_area',
            1
        );
        // Label LearnKit pages in the Pages list (like Privacy Policy)
        $loader->add_filter(
            'display_post_states',
            $this,
            'filter_post_states',
            10,
            2
        );
        // Wire instructor-registration visibility to the form-builder toggle.
        $loader->add_filter( 'learnkit_allow_instructor_registration', $this, 'allow_instructor_registration' );
        // Register shortcodes for auth + checkout pages.
        $loader->add_action( 'init', $this, 'register_shortcodes' );
        // Public query vars of the login / forgot-password pages (legacy names mapped on those pages only).
        $loader->add_filter(
            'query_vars',
            $this,
            'register_auth_query_vars',
            99
        );
        $loader->add_filter( 'request', $this, 'map_legacy_auth_vars' );
        // Forgot-password page: process the new-password form before output (post / redirect / get).
        $loader->add_action( 'template_redirect', $this, 'handle_reset_password' );
    }

    // ── Public query vars (login redirect, reset link) ────────────────────
    /** Login page: old name => public query var. */
    const LOGIN_LEGACY_VARS = [
        'redirect_to' => 'learnkit_redirect_to',
    ];

    /** Forgot-password page (reset link from the email): old name => public query var. */
    const RESET_LEGACY_VARS = [
        'action' => 'learnkit_rp_action',
        'key'    => 'learnkit_rp_key',
        'login'  => 'learnkit_rp_login',
    ];

    /** @var string[] Legacy names this class added to the public query vars (not registered by core or another plugin). */
    private static $own_legacy_vars = [];

    /**
     * Public query vars: learnkit_redirect_to (login page), learnkit_rp_action / _key / _login
     * (reset link), learnkit_rp_error / learnkit_rp_done (reset form result), plus the legacy
     * names they replace (redirect_to, action, key, login).
     *
     * @param string[] $vars Public query vars.
     * @return string[]
     */
    public function register_auth_query_vars( $vars ) {
        $vars = (array) $vars;
        foreach ( self::LOGIN_LEGACY_VARS + self::RESET_LEGACY_VARS as $old => $new ) {
            if ( !in_array( $old, $vars, true ) ) {
                $vars[] = $old;
                self::$own_legacy_vars[] = $old;
            }
            $vars[] = $new;
        }
        $vars[] = 'learnkit_rp_error';
        $vars[] = 'learnkit_rp_done';
        return $vars;
    }

    /**
     * Links made before the rename keep working: ?redirect_to= on the LearnKit login page and
     * ?action=rp&key=…&login=… on the LearnKit forgot-password page are moved to the new names.
     * On every other request (wp-login.php never runs this) the old names are left as they
     * would be without this class.
     *
     * @param array $query_vars Parsed query vars.
     * @return array
     */
    public function map_legacy_auth_vars( $query_vars ) {
        $query_vars = (array) $query_vars;
        $map = [];
        if ( isset( $query_vars['redirect_to'] ) ) {
            $page_id = (int) get_option( 'learnkit_login_page_id', 0 );
            if ( CourseManager::request_is_page( $query_vars, $page_id, array_merge( array_keys( self::LOGIN_LEGACY_VARS ), array_values( self::LOGIN_LEGACY_VARS ) ) ) ) {
                $map += self::LOGIN_LEGACY_VARS;
            }
        }
        if ( array_intersect_key( $query_vars, self::RESET_LEGACY_VARS ) ) {
            $page_id = (int) get_option( 'learnkit_lostpassword_page_id', 0 );
            $extra = array_merge( array_keys( self::RESET_LEGACY_VARS ), array_values( self::RESET_LEGACY_VARS ), ['learnkit_rp_error', 'learnkit_rp_done'] );
            if ( CourseManager::request_is_page( $query_vars, $page_id, $extra ) ) {
                $map += self::RESET_LEGACY_VARS;
            }
        }
        foreach ( self::$own_legacy_vars as $old ) {
            if ( !isset( $query_vars[$old] ) ) {
                continue;
            }
            if ( isset( $map[$old] ) && !isset( $query_vars[$map[$old]] ) ) {
                $query_vars[$map[$old]] = $query_vars[$old];
            }
            unset($query_vars[$old]);
        }
        return $query_vars;
    }

    /**
     * Reset-link state of the forgot-password page, from its public query vars.
     *
     * @return array{action:string,key:string,login:string}
     */
    public static function reset_link_state() : array {
        $action = get_query_var( 'learnkit_rp_action' );
        $key = get_query_var( 'learnkit_rp_key' );
        $login = get_query_var( 'learnkit_rp_login' );
        return [
            'action' => ( is_string( $action ) ? sanitize_key( $action ) : '' ),
            'key'    => ( is_string( $key ) ? sanitize_text_field( wp_unslash( $key ) ) : '' ),
            'login'  => ( is_string( $login ) ? sanitize_text_field( wp_unslash( $login ) ) : '' ),
        ];
    }

    /**
     * Forgot-password page: set the new password from the reset form, then redirect back to the
     * page (post / redirect / get) with learnkit_rp_done=1, or with learnkit_rp_error and the
     * reset-link vars so the form is shown again. The page is open to logged-out users, so the
     * form carries its own nonce (learnkit_reset_password_<login>); the reset key is checked
     * with check_password_reset_key() as on wp-login.php.
     */
    public function handle_reset_password() {
        if ( !isset( $_POST['lk_rp_nonce'] ) ) {
            return;
        }
        $state = self::reset_link_state();
        if ( !wp_verify_nonce( sanitize_key( wp_unslash( $_POST['lk_rp_nonce'] ) ), 'learnkit_reset_password_' . $state['login'] ) ) {
            wp_die( esc_html__( 'This form has expired. Please open the reset link from your email again.', 'learnkit' ), esc_html__( 'Password reset', 'learnkit' ), [
                'response' => 403,
            ] );
        }
        if ( !in_array( $state['action'], ['rp', 'resetpass'], true ) || '' === $state['key'] || '' === $state['login'] ) {
            wp_die( esc_html__( 'This password reset link is invalid.', 'learnkit' ), esc_html__( 'Password reset', 'learnkit' ), [
                'response' => 403,
            ] );
        }
        $page_id = get_queried_object_id();
        $page = ( $page_id ? (string) get_permalink( $page_id ) : '' );
        if ( '' === $page ) {
            $page = self::lostpassword_url();
        }
        $user = check_password_reset_key( $state['key'], $state['login'] );
        if ( is_wp_error( $user ) ) {
            // The page shows "Reset link expired" for this link.
            wp_safe_redirect( self::reset_url( $page, $state ) );
            exit;
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- password is used exactly as typed, as WordPress core does; sanitizing or unslashing would change it.
        $new_pwd = ( isset( $_POST['new_password'] ) && is_string( $_POST['new_password'] ) ? $_POST['new_password'] : '' );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- password is used exactly as typed, as WordPress core does; sanitizing or unslashing would change it.
        $confirm = ( isset( $_POST['new_password_confirm'] ) && is_string( $_POST['new_password_confirm'] ) ? $_POST['new_password_confirm'] : '' );
        if ( strlen( $new_pwd ) < 8 ) {
            wp_safe_redirect( add_query_arg( 'learnkit_rp_error', 'short', self::reset_url( $page, $state ) ) );
            exit;
        }
        if ( $new_pwd !== $confirm ) {
            wp_safe_redirect( add_query_arg( 'learnkit_rp_error', 'mismatch', self::reset_url( $page, $state ) ) );
            exit;
        }
        // reset_password() updates the hash, fires the standard hooks, and clears the reset
        // key — preserving compatibility with any plugin that listens for `after_password_reset`.
        reset_password( $user, $new_pwd );
        wp_safe_redirect( add_query_arg( 'learnkit_rp_done', '1', $page ) );
        exit;
    }

    /**
     * Reset link on the forgot-password page (the URL the reset email points to).
     *
     * @param string $page  Forgot-password page URL.
     * @param array  $state action / key / login.
     * @return string Unescaped URL.
     */
    private static function reset_url( string $page, array $state ) : string {
        return add_query_arg( [
            'learnkit_rp_action' => rawurlencode( $state['action'] ),
            'learnkit_rp_key'    => rawurlencode( $state['key'] ),
            'learnkit_rp_login'  => rawurlencode( $state['login'] ),
        ], $page );
    }

    // ── Shortcodes ────────────────────────────────────────────────────────
    public function register_shortcodes() {
        add_shortcode( 'learnkit_login', [$this, 'shortcode_login'] );
        add_shortcode( 'learnkit_register', [$this, 'shortcode_register'] );
        add_shortcode( 'learnkit_forgot_password', [$this, 'shortcode_forgot'] );
        add_shortcode( 'learnkit_checkout', [$this, 'shortcode_checkout'] );
        add_shortcode( 'learnkit_cart', [$this, 'shortcode_cart'] );
    }

    private function render_template( $relative ) {
        $file = LEARNKIT_PLUGIN_DIR . 'public/partials/' . ltrim( $relative, '/' );
        if ( !file_exists( $file ) ) {
            return '';
        }
        ob_start();
        include $file;
        return ob_get_clean();
    }

    public function shortcode_login() {
        return $this->render_template( 'auth/login.php' );
    }

    public function shortcode_register() {
        return $this->render_template( 'auth/register.php' );
    }

    public function shortcode_forgot() {
        return $this->render_template( 'auth/forgot-password.php' );
    }

    public function shortcode_checkout() {
        return $this->render_template( 'checkout/checkout.php' );
    }

    public function shortcode_cart() {
        return $this->render_template( 'checkout/cart.php' );
    }

    // ── Instructor registration filter (wired to option) ──────────────────
    public function allow_instructor_registration( $allowed ) {
        if ( (int) get_option( 'learnkit_allow_instructor_registration', 0 ) === 1 ) {
            return true;
        }
        if ( (int) get_option( 'learnkit_instructor_form_enabled', 0 ) === 1 ) {
            return true;
        }
        return $allowed;
    }

    // ── Form-builder field helpers ────────────────────────────────────────
    /**
     * Canonical ordered field list per role, with core + label metadata.
     * Mirrors the admin form-builder section definitions.
     */
    public static function get_field_catalog( $role ) {
        if ( 'instructor' === $role ) {
            return [
                'first_name'    => [
                    'label' => __( 'First Name', 'learnkit' ),
                    'type'  => 'text',
                    'core'  => true,
                ],
                'last_name'     => [
                    'label' => __( 'Last Name', 'learnkit' ),
                    'type'  => 'text',
                    'core'  => true,
                ],
                'email'         => [
                    'label' => __( 'Email Address', 'learnkit' ),
                    'type'  => 'email',
                    'core'  => true,
                ],
                'password'      => [
                    'label' => __( 'Password', 'learnkit' ),
                    'type'  => 'password',
                    'core'  => true,
                ],
                'phone'         => [
                    'label'      => __( 'Phone Number', 'learnkit' ),
                    'type'       => 'tel',
                    'core'       => false,
                    'default_on' => true,
                ],
                'gender'        => [
                    'label'      => __( 'Gender', 'learnkit' ),
                    'type'       => 'select',
                    'core'       => false,
                    'default_on' => true,
                    'options'    => [
                        'male'   => 'Male',
                        'female' => 'Female',
                        'other'  => 'Other',
                    ],
                ],
                'date_of_birth' => [
                    'label'      => __( 'Date of Birth', 'learnkit' ),
                    'type'       => 'date',
                    'core'       => false,
                    'default_on' => true,
                ],
                'qualification' => [
                    'label'      => __( 'Qualification', 'learnkit' ),
                    'type'       => 'text',
                    'core'       => false,
                    'default_on' => true,
                ],
                'country'       => [
                    'label'      => __( 'Country', 'learnkit' ),
                    'type'       => 'text',
                    'core'       => false,
                    'default_on' => true,
                ],
                'city'          => [
                    'label'      => __( 'City', 'learnkit' ),
                    'type'       => 'text',
                    'core'       => false,
                    'default_on' => true,
                ],
                'bio'           => [
                    'label'      => __( 'Biography / Introduction', 'learnkit' ),
                    'type'       => 'textarea',
                    'core'       => false,
                    'default_on' => true,
                ],
                'expertise'     => [
                    'label'      => __( 'Areas of Expertise', 'learnkit' ),
                    'type'       => 'text',
                    'core'       => false,
                    'default_on' => true,
                ],
                'facebook'      => [
                    'label' => __( 'Facebook URL', 'learnkit' ),
                    'type'  => 'url',
                    'core'  => false,
                ],
                'twitter'       => [
                    'label' => __( 'Twitter / X URL', 'learnkit' ),
                    'type'  => 'url',
                    'core'  => false,
                ],
                'linkedin'      => [
                    'label' => __( 'LinkedIn URL', 'learnkit' ),
                    'type'  => 'url',
                    'core'  => false,
                ],
                'website'       => [
                    'label' => __( 'Personal Website', 'learnkit' ),
                    'type'  => 'url',
                    'core'  => false,
                ],
                'profile_photo' => [
                    'label' => __( 'Profile Photo', 'learnkit' ),
                    'type'  => 'file',
                    'core'  => false,
                ],
                'resume'        => [
                    'label' => __( 'Resume / CV', 'learnkit' ),
                    'type'  => 'file',
                    'core'  => false,
                ],
                'agreement'     => [
                    'label' => __( 'I agree to the Terms & Privacy Policy', 'learnkit' ),
                    'type'  => 'checkbox',
                    'core'  => false,
                ],
            ];
        }
        return [
            'first_name'    => [
                'label' => __( 'First Name', 'learnkit' ),
                'type'  => 'text',
                'core'  => true,
            ],
            'last_name'     => [
                'label' => __( 'Last Name', 'learnkit' ),
                'type'  => 'text',
                'core'  => true,
            ],
            'email'         => [
                'label' => __( 'Email Address', 'learnkit' ),
                'type'  => 'email',
                'core'  => true,
            ],
            'password'      => [
                'label' => __( 'Password', 'learnkit' ),
                'type'  => 'password',
                'core'  => true,
            ],
            'phone'         => [
                'label' => __( 'Phone Number', 'learnkit' ),
                'type'  => 'tel',
                'core'  => false,
            ],
            'date_of_birth' => [
                'label' => __( 'Date of Birth', 'learnkit' ),
                'type'  => 'date',
                'core'  => false,
            ],
            'gender'        => [
                'label'   => __( 'Gender', 'learnkit' ),
                'type'    => 'select',
                'core'    => false,
                'options' => [
                    'male'   => 'Male',
                    'female' => 'Female',
                    'other'  => 'Other',
                ],
            ],
            'address'       => [
                'label' => __( 'Address', 'learnkit' ),
                'type'  => 'text',
                'core'  => false,
            ],
            'city'          => [
                'label' => __( 'City', 'learnkit' ),
                'type'  => 'text',
                'core'  => false,
            ],
            'country'       => [
                'label' => __( 'Country', 'learnkit' ),
                'type'  => 'text',
                'core'  => false,
            ],
            'profile_photo' => [
                'label' => __( 'Profile Photo', 'learnkit' ),
                'type'  => 'file',
                'core'  => false,
            ],
            'bio'           => [
                'label' => __( 'Short Bio', 'learnkit' ),
                'type'  => 'textarea',
                'core'  => false,
            ],
            'agreement'     => [
                'label' => __( 'I agree to the Terms & Privacy Policy', 'learnkit' ),
                'type'  => 'checkbox',
                'core'  => false,
            ],
            'newsletter'    => [
                'label' => __( 'Subscribe to newsletter', 'learnkit' ),
                'type'  => 'checkbox',
                'core'  => false,
            ],
        ];
    }

    /**
     * Return the enabled, ordered fields for a given role,
     * merging the catalog with saved enable/disable toggles.
     *
     * @param string $role 'student' | 'instructor'
     * @return array  [ field_key => field_meta ]
     */
    public static function get_enabled_fields( $role ) {
        $catalog = self::get_field_catalog( $role );
        $saved = ( learnkit_decode_json_by_schema( get_option( 'learnkit_' . $role . '_form_fields', '{}' ), [
            'type'  => 'map',
            'value' => [
                'type' => 'flag',
            ],
        ] ) ?: [] );
        $enabled = [];
        foreach ( $catalog as $key => $meta ) {
            if ( $meta['core'] ) {
                $on = true;
            } elseif ( array_key_exists( $key, $saved ) ) {
                // Admin has made an explicit choice in Form Builder — honour it.
                $on = !empty( $saved[$key] );
            } else {
                // No saved choice yet: fall back to the catalog's default_on flag.
                $on = !empty( $meta['default_on'] );
            }
            if ( $on ) {
                $enabled[$key] = $meta;
            }
        }
        return $enabled;
    }

    // ── Redirect logged-in users away from auth pages ─────────────────────
    public function redirect_logged_in() {
        if ( !is_user_logged_in() || !is_page() ) {
            return;
        }
        $current = (int) get_the_ID();
        $auth_ids = array_filter( [(int) get_option( 'learnkit_login_page_id', 0 ), (int) get_option( 'learnkit_register_page_id', 0 ), (int) get_option( 'learnkit_lostpassword_page_id', 0 )] );
        if ( in_array( $current, $auth_ids, true ) ) {
            // Registration off: administrators stay on the Register page, which tells them how to switch it on.
            if ( (int) get_option( 'learnkit_register_page_id', 0 ) === $current && !get_option( 'users_can_register' ) && current_user_can( 'manage_options' ) ) {
                return;
            }
            $dashboard = ( (int) get_option( 'learnkit_page_dashboard', 0 ) ?: (int) get_option( 'learnkit_dashboard_page_id', 0 ) );
            wp_safe_redirect( ( $dashboard ? get_permalink( $dashboard ) : home_url() ) );
            exit;
        }
    }

    // ── Logout: send users to the homepage instead of wp-login.php ──────
    /**
     * Default the post-logout destination to the site's homepage.
     *
     * Only overrides the WordPress default when the caller hasn't supplied an
     * explicit redirect target — themes / plugins that pass their own logout
     * URL keep working normally.
     *
     * @param string  $redirect_to           Resolved target URL.
     * @param string  $requested_redirect_to Whatever the caller asked for.
     * @param WP_User $user                  The user being logged out.
     * @return string
     */
    public function filter_logout_redirect( $redirect_to, $requested_redirect_to = '', $user = null ) {
        $default_login = wp_login_url();
        // Only step in when the destination is empty or points back at wp-login.php.
        if ( '' === (string) $requested_redirect_to ) {
            if ( '' === (string) $redirect_to || strpos( (string) $redirect_to, 'wp-login.php' ) !== false ) {
                return home_url( '/' );
            }
        }
        return $redirect_to;
    }

    /**
     * Catch-all for `wp_logout()` calls that bypass the filter pipeline (e.g.
     * a plugin that calls wp_logout() directly without redirecting). Sends
     * the visitor to the homepage and exits.
     */
    public function force_logout_redirect() {
        // Skip during AJAX, REST, CLI, cron, or admin context — those have
        // their own response handling and should not be hijacked.
        if ( wp_doing_ajax() || wp_doing_cron() || defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return;
        }
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return;
        }
        if ( is_admin() ) {
            return;
        }
        // Don't double-redirect if headers are already sent.
        if ( headers_sent() ) {
            return;
        }
        wp_safe_redirect( home_url( '/' ) );
        exit;
    }

    // ── Filter: lostpassword_url ─────────────────────────────────────────
    public function filter_lostpassword_url( $url, $redirect ) {
        $page_id = (int) get_option( 'learnkit_lostpassword_page_id', 0 );
        if ( !$page_id || !self::custom_login_enabled() ) {
            return $url;
        }
        $custom = get_permalink( $page_id );
        if ( $redirect ) {
            $custom = add_query_arg( 'redirect_to', rawurlencode( $redirect ), $custom );
        }
        return $custom;
    }

    // ── Filter: retrieve_password_message ────────────────────────────────
    // Replaces WordPress's default plain-text reset email with a fully
    // styled HTML email that contains a "Reset Your Password" button.
    // Falls back to the original message if no custom page is configured.
    //
    // @param string  $message    Email message body (WP default plain text).
    // @param string  $key        Reset key.
    // @param string  $user_login Login of the user.
    // @param WP_User $user_data  User object.
    public function filter_retrieve_password_message(
        $message,
        $key,
        $user_login,
        $user_data
    ) {
        $page_id = (int) get_option( 'learnkit_lostpassword_page_id', 0 );
        if ( !$page_id || !self::custom_login_enabled() ) {
            return $message;
        }
        $reset_url = self::reset_url( (string) get_permalink( $page_id ), [
            'action' => 'rp',
            'key'    => (string) $key,
            'login'  => (string) $user_login,
        ] );
        $site_name = get_bloginfo( 'name' );
        $site_url = home_url();
        $logo_url = get_site_icon_url( 64 );
        $brand_color = '#6d28d9';
        $user_name = ( $user_data->display_name ?: $user_login );
        // Force HTML content-type for this one email then self-remove.
        add_filter( 'wp_mail_content_type', [$this, 'set_html_content_type_once'] );
        ob_start();
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title><?php 
        echo esc_html__( 'Reset Your Password', 'learnkit' );
        ?></title>
</head>
<body style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:#f4f6f9;margin:0;padding:0;">
<div style="max-width:560px;margin:32px auto;background:#ffffff;border-radius:10px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.08);">

  <div style="background:<?php 
        echo esc_attr( $brand_color );
        ?>;padding:28px 32px;text-align:center;">
    <?php 
        if ( $logo_url ) {
            ?>
    <img src="<?php 
            echo esc_url( $logo_url );
            ?>" alt="" width="44" height="44"
         style="border-radius:8px;display:block;margin:0 auto 10px;">
    <?php 
        }
        ?>
    <h1 style="color:#ffffff;margin:0;font-size:20px;font-weight:700;line-height:1.3;">
      <?php 
        echo esc_html( $site_name );
        ?>
    </h1>
  </div>

  <div style="padding:32px 36px;color:#374151;font-size:14px;line-height:1.75;">
    <p style="margin:0 0 14px;">
      <?php 
        /* translators: %s: user display name */
        printf( esc_html__( 'Hi %s,', 'learnkit' ), esc_html( $user_name ) );
        ?>
    </p>
    <p style="margin:0 0 14px;">
      <?php 
        esc_html_e( 'Someone requested a password reset for your account. If this was you, click the button below to choose a new password:', 'learnkit' );
        ?>
    </p>

    <p style="margin:28px 0;text-align:center;">
      <a href="<?php 
        echo esc_url( $reset_url );
        ?>"
         style="display:inline-block;background:<?php 
        echo esc_attr( $brand_color );
        ?>;color:#ffffff;padding:13px 30px;border-radius:7px;text-decoration:none;font-weight:700;font-size:15px;letter-spacing:.2px;">
        <?php 
        esc_html_e( 'Reset Your Password', 'learnkit' );
        ?>
      </a>
    </p>

    <p style="margin:0 0 8px;font-size:12.5px;color:#6b7280;">
      <?php 
        esc_html_e( 'This link expires in 24 hours. If you did not request a password reset, you can safely ignore this email — your password will not change.', 'learnkit' );
        ?>
    </p>
    <p style="margin:0;font-size:12px;color:#9ca3af;word-break:break-all;">
      <?php 
        esc_html_e( 'Or copy this link into your browser:', 'learnkit' );
        ?><br>
      <?php 
        echo esc_url( $reset_url );
        ?>
    </p>
  </div>

  <div style="background:#f9fafb;padding:16px 32px;border-top:1px solid #e5e7eb;text-align:center;font-size:11px;color:#9ca3af;">
    <p style="margin:0;">
      <?php 
        echo esc_html( $site_name );
        ?> &middot;
      <a href="<?php 
        echo esc_url( $site_url );
        ?>" style="color:#9ca3af;"><?php 
        echo esc_html( $site_url );
        ?></a>
    </p>
  </div>

</div>
</body>
</html>
		<?php 
        return ob_get_clean();
    }

    // One-shot helper: forces text/html for the password-reset email only.
    // Removes itself from the filter after the first invocation so no
    // subsequent wp_mail() calls are affected.
    public function set_html_content_type_once() {
        remove_filter( 'wp_mail_content_type', [$this, 'set_html_content_type_once'] );
        return 'text/html';
    }

    // ── Role classification ───────────────────────────────────────────────
    /**
     * Roles allowed to access wp-admin and the WP dashboard. Anyone else
     * (students, subscribers, affiliates) is bounced to the LMS frontend
     * dashboard after login and blocked from wp-admin via the gate below.
     *
     * Filterable so projects can promote custom roles (e.g. a "Course
     * Trainer" role added by another module) without editing this file.
     *
     * @return string[]
     */
    public static function staff_roles() {
        return (array) apply_filters( 'learnkit_staff_roles', [
            'administrator',
            'editor',
            'learnkit_instructor',
            'learnkit_assistant_instructor'
        ] );
    }

    /**
     * @param WP_User|null $user
     * @return bool
     */
    public static function user_is_staff( $user ) {
        if ( !$user || !isset( $user->roles ) || !is_array( $user->roles ) ) {
            return false;
        }
        // `manage_options` covers super-admins on multisite + any custom role
        // that's been granted admin caps without sitting in the staff list.
        if ( user_can( $user, 'manage_options' ) ) {
            return true;
        }
        return (bool) array_intersect( self::staff_roles(), $user->roles );
    }

    /**
     * Resolve the LMS frontend dashboard URL with a safe fallback chain:
     *   1. Setting `learnkit_dashboard_page_id`
     *   2. The helper `learnkit_dashboard_url()` if present
     *   3. Site home
     *
     * Used by login_redirect + admin-area gate so non-staff users have a
     * deterministic destination even on freshly-activated installs.
     */
    private static function learner_home_url() {
        // Prefer the admin-configured setting page; fall back to the auto-generated one.
        $page_id = ( (int) get_option( 'learnkit_page_dashboard', 0 ) ?: (int) get_option( 'learnkit_dashboard_page_id', 0 ) );
        if ( $page_id ) {
            $permalink = get_permalink( $page_id );
            if ( $permalink ) {
                return $permalink;
            }
        }
        if ( function_exists( 'learnkit_dashboard_url' ) ) {
            return learnkit_dashboard_url();
        }
        return home_url( '/' );
    }

    // ── Filter: login_redirect ───────────────────────────────────────────
    // Applies to ALL login paths that pass through the standard WP login
    // pipeline (wp-login.php, wp_signon callers that respect the filter,
    // social-login plugins, etc.). Our ajax_login flows through wp_signon
    // but then constructs its own redirect — we also enforce the policy
    // there to cover that path.
    public function filter_login_redirect( $redirect_to, $requested_redirect_to, $user ) {
        // `$user` is a WP_Error if login failed; bail and let WP handle it.
        if ( !$user || is_wp_error( $user ) || !isset( $user->roles ) ) {
            return $redirect_to;
        }
        if ( self::user_is_staff( $user ) ) {
            // Staff: honour the requested destination, falling back to wp-admin.
            return $redirect_to;
        }
        // Learner: ignore any requested wp-admin destination and force the
        // LMS dashboard. A non-wp-admin requested URL (e.g. a course page
        // they were trying to reach) is preserved so deep-link enrolment
        // flows still work.
        if ( $requested_redirect_to && !preg_match( '#/wp-admin/?#', $requested_redirect_to ) && wp_validate_redirect( $requested_redirect_to, false ) ) {
            return $requested_redirect_to;
        }
        return self::learner_home_url();
    }

    // ── admin_init gate ──────────────────────────────────────────────────
    // Prevents students/subscribers/affiliates from rendering any wp-admin
    // screen. AJAX, REST, cron, admin-post.php, and core profile.php (so
    // users can edit their own profile if they navigate there) are excluded.
    public function gate_admin_area() {
        if ( !is_user_logged_in() ) {
            return;
        }
        if ( wp_doing_ajax() ) {
            return;
        }
        if ( wp_doing_cron() ) {
            return;
        }
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        // admin-post.php is the canonical endpoint for non-AJAX form posts
        // that need to run inside wp-admin (used by various LMS modules).
        $script = ( isset( $_SERVER['SCRIPT_NAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '' );
        if ( 'admin-post.php' === $script ) {
            return;
        }
        if ( self::user_is_staff( wp_get_current_user() ) ) {
            return;
        }
        wp_safe_redirect( self::learner_home_url() );
        exit;
    }

    // ── AJAX: Login ───────────────────────────────────────────────────────
    public function ajax_login() {
        check_ajax_referer( 'learnkit_auth_nonce', 'nonce' );
        $log = sanitize_user( wp_unslash( $_POST['log'] ?? '' ) );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- password is used exactly as typed, as WordPress core does; sanitizing or unslashing would change it.
        $password = $_POST['pwd'] ?? '';
        $remember = !empty( $_POST['rememberme'] );
        if ( !$log || !$password ) {
            wp_send_json_error( [
                'message' => __( 'Username/email and password are required.', 'learnkit' ),
            ] );
        }
        // Front-end login form: wp_signon() runs core's authenticate filters, so
        // security plugins (2FA, rate limits, captchas) apply as on wp-login.php.
        $user = wp_signon( [
            'user_login'    => $log,
            'user_password' => $password,
            'remember'      => $remember,
        ], is_ssl() );
        if ( is_wp_error( $user ) ) {
            $code = $user->get_error_code();
            if ( in_array( $code, ['invalid_username', 'invalid_email', 'incorrect_password'], true ) ) {
                $message = __( 'Incorrect username/email or password.', 'learnkit' );
            } else {
                $message = $user->get_error_message();
            }
            wp_send_json_error( [
                'message' => wp_strip_all_tags( $message ),
            ] );
        }
        // Resolve the post-login destination through the same role policy
        // the login_redirect filter uses, so the AJAX path (modal popup
        // login, login shortcode form) can't silently route a student to
        // wp-admin even when no explicit redirect_to is supplied.
        $requested = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['redirect_to'] ?? '' ) ), '' );
        $is_staff = self::user_is_staff( $user );
        $is_admin_url = $requested && preg_match( '#/wp-admin/?#', $requested );
        if ( $requested && ($is_staff || !$is_admin_url) ) {
            $redirect_to = $requested;
        } elseif ( $is_staff ) {
            $redirect_to = admin_url();
        } else {
            $redirect_to = self::learner_home_url();
        }
        wp_send_json_success( [
            'redirect' => $redirect_to,
        ] );
    }

    // ── AJAX: Register ────────────────────────────────────────────────────
    public function ajax_register() {
        check_ajax_referer( 'learnkit_auth_nonce', 'nonce' );
        if ( !get_option( 'users_can_register' ) ) {
            wp_send_json_error( [
                'message' => __( 'User registration is currently disabled.', 'learnkit' ),
            ] );
        }
        // The role is never taken from the request: every public registration
        // creates a LearnKit student. The "register as instructor" form only
        // records an instructor application (InstructorManager::apply()); the
        // instructor role is granted when an administrator approves it
        // (InstructorManager::approve()). Any other value means student.
        $role_slug = ( 'learnkit_instructor' === sanitize_key( $_POST['role'] ?? '' ) ? 'instructor' : 'student' );
        // If instructor submission but instructor form disabled, reject.
        if ( 'instructor' === $role_slug && !apply_filters( 'learnkit_allow_instructor_registration', false ) ) {
            wp_send_json_error( [
                'message' => __( 'Instructor registration is disabled.', 'learnkit' ),
            ] );
        }
        $enabled = self::get_enabled_fields( $role_slug );
        $first_name = mb_substr( sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) ), 0, 60 );
        $last_name = mb_substr( sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) ), 0, 60 );
        $email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- password is used exactly as typed, as WordPress core does; sanitizing or unslashing would change it.
        $password = $_POST['password'] ?? '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- password is used exactly as typed, as WordPress core does; sanitizing or unslashing would change it.
        $password2 = $_POST['password_confirm'] ?? '';
        if ( !$first_name || !$email || !$password ) {
            wp_send_json_error( [
                'message' => __( 'First name, email, and password are required.', 'learnkit' ),
            ] );
        }
        if ( !is_email( $email ) ) {
            wp_send_json_error( [
                'message' => __( 'Please enter a valid email address.', 'learnkit' ),
            ] );
        }
        if ( strlen( $password ) < 6 ) {
            wp_send_json_error( [
                'message' => __( 'Password must be at least 6 characters.', 'learnkit' ),
            ] );
        }
        if ( $password !== $password2 ) {
            wp_send_json_error( [
                'message' => __( 'Passwords do not match.', 'learnkit' ),
            ] );
        }
        // One message for "email taken" and every other create failure, so the
        // form does not reveal which addresses have an account.
        $not_created = __( 'We could not create an account with these details. If you already have an account, log in or reset your password.', 'learnkit' );
        if ( email_exists( $email ) ) {
            wp_send_json_error( [
                'message' => $not_created,
            ] );
        }
        if ( isset( $enabled['agreement'] ) && empty( $_POST['agreement'] ) ) {
            wp_send_json_error( [
                'message' => __( 'You must accept the terms to continue.', 'learnkit' ),
            ] );
        }
        $username = self::unique_username_from_email( $email );
        if ( '' === $username ) {
            wp_send_json_error( [
                'message' => $not_created,
            ] );
        }
        // LMS account registration: wp_insert_user() creates the account with the
        // fixed student role (never a role from the request).
        $user_id = wp_insert_user( [
            'user_login'   => $username,
            'user_pass'    => $password,
            'user_email'   => $email,
            'first_name'   => $first_name,
            'last_name'    => $last_name,
            'display_name' => trim( $first_name . ' ' . $last_name ),
            'role'         => ( get_role( 'learnkit_student' ) ? 'learnkit_student' : 'subscriber' ),
        ] );
        if ( is_wp_error( $user_id ) ) {
            wp_send_json_error( [
                'message' => $not_created,
            ] );
        }
        // Save enabled extra fields as user meta.
        $meta_sanitizers = [
            'phone'         => 'sanitize_text_field',
            'date_of_birth' => 'sanitize_text_field',
            'gender'        => 'sanitize_key',
            'address'       => 'sanitize_text_field',
            'city'          => 'sanitize_text_field',
            'country'       => 'sanitize_text_field',
            'qualification' => 'sanitize_text_field',
            'bio'           => 'sanitize_textarea_field',
            'expertise'     => 'sanitize_text_field',
            'facebook'      => 'esc_url_raw',
            'twitter'       => 'esc_url_raw',
            'linkedin'      => 'esc_url_raw',
            'website'       => 'esc_url_raw',
            'newsletter'    => 'absint',
        ];
        foreach ( $enabled as $key => $meta ) {
            if ( in_array( $key, [
                'first_name',
                'last_name',
                'email',
                'password',
                'agreement',
                'profile_photo',
                'resume'
            ], true ) ) {
                continue;
            }
            if ( !isset( $_POST[$key] ) ) {
                continue;
            }
            $cb = $meta_sanitizers[$key] ?? 'sanitize_text_field';
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line by the callback registered for this field.
            $raw_value = wp_unslash( $_POST[$key] );
            $value = call_user_func( $cb, $raw_value );
            update_user_meta( $user_id, 'learnkit_' . $key, $value );
        }
        // Optional profile photo / resume uploads. handle_upload() checks the real file type (fileinfo)
        // and wp_handle_upload() checks the file name and type again before anything is stored.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- upload array, validated by handle_upload() and wp_handle_upload().
        $photo_upload = ( isset( $_FILES['profile_photo'] ) && is_array( $_FILES['profile_photo'] ) ? $_FILES['profile_photo'] : [] );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- upload array, validated by handle_upload() and wp_handle_upload().
        $resume_upload = ( isset( $_FILES['resume'] ) && is_array( $_FILES['resume'] ) ? $_FILES['resume'] : [] );
        if ( !empty( $photo_upload['name'] ) ) {
            self::handle_upload(
                $user_id,
                $photo_upload,
                'learnkit_profile_photo',
                [
                    'jpg|jpeg|jpe' => 'image/jpeg',
                    'png'          => 'image/png',
                    'webp'         => 'image/webp',
                ]
            );
        }
        if ( !empty( $resume_upload['name'] ) ) {
            self::handle_upload(
                $user_id,
                $resume_upload,
                'learnkit_resume',
                [
                    'pdf'  => 'application/pdf',
                    'doc'  => 'application/msword',
                    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                ]
            );
        }
        // Approval mode gating. An instructor application always waits for an
        // administrator, whatever the instructor approval setting says.
        $approval = ( 'instructor' === $role_slug ? 'manual' : get_option( 'learnkit_student_approval', 'automatic' ) );
        $pending = in_array( $approval, ['manual', 'email'], true );
        if ( $pending ) {
            update_user_meta( $user_id, 'learnkit_registration_status', 'pending' );
            update_user_meta( $user_id, 'learnkit_registration_approval_mode', $approval );
        }
        // Record the instructor application (status "pending", admin notified);
        // the Instructors screen approves it and only then adds the role.
        if ( 'instructor' === $role_slug ) {
            InstructorManager::apply( $user_id, [
                'bio'       => sanitize_textarea_field( wp_unslash( $_POST['bio'] ?? '' ) ),
                'expertise' => sanitize_text_field( wp_unslash( $_POST['expertise'] ?? '' ) ),
                'website'   => esc_url_raw( wp_unslash( $_POST['website'] ?? '' ) ),
            ] );
        }
        do_action( 'learnkit_' . $role_slug . '_registered', $user_id, $approval );
        // Auto-enroll the new student into admin-selected courses (opt-in feature).
        // Skipped for instructors and for registrations awaiting approval. Uses
        // source='auto' so it bypasses the open/closed enrollment-mode and
        // prerequisite gates — this is an admin policy, not self-service.
        if ( 'instructor' !== $role_slug && !$pending && get_option( 'learnkit_auto_enroll', 0 ) ) {
            $auto_courses = (array) get_option( 'learnkit_auto_enroll_courses', [] );
            foreach ( $auto_courses as $cid ) {
                $cid = absint( $cid );
                if ( $cid ) {
                    \LearnKit\Modules\Enrollment::enroll( $user_id, $cid, [
                        'source' => 'auto',
                    ] );
                }
            }
        }
        // Messaging + redirect.
        $success_msg = get_option( 'learnkit_' . $role_slug . '_form_success_msg', '' );
        $redirect_on = (int) get_option( 'learnkit_' . $role_slug . '_form_redirect', 0 );
        $redirect_id = (int) get_option( 'learnkit_' . $role_slug . '_form_redirect_page', 0 );
        if ( $pending ) {
            $default_msg = ( 'email' === $approval ? __( 'Check your email to verify your account.', 'learnkit' ) : __( 'Your application has been received. An admin will review it shortly.', 'learnkit' ) );
            wp_send_json_success( [
                'message'  => ( $success_msg ?: $default_msg ),
                'redirect' => ( $redirect_on && $redirect_id ? get_permalink( $redirect_id ) : '' ),
            ] );
        }
        // LMS account registration: log the new student in. Only reached right
        // after wp_insert_user() succeeded in this request, for an automatically
        // approved student account. wp_login lets security plugins see the login.
        $new_user = get_userdata( $user_id );
        wp_set_current_user( $user_id );
        wp_set_auth_cookie( $user_id );
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook, fired after a programmatic login.
        do_action( 'wp_login', $new_user->user_login, $new_user );
        if ( $redirect_on && $redirect_id ) {
            $redirect_to = get_permalink( $redirect_id );
        } else {
            $dashboard = ( (int) get_option( 'learnkit_page_dashboard', 0 ) ?: (int) get_option( 'learnkit_dashboard_page_id', 0 ) );
            $redirect_to = ( $dashboard ? get_permalink( $dashboard ) : home_url() );
        }
        wp_send_json_success( [
            'message'  => ( $success_msg ?: __( 'Account created! Redirecting…', 'learnkit' ) ),
            'redirect' => $redirect_to,
        ] );
    }

    /**
     * A free, valid username derived from an email address ('' if none found).
     *
     * @param string $email
     * @return string
     */
    public static function unique_username_from_email( $email ) {
        $base = sanitize_user( current( explode( '@', (string) $email ) ), true );
        $base = ( $base ? mb_substr( $base, 0, 50 ) : 'student' );
        for ($i = 0; $i < 10; $i++) {
            $candidate = ( 0 === $i ? $base : $base . wp_rand( 100, 99999 ) );
            if ( validate_username( $candidate ) && !username_exists( $candidate ) ) {
                return $candidate;
            }
        }
        return '';
    }

    /**
     * Handle a file upload from $_FILES and store the attachment URL as user meta.
     *
     * @param array $allowed_mimes Extension pattern => MIME. Both the sniffed content type and the file name
     *                             (wp_check_filetype_and_ext() in wp_handle_upload()) must match it.
     */
    private static function handle_upload(
        $user_id,
        array $file,
        $meta_key,
        $allowed_mimes
    ) {
        if ( empty( $file['tmp_name'] ) || !is_string( $file['tmp_name'] ) || !is_uploaded_file( $file['tmp_name'] ) ) {
            return;
        }
        // Without the fileinfo extension the content type cannot be sniffed: refuse (see Environment::notices()).
        $mime = ( function_exists( 'mime_content_type' ) ? mime_content_type( $file['tmp_name'] ) : false );
        if ( !$mime || !in_array( $mime, $allowed_mimes, true ) ) {
            return;
        }
        $moved = wp_handle_upload( $file, [
            'test_form' => false,
            'mimes'     => $allowed_mimes,
        ] );
        if ( !empty( $moved['url'] ) ) {
            update_user_meta( $user_id, $meta_key, esc_url_raw( $moved['url'] ) );
        }
    }

    // ── AJAX: Lost Password ───────────────────────────────────────────────
    public function ajax_lostpassword() {
        check_ajax_referer( 'learnkit_auth_nonce', 'nonce' );
        $user_login = sanitize_text_field( wp_unslash( $_POST['user_login'] ?? '' ) );
        if ( !$user_login ) {
            wp_send_json_error( [
                'message' => __( 'Please enter your email address.', 'learnkit' ),
            ] );
        }
        // WordPress handles the lookup and email sending; LearnKit's From name/address apply to this email.
        learnkit_add_mail_filters();
        try {
            $result = retrieve_password( $user_login );
        } finally {
            learnkit_remove_mail_filters();
        }
        if ( is_wp_error( $result ) ) {
            // Don't reveal whether email exists — generic message
            $code = $result->get_error_code();
            if ( 'invalidcombo' === $code ) {
                // Generic message — don't reveal account existence
                wp_send_json_success( [
                    'message' => __( 'If an account exists for that email, a reset link has been sent.', 'learnkit' ),
                ] );
            }
            wp_send_json_error( [
                'message' => wp_strip_all_tags( $result->get_error_message() ),
            ] );
        }
        wp_send_json_success( [
            'message' => __( 'Password reset email sent! Check your inbox (and spam folder).', 'learnkit' ),
        ] );
    }

    // ── AJAX: Generate All Pages ──────────────────────────────────────────
    public function ajax_generate_pages() {
        check_ajax_referer( 'learnkit_generate_pages', 'nonce' );
        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ) );
        }
        // Only generate pages whose module is active (or has no module requirement)
        $pages = self::get_visible_page_definitions();
        $created = [];
        $existing = [];
        foreach ( $pages as $opt_key => $def ) {
            $saved_id = (int) get_option( $opt_key, 0 );
            if ( $saved_id && get_post( $saved_id ) && 'publish' === get_post_status( $saved_id ) ) {
                $existing[] = $def['title'];
                continue;
            }
            $existing_page = get_page_by_path( $def['slug'] );
            if ( $existing_page ) {
                update_option( $opt_key, $existing_page->ID );
                $existing[] = $def['title'];
                continue;
            }
            $page_id = wp_insert_post( [
                'post_title'   => $def['title'],
                'post_name'    => $def['slug'],
                'post_content' => $def['content'],
                'post_status'  => 'publish',
                'post_type'    => 'page',
                'post_author'  => get_current_user_id(),
            ] );
            if ( $page_id && !is_wp_error( $page_id ) ) {
                update_option( $opt_key, $page_id );
                $created[] = $def['title'];
            }
        }
        /* translators: 1: created count, 2: already-set count */
        $message = sprintf( __( '%1$d page(s) created, %2$d already set.', 'learnkit' ), count( $created ), count( $existing ) );
        wp_send_json_success( [
            'created'  => $created,
            'existing' => $existing,
            'message'  => $message,
        ] );
    }

    // ── Page Definitions ──────────────────────────────────────────────────
    /**
     * ALL page definitions (including module-gated ones).
     * Each entry may have a `requires_module` key — only show/generate
     * when that module is active.
     *
     * @return array  option_key => definition
     */
    public static function get_all_page_definitions() {
        $defs = null;
        if ( null === $defs ) {
            $defs = [
                'learnkit_courses_page_id'            => [
                    'title'   => __( 'Courses', 'learnkit' ),
                    'slug'    => 'courses',
                    'content' => '[learnkit_courses]',
                    'icon'    => '📚',
                    'desc'    => __( 'Course catalog listing', 'learnkit' ),
                ],
                'learnkit_dashboard_page_id'          => [
                    'title'   => __( 'My Dashboard', 'learnkit' ),
                    'slug'    => 'my-dashboard',
                    'content' => '[learnkit_dashboard]',
                    'icon'    => '🏠',
                    'desc'    => __( 'Student learning dashboard', 'learnkit' ),
                ],
                'learnkit_cart_page_id'               => [
                    'title'   => __( 'Cart', 'learnkit' ),
                    'slug'    => 'lk-cart',
                    'content' => '[learnkit_cart]',
                    'icon'    => '🛍️',
                    'desc'    => __( 'Shopping cart', 'learnkit' ),
                ],
                'learnkit_checkout_page_id'           => [
                    'title'   => __( 'Checkout', 'learnkit' ),
                    'slug'    => 'lk-checkout',
                    'content' => '[learnkit_checkout]',
                    'icon'    => '🛒',
                    'desc'    => __( 'Course checkout & payment', 'learnkit' ),
                ],
                'learnkit_login_page_id'              => [
                    'title'   => __( 'Login', 'learnkit' ),
                    'slug'    => 'lk-login',
                    'content' => '[learnkit_login]',
                    'icon'    => '🔑',
                    'desc'    => __( 'Student login page', 'learnkit' ),
                ],
                'learnkit_register_page_id'           => [
                    'title'   => __( 'Register', 'learnkit' ),
                    'slug'    => 'lk-register',
                    'content' => '[learnkit_register]',
                    'icon'    => '✏️',
                    'desc'    => __( 'New student registration', 'learnkit' ),
                ],
                'learnkit_lostpassword_page_id'       => [
                    'title'   => __( 'Forgot Password', 'learnkit' ),
                    'slug'    => 'lk-forgot-password',
                    'content' => '[learnkit_forgot_password]',
                    'icon'    => '🔒',
                    'desc'    => __( 'Password reset request page', 'learnkit' ),
                ],
                'learnkit_payment_verify_page_id'     => [
                    'title'           => __( 'Payment Verification', 'learnkit' ),
                    'slug'            => 'payment-verification',
                    'content'         => '[learnkit_payment_verification]',
                    'icon'            => '🏦',
                    'desc'            => __( 'Offline payment receipt submission', 'learnkit' ),
                    'requires_module' => 'payment-verification',
                ],
                'learnkit_notification_prefs_page_id' => [
                    'title'           => __( 'Notification Preferences', 'learnkit' ),
                    'slug'            => 'notification-preferences',
                    'content'         => '[learnkit_notification_preferences]',
                    'icon'            => '🔔',
                    'desc'            => __( 'Manage notification channels', 'learnkit' ),
                    'requires_module' => 'email-notifications',
                ],
            ];
        }
        return $defs;
    }

    /**
     * Returns only the page definitions visible given currently active modules.
     * Core pages (no requires_module) are always included.
     *
     * @return array
     */
    public static function get_visible_page_definitions() {
        $all = self::get_all_page_definitions();
        $visible = [];
        foreach ( $all as $key => $def ) {
            $required = $def['requires_module'] ?? null;
            if ( $required === null || \LearnKit\Core\ModuleRegistry::is_active( $required ) ) {
                $visible[$key] = $def;
            }
        }
        return $visible;
    }

    // ── Module → pending pages helper ─────────────────────────────────────
    /**
     * Return page definitions belonging to a given module that still need
     * to be created (option empty, or the referenced post is gone / trashed).
     *
     * @param string $module_id Module slug from requires_module.
     * @return array option_key => definition (with extra `option_key` field)
     */
    public static function get_pending_pages_for_module( $module_id ) {
        $pending = [];
        foreach ( self::get_all_page_definitions() as $opt_key => $def ) {
            if ( empty( $def['requires_module'] ) || $def['requires_module'] !== $module_id ) {
                continue;
            }
            $saved = (int) get_option( $opt_key, 0 );
            $post = ( $saved ? get_post( $saved ) : null );
            if ( $post && 'publish' === $post->post_status ) {
                continue;
            }
            $def['option_key'] = $opt_key;
            $pending[$opt_key] = $def;
        }
        return $pending;
    }

    // ── AJAX: Create one page ─────────────────────────────────────────────
    public function ajax_create_page() {
        check_ajax_referer( 'learnkit_generate_pages', 'nonce' );
        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ] );
        }
        $opt_key = ( isset( $_POST['option_key'] ) ? sanitize_key( wp_unslash( $_POST['option_key'] ) ) : '' );
        $defs = self::get_all_page_definitions();
        if ( !$opt_key || !isset( $defs[$opt_key] ) ) {
            wp_send_json_error( [
                'message' => __( 'Unknown page.', 'learnkit' ),
            ] );
        }
        $def = $defs[$opt_key];
        // Already linked — just return it.
        $existing_id = (int) get_option( $opt_key, 0 );
        if ( $existing_id && get_post( $existing_id ) && 'publish' === get_post_status( $existing_id ) ) {
            wp_send_json_success( [
                'page_id' => $existing_id,
                'edit'    => get_edit_post_link( $existing_id, 'url' ),
                'view'    => get_permalink( $existing_id ),
                'title'   => $def['title'],
                'created' => false,
            ] );
        }
        // Re-use same-slug page if one already exists
        $existing = get_page_by_path( $def['slug'] );
        if ( $existing ) {
            update_option( $opt_key, $existing->ID );
            wp_send_json_success( [
                'page_id' => $existing->ID,
                'edit'    => get_edit_post_link( $existing->ID, 'url' ),
                'view'    => get_permalink( $existing->ID ),
                'title'   => $def['title'],
                'created' => false,
            ] );
        }
        $page_id = wp_insert_post( [
            'post_title'   => $def['title'],
            'post_name'    => $def['slug'],
            'post_content' => $def['content'],
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'post_author'  => get_current_user_id(),
        ] );
        if ( !$page_id || is_wp_error( $page_id ) ) {
            wp_send_json_error( [
                'message' => __( 'Failed to create page.', 'learnkit' ),
            ] );
        }
        update_option( $opt_key, $page_id );
        wp_send_json_success( [
            'page_id' => (int) $page_id,
            'edit'    => get_edit_post_link( $page_id, 'url' ),
            'view'    => get_permalink( $page_id ),
            'title'   => $def['title'],
            'created' => true,
        ] );
    }

    // ── Filter: label LearnKit pages in the Pages list ───────────────────
    public function filter_post_states( $states, $post ) {
        if ( !$post || 'page' !== $post->post_type ) {
            return $states;
        }
        static $ids = null;
        if ( null === $ids ) {
            $ids = [];
            foreach ( array_keys( self::get_all_page_definitions() ) as $opt_key ) {
                $pid = (int) get_option( $opt_key, 0 );
                if ( $pid ) {
                    $ids[$pid] = $opt_key;
                }
            }
        }
        if ( isset( $ids[(int) $post->ID] ) ) {
            $states['learnkit_page'] = __( 'LearnKit', 'learnkit' );
        }
        return $states;
    }

    // ── Social Login ──────────────────────────────────────────────────────
    /**
     * Enabled social providers, each with a configured redirect URL.
     * Returns empty array when the Social Login add-on is inactive or no provider
     * is enabled + credentialed.
     *
     * @param string $context  'login' | 'register' | 'checkout' — used in the label.
     * @return array<int,array{id:string,label:string,url:string,icon:string}>
     */
    public static function get_enabled_social_providers( $context = 'login' ) {
        $providers = [];
        // Social Login is paid; removed from the free edition.
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        return $providers;
    }

    /**
     * Render the social buttons block + divider.
     * Safe no-op when no providers are enabled.
     *
     * @param string $context 'login' | 'register' | 'checkout'
     * @param string $divider_text Optional text shown on the divider; default "or".
     */
    public static function render_social_buttons( $context = 'login', $divider_text = '' ) {
        // Social Login is paid; removed from the free edition.
        if ( function_exists( 'learnkit_fs' ) ) {
        }
    }

    // ── URL helpers ───────────────────────────────────────────────────────
    /** Whether the LearnKit branded login experience is enabled (default on). */
    public static function custom_login_enabled() : bool {
        return (bool) get_option( 'learnkit_custom_login', 1 );
    }

    public static function login_url( $redirect = '' ) {
        $page_id = (int) get_option( 'learnkit_login_page_id', 0 );
        if ( $page_id && self::custom_login_enabled() ) {
            $url = get_permalink( $page_id );
            if ( $redirect ) {
                // The LearnKit login page reads the public query var learnkit_redirect_to.
                $url = add_query_arg( 'learnkit_redirect_to', rawurlencode( $redirect ), $url );
            }
            return $url;
        }
        return wp_login_url( $redirect );
    }

    public static function register_url() {
        $page_id = (int) get_option( 'learnkit_register_page_id', 0 );
        return ( $page_id ? get_permalink( $page_id ) : wp_registration_url() );
    }

    public static function lostpassword_url( $redirect = '' ) {
        $page_id = (int) get_option( 'learnkit_lostpassword_page_id', 0 );
        if ( $page_id && self::custom_login_enabled() ) {
            $url = get_permalink( $page_id );
            if ( $redirect ) {
                $url = add_query_arg( 'redirect_to', rawurlencode( $redirect ), $url );
            }
            return $url;
        }
        return wp_lostpassword_url( $redirect );
    }

}
