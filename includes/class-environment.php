<?php

/**
 * Environment — optional PHP extensions some LearnKit features need. When one is missing the feature
 * degrades (it never fatals: every call site checks function_exists()), and administrators get a notice
 * on LearnKit's own admin screens that says what does not work and why.
 *
 * @package LearnKit\Core
 */
namespace LearnKit\Core;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class Environment {
    /**
     * Missing optional extensions: extension => what does not work without it.
     *
     * @return array<string,string>
     */
    public static function missing() : array {
        $missing = [];
        if ( !function_exists( 'session_status' ) ) {
            $missing['session'] = __( 'The cart cannot keep courses between pages, so courses cannot be bought through the LearnKit cart.', 'learnkit' );
        }
        if ( !function_exists( 'mime_content_type' ) ) {
            $missing['fileinfo'] = __( 'The profile photo and resume uploads on the registration form are refused, because their file type cannot be checked.', 'learnkit' );
        }
        return $missing;
    }

    /**
     * Register hooks.
     *
     * @param Loader $loader Loader.
     */
    public function register_hooks( Loader $loader ) {
        $loader->add_action( 'admin_notices', $this, 'render_notice' );
    }

    /**
     * Notice on LearnKit's admin screens when an extension is missing.
     */
    public function render_notice() {
        if ( !current_user_can( 'manage_options' ) ) {
            return;
        }
        $page = \LearnKit\Admin\Screens::current();
        if ( 'learnkit' !== $page && 0 !== strpos( $page, 'learnkit-' ) ) {
            return;
        }
        $missing = self::missing();
        if ( !$missing ) {
            return;
        }
        echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'LearnKit: a PHP extension is missing on this server.', 'learnkit' ) . '</strong></p><ul>';
        foreach ( $missing as $extension => $effect ) {
            echo '<li><code>' . esc_html( $extension ) . '</code>: ' . esc_html( $effect ) . '</li>';
        }
        echo '</ul><p>' . esc_html__( 'Ask your hosting provider to enable it.', 'learnkit' ) . '</p></div>';
    }

}
