<?php

/**
 * Database — base class of the data-layer DB classes.
 *
 * Singleton per-subclass: `Database::instance()` returns a Database,
 * `EnrollmentDB::instance()` returns an EnrollmentDB. Each instance
 * caches its own table-name properties (used by $wpdb->insert() /
 * update() / delete()); subclasses inherit them.
 *
 * Every SELECT / UPDATE in the subclasses is a literal SQL string with
 * {$wpdb->prefix}learnkit_* table names and $wpdb->prepare() placeholders
 * for every value. Filters hold the status constants and column whitelists.
 *
 * @package LearnKit\Data
 */
namespace LearnKit\Data;

use Exception;
use wpdb;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class Database {
    // ─── Singleton (per concrete subclass) ──────────────────────────────
    /** @var array<class-string, static> */
    private static array $instances = [];

    /** @var bool One-shot guard so ensure_upgrade_db_table() runs once per request. */
    private static bool $upgrade_db_ensured = false;

    /**
     * Return the singleton for the called class.
     *
     * @return static
     */
    public static function instance() {
        $class = static::class;
        if ( !isset( self::$instances[$class] ) ) {
            self::$instances[$class] = new static();
        }
        return self::$instances[$class];
    }

    // ─── State ──────────────────────────────────────────────────────────
    public wpdb $wpdb;

    // Migration ledger
    public string $tb_upgrade_db;

    // High-traffic tables this phase optimizes
    public string $tb_enrollments;

    public string $tb_progress;

    public string $tb_curriculum;

    public string $tb_quiz_attempts;

    public string $tb_quiz_answers;

    public string $tb_notifications;

    // WP core tables — convenience for JOINs
    public string $tb_users;

    public string $tb_posts;

    public string $tb_postmeta;

    /** @var string DEFAULT CHARACTER SET ... COLLATE ... */
    private string $collate = '';

    /**
     * Table names of paid modules (premium edition): tb_affiliate_clicks, tb_points.
     *
     * @param string $name Property name.
     * @return string|null
     */
    public function __get( $name ) {
        return null;
    }

    // ─── Construction ───────────────────────────────────────────────────
    protected function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $p = $wpdb->prefix;
        // LearnKit tables
        $this->tb_upgrade_db = $p . 'learnkit_upgrade_db';
        $this->tb_enrollments = $p . 'learnkit_enrollments';
        $this->tb_progress = $p . 'learnkit_progress';
        $this->tb_curriculum = $p . 'learnkit_curriculum';
        $this->tb_quiz_attempts = $p . 'learnkit_quiz_attempts';
        $this->tb_quiz_answers = $p . 'learnkit_quiz_answers';
        $this->tb_notifications = $p . 'learnkit_notifications';
        // WP core
        $this->tb_users = $wpdb->users;
        $this->tb_posts = $wpdb->posts;
        $this->tb_postmeta = $wpdb->postmeta;
        $this->set_collate();
        // Idempotent back-fill for installs activated before this feature
        // shipped. Guarded so it runs at most once per request (static flag)
        // and at most once per install (option flag).
        self::ensure_upgrade_db_table( $wpdb );
    }

    /**
     * One-shot creation of the migration ledger table for installs that
     * activated before this feature shipped. The plugin activator runs
     * the same SQL via dbDelta() — this is the back-fill path so existing
     * installs don't need a deactivate/reactivate cycle.
     */
    private static function ensure_upgrade_db_table( wpdb $wpdb ) : void {
        if ( self::$upgrade_db_ensured ) {
            return;
        }
        self::$upgrade_db_ensured = true;
        if ( '1' === get_option( 'learnkit_data_layer_v1_installed', '' ) ) {
            return;
        }
        $charset_collate = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( "CREATE TABLE {$wpdb->prefix}learnkit_upgrade_db (\n\t\t\tstep varchar(100) NOT NULL,\n\t\t\tstatus varchar(20) NOT NULL DEFAULT 'pending',\n\t\t\tcompleted_at datetime DEFAULT NULL,\n\t\t\tPRIMARY KEY  (step)\n\t\t\t) {$charset_collate};" );
        if ( empty( $wpdb->last_error ) ) {
            update_option( 'learnkit_data_layer_v1_installed', '1', true );
        }
    }

    // ─── Collate ────────────────────────────────────────────────────────
    public function get_collate() : string {
        return $this->collate;
    }

    protected function set_collate() : void {
        $out = '';
        if ( $this->wpdb->has_cap( 'collation' ) ) {
            if ( !empty( $this->wpdb->charset ) ) {
                $out .= 'DEFAULT CHARACTER SET ' . $this->wpdb->charset;
            }
            if ( !empty( $this->wpdb->collate ) ) {
                $out .= ' COLLATE ' . $this->wpdb->collate;
            }
        }
        $this->collate = $out;
    }

    // ─── Error handling ─────────────────────────────────────────────────
    /**
     * Throws if the last $wpdb operation produced an error.
     *
     * @throws Exception
     */
    public function check_execute_has_error() : void {
        if ( !empty( $this->wpdb->last_error ) ) {
            $err = $this->wpdb->last_error;
            $this->wpdb->last_error = '';
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal DB-layer exception message; not browser output
            throw new Exception($err);
        }
    }

}
