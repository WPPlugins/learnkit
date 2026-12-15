<?php

/**
 * Email Notification Channel
 *
 * Responsibilities:
 *  - Send HTML notification emails via wp_mail()
 *  - Per-event customizable templates (learnkit_notification_templates table)
 *  - Variable replacement in subject + body
 *  - Unsubscribe token support
 *  - Admin template editor AJAX
 *
 * Template variables available in subject/body:
 *  {site_name}, {site_url}, {user_name}, {user_email}, plus all $data keys
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class NotificationEmail {
    // -----------------------------------------------------------------------
    // Hook Registration
    // -----------------------------------------------------------------------
    public function register_hooks( \LearnKit\Core\Loader $loader ) {
        // Content type and From name/address apply to LearnKit's own emails only (learnkit_send_email()).
        // Admin AJAX: load / save / reset email template
        $loader->add_action( 'wp_ajax_learnkit_get_email_template', $this, 'ajax_get_template' );
        $loader->add_action( 'wp_ajax_learnkit_save_email_template', $this, 'ajax_save_template' );
        $loader->add_action( 'wp_ajax_learnkit_reset_email_template', $this, 'ajax_reset_template' );
        // Unsubscribe handler
        // Unsubscribe links in emails: signed query vars (no nonce — emails outlive nonces and need no login).
        $loader->add_filter( 'query_vars', $this, 'register_unsubscribe_vars' );
        $loader->add_filter( 'request', $this, 'map_legacy_unsubscribe_vars' );
        $loader->add_action( 'template_redirect', $this, 'handle_unsubscribe' );
    }

    // -----------------------------------------------------------------------
    // Send
    // -----------------------------------------------------------------------
    /**
     * Send an email notification.
     *
     * @param int    $user_id
     * @param string $event
     * @param array  $data
     * @param string $fallback_title    From engine template (already resolved).
     * @param string $fallback_message  From engine template (already resolved).
     * @return bool
     */
    public static function send(
        $user_id,
        $event,
        $data,
        $fallback_title = '',
        $fallback_message = ''
    ) {
        try {
            $user = get_userdata( $user_id );
            if ( !$user ) {
                return false;
            }
            // Admin gate: master switch + per-event email toggle (Settings → Email).
            // Also covers DIRECT callers (certificate issuance, manual enrollment)
            // that bypass the engine's is_channel_enabled().
            if ( class_exists( 'LearnKit_Notification_Engine' ) && !\LearnKit_Notification_Engine::email_event_enabled( $event ) ) {
                return false;
            }
            // Check per-user email opt-out
            if ( learnkit_get_meta_with_legacy(
                'user',
                $user_id,
                '_learnkit_notification_optout_email',
                '_lk_notification_optout_email'
            ) ) {
                return false;
            }
            // Build substitution data
            $vars = array_merge( $data, [
                'site_name'       => get_bloginfo( 'name' ),
                'site_url'        => home_url(),
                'user_name'       => $user->display_name,
                'user_email'      => $user->user_email,
                'unsubscribe_url' => self::get_unsubscribe_url( $user_id, $event ),
            ] );
            // Resolve subject + body — guard against missing engine class.
            if ( class_exists( 'LearnKit_Notification_Engine' ) ) {
                $template = self::get_template( $event );
                $subject = \LearnKit_Notification_Engine::resolve_template( ( $template['subject'] ?: $fallback_title ), $vars );
                $body_raw = \LearnKit_Notification_Engine::resolve_template( ( $template['body'] ?: self::get_default_body( $event ) ), $vars );
            } else {
                $subject = ( $fallback_title ?: $data['course_title'] ?? $event );
                $body_raw = ( $fallback_message ?: self::get_default_body( $event ) );
            }
            $body = self::wrap_in_layout( $subject, $body_raw, $vars['unsubscribe_url'] );
            return learnkit_send_email( $user->user_email, $subject, $body );
        } catch ( Throwable $e ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                learnkit_debug_log( '[LearnKit] wp_mail failed for event "' . $event . '" to user #' . $user_id . ': ' . $e->getMessage() );
            }
            return false;
        }
    }

    // -----------------------------------------------------------------------
    // Template Management
    // -----------------------------------------------------------------------
    /**
     * Get template for an event.
     *
     * @param string $event
     * @return array  { subject, body }
     */
    public static function get_template( $event ) {
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_notification_templates WHERE event = %s AND channel = 'email'", $event ) );
        if ( $row ) {
            return [
                'subject' => $row->subject,
                'body'    => $row->body,
            ];
        }
        // Fall back to default
        $events = \LearnKit_Notification_Engine::get_events();
        return [
            'subject' => $events[$event]['title'] ?? '',
            'body'    => self::get_default_body( $event ),
        ];
    }

    public static function save_template( $event, $subject, $body ) {
        global $wpdb;
        $wpdb->replace( $wpdb->prefix . 'learnkit_notification_templates', [
            'event'   => sanitize_key( $event ),
            'channel' => 'email',
            'subject' => sanitize_text_field( $subject ),
            'body'    => wp_kses_post( $body ),
        ], [
            '%s',
            '%s',
            '%s',
            '%s'
        ] );
    }

    public static function reset_template( $event ) {
        global $wpdb;
        $wpdb->delete( $wpdb->prefix . 'learnkit_notification_templates', [
            'event'   => $event,
            'channel' => 'email',
        ], ['%s', '%s'] );
    }

    private static function get_default_body( $event ) {
        $events = \LearnKit_Notification_Engine::get_events();
        $msg = $events[$event]['message'] ?? '';
        $body = '<p>' . $msg . '</p>';
        if ( 'enrollment_confirmed' === $event ) {
            $body .= '<p style="margin-top:18px;"><a href="{dashboard_url}" style="display:inline-block;background:#6d28d9;color:#fff;padding:10px 22px;border-radius:6px;text-decoration:none;font-weight:600;font-size:14px;">' . esc_html__( 'Login to Dashboard', 'learnkit' ) . '</a></p>';
        }
        if ( 'certificate_issued' === $event ) {
            $body .= '<p style="margin-top:18px;"><a href="{action_url}" style="display:inline-block;background:#6d28d9;color:#fff;padding:10px 22px;border-radius:6px;text-decoration:none;font-weight:600;font-size:14px;">' . esc_html__( 'View Certificate', 'learnkit' ) . '</a></p>';
        }
        return $body;
    }

    // -----------------------------------------------------------------------
    // HTML Layout Wrapper
    // -----------------------------------------------------------------------
    private static function wrap_in_layout( $heading, $body, $unsubscribe_url ) {
        $site_name = get_bloginfo( 'name' );
        $logo_url = get_site_icon_url( 64 );
        $brand_color = '#6d28d9';
        // String concatenation avoids nested ob_start()/ob_get_clean() calls that
        // can corrupt WordPress's own output buffer stack during bulk operations
        // (e.g. 20+ emails dispatched from a single AJAX request).
        $logo_html = ( $logo_url ? '<img src="' . esc_url( $logo_url ) . '" alt="" width="40" height="40" style="border-radius:8px;margin-bottom:8px;display:block;margin-inline:auto;"><br>' : '' );
        $unsub_html = ( $unsubscribe_url ? '<p><a href="' . esc_url( $unsubscribe_url ) . '">' . esc_html__( 'Unsubscribe from email notifications', 'learnkit' ) . '</a></p>' : '' );
        // Footer line: the "Powered by LearnKit" credit only when the admin has
        // switched it on (Settings > Email; off by default), replaced by the
        // admin's own footer text when the White Label add-on is active AND the
        // text is non-empty. Otherwise the footer has no credit at all.
        $credit_html = ( get_option( 'learnkit_show_powered_by', 0 ) ? esc_html__( 'Powered by LearnKit', 'learnkit' ) : '' );
        // White Label is paid; removed from the free edition.
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        return '<!DOCTYPE html>' . '<html lang="en"><head>' . '<meta charset="UTF-8">' . '<meta name="viewport" content="width=device-width, initial-scale=1.0">' . '<title>' . esc_html( $heading ) . '</title>' . '<style>' . 'body{font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif;background:#f4f6f9;margin:0;padding:0;}' . '.wrapper{max-width:560px;margin:32px auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.08);}' . '.header{background:' . esc_attr( $brand_color ) . ';padding:24px 32px;text-align:center;}' . '.header h1{color:#fff;margin:0;font-size:20px;font-weight:700;}' . '.body{padding:28px 32px;color:#374151;font-size:14px;line-height:1.7;}' . '.body p{margin:0 0 14px;}' . '.btn{display:inline-block;background:' . esc_attr( $brand_color ) . ';color:#fff !important;padding:10px 22px;border-radius:6px;text-decoration:none;font-weight:600;font-size:14px;}' . '.footer{background:#f9fafb;padding:16px 32px;border-top:1px solid #e5e7eb;font-size:11px;color:#9ca3af;text-align:center;}' . '.footer a{color:#9ca3af;}' . '</style></head><body>' . '<div class="wrapper">' . '<div class="header">' . $logo_html . '<h1>' . esc_html( $heading ) . '</h1></div>' . '<div class="body">' . wp_kses_post( $body ) . '</div>' . '<div class="footer">' . (( '' !== $credit_html ? '<p>' . $credit_html . '</p>' : '' )) . $unsub_html . '</div>' . '</div></body></html>';
    }

    // -----------------------------------------------------------------------
    // Unsubscribe
    // -----------------------------------------------------------------------
    private static function get_unsubscribe_url( $user_id, $event ) {
        $token = wp_hash( 'lk_unsub_' . $user_id . '_' . $event );
        return add_query_arg( [
            'learnkit_unsub'       => 1,
            'learnkit_unsub_user'  => $user_id,
            'learnkit_unsub_event' => $event,
            'learnkit_unsub_token' => $token,
        ], home_url( '/' ) );
    }

    /**
     * Public query vars of the unsubscribe link (and the names older emails used, mapped in
     * map_legacy_unsubscribe_vars()).
     *
     * @param string[] $vars Public query vars.
     * @return string[]
     */
    public function register_unsubscribe_vars( $vars ) {
        return array_merge( (array) $vars, [
            'learnkit_unsub',
            'learnkit_unsub_user',
            'learnkit_unsub_event',
            'learnkit_unsub_token',
            'lk_unsub',
            'user_id',
            'event',
            'token'
        ] );
    }

    /**
     * Links in emails sent before the rename (?lk_unsub=1&user_id=…&event=…&token=…) keep working: when
     * `lk_unsub` is present the old names are moved to the new ones. Without it they are left untouched.
     *
     * @param array $query_vars Parsed query vars.
     * @return array
     */
    public function map_legacy_unsubscribe_vars( $query_vars ) {
        if ( empty( $query_vars['lk_unsub'] ) ) {
            unset($query_vars['lk_unsub']);
            return $query_vars;
        }
        $map = [
            'lk_unsub' => 'learnkit_unsub',
            'user_id'  => 'learnkit_unsub_user',
            'event'    => 'learnkit_unsub_event',
            'token'    => 'learnkit_unsub_token',
        ];
        foreach ( $map as $old => $new ) {
            if ( isset( $query_vars[$old] ) && !isset( $query_vars[$new] ) ) {
                $query_vars[$new] = $query_vars[$old];
            }
            unset($query_vars[$old]);
        }
        return $query_vars;
    }

    public function handle_unsubscribe() {
        // Cheap early return: only the unsubscribe link.
        if ( !get_query_var( 'learnkit_unsub' ) ) {
            return;
        }
        // The signed token (wp_hash of user and event) is the verification for this emailed link.
        $user_id = absint( get_query_var( 'learnkit_unsub_user' ) );
        $event = sanitize_key( (string) get_query_var( 'learnkit_unsub_event' ) );
        $token = sanitize_text_field( (string) get_query_var( 'learnkit_unsub_token' ) );
        if ( !$user_id || !$event ) {
            return;
        }
        $expected = wp_hash( 'lk_unsub_' . $user_id . '_' . $event );
        if ( !hash_equals( $expected, $token ) ) {
            wp_die( esc_html__( 'Invalid unsubscribe link.', 'learnkit' ) );
        }
        // Disable email for this event for this user
        global $wpdb;
        $wpdb->replace( $wpdb->prefix . 'learnkit_notification_preferences', [
            'user_id' => $user_id,
            'event'   => $event,
            'channel' => 'email',
            'enabled' => 0,
        ], [
            '%d',
            '%s',
            '%s',
            '%d'
        ] );
        wp_die( esc_html__( 'You have been unsubscribed from this notification.', 'learnkit' ), esc_html__( 'Unsubscribed', 'learnkit' ), [
            'response' => 200,
        ] );
    }

    // -----------------------------------------------------------------------
    // Admin AJAX
    // -----------------------------------------------------------------------
    /**
     * AJAX: return the effective template (saved row, or defaults) for an event.
     * Lets the Settings → Email per-row editor load fresh and reflect resets.
     */
    public function ajax_get_template() {
        check_ajax_referer( 'learnkit_notifications_admin', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ] );
        }
        $event = sanitize_key( $_POST['event'] ?? '' );
        if ( !$event ) {
            wp_send_json_error( [
                'message' => __( 'Invalid event.', 'learnkit' ),
            ] );
        }
        $template = self::get_template( $event );
        wp_send_json_success( [
            'event'   => $event,
            'subject' => (string) ($template['subject'] ?? ''),
            'body'    => (string) ($template['body'] ?? ''),
        ] );
    }

    public function ajax_save_template() {
        check_ajax_referer( 'learnkit_notifications_admin', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ] );
        }
        $event = sanitize_key( $_POST['event'] ?? '' );
        $subject = sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) );
        $body = wp_kses_post( wp_unslash( $_POST['body'] ?? '' ) );
        if ( !$event ) {
            wp_send_json_error( [
                'message' => __( 'Invalid event.', 'learnkit' ),
            ] );
        }
        self::save_template( $event, $subject, $body );
        wp_send_json_success( [
            'message' => __( 'Template saved.', 'learnkit' ),
        ] );
    }

    public function ajax_reset_template() {
        check_ajax_referer( 'learnkit_notifications_admin', 'nonce' );
        if ( !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ] );
        }
        $event = sanitize_key( $_POST['event'] ?? '' );
        self::reset_template( $event );
        wp_send_json_success( [
            'message' => __( 'Template reset to default.', 'learnkit' ),
        ] );
    }

}
