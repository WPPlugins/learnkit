<?php

/**
 * Global helper functions for LearnKit.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Write a diagnostic message to the PHP error log, only when the site owner has
 * turned on debug logging (WP_DEBUG and WP_DEBUG_LOG). Nothing is logged otherwise.
 *
 * @param string $message Message (no personal data).
 */
function learnkit_debug_log(  $message  ) {
    if ( !defined( 'WP_DEBUG' ) || !WP_DEBUG || !defined( 'WP_DEBUG_LOG' ) || !WP_DEBUG_LOG ) {
        return;
    }
    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
    error_log( (string) $message );
}

// -----------------------------------------------------------------------
// COURSE LISTING / CARD TEMPLATE REGISTRY
// -----------------------------------------------------------------------
/**
 * Registered course archive templates.
 *
 * Each entry defines a listing file and a card file relative to
 * public/partials/courses/. Additional templates can be added via the
 * `learnkit_course_templates` filter without touching core code.
 *
 * @return array<string,array{label:string,listing:string,card:string}>
 */
function learnkit_course_templates() {
    $defaults = [
        'default'           => [
            'label'   => __( 'Default', 'learnkit' ),
            'listing' => 'course-listing.php',
            'card'    => 'course-card.php',
        ],
        'learnkit-course-1' => [
            'label'   => __( 'LearnKit Course 1', 'learnkit' ),
            'listing' => 'course-listing-1.php',
            'card'    => 'course-card-1.php',
        ],
    ];
    return apply_filters( 'learnkit_course_templates', $defaults );
}

/**
 * Resolve the active course template slug.
 *
 * Priority: explicit $override > option `learnkit_course_template` > 'learnkit-course-1'.
 * Falls back to 'default' if the slug is not registered.
 *
 * @param string $override
 * @return string
 */
function learnkit_resolve_course_template(  $override = ''  ) {
    $templates = learnkit_course_templates();
    $slug = ( $override ?: learnkit_get_option( 'learnkit_course_template', 'learnkit-course-1' ) );
    if ( !isset( $templates[$slug] ) ) {
        $slug = ( isset( $templates['default'] ) ? 'default' : array_key_first( $templates ) );
    }
    return $slug;
}

/**
 * Resolve the absolute path to a course template partial.
 * Allows themes to override via: theme/learnkit/courses/{file}
 *
 * @param string $file  Filename inside public/partials/courses/
 * @return string|''
 */
function learnkit_locate_course_partial(  $file  ) {
    $theme_path = get_stylesheet_directory() . '/learnkit/courses/' . $file;
    $plugin_path = LEARNKIT_PLUGIN_DIR . 'public/partials/courses/' . $file;
    if ( file_exists( $theme_path ) ) {
        return $theme_path;
    }
    if ( file_exists( $plugin_path ) ) {
        return $plugin_path;
    }
    return '';
}

// -----------------------------------------------------------------------
// OPTIONS
// -----------------------------------------------------------------------
/**
 * Get a LearnKit option with an optional default.
 *
 * @param string $key
 * @param mixed  $default
 * @return mixed
 */
function learnkit_get_option(  $key, $default = false  ) {
    return get_option( $key, $default );
}

/**
 * Update a LearnKit option.
 *
 * @param string $key
 * @param mixed  $value
 * @return bool
 */
function learnkit_update_option(  $key, $value  ) {
    return update_option( $key, $value );
}

// -----------------------------------------------------------------------
// CURRENCY
// -----------------------------------------------------------------------
/**
 * Get the configured currency code (e.g. 'USD').
 *
 * @return string
 */
function learnkit_get_currency() {
    return learnkit_get_option( 'learnkit_currency', 'USD' );
}

/**
 * Raw lookup of a currency symbol by ISO code (no Multi Currency override).
 */
function learnkit_get_currency_symbol_raw(  $currency = null  ) {
    $symbols = [
        'USD' => '$',
        'EUR' => '€',
        'GBP' => '£',
        'INR' => '₹',
        'AUD' => 'A$',
        'CAD' => 'C$',
        'SGD' => 'S$',
        'AED' => 'د.إ',
        'PKR' => '₨',
        'BDT' => '৳',
        'NGN' => '₦',
        'ZAR' => 'R',
        'BRL' => 'R$',
        'MXN' => 'MX$',
        'JPY' => '¥',
        'CNY' => '¥',
        'SAR' => 'ر.س',
        'TRY' => '₺',
        'EGP' => 'E£',
        'ILS' => '₪',
    ];
    if ( null === $currency ) {
        $currency = learnkit_get_currency();
    }
    return $symbols[strtoupper( $currency )] ?? $currency;
}

/**
 * Get the configured currency symbol — honors the visitor's selected currency
 * when the Multi Currency addon is active.
 *
 * @return string
 */
function learnkit_get_currency_symbol() {
    return learnkit_get_currency_symbol_raw();
}

/**
 * Normalize a currency position value to 'before' or 'after'.
 *
 * @param string $value Stored or submitted value ('before', 'after', 'left', 'right').
 * @return string
 */
function learnkit_currency_position_value(  $value  ) {
    $value = sanitize_key( (string) $value );
    if ( 'right' === $value || 'after' === $value ) {
        return 'after';
    }
    return 'before';
    // 'left', 'before', empty or unknown.
}

/**
 * Currency symbol position for the primary currency: 'before' or 'after'.
 *
 * Earlier setup wizard versions stored 'left' / 'right'; those are read as
 * 'before' / 'after'.
 *
 * @return string
 */
function learnkit_get_currency_position() {
    return learnkit_currency_position_value( learnkit_get_option( 'learnkit_currency_position', 'before' ) );
}

/**
 * Format a price amount.
 *
 * When Multi Currency is active and the visitor has selected a non-primary
 * currency, the amount is converted via the configured exchange rate and
 * formatted with that currency's separators / decimals.
 *
 * @param float       $amount   Amount in the primary currency.
 * @param string|null $currency Force a specific ISO code (skips override).
 * @return string
 */
function learnkit_format_price(  $amount, $currency = null  ) {
    if ( null === $currency ) {
        $currency = learnkit_get_currency();
    }
    $symbol = learnkit_get_currency_symbol_raw( $currency );
    $position = learnkit_get_currency_position();
    $decimals = 2;
    $formatted = number_format( (float) $amount, $decimals );
    return ( 'before' === $position ? $symbol . $formatted : $formatted . $symbol );
}

// -----------------------------------------------------------------------
// USER / ROLE CHECKS
// -----------------------------------------------------------------------
/**
 * Check if the current user has a specific LearnKit role.
 *
 * @param string $role  Role slug e.g. 'learnkit_instructor'.
 * @return bool
 */
function learnkit_current_user_is(  $role  ) {
    $user = wp_get_current_user();
    return in_array( $role, (array) $user->roles, true );
}

/**
 * Check if current user has a given LearnKit capability.
 *
 * @param string $cap
 * @return bool
 */
function learnkit_current_user_can(  $cap  ) {
    return current_user_can( $cap );
}

/**
 * Get the current logged-in user ID.
 *
 * @return int
 */
function learnkit_get_current_user_id() {
    return get_current_user_id();
}

// -----------------------------------------------------------------------
// ENROLLMENT
// -----------------------------------------------------------------------
/**
 * Check if a user is enrolled in a course.
 *
 * @param int $user_id
 * @param int $course_id
 * @return bool
 */
/**
 * Resolve a user's best-known phone/mobile number.
 *
 * Single source of truth shared by the Students list, the student profile, and
 * notification channels. Priority: the registration field (learnkit_phone) →
 * (premium: messaging opt-in number) → WooCommerce billing → a bare 'phone' meta. Returns
 * the raw stored value (no E.164 normalization — callers that need that apply
 * it on top), or '' when none is set.
 *
 * @param int $user_id
 * @return string
 */
function learnkit_get_user_phone(  $user_id  ) {
    $user_id = absint( $user_id );
    if ( !$user_id ) {
        return '';
    }
    $phone = '';
    $keys = ['learnkit_phone', 'billing_phone', 'phone'];
    foreach ( $keys as $key ) {
        $val = (string) get_user_meta( $user_id, $key, true );
        if ( '' !== trim( $val ) ) {
            $phone = trim( $val );
            break;
        }
    }
    /** Allow sites to supply the number from elsewhere. */
    return (string) apply_filters( 'learnkit_user_phone', $phone, $user_id );
}

/**
 * Read a meta value stored under a key that replaced an older lk_-prefixed one.
 *
 * Activator::maybe_migrate_legacy_meta_keys() renames the stored rows; until
 * every site has run it (and while a persistent object cache still holds the
 * old rows), the legacy key is read when the new one is absent.
 *
 * @param string $meta_type  'user' or 'post'.
 * @param int    $object_id  User or post ID.
 * @param string $meta_key   Current key.
 * @param string $legacy_key Key used before the learnkit_ prefix.
 * @return mixed Single meta value, or '' when neither key is set.
 */
function learnkit_get_meta_with_legacy(
    $meta_type,
    $object_id,
    $meta_key,
    $legacy_key
) {
    if ( metadata_exists( $meta_type, $object_id, $meta_key ) ) {
        return get_metadata(
            $meta_type,
            $object_id,
            $meta_key,
            true
        );
    }
    return get_metadata(
        $meta_type,
        $object_id,
        $legacy_key,
        true
    );
}

/**
 * Delete a meta value under both its current key and its legacy lk_ key, so a
 * stale legacy row cannot come back through learnkit_get_meta_with_legacy().
 *
 * @param string $meta_type  'user' or 'post'.
 * @param int    $object_id  User or post ID.
 * @param string $meta_key   Current key.
 * @param string $legacy_key Key used before the learnkit_ prefix.
 */
function learnkit_delete_meta_with_legacy(
    $meta_type,
    $object_id,
    $meta_key,
    $legacy_key
) {
    delete_metadata( $meta_type, $object_id, $meta_key );
    delete_metadata( $meta_type, $object_id, $legacy_key );
}

function learnkit_is_enrolled(  $user_id, $course_id  ) {
    global $wpdb;
    // 'completed' grants content access too — a student who finished a course
    // must still be able to review its lessons/quizzes (BUG-5). Only the
    // access-revoked states (cancelled/expired/suspended) count as not-enrolled.
    // NOTE: distinct from the strict Enrollment::is_enrolled() method, which
    // stays active-only for enrollment-state logic (waitlist, batch capacity).
    $row = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d AND course_id = %d AND status IN ( 'active', 'completed' ) LIMIT 1", $user_id, $course_id ) );
    return !empty( $row );
}

/**
 * Get enrollment record for a user + course.
 *
 * @param int $user_id
 * @param int $course_id
 * @return object|null
 */
function learnkit_get_enrollment(  $user_id, $course_id  ) {
    global $wpdb;
    return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d AND course_id = %d LIMIT 1", $user_id, $course_id ) );
}

// -----------------------------------------------------------------------
// COURSES
// -----------------------------------------------------------------------
/**
 * Get a course post with its meta.
 *
 * @param int $course_id
 * @return WP_Post|null
 */
function learnkit_get_course(  $course_id  ) {
    $post = get_post( $course_id );
    if ( !$post || 'learnkit_course' !== $post->post_type ) {
        return null;
    }
    return $post;
}

/**
 * Get a course meta value.
 *
 * @param int    $course_id
 * @param string $key
 * @param mixed  $default
 * @return mixed
 */
function learnkit_get_course_meta(  $course_id, $key, $default = ''  ) {
    $value = get_post_meta( $course_id, '_learnkit_' . $key, true );
    return ( '' !== $value ? $value : $default );
}

/**
 * Get the price of a course.
 *
 * @param int $course_id
 * @return float
 */
function learnkit_get_course_price(  $course_id  ) {
    return (float) learnkit_get_course_meta( $course_id, 'price', 0 );
}

/**
 * Check if a course is free.
 *
 * @param int $course_id
 * @return bool
 */
function learnkit_is_course_free(  $course_id  ) {
    return learnkit_get_course_price( $course_id ) <= 0;
}

// -----------------------------------------------------------------------
// PAGINATION / MISC
// -----------------------------------------------------------------------
/**
 * Check if the current page is an LearnKit-related page.
 *
 * @return bool
 */
function learnkit_is_lms_page() {
    $lms_page_ids = [(int) learnkit_get_option( 'learnkit_courses_page_id' ), (int) learnkit_get_option( 'learnkit_dashboard_page_id' ), (int) learnkit_get_option( 'learnkit_checkout_page_id' )];
    // is_page(), not get_queried_object_id(): on a category, tag or author archive the queried
    // object ID is a term or user ID, which can equal one of these page IDs.
    $lms_page_ids = array_filter( $lms_page_ids );
    return is_singular( 'learnkit_course' ) || is_singular( 'learnkit_lesson' ) || $lms_page_ids && is_page( $lms_page_ids );
}

/**
 * Generate a unique ID for orders, certificates, etc.
 *
 * @param string $prefix
 * @return string
 */
function learnkit_generate_uid(  $prefix = 'LK'  ) {
    return strtoupper( $prefix . '-' . gmdate( 'Y' ) . '-' . wp_generate_password( 8, false, false ) );
}

/**
 * Get the URL of the student dashboard page.
 *
 * @return string
 */
function learnkit_dashboard_url() {
    $page_id = (int) learnkit_get_option( 'learnkit_dashboard_page_id' );
    // Fallback matches the registered dashboard slug (auth-pages: 'my-dashboard').
    // The old '/dashboard/' fallback 404s where that page was renamed/trashed.
    return ( $page_id ? get_permalink( $page_id ) : home_url( '/my-dashboard/' ) );
}

/**
 * True when WooCommerce is the active eCommerce engine (plugin active + engine
 * option set). The engine selector can't be 'woocommerce' unless the WC plugin
 * and add-on are both active, so this is the single gate for WC-mode behaviour.
 *
 * @return bool
 */
function learnkit_is_woo_engine() {
    $on = false;
    return $on;
}

/**
 * True when the WooCommerce engine is selected but WooCommerce is inactive —
 * i.e. paid courses can't currently be purchased. Drives the fail-safe
 * "Price unavailable" / disabled CTA in course templates (single + cards).
 *
 * @return bool
 */
function learnkit_wc_engine_unavailable() {
    $unavailable = false;
    return $unavailable;
}

/**
 * Get the URL of the courses listing page.
 *
 * @return string
 */
function learnkit_courses_url() {
    $page_id = (int) learnkit_get_option( 'learnkit_courses_page_id' );
    return ( $page_id ? get_permalink( $page_id ) : get_post_type_archive_link( 'learnkit_course' ) );
}

/**
 * Return the frontend URL for any curriculum item.
 *
 * Lessons are WordPress posts → use get_permalink().
 * Quizzes and Assignments live in custom tables and use LearnKit's own
 * rewrite rules.
 *
 * URL shapes:
 *   /quiz/{id}/                       — legacy (course inferred from $quiz->course_id)
 *   /quiz/{id}/course/{cid}/          — course-scoped (preferred — works for shared quizzes)
 *   /assignment/{id}/                 — legacy
 *   /assignment/{id}/course/{cid}/    — course-scoped
 *
 * On plain permalinks WordPress does not read rewrite rules, so the same routes are built from
 * their query arguments instead (?learnkit_quiz_id=…&learnkit_course_id=…); see learnkit_route_url().
 *
 * The course-scoped form is what callers should use when they know which
 * course context the student is in. Without it, a quiz/assignment that
 * appears in more than one course will silently route to whichever course
 * happens to be stored on the item row — wrong course for everyone else.
 *
 * @param array $item       Curriculum item row with keys: lesson_id, lesson_type.
 * @param int   $course_id  Course context. 0 = build the legacy URL.
 * @return string
 */
function learnkit_item_url(  $item, $course_id = 0  ) {
    $type = $item['lesson_type'] ?? 'text';
    $id = (int) ($item['lesson_id'] ?? 0);
    $course_id = (int) $course_id;
    if ( 'quiz' === $type || 'assignment' === $type ) {
        $path = $type . '/' . $id;
        $args = [
            'learnkit_' . $type . '_id' => $id,
        ];
        if ( $course_id > 0 ) {
            $path .= '/course/' . $course_id;
            $args['learnkit_course_id'] = $course_id;
        }
        return learnkit_route_url( $path, $args );
    }
    return (string) (( get_permalink( $id ) ?: '#' ));
}

/**
 * Kind of a curriculum item: 'quiz', 'assignment' or 'lesson' (every other lesson_type is a lesson post).
 *
 * Lessons are posts and quizzes and assignments are rows of their own tables, so the same number can
 * name three different items: an item is identified by its number AND its kind, never by the number alone.
 *
 * @param string $lesson_type Curriculum lesson_type (text, video, …, quiz, assignment) or a kind.
 * @return string
 */
function learnkit_item_kind(  $lesson_type  ) : string {
    return ( in_array( $lesson_type, ['quiz', 'assignment'], true ) ? (string) $lesson_type : 'lesson' );
}

/**
 * Identity of a curriculum item within a course: "{kind}:{id}", e.g. "quiz:7", "lesson:7".
 *
 * @param string $lesson_type Curriculum lesson_type or kind.
 * @param int    $id          Lesson post ID, quiz ID or assignment ID.
 * @return string
 */
function learnkit_item_key(  $lesson_type, $id  ) : string {
    return learnkit_item_kind( $lesson_type ) . ':' . (int) $id;
}

/**
 * Front-end URL of one of LearnKit's own rewrite routes (quiz, assignment, instructor profile, portfolio,
 * affiliate link). With pretty permalinks: home URL + $path + "/". With plain permalinks WordPress does not
 * read rewrite rules, so the URL carries the public query arguments the rule maps to instead.
 * Both forms keep a subdirectory install's path (home_url()).
 *
 * @param string $path       Path below the home URL, without leading or trailing slash (segments already encoded).
 * @param array  $query_args Query arguments the rewrite rule maps $path to.
 * @return string Unescaped URL.
 */
function learnkit_route_url(  string $path, array $query_args  ) : string {
    global $wp_rewrite;
    if ( '' !== (string) get_option( 'permalink_structure' ) ) {
        // "index.php/" when the structure goes through index.php (hosts without URL rewriting), as get_permalink() does.
        $root = ( $wp_rewrite instanceof \WP_Rewrite ? (string) $wp_rewrite->root : '' );
        return trailingslashit( home_url( '/' . $root . trim( $path, '/' ) ) );
    }
    return add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $query_args ) ), home_url( '/' ) );
}

/**
 * True when the current request is the LearnKit student dashboard page.
 */
function learnkit_is_dashboard_page() {
    $page_id = (int) get_option( 'learnkit_dashboard_page_id' );
    return $page_id && is_page( $page_id );
}

/**
 * True when the current request is the LearnKit courses archive/listing page
 * (CPT archive, taxonomy, or admin-assigned "Courses" page).
 */
function learnkit_is_courses_page() {
    if ( is_post_type_archive( 'learnkit_course' ) ) {
        return true;
    }
    if ( is_tax( ['learnkit_course_cat', 'learnkit_course_tag', 'learnkit_difficulty'] ) ) {
        return true;
    }
    $page_id = (int) get_option( 'learnkit_courses_page_id' );
    return $page_id && is_page( $page_id );
}

/**
 * True on any LearnKit frontend page that should be full-width with no sidebar.
 * Excludes learning-mode routes (lesson player, quiz, assignment) because those
 * already render in a full-screen plugin-owned shell.
 */
function learnkit_is_full_width_page() {
    // Learning mode = plugin-owned full-screen shell. Leave untouched.
    if ( is_singular( 'learnkit_lesson' ) ) {
        return false;
    }
    if ( (int) get_query_var( 'learnkit_quiz_id' ) > 0 ) {
        return false;
    }
    if ( (int) get_query_var( 'learnkit_assignment_id' ) > 0 ) {
        return false;
    }
    return learnkit_is_lms_page() || learnkit_is_dashboard_page() || learnkit_is_courses_page() || is_singular( 'learnkit_course' );
}

// -----------------------------------------------------------------------
// TRACKING
// -----------------------------------------------------------------------
/**
 * Whether LearnKit may print tracking scripts or send tracking events (GA4,
 * Meta Pixel) for the current request.
 *
 * False for administrators when "Exclude administrators" is on
 * (Settings → Advanced → Analytics). The `learnkit_tracking_allowed` filter
 * lets a consent plugin block tracking until the visitor agrees.
 *
 * @return bool
 */
function learnkit_is_tracking_allowed() {
    if ( get_option( 'learnkit_analytics_exclude_admins' ) && current_user_can( 'manage_options' ) ) {
        return false;
    }
    /**
     * Filters whether LearnKit outputs GA4 / Meta Pixel tracking for this request.
     * Return false to block it, for example until a consent plugin records consent.
     *
     * @param bool $allowed Default true.
     */
    return (bool) apply_filters( 'learnkit_tracking_allowed', true );
}

// -----------------------------------------------------------------------
// EMAIL
// -----------------------------------------------------------------------
/**
 * wp_mail_content_type callback for LearnKit's own emails: always HTML.
 *
 * @return string
 */
function learnkit_mail_content_type() {
    return 'text/html';
}

/**
 * wp_mail_from callback for LearnKit's own emails (Settings → Email → Mail Address).
 *
 * @param string $email Default From address.
 * @return string
 */
function learnkit_mail_from(  $email  ) {
    $from = get_option( 'learnkit_email_from_address' );
    return ( $from ?: $email );
}

/**
 * wp_mail_from_name callback for LearnKit's own emails (Settings → Email → Name).
 *
 * @param string $name Default From name.
 * @return string
 */
function learnkit_mail_from_name(  $name  ) {
    $from_name = get_option( 'learnkit_email_from_name' );
    return ( $from_name ?: $name );
}

/**
 * Add LearnKit's mail filters for the email(s) about to be sent.
 *
 * Calls nest: the filters stay until the matching outermost
 * learnkit_remove_mail_filters() call, so an email sent from inside another
 * LearnKit send keeps the outer send's filters.
 *
 * @return void
 */
function learnkit_add_mail_filters() {
    $depth = $GLOBALS['learnkit_mail_filter_depth'] ?? 0;
    if ( 0 === $depth ) {
        add_filter( 'wp_mail_content_type', 'learnkit_mail_content_type' );
        add_filter( 'wp_mail_from', 'learnkit_mail_from' );
        add_filter( 'wp_mail_from_name', 'learnkit_mail_from_name' );
    }
    $GLOBALS['learnkit_mail_filter_depth'] = $depth + 1;
}

/**
 * Remove the filters added by learnkit_add_mail_filters() (outermost call only).
 *
 * @return void
 */
function learnkit_remove_mail_filters() {
    $depth = max( 0, ($GLOBALS['learnkit_mail_filter_depth'] ?? 0) - 1 );
    $GLOBALS['learnkit_mail_filter_depth'] = $depth;
    if ( 0 === $depth ) {
        remove_filter( 'wp_mail_content_type', 'learnkit_mail_content_type' );
        remove_filter( 'wp_mail_from', 'learnkit_mail_from' );
        remove_filter( 'wp_mail_from_name', 'learnkit_mail_from_name' );
    }
}

/**
 * Send one of LearnKit's own emails.
 *
 * Applies LearnKit's content type (HTML) and From name/address only to this
 * send; other plugins' and WordPress core emails are not affected.
 *
 * @param string|string[] $to          Recipient(s).
 * @param string          $subject     Subject.
 * @param string          $message     Body.
 * @param string|string[] $headers     Optional headers.
 * @param string|string[] $attachments Optional attachments.
 * @return bool wp_mail()'s result.
 */
function learnkit_send_email(
    $to,
    $subject,
    $message,
    $headers = '',
    $attachments = array()
) {
    learnkit_add_mail_filters();
    try {
        return wp_mail(
            $to,
            $subject,
            $message,
            $headers,
            $attachments
        );
    } finally {
        learnkit_remove_mail_filters();
    }
}

/**
 * Tags and attributes allowed in LearnKit's small inline fragments: price
 * blocks (including WooCommerce price HTML), the enroll call-to-action,
 * badges and pills.
 *
 * @return array Allowed HTML for wp_kses().
 */
function learnkit_allowed_inline_html() {
    $common = array(
        'class'         => true,
        'id'            => true,
        'title'         => true,
        'style'         => true,
        'role'          => true,
        'aria-hidden'   => true,
        'aria-label'    => true,
        'aria-disabled' => true,
    );
    return array(
        'div'    => $common + array(
            'data-regular-html' => true,
        ),
        'span'   => $common,
        'strong' => $common,
        'small'  => $common,
        'del'    => $common,
        'ins'    => $common,
        'bdi'    => $common,
        'code'   => $common,
        'a'      => $common + array(
            'href'   => true,
            'rel'    => true,
            'target' => true,
        ),
    );
}

/**
 * Tags and attributes allowed in SVG icon markup: basic shape elements and
 * presentation attributes only. Use with wp_kses().
 *
 * @return array Allowed HTML for wp_kses().
 */
function learnkit_allowed_svg_html() {
    $shape = array(
        'fill'            => true,
        'stroke'          => true,
        'stroke-width'    => true,
        'stroke-linecap'  => true,
        'stroke-linejoin' => true,
        'opacity'         => true,
        'transform'       => true,
        'class'           => true,
    );
    return array(
        'svg'      => $shape + array(
            'xmlns'       => true,
            'viewbox'     => true,
            'width'       => true,
            'height'      => true,
            'aria-hidden' => true,
            'role'        => true,
            'focusable'   => true,
        ),
        'g'        => $shape,
        'path'     => $shape + array(
            'd' => true,
        ),
        'circle'   => $shape + array(
            'cx' => true,
            'cy' => true,
            'r'  => true,
        ),
        'ellipse'  => $shape + array(
            'cx' => true,
            'cy' => true,
            'rx' => true,
            'ry' => true,
        ),
        'rect'     => $shape + array(
            'x'      => true,
            'y'      => true,
            'width'  => true,
            'height' => true,
            'rx'     => true,
            'ry'     => true,
        ),
        'line'     => $shape + array(
            'x1' => true,
            'y1' => true,
            'x2' => true,
            'y2' => true,
        ),
        'polyline' => $shape + array(
            'points' => true,
        ),
        'polygon'  => $shape + array(
            'points' => true,
        ),
    );
}

/**
 * The current request's HTTP method in upper case ('' when unknown).
 *
 * @return string
 */
function learnkit_request_method() {
    return ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '' );
}

/**
 * First valid IP address found in the given $_SERVER keys.
 *
 * Proxy headers such as HTTP_X_FORWARDED_FOR can hold a comma-separated
 * list; the first entry is used. Every candidate is validated with
 * FILTER_VALIDATE_IP.
 *
 * @param string[] $keys $_SERVER keys to try, in order.
 * @return string Valid IP address, or '' when none is found.
 */
function learnkit_client_ip(  $keys = array('REMOTE_ADDR')  ) {
    foreach ( (array) $keys as $key ) {
        if ( empty( $_SERVER[$key] ) ) {
            continue;
        }
        $value = sanitize_text_field( wp_unslash( $_SERVER[$key] ) );
        $ip = trim( explode( ',', $value )[0] );
        if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
            return $ip;
        }
    }
    return '';
}

/**
 * Validate and sanitize a value (usually decoded JSON) against a schema.
 *
 * A schema is an array with a 'type' key:
 *   text, textarea, html  string sanitized with sanitize_text_field / sanitize_textarea_field / wp_kses_post; 'max' caps the length (default 1000),
 *                         optional 'pattern' (regex) the clean string must match.
 *   key, email, url, color, digits  sanitize_key / sanitize_email + is_email / esc_url_raw / sanitize_hex_color / digits-only string.
 *   int, float, number    numbers (number keeps int or float); optional 'min' / 'max' clamp.
 *   bool, flag            bool returns true/false, flag returns 1/0.
 *   enum                    string that must be one of 'values'.
 *   list                    array of 'items' (a schema); at most 'max_items' (default 100) are kept.
 *   object                  array with the keys of 'fields' (key => schema); unknown keys are dropped, key order is kept;
 *                           null when a key listed in 'required' is missing after sanitizing.
 *   map                     array of arbitrary keys (sanitize_key, or 'key_pattern' regex; optional 'keys' allowlist) => 'value' schema; at most 'max_items'.
 *   any                     free-form JSON: nesting limited by 'depth' (default 10), 'max_items' per level, safe key characters, strings as textarea text.
 * Invalid entries inside a list, object or map are dropped.
 *
 * @param mixed $value  Value to check.
 * @param array $schema Schema (see above).
 * @return mixed Clean value, or null when the value does not match the schema.
 */
function learnkit_sanitize_by_schema(  $value, array $schema  ) {
    $type = $schema['type'] ?? 'text';
    if ( in_array( $type, array('list', 'object', 'map'), true ) ) {
        if ( !is_array( $value ) ) {
            return null;
        }
        $clean = array();
        if ( 'object' === $type ) {
            // Keys keep their submitted order, so valid data round-trips unchanged.
            $fields = (array) ($schema['fields'] ?? array());
            foreach ( $value as $field => $field_value ) {
                if ( !is_string( $field ) || !isset( $fields[$field] ) ) {
                    continue;
                }
                $item = learnkit_sanitize_by_schema( $field_value, $fields[$field] );
                if ( null !== $item ) {
                    $clean[$field] = $item;
                }
            }
            foreach ( (array) ($schema['required'] ?? array()) as $field ) {
                if ( !isset( $clean[$field] ) ) {
                    return null;
                }
            }
            return $clean;
        }
        $max = (int) ($schema['max_items'] ?? 100);
        foreach ( $value as $k => $v ) {
            if ( count( $clean ) >= $max ) {
                break;
            }
            $item_schema = ( 'list' === $type ? $schema['items'] : $schema['value'] );
            $item = learnkit_sanitize_by_schema( $v, $item_schema );
            if ( null === $item || array() === $item && 'object' === ($item_schema['type'] ?? '') ) {
                continue;
                // Invalid entries and objects with no valid field are dropped.
            }
            if ( 'list' === $type ) {
                $clean[] = $item;
                continue;
            }
            if ( isset( $schema['key_pattern'] ) ) {
                $k = ( preg_match( $schema['key_pattern'], (string) $k ) ? (string) $k : '' );
            } else {
                $k = sanitize_key( (string) $k );
            }
            if ( '' === $k || isset( $schema['keys'] ) && !in_array( $k, $schema['keys'], true ) ) {
                continue;
            }
            $clean[$k] = $item;
        }
        return $clean;
    }
    if ( 'any' === $type ) {
        // Free-form JSON (e.g. xAPI statements): nesting depth, item count and
        // key characters are limited; strings are sanitized as textarea text.
        $depth = (int) ($schema['depth'] ?? 10);
        if ( is_array( $value ) ) {
            if ( $depth <= 0 ) {
                return null;
            }
            $clean = array();
            $inner = array_merge( $schema, array(
                'depth' => $depth - 1,
            ) );
            foreach ( array_slice(
                $value,
                0,
                (int) ($schema['max_items'] ?? 200),
                true
            ) as $k => $v ) {
                if ( !is_int( $k ) && !preg_match( '/^[A-Za-z0-9._:\\/#@?=&%+~-]{1,255}$/', $k ) ) {
                    continue;
                }
                $item = learnkit_sanitize_by_schema( $v, $inner );
                if ( null !== $item ) {
                    $clean[$k] = $item;
                }
            }
            return $clean;
        }
        if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
            return $value;
        }
        return ( is_string( $value ) ? learnkit_sanitize_by_schema( $value, array(
            'type' => 'textarea',
            'max'  => (int) ($schema['max'] ?? 5000),
        ) ) : null );
    }
    if ( !is_scalar( $value ) ) {
        return null;
    }
    switch ( $type ) {
        case 'int':
        case 'float':
        case 'number':
            if ( !is_numeric( $value ) ) {
                return null;
            }
            if ( 'number' === $type ) {
                $num = ( is_string( $value ) ? 0 + $value : $value );
                // int stays int, float stays float.
            } else {
                $num = ( 'int' === $type ? (int) $value : (float) $value );
            }
            if ( isset( $schema['min'] ) ) {
                $num = max( $schema['min'], $num );
            }
            if ( isset( $schema['max'] ) ) {
                $num = min( $schema['max'], $num );
            }
            return $num;
        case 'bool':
            return rest_sanitize_boolean( $value );
        case 'flag':
            return ( rest_sanitize_boolean( $value ) ? 1 : 0 );
        case 'enum':
            return ( in_array( (string) $value, (array) ($schema['values'] ?? array()), true ) ? (string) $value : null );
        case 'key':
            return sanitize_key( (string) $value );
        case 'digits':
            return preg_replace( '/[^0-9]/', '', (string) $value );
        case 'color':
            return ( '' === (string) $value ? '' : sanitize_hex_color( (string) $value ) );
        case 'email':
            $email = sanitize_email( (string) $value );
            return ( is_email( $email ) ? $email : null );
        case 'url':
            return esc_url_raw( (string) $value );
    }
    if ( 'html' === $type ) {
        $str = wp_kses_post( (string) $value );
    } elseif ( 'textarea' === $type ) {
        $str = sanitize_textarea_field( (string) $value );
    } else {
        $str = sanitize_text_field( (string) $value );
    }
    $max = (int) ($schema['max'] ?? 1000);
    $str = ( mb_strlen( $str ) > $max ? mb_substr( $str, 0, $max ) : $str );
    if ( isset( $schema['pattern'] ) && !preg_match( $schema['pattern'], $str ) ) {
        return null;
    }
    return $str;
}

/**
 * Schema of the learnkit_offline_banks option (a JSON list of bank rows).
 *
 * @return array Schema for learnkit_sanitize_by_schema().
 */
function learnkit_offline_banks_schema() {
    $text = array(
        'type' => 'text',
        'max'  => 200,
    );
    return array(
        'type'      => 'list',
        'max_items' => 50,
        'items'     => array(
            'type'   => 'object',
            'fields' => array(
                'bank_name'      => $text,
                'account_title'  => $text,
                'account_number' => $text,
                'swift'          => $text,
                'iban'           => $text,
                'qr_code_url'    => array(
                    'type' => 'url',
                ),
                'qr_code_id'     => array(
                    'type' => 'digits',
                ),
            ),
        ),
    );
}

/**
 * Schema of a question's choices (JSON list stored in learnkit_questions.choices).
 *
 * @return array Schema for learnkit_sanitize_by_schema().
 */
function learnkit_question_choices_schema() {
    $text = array(
        'type' => 'text',
        'max'  => 2000,
    );
    return array(
        'type'      => 'list',
        'max_items' => 50,
        'items'     => array(
            'type'   => 'object',
            'fields' => array(
                'text'       => $text,
                'title'      => $text,
                'answer'     => $text,
                'correct'    => array(
                    'type' => 'bool',
                ),
                'is_correct' => array(
                    'type' => 'bool',
                ),
                'image'      => array(
                    'type' => 'url',
                ),
                'image_id'   => array(
                    'type' => 'digits',
                ),
                'image_url'  => array(
                    'type' => 'url',
                ),
            ),
        ),
    );
}

/**
 * Schema of a certificate template's canvas_json (visual builder data).
 *
 * Only the canvas settings and element types / properties the builder
 * produces are kept; style values are limited to safe characters because
 * they end up in inline CSS.
 *
 * @return array Schema for learnkit_sanitize_by_schema().
 */
function learnkit_certificate_canvas_schema() {
    $size = array(
        'type' => 'number',
        'min'  => 0,
        'max'  => 10000,
    );
    $css = array(
        'type'    => 'text',
        'max'     => 40,
        'pattern' => '/^[A-Za-z0-9 .%-]*$/',
    );
    return array(
        'type'   => 'object',
        'fields' => array(
            'canvas'   => array(
                'type'   => 'object',
                'fields' => array(
                    'width'   => $size,
                    'height'  => $size,
                    'size'    => array(
                        'type'    => 'text',
                        'max'     => 40,
                        'pattern' => '/^[A-Za-z0-9_-]*$/',
                    ),
                    'bgType'  => array(
                        'type'   => 'enum',
                        'values' => array('color', 'image'),
                    ),
                    'bgColor' => array(
                        'type' => 'color',
                    ),
                    'bgImage' => array(
                        'type' => 'url',
                    ),
                ),
            ),
            'elements' => array(
                'type'      => 'list',
                'max_items' => 200,
                'items'     => array(
                    'type'     => 'object',
                    'required' => array('type'),
                    'fields'   => array(
                        'id'       => array(
                            'type'    => 'text',
                            'max'     => 40,
                            'pattern' => '/^[A-Za-z0-9_-]+$/',
                        ),
                        'type'     => array(
                            'type'   => 'enum',
                            'values' => array('text', 'dynamic', 'image'),
                        ),
                        'content'  => array(
                            'type' => 'textarea',
                            'max'  => 2000,
                        ),
                        'imageUrl' => array(
                            'type' => 'url',
                        ),
                        'x'        => array(
                            'type' => 'number',
                            'min'  => -10000,
                            'max'  => 10000,
                        ),
                        'y'        => array(
                            'type' => 'number',
                            'min'  => -10000,
                            'max'  => 10000,
                        ),
                        'width'    => $size,
                        'height'   => $size,
                        'locked'   => array(
                            'type' => 'bool',
                        ),
                        'zIndex'   => array(
                            'type' => 'int',
                            'min'  => 0,
                            'max'  => 10000,
                        ),
                        'styles'   => array(
                            'type'   => 'object',
                            'fields' => array(
                                'fontFamily'     => array(
                                    'type'    => 'text',
                                    'max'     => 100,
                                    'pattern' => '/^[A-Za-z0-9 ,\'"-]*$/',
                                ),
                                'fontSize'       => array(
                                    'type' => 'number',
                                    'min'  => 0,
                                    'max'  => 1000,
                                ),
                                'fontWeight'     => $css,
                                'fontStyle'      => $css,
                                'textDecoration' => $css,
                                'textAlign'      => array(
                                    'type'   => 'enum',
                                    'values' => array(
                                        'left',
                                        'center',
                                        'right',
                                        'justify'
                                    ),
                                ),
                                'color'          => array(
                                    'type' => 'color',
                                ),
                                'opacity'        => array(
                                    'type' => 'number',
                                    'min'  => 0,
                                    'max'  => 1,
                                ),
                                'lineHeight'     => array(
                                    'type' => 'number',
                                    'min'  => 0,
                                    'max'  => 100,
                                ),
                                'letterSpacing'  => array(
                                    'type' => 'number',
                                    'min'  => -100,
                                    'max'  => 100,
                                ),
                            ),
                        ),
                    ),
                ),
            ),
        ),
    );
}

/**
 * Normalize a submitted list of email lines (an array, or a JSON-encoded array).
 *
 * Lines are sanitized as text, trimmed and de-duplicated (case-insensitive);
 * empty lines are dropped and at most $max lines are returned. Callers still
 * run sanitize_email() + is_email() on each line, so invalid lines can be
 * reported back to the user.
 *
 * @param mixed $raw Unslashed request value.
 * @param int   $max Maximum number of lines.
 * @return string[]
 */
function learnkit_email_lines(  $raw, $max  ) {
    if ( is_string( $raw ) ) {
        $raw = learnkit_decode_json_by_schema( $raw, array(
            'type'      => 'list',
            'max_items' => 1000,
            'items'     => array(
                'type' => 'text',
                'max'  => 254,
            ),
        ) );
    }
    $lines = array();
    foreach ( ( is_array( $raw ) ? $raw : array() ) as $line ) {
        if ( count( $lines ) >= $max ) {
            break;
        }
        $line = ( is_scalar( $line ) ? trim( sanitize_text_field( (string) $line ) ) : '' );
        if ( '' !== $line && !isset( $lines[strtolower( $line )] ) ) {
            $lines[strtolower( $line )] = $line;
        }
    }
    return array_values( $lines );
}

/**
 * Decode a JSON string from a request or option and sanitize it against a schema.
 *
 * @param mixed $raw       JSON string (already unslashed).
 * @param array $schema    Schema for learnkit_sanitize_by_schema().
 * @param int   $max_bytes Larger strings are rejected without decoding.
 * @return mixed Clean value, or null when the string is not valid JSON or does not match the schema.
 */
function learnkit_decode_json_by_schema(  $raw, array $schema, $max_bytes = 65536  ) {
    if ( !is_string( $raw ) || '' === $raw || strlen( $raw ) > $max_bytes ) {
        return null;
    }
    $decoded = json_decode( $raw, true, 32 );
    if ( JSON_ERROR_NONE !== json_last_error() ) {
        return null;
    }
    return learnkit_sanitize_by_schema( $decoded, $schema );
}

// -----------------------------------------------------------------------
// LEGACY SHORTCODE TAGS
// -----------------------------------------------------------------------
/**
 * Shortcode tags renamed in 1.4.3: old tag => current tag. Content saved
 * with an old tag is rewritten once by Activator::maybe_migrate_legacy_shortcodes()
 * and, for anything added later, at render time by LegacyShortcodes.
 *
 * @return array<string,string>
 */
function learnkit_legacy_shortcode_map() {
    return array(
        'lk_courses'              => 'learnkit_courses',
        'lk_dashboard'            => 'learnkit_dashboard',
        'lk_login'                => 'learnkit_login',
        'lk_register'             => 'learnkit_register',
        'lk_forgot_password'      => 'learnkit_forgot_password',
        'lk_checkout'             => 'learnkit_checkout',
        'lk_cart'                 => 'learnkit_cart',
        'lk_payment_verification' => 'learnkit_payment_verification',
    );
}

/**
 * Rewrite the old shortcode tags in a string to the current ones: opening,
 * self-closing and closing forms, with or without attributes. Only the exact
 * old tags match ([lk_courses_x] is left alone). With $json, the content is JSON text (Elementor's
 * _elementor_data), where '/' may be escaped as '\/': "[\/lk_courses]" and "[lk_register\/]".
 *
 * @param string $content Content that may hold old tags.
 * @param bool   $json    Content is JSON-encoded text.
 * @return string
 */
function learnkit_rewrite_legacy_shortcodes(  $content, $json = false  ) {
    if ( !is_string( $content ) || false === strpos( $content, '[' ) || false === strpos( $content, 'lk_' ) ) {
        return $content;
    }
    $map = learnkit_legacy_shortcode_map();
    return (string) preg_replace_callback( ( $json ? '/\\[((?:\\\\)?\\/)?(' . implode( '|', array_map( 'preg_quote', array_keys( $map ) ) ) . ')(?=[\\s\\]\\/\\\\])/' : '/\\[(\\/?)(' . implode( '|', array_map( 'preg_quote', array_keys( $map ) ) ) . ')(?=[\\s\\]\\/])/' ), static function ( $m ) use($map) {
        return '[' . $m[1] . $map[$m[2]];
    }, $content );
}
