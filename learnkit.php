<?php

/**
 * LearnKit
 *
 * @package           LearnKit
 * @author            DH Network PVT LTD
 * @copyright         2026 DH Developer
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       LearnKit
 * Plugin URI:        https://learnkit.tech/
 * Description:       A powerful Learning Management System (LMS) for WordPress.
 * Version:           1.4.11
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            DH Developer
 * Author URI:        https://learnkit.tech
 * Text Domain:       learnkit
 * Domain Path:       /languages
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !function_exists( 'learnkit_fs' ) && file_exists( dirname( __FILE__ ) . '/vendor/freemius/start.php' ) ) {
    // Create a helper function for easy SDK access.
    function learnkit_fs() {
        global $learnkit_fs;
        if ( !isset( $learnkit_fs ) ) {
            // Include Freemius SDK.
            require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
            $learnkit_fs = fs_dynamic_init( array(
                'id'               => '33010',
                'slug'             => 'learnkit',
                'type'             => 'plugin',
                'public_key'       => 'pk_f5c571945a7ecce63663768202902',
                'is_premium'       => false,
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'menu'             => array(
                    'slug'    => 'learnkit',
                    'support' => false,
                ),
                'is_live'          => true,
            ) );
        }
        return $learnkit_fs;
    }

    // Init Freemius.
    learnkit_fs();
    // Signal that SDK was initiated.
    do_action( 'learnkit_fs_loaded' );
}
// Auto-deactivate free version when premium activates.
if ( function_exists( 'learnkit_fs' ) ) {
    learnkit_fs()->set_basename( false, __FILE__ );
}
/**
 * Full data cleanup on uninstall — migrated from uninstall.php to the Freemius
 * `after_uninstall` action (Freemius owns the uninstall flow once the SDK is
 * loaded). Destructive and irreversible: drops all custom tables, deletes every
 * learnkit_* option, and removes custom roles/capabilities.
 */
function learnkit_uninstall_cleanup() {
    global $wpdb;
    // Every LearnKit table, in one literal statement.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall removes the plugin's own tables.
    $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}learnkit_sections, {$wpdb->prefix}learnkit_curriculum, {$wpdb->prefix}learnkit_enrollments, {$wpdb->prefix}learnkit_progress, {$wpdb->prefix}learnkit_wishlists, {$wpdb->prefix}learnkit_waitlists, {$wpdb->prefix}learnkit_batches, {$wpdb->prefix}learnkit_batch_students, {$wpdb->prefix}learnkit_batch_announcements, {$wpdb->prefix}learnkit_quizzes, {$wpdb->prefix}learnkit_quiz_questions, {$wpdb->prefix}learnkit_question_banks, {$wpdb->prefix}learnkit_questions, {$wpdb->prefix}learnkit_quiz_attempts, {$wpdb->prefix}learnkit_quiz_answers, {$wpdb->prefix}learnkit_assignments, {$wpdb->prefix}learnkit_assignment_submissions, {$wpdb->prefix}learnkit_certificate_templates, {$wpdb->prefix}learnkit_certificates, {$wpdb->prefix}learnkit_orders, {$wpdb->prefix}learnkit_order_meta, {$wpdb->prefix}learnkit_coupons, {$wpdb->prefix}learnkit_coupon_uses, {$wpdb->prefix}learnkit_payment_verifications, {$wpdb->prefix}learnkit_affiliates, {$wpdb->prefix}learnkit_affiliate_clicks, {$wpdb->prefix}learnkit_affiliate_conversions, {$wpdb->prefix}learnkit_payouts, {$wpdb->prefix}learnkit_points, {$wpdb->prefix}learnkit_badges, {$wpdb->prefix}learnkit_user_badges, {$wpdb->prefix}learnkit_streaks, {$wpdb->prefix}learnkit_levels, {$wpdb->prefix}learnkit_rewards, {$wpdb->prefix}learnkit_reward_redemptions, {$wpdb->prefix}learnkit_notifications, {$wpdb->prefix}learnkit_notification_preferences, {$wpdb->prefix}learnkit_notification_templates, {$wpdb->prefix}learnkit_push_subscriptions, {$wpdb->prefix}learnkit_announcements, {$wpdb->prefix}learnkit_discussions, {$wpdb->prefix}learnkit_discussion_votes, {$wpdb->prefix}learnkit_activity_feed, {$wpdb->prefix}learnkit_messages, {$wpdb->prefix}learnkit_message_threads, {$wpdb->prefix}learnkit_reviews, {$wpdb->prefix}learnkit_notes, {$wpdb->prefix}learnkit_lesson_questions, {$wpdb->prefix}learnkit_bookmarks, {$wpdb->prefix}learnkit_live_classes, {$wpdb->prefix}learnkit_attendance, {$wpdb->prefix}learnkit_course_instructors, {$wpdb->prefix}learnkit_instructor_earnings, {$wpdb->prefix}learnkit_membership_subscriptions, {$wpdb->prefix}learnkit_upgrade_db, {$wpdb->prefix}learnkit_affiliate_creatives, {$wpdb->prefix}learnkit_batch_loyalty_rules, {$wpdb->prefix}learnkit_physical_attendance, {$wpdb->prefix}learnkit_refund_requests, {$wpdb->prefix}learnkit_scorm_data, {$wpdb->prefix}learnkit_success_stories, {$wpdb->prefix}learnkit_wa_accounts, {$wpdb->prefix}learnkit_wa_sends, {$wpdb->prefix}learnkit_wa_webhook_logs, {$wpdb->prefix}learnkit_xapi_statements" );
    // Delete the plugin's options: names starting with "learnkit_". The underscore is escaped, so options of
    // other plugins whose names only start with "learnkit" (e.g. "learnkitpro_…") are not matched.
    // phpcs:ignore WordPress.DB
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'learnkit_' ) . '%' ) );
    // Remove custom roles & capabilities.
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-roles.php';
    \LearnKit\Core\Roles::remove();
    // Unschedule every LearnKit cron event (deactivation does too; this also catches events an older version left).
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-deactivator.php';
    \LearnKit\Core\Deactivator::clear_cron();
}

// Register the cleanup with Freemius (runs on uninstall). Guarded so a build
// without the bundled SDK simply skips registration instead of fataling.
if ( function_exists( 'learnkit_fs' ) ) {
    learnkit_fs()->add_action( 'after_uninstall', 'learnkit_uninstall_cleanup' );
}
// Plugin constants
define( 'LEARNKIT_VERSION', '1.4.11' );
define( 'LEARNKIT_PLUGIN_FILE', __FILE__ );
define( 'LEARNKIT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LEARNKIT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'LEARNKIT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
/**
 * Notice when this server is below LearnKit's minimum PHP or WordPress version (LearnKit then does not start).
 */
function learnkit_requirements_notice() {
    if ( !current_user_can( 'activate_plugins' ) ) {
        return;
    }
    echo '<div class="notice notice-error"><p>' . esc_html( sprintf(
        /* translators: 1: required PHP version, 2: required WordPress version, 3: running PHP version, 4: running WordPress version. */
        __( 'LearnKit needs PHP %1$s and WordPress %2$s or newer. This site runs PHP %3$s and WordPress %4$s, so LearnKit is not running. Ask your hosting provider to upgrade PHP, or update WordPress.', 'learnkit' ),
        '8.0',
        '6.0',
        PHP_VERSION,
        get_bloginfo( 'version' )
    ) ) . '</p></div>';
}

// WordPress refuses to activate or update LearnKit below these versions (Requires PHP / Requires at least);
// this also stops LearnKit when its files were copied onto an older server.
if ( version_compare( PHP_VERSION, '8.0', '<' ) || version_compare( get_bloginfo( 'version' ), '6.0', '<' ) ) {
    add_action( 'admin_notices', 'learnkit_requirements_notice' );
    return;
}
// ── PSR-4 Autoloader ──────────────────────────────
require_once LEARNKIT_PLUGIN_DIR . 'includes/class-autoloader.php';
\LearnKit\Core\Autoloader::register();
/**
 * Activate / Deactivate hooks — classes autoloaded via PSR-4.
 */
register_activation_hook( __FILE__, [\LearnKit\Core\Activator::class, 'activate'] );
register_deactivation_hook( __FILE__, [\LearnKit\Core\Deactivator::class, 'deactivate'] );
/**
 * Bootstrap the main plugin class — autoloaded via PSR-4.
 */
function learnkit_run() {
    $plugin = new \LearnKit\Core\Plugin();
    $plugin->run();
}

learnkit_run();