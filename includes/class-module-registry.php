<?php

/**
 * Module Registry — central definition of all LearnKit modules/add-ons.
 * Handles enable/disable state stored in wp_options.
 *
 * @package LearnKit\Core
 */
namespace LearnKit\Core;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class ModuleRegistry {
    const OPTION_KEY = 'learnkit_active_modules';

    /**
     * Memoized structure (all()), labels (labels()) and category labels
     * (categories()). Kept apart: the structure is read while the plugin boots,
     * before `init`, so it holds no translated text; the two label layers are
     * built on their first read after `init`.
     *
     * @var array[]|null
     */
    private static $structure = null;

    /** @var array<string,array{name:string,desc:string}>|null */
    private static $labels = null;

    /** @var array<string,string>|null */
    private static $categories = null;

    /**
     * Master list of every module in this build: the structure only (no
     * translated text, safe to read before `init`). Names and descriptions
     * come from labels(); all_labeled() returns both merged.
     *
     * Keys:
     *  id          – unique slug
     *  category    – tab it appears under
     *  icon        – SVG path data or emoji fallback
     *  icon_color  – hex colour for icon bg
     *  is_core     – true = always on, cannot be toggled
     *  pro         – true = show Pro badge
     *  new         – true = show New badge
     *  phase       – build phase number
     *  class       – main class the module's own code provides (absent for
     *                modules embedded in core classes); see is_available()
     *  file        – for a module without a class: a file only that module
     *                ships; is_available() requires it to exist
     *  hidden      – true = never listed on the Add-ons page
     *
     * @return array[]
     */
    public static function all() {
        if ( null !== self::$structure ) {
            return self::$structure;
        }
        $modules = [
            // ================================================================
            // COURSE FEATURES
            // ================================================================
            [
                'id'         => 'course-preview',
                'category'   => 'course-features',
                'icon'       => 'preview',
                'icon_color' => '#f0fdfa',
                'icon_fg'    => '#14b8a6',
                'is_core'    => true,
                'pro'        => false,
                'new'        => false,
                'phase'      => 1,
            ],
            [
                'id'         => 'quizzes',
                'category'   => 'course-features',
                'icon'       => 'quiz',
                'icon_color' => '#fdf2f8',
                'icon_fg'    => '#ec4899',
                'is_core'    => true,
                'pro'        => false,
                'new'        => false,
                'phase'      => 4,
            ],
            [
                'id'         => 'assignments',
                'category'   => 'course-features',
                'icon'       => 'assignment',
                'icon_color' => '#fff7ed',
                'icon_fg'    => '#f97316',
                'is_core'    => false,
                'pro'        => false,
                'new'        => false,
                'phase'      => 5,
            ],
            [
                'id'         => 'email-notifications',
                'category'   => 'course-features',
                'icon'       => 'notification',
                'icon_color' => '#eff6ff',
                'icon_fg'    => '#3b82f6',
                'is_core'    => true,
                'pro'        => false,
                'new'        => false,
                'phase'      => 13,
            ],
            // ================================================================
            // E-COMMERCE
            // ================================================================
            [
                'id'         => 'offline-payment',
                'category'   => 'ecommerce',
                'icon'       => 'offline',
                'icon_color' => '#fff7ed',
                'icon_fg'    => '#f97316',
                'is_core'    => false,
                'pro'        => false,
                'new'        => false,
                'phase'      => 9,
            ],
            [
                'id'         => 'payment-verification',
                'category'   => 'ecommerce',
                'icon'       => 'verify',
                'icon_color' => '#f0fdf4',
                'icon_fg'    => '#22c55e',
                'is_core'    => false,
                'pro'        => false,
                'new'        => true,
                'phase'      => 9,
            ],
            // ================================================================
            // USER MANAGEMENT
            // ================================================================
            [
                'id'         => 'manual-enrollment',
                'category'   => 'user-management',
                'icon'       => 'manual',
                'icon_color' => '#f0fdf4',
                'icon_fg'    => '#22c55e',
                'is_core'    => true,
                'pro'        => false,
                'new'        => false,
                'phase'      => 2,
            ],
            // ================================================================
            // PAGE BUILDERS
            // ================================================================
            [
                'id'         => 'gutenberg',
                'category'   => 'page-builders',
                'icon'       => 'gutenberg',
                'icon_color' => '#eff6ff',
                'icon_fg'    => '#3b82f6',
                'is_core'    => false,
                'pro'        => false,
                'new'        => false,
                'phase'      => 21,
            ],
            // ================================================================
            // OTHER
            // ================================================================
            [
                'id'         => 'theme-customizer',
                'category'   => 'other',
                'icon'       => 'theme',
                'icon_color' => '#fef9c3',
                'icon_fg'    => '#ca8a04',
                'is_core'    => false,
                'pro'        => false,
                'new'        => false,
                'phase'      => 20,
            ],
        ];
        // Paid modules: premium edition only.
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        self::$structure = $modules;
        return $modules;
    }

    /**
     * Get modules indexed by id (structure only, see all()).
     *
     * @return array
     */
    public static function indexed() {
        return array_column( self::all(), null, 'id' );
    }

    /**
     * Display name and description of every module: id => [ name, desc ].
     *
     * Translated, so only built once `init` has run (WordPress loads the
     * learnkit translations then); the result is memoized. Read earlier, it
     * returns placeholders made from the module ids instead, without
     * translating anything and without memoizing them.
     *
     * @return array<string,array{name:string,desc:string}>
     */
    public static function labels() {
        if ( null !== self::$labels ) {
            return self::$labels;
        }
        if ( !did_action( 'init' ) ) {
            $labels = [];
            foreach ( self::all() as $module ) {
                $labels[$module['id']] = [
                    'name' => self::untranslated_label( $module['id'] ),
                    'desc' => '',
                ];
            }
            return $labels;
        }
        $labels = [
            'course-preview'       => [
                'name' => __( 'Course Preview', 'learnkit' ),
                'desc' => __( 'Allow students to preview course curriculum, description and instructor profile before enrollment.', 'learnkit' ),
            ],
            'quizzes'              => [
                'name' => __( 'Quizzes', 'learnkit' ),
                'desc' => __( 'Create interactive Quizzes for the courses to test and improve students\' knowledge.', 'learnkit' ),
            ],
            'assignments'          => [
                'name' => __( 'Assignments', 'learnkit' ),
                'desc' => __( 'Add assignments for students to complete and submit their work from the assignments.', 'learnkit' ),
            ],
            'email-notifications'  => [
                'name' => __( 'Notifications', 'learnkit' ),
                'desc' => __( 'Send email course notifications to the students, instructors and admins.', 'learnkit' ),
            ],
            'offline-payment'      => [
                'name' => __( 'Offline Payment', 'learnkit' ),
                'desc' => __( 'Accept bank transfer and manual payments with proof upload and admin approval.', 'learnkit' ),
            ],
            'payment-verification' => [
                'name' => __( 'Payment Verification', 'learnkit' ),
                'desc' => __( 'Let students submit offline payment receipts via a public form. Admin reviews and approves to trigger enrollment.', 'learnkit' ),
            ],
            'manual-enrollment'    => [
                'name' => __( 'Manual Enrollment', 'learnkit' ),
                'desc' => __( 'Manually enroll students in a course or unenroll existing students.', 'learnkit' ),
            ],
            'gutenberg'            => [
                'name' => __( 'Gutenberg Blocks', 'learnkit' ),
                'desc' => __( 'Build course pages using native Gutenberg blocks and block patterns.', 'learnkit' ),
            ],
            'theme-customizer'     => [
                'name' => __( 'Theme & Color Customizer', 'learnkit' ),
                'desc' => __( 'WP Customizer integration with color palette, Google Fonts and dark mode.', 'learnkit' ),
            ],
        ];
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        self::$labels = $labels;
        return $labels;
    }

    /**
     * Display name of one module (its id when unknown).
     *
     * @param string $id Module id.
     * @return string
     */
    public static function label( $id ) {
        return self::labels()[$id]['name'] ?? (string) $id;
    }

    /**
     * The module list with names and descriptions merged in, for screens that
     * show modules (Add-ons page, setup wizard). Same order as all().
     *
     * @return array[]
     */
    public static function all_labeled() {
        $labels = self::labels();
        $out = [];
        foreach ( self::all() as $module ) {
            $out[] = $module + ($labels[$module['id']] ?? [
                'name' => self::untranslated_label( $module['id'] ),
                'desc' => '',
            ]);
        }
        return $out;
    }

    /**
     * Placeholder label made from a slug ("course-preview" → "Course Preview"),
     * used only when labels are read before `init`.
     *
     * @param string $slug Module or category slug.
     * @return string
     */
    private static function untranslated_label( $slug ) {
        return ucwords( str_replace( '-', ' ', (string) $slug ) );
    }

    /**
     * Get all unique categories with labels.
     *
     * Translated, so only built (and memoized) once `init` has run; read
     * earlier it returns placeholders made from the slugs, not memoized.
     *
     * @return array  slug => label
     */
    public static function categories() {
        if ( null !== self::$categories ) {
            return self::$categories;
        }
        $slugs = [
            'all',
            'course-features',
            'ecommerce',
            'user-management',
            'memberships',
            'tools',
            'email-marketing',
            'page-builders',
            'virtual-classroom',
            'institute',
            'social-engagement',
            'security',
            'ai-automation',
            'booking',
            'translator',
            'other'
        ];
        if ( !did_action( 'init' ) ) {
            return array_combine( $slugs, array_map( [self::class, 'untranslated_label'], $slugs ) );
        }
        self::$categories = [
            'all'               => __( 'All', 'learnkit' ),
            'course-features'   => __( 'Course Features', 'learnkit' ),
            'ecommerce'         => __( 'E-Commerce', 'learnkit' ),
            'user-management'   => __( 'User Management', 'learnkit' ),
            'memberships'       => __( 'Memberships', 'learnkit' ),
            'tools'             => __( 'Tools', 'learnkit' ),
            'email-marketing'   => __( 'Email & Notifications', 'learnkit' ),
            'page-builders'     => __( 'Page Builders', 'learnkit' ),
            'virtual-classroom' => __( 'Virtual Classroom', 'learnkit' ),
            'institute'         => __( 'Physical Institute', 'learnkit' ),
            'social-engagement' => __( 'Social Engagement', 'learnkit' ),
            'security'          => __( 'Security', 'learnkit' ),
            'ai-automation'     => __( 'AI & Automation', 'learnkit' ),
            'booking'           => __( 'Booking', 'learnkit' ),
            'translator'        => __( 'Translator', 'learnkit' ),
            'other'             => __( 'Other', 'learnkit' ),
        ];
        return self::$categories;
    }

    /**
     * Map of modules that require a third-party WordPress plugin to be active.
     *
     * @return array  module_id => [ 'file' => 'plugin/plugin.php', 'name' => 'Plugin Name' ]
     */
    public static function get_plugin_deps() : array {
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        return [];
    }

    /**
     * Map of modules that have a dedicated settings section inside LearnKit.
     *
     * @return array  module_id => url
     */
    public static function get_settings_urls() : array {
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        return [
            'quizzes'              => self::settings_url( 'quizzes' ),
            'assignments'          => self::settings_url( 'assignments' ),
            'course-preview'       => self::settings_url( 'course' ),
            'email-notifications'  => self::settings_url( 'notifications' ),
            'offline-payment'      => self::settings_url( 'payments' ),
            'payment-verification' => self::settings_url( 'payments' ),
            'theme-customizer'     => self::settings_url( 'appearance' ),
        ];
    }

    /**
     * Settings screen URL for a module's settings area. Areas without their own
     * section open the settings landing page; the others link to their section
     * (with the settings screen nonce, see \LearnKit\Admin\Screens).
     *
     * @param string $area Settings area (e.g. 'payments', 'course').
     * @return string Unescaped URL.
     */
    public static function settings_url( string $area ) : string {
        $sections = [
            'payments'      => [
                'section' => 'payments',
            ],
            'course'        => [
                'section' => 'pages',
                'sub'     => 'course',
            ],
            'notifications' => [
                'section' => 'email',
            ],
            'woocommerce'   => [
                'section' => 'payments',
                'sub'     => 'woocommerce',
            ],
            'whatsapp'      => [
                'section' => 'advanced',
                'sub'     => 'notification',
            ],
            'appearance'    => [
                'section' => 'brand',
            ],
            'currency'      => [
                'section' => 'currency',
            ],
        ];
        return \LearnKit\Admin\Screens::url( 'learnkit-settings', $sections[$area] ?? [] );
    }

    /**
     * Map of module ID → management page URL (used by the Tools hub and addon cards).
     * Only modules that have a dedicated management page are listed.
     *
     * @return array<string,string>
     */
    public static function get_manage_urls() : array {
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        $base = admin_url( 'admin.php?page=' );
        return [
            'assignments'          => $base . 'learnkit-assignments',
            'offline-payment'      => $base . 'learnkit-offline-payments',
            'payment-verification' => $base . 'learnkit-payment-confirmations',
        ];
    }

    /**
     * Get list of currently active module IDs.
     *
     * @return array
     */
    public static function get_active() {
        $active = get_option( self::OPTION_KEY, [] );
        if ( !is_array( $active ) ) {
            $active = [];
        }
        // Core modules are always active.
        foreach ( self::all() as $module ) {
            if ( !empty( $module['is_core'] ) ) {
                $active[] = $module['id'];
            }
        }
        return array_unique( $active );
    }

    /**
     * Check if a module is active: switched on by the admin (or core) and
     * allowed to run (see can_enable()).
     *
     * @param string $id
     * @return bool
     */
    public static function is_active( $id ) {
        return in_array( $id, self::get_active(), true ) && self::can_enable( $id );
    }

    /**
     * Whether a module is part of this build and its own code is present: the
     * main class must load, or the 'file' must exist. Returns false instead of
     * letting the loader fatal on `new`.
     *
     * @param string $id
     * @return bool
     */
    public static function is_available( $id ) {
        $module = self::indexed()[$id] ?? null;
        if ( null === $module ) {
            return false;
        }
        if ( !empty( $module['class'] ) ) {
            return class_exists( $module['class'] );
        }
        if ( !empty( $module['file'] ) ) {
            return file_exists( $module['file'] );
        }
        return true;
    }

    /**
     * Whether a module's toggle is on, read straight from the stored option.
     * For self-contained add-ons whose constructor runs inside all() and so
     * cannot call is_active().
     *
     * @param string $id
     * @return bool
     */
    public static function is_toggled( $id ) {
        $active = get_option( self::OPTION_KEY, [] );
        return is_array( $active ) && in_array( $id, $active, true );
    }

    /**
     * Whether a module may be switched on: it is part of this build and its
     * code is present.
     *
     * @param string $id
     * @return bool
     */
    public static function can_enable( $id ) {
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        return self::is_available( $id );
    }

    /**
     * Whether a module should appear in the public add-ons list.
     *
     * Child modules (those with a `parent` declared in the registry) are
     * hidden until their parent module is active. The parent's card is the
     * single entry point — once it's on, the child surfaces and can be
     * toggled; once it's off, the child auto-disables and disappears.
     *
     * @param array $module Registry row.
     * @return bool
     */
    public static function visible_in_list( array $module ) : bool {
        // Hidden entries never appear in the Add-ons list (redundant duplicates
        // of already-implemented integrations, or undefined-scope stubs). They
        // remain in the registry so is_active()/toggling history stay intact.
        if ( !empty( $module['hidden'] ) ) {
            return false;
        }
        if ( empty( $module['parent'] ) ) {
            return true;
        }
        return self::is_active( $module['parent'] );
    }

    /**
     * Enable a module.
     *
     * @param string $id
     * @return bool
     */
    public static function enable( $id ) {
        // Refuse a module this build cannot switch on.
        if ( !self::can_enable( $id ) ) {
            return false;
        }
        // Refuse if any required dependency module is not active.
        if ( self::get_missing_dependencies( $id ) ) {
            return false;
        }
        $active = get_option( self::OPTION_KEY, [] );
        if ( !is_array( $active ) ) {
            $active = [];
        }
        if ( !in_array( $id, $active, true ) ) {
            $active[] = $id;
            update_option( self::OPTION_KEY, $active );
        }
        return true;
    }

    /**
     * Return list of dependency module IDs that are required by $id but not currently active.
     *
     * @param string $id
     * @return string[]
     */
    public static function get_missing_dependencies( $id ) {
        $needed = self::get_module_dependencies( $id );
        if ( !$needed ) {
            return [];
        }
        $active = get_option( self::OPTION_KEY, [] );
        if ( !is_array( $active ) ) {
            $active = [];
        }
        // Core modules count as always active.
        foreach ( self::all() as $m ) {
            if ( !empty( $m['is_core'] ) ) {
                $active[] = $m['id'];
            }
        }
        return array_values( array_diff( $needed, $active ) );
    }

    /**
     * Disable a module.
     *
     * Also disables any modules that depend on this one (reverse cascade),
     * so an enabled dependent never points at a disabled dependency.
     *
     * @param string $id
     * @return bool
     */
    public static function disable( $id ) {
        $indexed = self::indexed();
        // Cannot disable core modules.
        if ( isset( $indexed[$id] ) && !empty( $indexed[$id]['is_core'] ) ) {
            return false;
        }
        $active = get_option( self::OPTION_KEY, [] );
        if ( !is_array( $active ) ) {
            return true;
        }
        $to_disable = array_merge( [$id], self::get_dependents( $id ) );
        $active = array_values( array_filter( $active, fn( $m ) => !in_array( $m, $to_disable, true ) ) );
        update_option( self::OPTION_KEY, $active );
        // Turn off any payment gateway toggles tied to a disabled module.
        if ( in_array( 'offline-payment', $to_disable, true ) ) {
            update_option( 'learnkit_gateway_offline_enabled', 0 );
        }
        return true;
    }

    /**
     * Map: module → modules it depends on (auto-enabled when this one turns on).
     *
     * @return array<string, string[]>
     */
    public static function get_module_dependency_map() {
        $map = [
            'payment-verification' => ['offline-payment'],
        ];
        if ( function_exists( 'learnkit_fs' ) ) {
        }
        return $map;
    }

    /**
     * Modules that $id depends on (transitively).
     */
    public static function get_module_dependencies( $id ) {
        $map = self::get_module_dependency_map();
        $out = [];
        $stack = $map[$id] ?? [];
        while ( $stack ) {
            $cur = array_shift( $stack );
            if ( in_array( $cur, $out, true ) ) {
                continue;
            }
            $out[] = $cur;
            foreach ( $map[$cur] ?? [] as $dep ) {
                $stack[] = $dep;
            }
        }
        return $out;
    }

    /**
     * Modules that depend on $id (transitively) — reverse graph.
     */
    public static function get_dependents( $id ) {
        $map = self::get_module_dependency_map();
        $out = [];
        do {
            $added = false;
            foreach ( $map as $mod => $deps ) {
                if ( in_array( $mod, $out, true ) ) {
                    continue;
                }
                if ( in_array( $id, $deps, true ) || array_intersect( $deps, $out ) ) {
                    $out[] = $mod;
                    $added = true;
                }
            }
        } while ( $added );
        return $out;
    }

}
