<?php

/**
 * Fired during plugin activation.
 *
 * @package LearnKit\Core
 */
namespace LearnKit\Core;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Handles all logic run during plugin activation.
 */
class Activator {
    /**
     * Schema revision. Raise it whenever a table definition below changes, so
     * maybe_upgrade() replays create_tables() on sites already running this
     * plugin version (dbDelta adds the missing columns).
     */
    const SCHEMA_REVISION = 6;

    /**
     * Option holding the last failed database setup (missing tables, columns, indexes and the database error).
     * It exists only while the setup is incomplete; learnkit_db_version is written only when every table is correct.
     */
    const SETUP_ERROR_OPTION = 'learnkit_db_setup_error';

    /**
     * Indexes on long text columns, indexed on their first 191 characters (191 × 4 bytes of utf8mb4 = 764, under the
     * 767-byte index limit of older MySQL and MariaDB servers, as WordPress core does). Up to 1.4.9 they indexed the
     * whole column: table suffix => indexed columns (each index is named after its column). The statements that
     * rebuild them are written out one by one in rebuild_prefixed_index().
     */
    const PREFIXED_INDEXES = [
        'learnkit_batches'               => ['batch_slug'],
        'learnkit_order_meta'            => ['meta_key'],
        'learnkit_payment_verifications' => ['student_email', 'bank_name'],
    ];

    /** Index prefix length, in characters, of the PREFIXED_INDEXES. */
    const INDEX_PREFIX = 191;

    /** Result of create_tables() in this request (null = not run yet). */
    private static $setup_result = null;

    /**
     * Meta keys renamed from the short lk_ prefix to learnkit_. Exact keys, and
     * key heads ending in '_' for families such as _lk_notification_optout_{channel}.
     */
    const LEGACY_META_KEYS = [
        'user' => [
            '_lk_notification_optout_' => '_learnkit_notification_optout_',
        ],
    ];

    /**
     * Marker of the last rewrite flush (plugin version + rule-set revision), written by
     * Plugin::maybe_flush_rewrite_rules() after the one complete flush that follows activation or an update.
     */
    public static function rewrite_flag() : string {
        return LEARNKIT_VERSION . '-rw4';
    }

    /**
     * Run on plugin activation.
     */
    public static function activate() {
        self::create_tables();
        self::set_default_options();
        // Roles + PostTypes are autoloaded via PSR-4.
        Roles::register();
        // Rewrite rules are flushed exactly once, on the first request after activation: on that request every
        // module has added its rules (post types, and the quiz / assignment / certificate routes registered
        // on init), while the activation request only knows the post types. Plugin::maybe_flush_rewrite_rules()
        // (init, priority 20) does that flush because the marker below no longer matches; the rule-set
        // marker of PostTypes::register() is set here so that it does not flush a second time.
        update_option( 'learnkit_rewrite_version', PostTypes::REWRITE_VERSION );
        delete_option( 'learnkit_flushed_version' );
        update_option( 'learnkit_edition', self::current_edition() );
    }

    /**
     * Replay pending schema work after a plugin UPDATE.
     *
     * register_activation_hook does NOT fire when a plugin is updated — WP
     * auto-update, a manual re-upload, or a Freemius-delivered update all skip
     * it. Without this, any migration added in a new version would never run on
     * an existing install until someone manually deactivated and reactivated
     * the plugin.
     *
     * Compares the stored schema version against the running one and replays
     * create_tables(), which is safe to re-run: dbDelta is idempotent and every
     * maybe_migrate_* helper is individually guarded by SHOW COLUMNS /
     * information_schema checks. create_tables() bumps learnkit_db_version
     * itself, so this settles after one pass.
     *
     * Cheap on the hot path — a single option read once the versions match.
     */
    public static function maybe_upgrade() {
        $edition = self::current_edition();
        $stored = (string) get_option( 'learnkit_edition', '' );
        if ( (string) get_option( 'learnkit_db_version', '' ) === (string) LEARNKIT_VERSION && (int) get_option( 'learnkit_db_schema_rev', 0 ) >= self::SCHEMA_REVISION && $stored === $edition ) {
            return;
        }
        // A setup of this version that failed is retried on administration page loads only (and by the "Retry
        // database setup" button), not on every front-end, AJAX, REST or cron request.
        $failed = get_option( self::SETUP_ERROR_OPTION );
        if ( is_array( $failed ) && ($failed['version'] ?? '') === LEARNKIT_VERSION && (int) ($failed['rev'] ?? 0) === self::SCHEMA_REVISION && ($failed['edition'] ?? '') === $edition && !self::is_admin_page_load() ) {
            return;
        }
        self::create_tables();
        if ( $stored !== $edition ) {
            // Free ↔ premium swap with the same version: the other edition's tables (dbDelta above) and
            // capabilities, and a rewrite flush on init (LearnKit\Core\Plugin::maybe_flush_rewrite_rules()) so
            // the routes of this edition are registered first.
            // On init: the role names are translated, and this runs on plugins_loaded.
            add_action( 'init', [Roles::class, 'register'] );
            delete_option( 'learnkit_flushed_version' );
        }
        update_option( 'learnkit_edition', $edition );
    }

    /**
     * Edition of the running code: 'premium' or 'free'.
     */
    public static function current_edition() : string {
        $edition = 'free';
        return $edition;
    }

    /**
     * Create or update all custom database tables, then check that every table has its columns and indexes.
     * The schema is recorded as current (learnkit_db_version / learnkit_db_schema_rev) only when all of them
     * are correct; otherwise the failure is stored in SETUP_ERROR_OPTION for the administrator notice.
     *
     * @return bool Whether every table is complete.
     */
    public static function create_tables() : bool {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $tables = self::get_table_schemas( $charset_collate );
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        // Before dbDelta: an index that 1.4.9 created on the whole column is rebuilt on its prefix, so dbDelta
        // finds the index it expects instead of trying to add a second one with the same name.
        // A refused CREATE or ALTER is not printed into the page (with WP_DEBUG on, wpdb would echo it, which during
        // activation is "unexpected output"): it is still written to the PHP error log by wpdb, recorded below and
        // shown to administrators in the setup notice and on Tools.
        $errors_shown = $wpdb->hide_errors();
        self::maybe_migrate_index_prefixes();
        $errors = [];
        foreach ( $tables as $sql ) {
            $wpdb->last_error = '';
            dbDelta( $sql );
            // For a new table the last query of dbDelta() is its CREATE TABLE; for an existing one, its last ALTER.
            if ( '' !== $wpdb->last_error ) {
                $table = self::parse_table_schema( $sql )['table'] ?? '';
                if ( '' !== $table ) {
                    $errors[$table] = $wpdb->last_error;
                }
            }
        }
        $wpdb->show_errors( $errors_shown );
        self::maybe_migrate_question_columns();
        self::maybe_migrate_question_settings_columns();
        self::maybe_migrate_quiz_display_columns();
        self::maybe_migrate_curriculum_lesson_type();
        self::maybe_migrate_enrollment_source_order();
        self::maybe_migrate_progress_unique_key();
        self::maybe_migrate_legacy_meta_keys();
        self::maybe_migrate_legacy_shortcodes();
        self::$setup_result = self::record_schema_state( $tables, $errors );
        return self::$setup_result;
    }

    /**
     * Result of create_tables() in this request: true, false, or null when it has not run.
     */
    public static function setup_result_this_request() : ?bool {
        return self::$setup_result;
    }

    /**
     * Whether this request is an administration page load (not AJAX, REST, cron or the front end).
     */
    private static function is_admin_page_load() : bool {
        return is_admin() && !wp_doing_ajax() && !wp_doing_cron() && !(defined( 'REST_REQUEST' ) && REST_REQUEST);
    }

    /**
     * Check the live database against the table definitions; record the schema as current only when every table,
     * column and index is there, else store the failure (and keep the stored version, so the setup is retried).
     *
     * @param string[]             $tables CREATE TABLE statements.
     * @param array<string,string> $errors Database error per table, from dbDelta().
     */
    private static function record_schema_state( array $tables, array $errors ) : bool {
        global $wpdb;
        $problems = [];
        foreach ( self::check_tables( $tables ) as $table => $state ) {
            if ( 'ok' !== $state['status'] ) {
                $state['error'] = $errors[$table] ?? '';
                $problems[$table] = $state;
            }
        }
        if ( !$problems ) {
            update_option( 'learnkit_db_version', LEARNKIT_VERSION );
            update_option( 'learnkit_db_schema_rev', self::SCHEMA_REVISION );
            delete_option( self::SETUP_ERROR_OPTION );
            return true;
        }
        update_option( self::SETUP_ERROR_OPTION, [
            'version' => LEARNKIT_VERSION,
            'rev'     => self::SCHEMA_REVISION,
            'edition' => self::current_edition(),
            'time'    => time(),
            'server'  => (string) $wpdb->db_server_info(),
            'tables'  => $problems,
        ], false );
        return false;
    }

    /**
     * Table, column and index names of one CREATE TABLE statement of get_table_schemas().
     *
     * @param string $sql CREATE TABLE statement.
     * @return array{table:string,columns:string[],indexes:string[]}|null
     */
    public static function parse_table_schema( string $sql ) : ?array {
        if ( !preg_match( '/CREATE TABLE\\s+`?([A-Za-z0-9_$]+)`?\\s*\\((.*)\\)[^)]*$/s', $sql, $m ) ) {
            return null;
        }
        $columns = [];
        $indexes = [];
        foreach ( preg_split( '/\\r\\n|\\r|\\n/', $m[2] ) as $line ) {
            $line = trim( rtrim( trim( $line ), ',' ) );
            if ( '' === $line ) {
                continue;
            }
            if ( preg_match( '/^PRIMARY\\s+KEY\\b/i', $line ) ) {
                $indexes[] = 'PRIMARY';
            } elseif ( preg_match( '/^(?:UNIQUE\\s+|FULLTEXT\\s+|SPATIAL\\s+)?(?:KEY|INDEX)\\s+`?([A-Za-z0-9_]+)`?/i', $line, $k ) ) {
                $indexes[] = $k[1];
            } elseif ( preg_match( '/^`?([A-Za-z0-9_]+)`?\\s+[A-Za-z]/', $line, $c ) ) {
                $columns[] = $c[1];
            }
        }
        return [
            'table'   => $m[1],
            'columns' => $columns,
            'indexes' => $indexes,
        ];
    }

    /**
     * Every table this edition needs, with its expected columns and indexes, keyed by table name.
     *
     * @return array<string,array{table:string,columns:string[],indexes:string[]}>
     */
    public static function expected_tables() : array {
        global $wpdb;
        $out = [];
        foreach ( self::get_table_schemas( $wpdb->get_charset_collate() ) as $sql ) {
            $def = self::parse_table_schema( $sql );
            if ( $def ) {
                $out[$def['table']] = $def;
            }
        }
        return $out;
    }

    /**
     * State of each expected table in the live database.
     *
     * @param string[]|null $tables CREATE TABLE statements (null = this edition's).
     * @return array<string,array{status:string,missing_columns:string[],missing_indexes:string[]}> status: ok, missing, incomplete.
     */
    public static function check_tables( ?array $tables = null ) : array {
        global $wpdb;
        $expected = [];
        if ( null === $tables ) {
            $expected = self::expected_tables();
        } else {
            foreach ( $tables as $sql ) {
                $def = self::parse_table_schema( $sql );
                if ( $def ) {
                    $expected[$def['table']] = $def;
                }
            }
        }
        // The live columns and indexes of every LearnKit table, read from information_schema in two prepared queries
        // (the table names are values there, not identifiers built into the statement).
        $like = $wpdb->esc_like( $wpdb->prefix . 'learnkit_' ) . '%';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- live schema check of the plugin's own tables.
        $existing = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
        $column_rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT TABLE_NAME AS table_name, COLUMN_NAME AS item_name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s', $like ) );
        $index_rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT TABLE_NAME AS table_name, INDEX_NAME AS item_name FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s', $like ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $existing = array_map( 'strtolower', $existing );
        $live = [
            'columns' => [],
            'indexes' => [],
        ];
        foreach ( [
            'columns' => $column_rows,
            'indexes' => $index_rows,
        ] as $kind => $rows ) {
            foreach ( $rows as $row ) {
                $live[$kind][strtolower( (string) $row->table_name )][] = strtolower( (string) $row->item_name );
            }
        }
        $state = [];
        foreach ( $expected as $table => $def ) {
            if ( !in_array( strtolower( $table ), $existing, true ) ) {
                $state[$table] = [
                    'status'          => 'missing',
                    'missing_columns' => [],
                    'missing_indexes' => [],
                ];
                continue;
            }
            $columns = $live['columns'][strtolower( $table )] ?? [];
            $indexes = $live['indexes'][strtolower( $table )] ?? [];
            $missing_columns = array_values( array_filter( $def['columns'], static fn( $c ) => !in_array( strtolower( $c ), $columns, true ) ) );
            $missing_indexes = array_values( array_filter( $def['indexes'], static fn( $i ) => !in_array( strtolower( $i ), $indexes, true ) ) );
            $state[$table] = [
                'status'          => ( $missing_columns || $missing_indexes ? 'incomplete' : 'ok' ),
                'missing_columns' => $missing_columns,
                'missing_indexes' => $missing_indexes,
            ];
        }
        return $state;
    }

    /**
     * Rebuild the PREFIXED_INDEXES that an older version created on the whole column (Sub_part NULL) on their
     * 191-character prefix. Rows are not touched. Tables or indexes that do not exist are skipped (dbDelta adds them).
     */
    public static function maybe_migrate_index_prefixes() {
        global $wpdb;
        foreach ( self::PREFIXED_INDEXES as $suffix => $columns ) {
            foreach ( $columns as $column ) {
                // No row: the table or index does not exist (dbDelta adds it). SUB_PART NULL: indexed on the whole column.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check of the plugin's own table.
                $row = $wpdb->get_row( $wpdb->prepare(
                    'SELECT SUB_PART AS sub_part FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s AND COLUMN_NAME = %s',
                    $wpdb->prefix . $suffix,
                    $column,
                    $column
                ) );
                if ( $row && null === $row->sub_part ) {
                    self::rebuild_prefixed_index( $suffix, $column );
                }
            }
        }
    }

    /**
     * Rebuild one of the PREFIXED_INDEXES on its 191-character prefix: one fixed statement per index.
     *
     * @param string $suffix Table suffix (a key of PREFIXED_INDEXES).
     * @param string $column Indexed column, also the index name.
     */
    private static function rebuild_prefixed_index( string $suffix, string $column ) : void {
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time index rebuild of the plugin's own table.
        switch ( $suffix . '.' . $column ) {
            case 'learnkit_batches.batch_slug':
                $wpdb->query( $wpdb->prepare( "ALTER TABLE `{$wpdb->prefix}learnkit_batches` DROP INDEX `batch_slug`, ADD KEY `batch_slug` (`batch_slug`(%d))", self::INDEX_PREFIX ) );
                break;
            case 'learnkit_order_meta.meta_key':
                $wpdb->query( $wpdb->prepare( "ALTER TABLE `{$wpdb->prefix}learnkit_order_meta` DROP INDEX `meta_key`, ADD KEY `meta_key` (`meta_key`(%d))", self::INDEX_PREFIX ) );
                break;
            case 'learnkit_payment_verifications.student_email':
                $wpdb->query( $wpdb->prepare( "ALTER TABLE `{$wpdb->prefix}learnkit_payment_verifications` DROP INDEX `student_email`, ADD KEY `student_email` (`student_email`(%d))", self::INDEX_PREFIX ) );
                break;
            case 'learnkit_payment_verifications.bank_name':
                $wpdb->query( $wpdb->prepare( "ALTER TABLE `{$wpdb->prefix}learnkit_payment_verifications` DROP INDEX `bank_name`, ADD KEY `bank_name` (`bank_name`(%d))", self::INDEX_PREFIX ) );
                break;
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
    }

    /**
     * Migrate learnkit_questions column names from old schema to current schema.
     * Handles existing installs where the table was created with the old column names.
     */
    public static function maybe_migrate_question_columns() {
        global $wpdb;
        // Rename 'question' → 'question_text'
        if ( $wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_questions` LIKE 'question'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_questions` CHANGE `question` `question_text` text NOT NULL" );
        }
        // Rename 'options' → 'choices'
        if ( $wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_questions` LIKE 'options'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_questions` CHANGE `options` `choices` longtext DEFAULT NULL" );
        }
        // Rename 'marks' → 'points'
        if ( $wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_questions` LIKE 'marks'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_questions` CHANGE `marks` `points` decimal(10,2) NOT NULL DEFAULT 1.00" );
        }
        // Add 'topic_tag' if missing
        if ( !$wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_questions` LIKE 'topic_tag'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_questions` ADD COLUMN `topic_tag` varchar(100) DEFAULT NULL AFTER `explanation`" );
        }
        // Add 'difficulty' if missing
        if ( !$wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_questions` LIKE 'difficulty'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_questions` ADD COLUMN `difficulty` varchar(20) NOT NULL DEFAULT 'medium' AFTER `topic_tag`" );
        }
    }

    /**
     * Add question-settings columns (is_required, randomize_choices, display_points) if missing.
     */
    public static function maybe_migrate_question_settings_columns() {
        global $wpdb;
        if ( !$wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_questions` LIKE 'is_required'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_questions` ADD COLUMN `is_required` tinyint(1) NOT NULL DEFAULT 0 AFTER `sort_order`" );
        }
        if ( !$wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_questions` LIKE 'randomize_choices'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_questions` ADD COLUMN `randomize_choices` tinyint(1) NOT NULL DEFAULT 0 AFTER `is_required`" );
        }
        if ( !$wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_questions` LIKE 'display_points'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_questions` ADD COLUMN `display_points` tinyint(1) NOT NULL DEFAULT 1 AFTER `randomize_choices`" );
        }
    }

    /**
     * Add quiz display-settings columns (hide_number, hide_timer, max_questions) if missing.
     */
    public static function maybe_migrate_quiz_display_columns() {
        global $wpdb;
        if ( !$wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_quizzes` LIKE 'hide_number'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_quizzes` ADD COLUMN `hide_number` tinyint(1) NOT NULL DEFAULT 0 AFTER `review_mode`" );
        }
        if ( !$wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_quizzes` LIKE 'hide_timer'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_quizzes` ADD COLUMN `hide_timer` tinyint(1) NOT NULL DEFAULT 0 AFTER `hide_number`" );
        }
        if ( !$wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_quizzes` LIKE 'max_questions'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_quizzes` ADD COLUMN `max_questions` int UNSIGNED NOT NULL DEFAULT 0 AFTER `hide_timer`" );
        }
    }

    /**
     * Add lesson_type column to learnkit_curriculum if missing.
     * Required so quiz/assignment rows can be correctly identified without wp_posts lookups.
     */
    public static function maybe_migrate_curriculum_lesson_type() {
        global $wpdb;
        if ( !$wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_curriculum` LIKE 'lesson_type'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_curriculum` ADD COLUMN `lesson_type` varchar(30) NOT NULL DEFAULT 'text' AFTER `lesson_id`" );
        }
    }

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema upgrade of the plugin's own progress table (runs from create_tables()).
    /**
     * Migrate wp_learnkit_progress UNIQUE KEY from (user_id, lesson_id) to
     * (user_id, lesson_id, course_id) so shared lessons (same lesson_id
     * appearing in multiple courses' curricula) can have independent
     * progress per course.
     *
     * Without this migration, completing a shared quiz/assignment in one
     * course OVERWRITES the progress row's course_id, silently dropping
     * completion in the original course. Symptoms: course stuck below 100%
     * for users who actually completed everything.
     *
     * After the schema change, backfills missing progress rows for users
     * who are enrolled in a second course containing a shared lesson they
     * already completed in the first. INSERT IGNORE protects against the
     * new UNIQUE KEY — re-runs are no-ops. The backfill does NOT fire
     * learnkit_course_completed (no email re-sends / cert re-issues); if
     * a backfilled user should get a cert, admin issues it manually via
     * the existing admin UI.
     */
    public static function maybe_migrate_progress_unique_key() {
        global $wpdb;
        // The oldest schema keyed progress by (user_id, lesson_id) only.
        $had_single_key = self::progress_has_index( 'user_lesson' );
        if ( $had_single_key ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_progress` DROP INDEX `user_lesson`" );
        }
        // Item type column + (user_id, lesson_id, course_id, item_type) key.
        self::maybe_migrate_progress_item_type( $had_single_key );
        if ( !$had_single_key ) {
            return;
        }
        // Backfill: for every user with a completed progress row for an item
        // that is also in another course they're enrolled in, write the
        // missing progress row for the other course too (same item type).
        // INSERT IGNORE — the UNIQUE KEY blocks accidental dupes.
        $wpdb->query( "\n\t\t\tINSERT IGNORE INTO `{$wpdb->prefix}learnkit_progress` (user_id, course_id, lesson_id, item_type, status, completed_at)\n\t\t\tSELECT pr.user_id, target.course_id, pr.lesson_id, pr.item_type, 'completed', pr.completed_at\n\t\t\tFROM `{$wpdb->prefix}learnkit_progress` pr\n\t\t\tJOIN `{$wpdb->prefix}learnkit_curriculum` src    ON src.lesson_id    = pr.lesson_id AND src.course_id    = pr.course_id\n\t\t\t                    AND ( CASE WHEN src.lesson_type IN ('quiz','assignment') THEN src.lesson_type ELSE 'lesson' END ) = pr.item_type\n\t\t\tJOIN `{$wpdb->prefix}learnkit_curriculum` target ON target.lesson_id = pr.lesson_id AND target.course_id != pr.course_id\n\t\t\t                    AND ( CASE WHEN target.lesson_type IN ('quiz','assignment') THEN target.lesson_type ELSE 'lesson' END ) = pr.item_type\n\t\t\tJOIN `{$wpdb->prefix}learnkit_enrollments` e      ON e.user_id        = pr.user_id   AND e.course_id      = target.course_id\n\t\t\t                    AND e.status IN ('active', 'completed')\n\t\t\tWHERE pr.status = 'completed'\n\t\t" );
    }

    /**
     * Whether the progress table has an index of this name.
     *
     * @param string $index Index name.
     */
    private static function progress_has_index( string $index ) : bool {
        global $wpdb;
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.STATISTICS\n\t\t\t WHERE table_schema = %s AND table_name = %s AND index_name = %s",
            DB_NAME,
            $wpdb->prefix . 'learnkit_progress',
            $index
        ) );
    }

    /**
     * Give every progress row the type of the curriculum item it belongs to.
     *
     * Lessons are posts and quizzes and assignments are rows of their own
     * tables, so lesson post 7, quiz 7 and assignment 7 are three different
     * items. Up to 1.4.8 a progress row carried only (user, lesson_id, course),
     * so completing one of them wrote the row the others read as well.
     *
     * Runs once, while the old (user_id, lesson_id, course_id) key is still
     * there, or with $untyped for the oldest (user_id, lesson_id) schema (fresh
     * installs never had either and have no rows to type):
     *  1. A row whose course holds that number as one item type only gets
     *     that type.
     *  2. A completed row whose course holds that number as several types
     *     (a merged row) goes to the type that wrote it last: a passed quiz
     *     attempt or a passing assignment grade at the row's completion time,
     *     otherwise the lesson. Every other quiz or assignment of that number
     *     with a pass on record gets its own completed row. A lesson is never
     *     credited from a quiz or assignment pass.
     *  3. The old key is replaced by (user_id, lesson_id, course_id, item_type).
     * No completion hooks fire (no e-mails, certificates or points).
     *
     * @param bool $untyped True for a table that had the oldest (user_id, lesson_id) key: type its rows even
     *                      though the 3-column key is not there.
     */
    public static function maybe_migrate_progress_item_type( bool $untyped = false ) {
        global $wpdb;
        if ( !$wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_progress` LIKE 'item_type'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_progress` ADD COLUMN `item_type` varchar(20) NOT NULL DEFAULT 'lesson' AFTER `lesson_id`" );
        }
        $old_key = self::progress_has_index( 'user_lesson_course' );
        if ( $old_key || $untyped ) {
            // 1. Numbers that are one item type in their course.
            $wpdb->query( "\n\t\t\t\tUPDATE `{$wpdb->prefix}learnkit_progress` pr\n\t\t\t\tJOIN (\n\t\t\t\t\tSELECT course_id, lesson_id, MIN( kind ) AS kind\n\t\t\t\t\tFROM (\n\t\t\t\t\t\tSELECT course_id, lesson_id, CASE WHEN lesson_type IN ('quiz','assignment') THEN lesson_type ELSE 'lesson' END AS kind\n\t\t\t\t\t\tFROM `{$wpdb->prefix}learnkit_curriculum`\n\t\t\t\t\t) k\n\t\t\t\t\tGROUP BY course_id, lesson_id\n\t\t\t\t\tHAVING COUNT( DISTINCT kind ) = 1\n\t\t\t\t) one ON one.course_id = pr.course_id AND one.lesson_id = pr.lesson_id\n\t\t\t\tSET pr.item_type = one.kind\n\t\t\t\tWHERE pr.item_type = 'lesson'\n\t\t\t" );
            // 2. Merged rows: decide in PHP before the old key goes, write after.
            $merged = (array) $wpdb->get_results( "\n\t\t\t\tSELECT pr.id, pr.user_id, pr.course_id, pr.lesson_id, pr.video_position, pr.completed_at, many.kinds\n\t\t\t\tFROM `{$wpdb->prefix}learnkit_progress` pr\n\t\t\t\tJOIN (\n\t\t\t\t\tSELECT course_id, lesson_id, GROUP_CONCAT( DISTINCT kind ORDER BY kind ) AS kinds\n\t\t\t\t\tFROM (\n\t\t\t\t\t\tSELECT course_id, lesson_id, CASE WHEN lesson_type IN ('quiz','assignment') THEN lesson_type ELSE 'lesson' END AS kind\n\t\t\t\t\t\tFROM `{$wpdb->prefix}learnkit_curriculum`\n\t\t\t\t\t) k\n\t\t\t\t\tGROUP BY course_id, lesson_id\n\t\t\t\t\tHAVING COUNT( DISTINCT kind ) > 1\n\t\t\t\t) many ON many.course_id = pr.course_id AND many.lesson_id = pr.lesson_id\n\t\t\t\tWHERE pr.item_type = 'lesson' AND pr.status = 'completed'\n\t\t\t" );
            $plan = [];
            foreach ( $merged as $row ) {
                $plan[] = self::plan_merged_progress_row( $row );
            }
            if ( $old_key ) {
                $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_progress` DROP INDEX `user_lesson_course`" );
            }
            if ( !self::progress_has_index( 'user_item_course' ) ) {
                $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_progress` ADD UNIQUE KEY `user_item_course` (user_id, lesson_id, course_id, item_type)" );
            }
            foreach ( $plan as $step ) {
                $row = $step['row'];
                if ( 'lesson' !== $step['owner'] ) {
                    $wpdb->update(
                        $wpdb->prefix . 'learnkit_progress',
                        [
                            'item_type'      => $step['owner'],
                            'video_position' => 0,
                        ],
                        [
                            'id' => (int) $row->id,
                        ],
                        ['%s', '%d'],
                        ['%d']
                    );
                    if ( (int) $row->video_position > 0 && in_array( 'lesson', $step['kinds'], true ) ) {
                        // The resume position belongs to the lesson, which stays not completed.
                        $wpdb->query( $wpdb->prepare(
                            "INSERT IGNORE INTO {$wpdb->prefix}learnkit_progress (user_id, course_id, lesson_id, item_type, status, video_position) VALUES (%d, %d, %d, 'lesson', 'incomplete', %d)",
                            (int) $row->user_id,
                            (int) $row->course_id,
                            (int) $row->lesson_id,
                            (int) $row->video_position
                        ) );
                    }
                }
                foreach ( $step['also'] as $kind => $when ) {
                    $wpdb->query( $wpdb->prepare(
                        "INSERT IGNORE INTO {$wpdb->prefix}learnkit_progress (user_id, course_id, lesson_id, item_type, status, completed_at) VALUES (%d, %d, %d, %s, 'completed', %s)",
                        (int) $row->user_id,
                        (int) $row->course_id,
                        (int) $row->lesson_id,
                        $kind,
                        $when
                    ) );
                }
            }
        }
        if ( !self::progress_has_index( 'user_item_course' ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_progress` ADD UNIQUE KEY `user_item_course` (user_id, lesson_id, course_id, item_type)" );
        }
    }

    /**
     * Which item type a merged progress row belongs to, and which other types of the same number
     * have a pass on record (see maybe_migrate_progress_item_type()).
     *
     * @param object $row Progress row with kinds (comma list of the item types of its number in its course).
     * @return array{row:object,kinds:string[],owner:string,also:array<string,string>}
     */
    private static function plan_merged_progress_row( $row ) : array {
        global $wpdb;
        $kinds = explode( ',', (string) $row->kinds );
        $passes = [];
        // kind => UTC times of passes.
        if ( in_array( 'quiz', $kinds, true ) ) {
            $passes['quiz'] = array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare(
                "SELECT COALESCE( submitted_at, completed_at ) FROM {$wpdb->prefix}learnkit_quiz_attempts\n\t\t\t\t WHERE user_id = %d AND quiz_id = %d AND status = 'passed' AND course_id IN ( %d, 0 )\n\t\t\t\t ORDER BY id DESC",
                (int) $row->user_id,
                (int) $row->lesson_id,
                (int) $row->course_id
            ) ) );
        }
        if ( in_array( 'assignment', $kinds, true ) ) {
            // graded_at is site time.
            $passes['assignment'] = array_map( 'get_gmt_from_date', array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT s.graded_at FROM {$wpdb->prefix}learnkit_assignment_submissions s\n\t\t\t\t JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id\n\t\t\t\t WHERE s.user_id = %d AND s.assignment_id = %d AND s.status = 'graded' AND s.grade >= a.passing_points AND s.graded_at IS NOT NULL\n\t\t\t\t ORDER BY s.id DESC", (int) $row->user_id, (int) $row->lesson_id ) ) ) );
        }
        $passes = array_filter( array_map( 'array_filter', $passes ) );
        // Progress rows were written in UTC (ProgressDB) or site time (lesson player): try both.
        $done_at = (string) $row->completed_at;
        $stamps = array_filter( [strtotime( $done_at . ' UTC' ), strtotime( get_gmt_from_date( $done_at ) . ' UTC' )] );
        $owner = '';
        foreach ( $passes as $kind => $times ) {
            foreach ( $times as $t ) {
                $ts = strtotime( $t . ' UTC' );
                foreach ( $stamps as $s ) {
                    if ( $ts && abs( $ts - $s ) <= 120 ) {
                        $owner = $kind;
                        break 3;
                    }
                }
            }
        }
        if ( '' === $owner ) {
            if ( in_array( 'lesson', $kinds, true ) ) {
                $owner = 'lesson';
            } elseif ( $passes ) {
                $owner = (string) array_key_first( $passes );
            } else {
                $owner = 'lesson';
                // No evidence: left as it was (counts for no curriculum item).
            }
        }
        $also = [];
        foreach ( $passes as $kind => $times ) {
            if ( $kind !== $owner ) {
                $also[$kind] = (string) reset( $times );
            }
        }
        return [
            'row'   => $row,
            'kinds' => $kinds,
            'owner' => $owner,
            'also'  => $also,
        ];
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
    /**
     * Add source_order_id to enrollments table on existing installs.
     *
     * NULL means "not created by an order" — manual admin enroll, free
     * enrollment, gift, or legacy (pre-this-column). Only enrollments
     * whose source_order_id matches a refunded/cancelled/failed order
     * are auto-revoked by EnrollmentDB::revoke_by_order(); NULL rows are
     * left alone (safe-by-default for legacy and manual enrollments).
     */
    public static function maybe_migrate_enrollment_source_order() {
        global $wpdb;
        $table = $wpdb->prefix . 'learnkit_enrollments';
        if ( !$wpdb->get_var( "SHOW COLUMNS FROM `{$wpdb->prefix}learnkit_enrollments` LIKE 'source_order_id'" ) ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_enrollments` ADD COLUMN `source_order_id` bigint(20) UNSIGNED DEFAULT NULL AFTER `completed_at`" );
        }
        // Add index separately — guarded by INFORMATION_SCHEMA so a partial
        // prior run that created the column but not the index still completes.
        $has_index = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM information_schema.STATISTICS\n\t\t\t WHERE table_schema = %s AND table_name = %s AND index_name = 'source_order_id'", DB_NAME, $table ) );
        if ( !$has_index ) {
            $wpdb->query( "ALTER TABLE `{$wpdb->prefix}learnkit_enrollments` ADD INDEX `source_order_id` (`source_order_id`)" );
        }
    }

    /**
     * Rename the user / post meta keys listed in LEGACY_META_KEYS from their
     * lk_ names to their learnkit_ names.
     *
     * Where an object already has the new key, the new value wins and the
     * legacy row is dropped. Idempotent: once renamed, nothing matches. Readers
     * still fall back to the legacy key (learnkit_get_meta_with_legacy()) for
     * sites where this has not run yet.
     */
    /**
     * One-time rewrite of the shortcode tags renamed in 1.4.3 (lk_courses →
     * learnkit_courses, …; see learnkit_legacy_shortcode_map()) in stored post
     * content (every post type and status except revisions) and in Elementor's
     * _elementor_data post meta: opening and closing forms, with attributes. Idempotent — rewritten content no longer
     * matches — and recorded in its own option so it runs once.
     */
    public static function maybe_migrate_legacy_shortcodes() {
        if ( get_option( 'learnkit_legacy_shortcodes_migrated' ) ) {
            return;
        }
        global $wpdb;
        // Every renamed tag starts with "lk_" (learnkit_legacy_shortcode_map()), so the candidates are the posts
        // containing "[lk_" or "[/lk_"; learnkit_rewrite_legacy_shortcodes() changes only the mapped tags.
        $last_id = 0;
        $open = '%' . $wpdb->esc_like( '[lk_' ) . '%';
        $close = '%' . $wpdb->esc_like( '[/lk_' ) . '%';
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time upgrade query.
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT ID, post_content FROM {$wpdb->posts} WHERE ID > %d AND post_type <> 'revision' AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID ASC LIMIT 200",
                $last_id,
                $open,
                $close
            ) );
            foreach ( (array) $rows as $row ) {
                $last_id = (int) $row->ID;
                $new = learnkit_rewrite_legacy_shortcodes( $row->post_content );
                if ( $new !== $row->post_content ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- one-time upgrade write; the post cache is cleared below.
                    $wpdb->update(
                        $wpdb->posts,
                        array(
                            'post_content' => $new,
                        ),
                        array(
                            'ID' => $last_id,
                        ),
                        array('%s'),
                        array('%d')
                    );
                    clean_post_cache( $last_id );
                }
            }
        } while ( count( (array) $rows ) === 200 );
        // Elementor stores its widgets as JSON in the _elementor_data post meta (a "/" may be escaped as "\/").
        // Each changed value must still decode; a value that would not is left untouched.
        $last_meta = 0;
        $meta_open = '%' . $wpdb->esc_like( '[lk_' ) . '%';
        $meta_close = '%' . $wpdb->esc_like( '[\\/lk_' ) . '%';
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-time upgrade query.
            $metas = $wpdb->get_results( $wpdb->prepare(
                "SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_id > %d AND meta_key = '_elementor_data' AND ( meta_value LIKE %s OR meta_value LIKE %s ) ORDER BY meta_id ASC LIMIT 200",
                $last_meta,
                $meta_open,
                $meta_close
            ) );
            foreach ( (array) $metas as $meta ) {
                $last_meta = (int) $meta->meta_id;
                $new = learnkit_rewrite_legacy_shortcodes( $meta->meta_value, true );
                if ( $new === $meta->meta_value || null === json_decode( $new ) ) {
                    continue;
                }
                // update_metadata_by_mid() stores the value as given (no unslashing) and clears the post meta cache.
                update_metadata_by_mid( 'post', $last_meta, $new );
            }
        } while ( count( (array) $metas ) === 200 );
        update_option( 'learnkit_legacy_shortcodes_migrated', 1, false );
    }

    public static function maybe_migrate_legacy_meta_keys() {
        global $wpdb;
        $legacy = self::LEGACY_META_KEYS;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time upgrade queries; the meta caches are cleared below.
        foreach ( $legacy as $meta_type => $keys ) {
            foreach ( $keys as $old_head => $new_head ) {
                $is_family = '_' === substr( $old_head, -1 );
                $like = $wpdb->esc_like( $old_head ) . '%';
                // One literal query per meta table (usermeta / postmeta).
                $legacy_keys = ( 'user' === $meta_type ? $wpdb->get_col( $wpdb->prepare(
                    "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key = %s OR ( %d = 1 AND meta_key LIKE %s )",
                    $old_head,
                    ( $is_family ? 1 : 0 ),
                    $like
                ) ) : $wpdb->get_col( $wpdb->prepare(
                    "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key = %s OR ( %d = 1 AND meta_key LIKE %s )",
                    $old_head,
                    ( $is_family ? 1 : 0 ),
                    $like
                ) ) );
                foreach ( $legacy_keys as $old_key ) {
                    $new_key = $new_head . substr( $old_key, strlen( $old_head ) );
                    if ( 'user' === $meta_type ) {
                        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s", $old_key ) );
                        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = %s AND user_id IN ( SELECT user_id FROM ( SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s ) AS cur )", $old_key, $new_key ) );
                        $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->usermeta} SET meta_key = %s WHERE meta_key = %s", $new_key, $old_key ) );
                    } else {
                        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", $old_key ) );
                        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ( SELECT post_id FROM ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ) AS cur )", $old_key, $new_key ) );
                        $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s", $new_key, $old_key ) );
                    }
                    foreach ( $ids as $id ) {
                        wp_cache_delete( (int) $id, $meta_type . '_meta' );
                    }
                }
            }
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * Return all table CREATE statements.
     *
     * @param string $charset_collate
     * @return array
     */
    private static function get_table_schemas( $charset_collate ) {
        global $wpdb;
        // Premium: the Content Drip columns of the curriculum table.
        $curriculum_drip_cols = '';
        $schemas = null;
        if ( null === $schemas ) {
            $schemas = [
                // ---------------------------------------------------------------
                // DATA LAYER — migration step ledger (created FIRST so subsequent
                // upgrade scripts can write to it from within create_tables()).
                // ---------------------------------------------------------------
                "CREATE TABLE {$wpdb->prefix}learnkit_upgrade_db (\n\t\t\t\t\tstep varchar(100) NOT NULL,\n\t\t\t\t\tstatus varchar(20) NOT NULL DEFAULT 'pending',\n\t\t\t\t\tcompleted_at datetime DEFAULT NULL,\n\t\t\t\t\tPRIMARY KEY  (step)\n\t\t\t\t) {$charset_collate};",
                // ---------------------------------------------------------------
                // COURSE STRUCTURE
                // ---------------------------------------------------------------
                // Sections (curriculum sections within a course)
                "CREATE TABLE {$wpdb->prefix}learnkit_sections (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\ttitle varchar(255) NOT NULL,\n\t\t\t\t\tdescription text DEFAULT NULL,\n\t\t\t\t\tsort_order int(11) NOT NULL DEFAULT 0,\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY course_id (course_id)\n\t\t\t\t) {$charset_collate};",
                // Curriculum — ordered lesson list per section per course
                "CREATE TABLE {$wpdb->prefix}learnkit_curriculum (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tsection_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tlesson_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tlesson_type varchar(30) NOT NULL DEFAULT 'text',\n\t\t\t\t\tsort_order int(11) NOT NULL DEFAULT 0,\n\t\t\t\t\tis_free_preview tinyint(1) NOT NULL DEFAULT 0,{$curriculum_drip_cols}\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY course_id (course_id),\n\t\t\t\t\tKEY section_id (section_id),\n\t\t\t\t\tKEY lesson_id (lesson_id),\n\t\t\t\t\tKEY course_item (course_id, lesson_id, lesson_type)\n\t\t\t\t) {$charset_collate};",
                // ---------------------------------------------------------------
                // ENROLLMENTS & PROGRESS
                // ---------------------------------------------------------------
                "CREATE TABLE {$wpdb->prefix}learnkit_enrollments (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tbatch_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tstatus varchar(20) NOT NULL DEFAULT 'active',\n\t\t\t\t\tdelivery_mode varchar(20) NOT NULL DEFAULT 'online',\n\t\t\t\t\tbranch_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tenrolled_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\texpires_at datetime DEFAULT NULL,\n\t\t\t\t\tcompleted_at datetime DEFAULT NULL,\n\t\t\t\t\tsource_order_id bigint(20) UNSIGNED DEFAULT NULL,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tUNIQUE KEY user_course (user_id, course_id),\n\t\t\t\t\tKEY course_id (course_id),\n\t\t\t\t\tKEY batch_id (batch_id),\n\t\t\t\t\tKEY status (status),\n\t\t\t\t\tKEY branch_id (branch_id),\n\t\t\t\t\tKEY source_order_id (source_order_id)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_progress (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tlesson_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\titem_type varchar(20) NOT NULL DEFAULT 'lesson',\n\t\t\t\t\tstatus varchar(20) NOT NULL DEFAULT 'incomplete',\n\t\t\t\t\tvideo_position int(11) NOT NULL DEFAULT 0,\n\t\t\t\t\tcompleted_at datetime DEFAULT NULL,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tUNIQUE KEY user_item_course (user_id, lesson_id, course_id, item_type),\n\t\t\t\t\tKEY user_course (user_id, course_id)\n\t\t\t\t) {$charset_collate};",
                // Waitlist
                "CREATE TABLE {$wpdb->prefix}learnkit_waitlists (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tbatch_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tUNIQUE KEY user_course (user_id, course_id),\n\t\t\t\t\tKEY course_id (course_id)\n\t\t\t\t) {$charset_collate};",
                // ---------------------------------------------------------------
                // QUIZ & ASSESSMENT
                // ---------------------------------------------------------------
                "CREATE TABLE {$wpdb->prefix}learnkit_quizzes (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tlesson_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\ttitle varchar(255) NOT NULL DEFAULT '',\n\t\t\t\t\tdescription longtext DEFAULT NULL,\n\t\t\t\t\ttime_limit int UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tpass_percent float NOT NULL DEFAULT 60,\n\t\t\t\t\tretake_limit int UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tretake_cooldown int UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tshuffle_questions tinyint(1) NOT NULL DEFAULT 0,\n\t\t\t\t\tshuffle_answers tinyint(1) NOT NULL DEFAULT 0,\n\t\t\t\t\tshow_results varchar(30) NOT NULL DEFAULT 'immediately',\n\t\t\t\t\treview_mode tinyint(1) NOT NULL DEFAULT 0,\n\t\t\t\t\thide_number tinyint(1) NOT NULL DEFAULT 0,\n\t\t\t\t\thide_timer tinyint(1) NOT NULL DEFAULT 0,\n\t\t\t\t\tmax_questions int UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tstatus varchar(20) NOT NULL DEFAULT 'draft',\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY course_id (course_id),\n\t\t\t\t\tKEY lesson_id (lesson_id)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_quiz_questions (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tquiz_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tquestion_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tsort_order int NOT NULL DEFAULT 0,\n\t\t\t\t\tpoints float NOT NULL DEFAULT 1,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tUNIQUE KEY quiz_question (quiz_id, question_id),\n\t\t\t\t\tKEY quiz_id (quiz_id)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_question_banks (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tname varchar(255) NOT NULL,\n\t\t\t\t\tdescription text DEFAULT NULL,\n\t\t\t\t\tcreated_by bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_questions (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tquiz_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tbank_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\ttype varchar(30) NOT NULL DEFAULT 'mcq',\n\t\t\t\t\tquestion_text text NOT NULL,\n\t\t\t\t\tchoices longtext DEFAULT NULL,\n\t\t\t\t\tcorrect_answer longtext DEFAULT NULL,\n\t\t\t\t\tpoints decimal(10,2) NOT NULL DEFAULT 1.00,\n\t\t\t\t\thint text DEFAULT NULL,\n\t\t\t\t\texplanation text DEFAULT NULL,\n\t\t\t\t\ttopic_tag varchar(100) DEFAULT NULL,\n\t\t\t\t\tdifficulty varchar(20) NOT NULL DEFAULT 'medium',\n\t\t\t\t\tsort_order int(11) NOT NULL DEFAULT 0,\n\t\t\t\t\tis_required tinyint(1) NOT NULL DEFAULT 0,\n\t\t\t\t\trandomize_choices tinyint(1) NOT NULL DEFAULT 0,\n\t\t\t\t\tdisplay_points tinyint(1) NOT NULL DEFAULT 1,\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY quiz_id (quiz_id),\n\t\t\t\t\tKEY bank_id (bank_id),\n\t\t\t\t\tKEY type (type)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_quiz_attempts (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tquiz_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tattempt_number int(11) NOT NULL DEFAULT 1,\n\t\t\t\t\tstatus varchar(30) NOT NULL DEFAULT 'in_progress',\n\t\t\t\t\tquestion_ids longtext DEFAULT NULL,\n\t\t\t\t\tscore float NOT NULL DEFAULT 0,\n\t\t\t\t\tmax_score float NOT NULL DEFAULT 0,\n\t\t\t\t\tscore_pct float NOT NULL DEFAULT 0,\n\t\t\t\t\ttotal_marks decimal(10,2) NOT NULL DEFAULT 0.00,\n\t\t\t\t\tpass_percentage decimal(5,2) NOT NULL DEFAULT 0.00,\n\t\t\t\t\ttime_spent int(11) NOT NULL DEFAULT 0,\n\t\t\t\t\tstarted_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tsubmitted_at datetime DEFAULT NULL,\n\t\t\t\t\tcompleted_at datetime DEFAULT NULL,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY user_quiz (user_id, quiz_id),\n\t\t\t\t\tKEY quiz_id (quiz_id),\n\t\t\t\t\tKEY course_id (course_id),\n\t\t\t\t\tKEY status (status)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_quiz_answers (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tattempt_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tquestion_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tanswer longtext DEFAULT NULL,\n\t\t\t\t\tis_correct tinyint(1) DEFAULT NULL,\n\t\t\t\t\tpoints_earned float NOT NULL DEFAULT 0,\n\t\t\t\t\tinstructor_notes text DEFAULT NULL,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY attempt_id (attempt_id),\n\t\t\t\t\tKEY question_id (question_id)\n\t\t\t\t) {$charset_collate};",
                // ---------------------------------------------------------------
                // ASSIGNMENTS
                // ---------------------------------------------------------------
                "CREATE TABLE {$wpdb->prefix}learnkit_assignments (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tlesson_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\ttitle varchar(255) NOT NULL,\n\t\t\t\t\tdescription longtext DEFAULT NULL,\n\t\t\t\t\tinstructions longtext DEFAULT NULL,\n\t\t\t\t\tallowed_file_types varchar(255) NOT NULL DEFAULT 'pdf,doc,docx,zip',\n\t\t\t\t\tmax_file_size int(11) NOT NULL DEFAULT 10,\n\t\t\t\t\tmax_files int(11) NOT NULL DEFAULT 5,\n\t\t\t\t\ttotal_points decimal(10,2) NOT NULL DEFAULT 100,\n\t\t\t\t\tpassing_points decimal(10,2) NOT NULL DEFAULT 50,\n\t\t\t\t\tdue_date datetime DEFAULT NULL,\n\t\t\t\t\tallow_late_submission tinyint(1) NOT NULL DEFAULT 1,\n\t\t\t\t\tmax_attempts int(11) NOT NULL DEFAULT 0,\n\t\t\t\t\tplagiarism_check tinyint(1) NOT NULL DEFAULT 0,\n\t\t\t\t\tstatus varchar(20) NOT NULL DEFAULT 'publish',\n\t\t\t\t\tcreated_by bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY course_id (course_id),\n\t\t\t\t\tKEY lesson_id (lesson_id),\n\t\t\t\t\tKEY status (status)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_assignment_submissions (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tassignment_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tfile_urls longtext DEFAULT NULL,\n\t\t\t\t\tnote text DEFAULT NULL,\n\t\t\t\t\tsubmitted_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tgrade decimal(10,2) DEFAULT NULL,\n\t\t\t\t\tfeedback text DEFAULT NULL,\n\t\t\t\t\tstatus varchar(20) NOT NULL DEFAULT 'pending',\n\t\t\t\t\tgraded_by bigint(20) UNSIGNED DEFAULT NULL,\n\t\t\t\t\tgraded_at datetime DEFAULT NULL,\n\t\t\t\t\tattempt_number int(11) NOT NULL DEFAULT 1,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY assignment_id (assignment_id),\n\t\t\t\t\tKEY user_id (user_id),\n\t\t\t\t\tKEY status (status)\n\t\t\t\t) {$charset_collate};",
                // ---------------------------------------------------------------
                // ORDERS & PAYMENTS
                // ---------------------------------------------------------------
                "CREATE TABLE {$wpdb->prefix}learnkit_orders (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\torder_uid varchar(30) NOT NULL,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tbundle_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tcoupon_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tsubtotal decimal(10,2) NOT NULL DEFAULT 0.00,\n\t\t\t\t\tdiscount decimal(10,2) NOT NULL DEFAULT 0.00,\n\t\t\t\t\ttax decimal(10,2) NOT NULL DEFAULT 0.00,\n\t\t\t\t\ttotal decimal(10,2) NOT NULL DEFAULT 0.00,\n\t\t\t\t\tcurrency varchar(5) NOT NULL DEFAULT 'USD',\n\t\t\t\t\tstatus varchar(20) NOT NULL DEFAULT 'pending',\n\t\t\t\t\tgateway varchar(30) NOT NULL DEFAULT '',\n\t\t\t\t\tgateway_txn_id varchar(255) DEFAULT NULL,\n\t\t\t\t\tgateway_response longtext DEFAULT NULL,\n\t\t\t\t\tpayment_proof_url varchar(255) DEFAULT NULL,\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tupdated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tUNIQUE KEY order_uid (order_uid),\n\t\t\t\t\tKEY user_id (user_id),\n\t\t\t\t\tKEY status (status),\n\t\t\t\t\tKEY gateway (gateway)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_order_meta (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\torder_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tmeta_key varchar(255) NOT NULL,\n\t\t\t\t\tmeta_value longtext DEFAULT NULL,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY order_id (order_id),\n\t\t\t\t\tKEY meta_key (meta_key(191))\n\t\t\t\t) {$charset_collate};",
                // ---------------------------------------------------------------
                // PAYMENT VERIFICATIONS (Offline Payment addon)
                // ---------------------------------------------------------------
                "CREATE TABLE {$wpdb->prefix}learnkit_payment_verifications (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\torder_id bigint(20) UNSIGNED DEFAULT NULL,\n\t\t\t\t\torder_uid varchar(50) NOT NULL DEFAULT '',\n\t\t\t\t\tstudent_name varchar(200) NOT NULL DEFAULT '',\n\t\t\t\t\tstudent_email varchar(200) NOT NULL DEFAULT '',\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tfee_amount decimal(10,2) NOT NULL DEFAULT 0.00,\n\t\t\t\t\tbank_name varchar(200) NOT NULL DEFAULT '',\n\t\t\t\t\tpayment_date datetime DEFAULT NULL,\n\t\t\t\t\treceipt_url varchar(500) NOT NULL DEFAULT '',\n\t\t\t\t\treceipt_attachment_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tstatus varchar(20) NOT NULL DEFAULT 'pending',\n\t\t\t\t\tadmin_note text DEFAULT NULL,\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tupdated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY order_id (order_id),\n\t\t\t\t\tKEY order_uid (order_uid),\n\t\t\t\t\tKEY student_email (student_email(191)),\n\t\t\t\t\tKEY course_id (course_id),\n\t\t\t\t\tKEY status (status),\n\t\t\t\t\tKEY bank_name (bank_name(191)),\n\t\t\t\t\tKEY created_at (created_at)\n\t\t\t\t) {$charset_collate};",
                // ---------------------------------------------------------------
                // NOTIFICATIONS
                // ---------------------------------------------------------------
                "CREATE TABLE {$wpdb->prefix}learnkit_notifications (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\ttype varchar(50) NOT NULL,\n\t\t\t\t\ttitle varchar(255) NOT NULL,\n\t\t\t\t\tmessage text DEFAULT NULL,\n\t\t\t\t\taction_url varchar(500) DEFAULT NULL,\n\t\t\t\t\tis_read tinyint(1) NOT NULL DEFAULT 0,\n\t\t\t\t\tread_at datetime DEFAULT NULL,\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY user_id (user_id),\n\t\t\t\t\tKEY is_read (is_read),\n\t\t\t\t\tKEY type (type)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_announcements (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tbatch_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\ttitle varchar(255) NOT NULL,\n\t\t\t\t\tcontent longtext NOT NULL,\n\t\t\t\t\tauthor_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tnotify_dashboard tinyint(1) NOT NULL DEFAULT 1,\n\t\t\t\t\tnotify_email tinyint(1) NOT NULL DEFAULT 0,\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY course_id (course_id),\n\t\t\t\t\tKEY batch_id (batch_id)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_notification_preferences (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tevent varchar(60) NOT NULL,\n\t\t\t\t\tchannel varchar(20) NOT NULL,\n\t\t\t\t\tenabled tinyint(1) NOT NULL DEFAULT 1,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tUNIQUE KEY user_event_channel (user_id, event, channel),\n\t\t\t\t\tKEY user_id (user_id)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_notification_templates (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tevent varchar(60) NOT NULL,\n\t\t\t\t\tchannel varchar(20) NOT NULL DEFAULT 'email',\n\t\t\t\t\tsubject varchar(255) DEFAULT NULL,\n\t\t\t\t\tbody longtext NOT NULL,\n\t\t\t\t\tupdated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tUNIQUE KEY event_channel (event, channel)\n\t\t\t\t) {$charset_collate};",
                // ---------------------------------------------------------------
                // REVIEWS
                // ---------------------------------------------------------------
                "CREATE TABLE {$wpdb->prefix}learnkit_reviews (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\trating tinyint(1) NOT NULL DEFAULT 5,\n\t\t\t\t\ttitle varchar(255) NOT NULL DEFAULT '',\n\t\t\t\t\treview text DEFAULT NULL,\n\t\t\t\t\tstatus varchar(20) NOT NULL DEFAULT 'pending',\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tUNIQUE KEY user_course (user_id, course_id),\n\t\t\t\t\tKEY course_id (course_id),\n\t\t\t\t\tKEY status (status)\n\t\t\t\t) {$charset_collate};",
                // ---------------------------------------------------------------
                // STUDENT TOOLS
                // ---------------------------------------------------------------
                "CREATE TABLE {$wpdb->prefix}learnkit_notes (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tlesson_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tnote longtext NOT NULL,\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tupdated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY user_id (user_id),\n\t\t\t\t\tKEY lesson_id (lesson_id)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_lesson_questions (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tparent_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tlesson_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tcontent longtext NOT NULL,\n\t\t\t\t\tis_instructor tinyint(1) NOT NULL DEFAULT 0,\n\t\t\t\t\tstatus varchar(20) NOT NULL DEFAULT 'open',\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tupdated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tKEY parent_id (parent_id),\n\t\t\t\t\tKEY course_id (course_id),\n\t\t\t\t\tKEY lesson_id (lesson_id),\n\t\t\t\t\tKEY user_id (user_id),\n\t\t\t\t\tKEY status (status)\n\t\t\t\t) {$charset_collate};",
                "CREATE TABLE {$wpdb->prefix}learnkit_bookmarks (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tlesson_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tcreated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tUNIQUE KEY user_lesson (user_id, lesson_id)\n\t\t\t\t) {$charset_collate};",
                // ---------------------------------------------------------------
                // INSTRUCTOR REVENUE SPLIT
                // ---------------------------------------------------------------
                "CREATE TABLE {$wpdb->prefix}learnkit_course_instructors (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tcourse_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\trole varchar(30) NOT NULL DEFAULT 'instructor',\n\t\t\t\t\trevenue_share decimal(5,2) NOT NULL DEFAULT 0.00,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tUNIQUE KEY course_user (course_id, user_id),\n\t\t\t\t\tKEY user_id (user_id)\n\t\t\t\t) {$charset_collate};",
                // ---------------------------------------------------------------
                // MEMBERSHIP SUBSCRIPTIONS
                // ---------------------------------------------------------------
                "CREATE TABLE {$wpdb->prefix}learnkit_membership_subscriptions (\n\t\t\t\t\tid bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,\n\t\t\t\t\tuser_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\tplan_id bigint(20) UNSIGNED NOT NULL,\n\t\t\t\t\torder_id bigint(20) UNSIGNED NOT NULL DEFAULT 0,\n\t\t\t\t\tstatus varchar(20) NOT NULL DEFAULT 'active',\n\t\t\t\t\tstarted_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,\n\t\t\t\t\texpires_at datetime DEFAULT NULL,\n\t\t\t\t\tupdated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n\t\t\t\t\tPRIMARY KEY  (id),\n\t\t\t\t\tUNIQUE KEY user_plan (user_id, plan_id),\n\t\t\t\t\tKEY status (status),\n\t\t\t\t\tKEY expires_at (expires_at)\n\t\t\t\t) {$charset_collate};",
            ];
        }
        return $schemas;
    }

    /**
     * Set default plugin options on first activation.
     */
    private static function set_default_options() {
        $defaults = [
            'learnkit_version'            => LEARNKIT_VERSION,
            'learnkit_currency'           => 'USD',
            'learnkit_currency_symbol'    => '$',
            'learnkit_currency_position'  => 'before',
            'learnkit_load_font'          => 0,
            'learnkit_custom_login'       => 1,
            'learnkit_courses_page_id'    => 0,
            'learnkit_dashboard_page_id'  => 0,
            'learnkit_checkout_page_id'   => 0,
            'learnkit_enrollment_mode'    => 'open',
            'learnkit_email_from_name'    => get_bloginfo( 'name' ),
            'learnkit_email_from_address' => get_bloginfo( 'admin_email' ),
            'learnkit_ecommerce_engine'   => 'native',
        ];
        foreach ( $defaults as $key => $value ) {
            if ( false === get_option( $key ) ) {
                add_option( $key, $value );
            }
        }
    }

}
