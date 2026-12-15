<?php

/**
 * Template Loader
 *
 * Implements a WooCommerce-style template hierarchy:
 *   1. {active-theme}/learnkit/{template}.php
 *   2. {active-theme}/learnkit/{template}.php (parent theme)
 *   3. {plugin}/public/partials/{template}.php  (plugin default)
 *
 * Also provides all LearnKit template tags for use in custom theme templates.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class LearnKit_Template_Loader {
    // ── Hook Registration ─────────────────────────────────────────────────
    public function register_hooks( $loader ) {
        // Nothing to hook globally — templates are loaded on demand via get() / render()
    }

    // ── Core API ──────────────────────────────────────────────────────────
    /**
     * Locate a template file using the hierarchy.
     *
     * @param string $template  Relative path e.g. 'courses/single-course'.
     * @return string  Absolute path to the resolved template file.
     */
    public static function locate( $template ) {
        $file = ltrim( $template, '/' ) . '.php';
        // 1. Child theme
        $child = get_stylesheet_directory() . '/learnkit/' . $file;
        if ( file_exists( $child ) ) {
            return $child;
        }
        // 2. Parent theme
        $parent = get_template_directory() . '/learnkit/' . $file;
        if ( file_exists( $parent ) ) {
            return $parent;
        }
        // 3. Plugin default
        $plugin = LEARNKIT_PLUGIN_DIR . 'public/partials/' . $file;
        if ( file_exists( $plugin ) ) {
            return $plugin;
        }
        return '';
        // not found
    }

    /**
     * Get the template output as a string.
     *
     * @param string $template   Relative path (no .php).
     * @param array  $variables  Variables made available in the template scope (name => value).
     * @return string
     */
    public static function get( $template, array $variables = [] ) {
        $learnkit_template_path = self::locate( $template );
        if ( !$learnkit_template_path ) {
            return '';
        }
        return self::include_template( $learnkit_template_path, $variables );
    }

    /**
     * Include a template file with the given variables in its scope and return its output.
     *
     * Each variable whose name is a plain identifier is defined in the template scope; names
     * starting with an underscore (superglobals) and the two parameters of this method are
     * skipped, so a variable can never replace them.
     *
     * @param string $learnkit_template_file Absolute path of the template.
     * @param array  $learnkit_template_vars Variables (name => value).
     * @return string
     */
    private static function include_template( $learnkit_template_file, array $learnkit_template_vars ) {
        foreach ( $learnkit_template_vars as $learnkit_var_name => $learnkit_var_value ) {
            if ( !is_string( $learnkit_var_name ) || !preg_match( '/^[a-zA-Z][a-zA-Z0-9_]*$/', $learnkit_var_name ) || 0 === strpos( $learnkit_var_name, 'learnkit_template_' ) || 0 === strpos( $learnkit_var_name, 'learnkit_var_' ) || 'this' === $learnkit_var_name ) {
                continue;
            }
            ${$learnkit_var_name} = $learnkit_var_value;
        }
        unset($learnkit_var_name, $learnkit_var_value);
        ob_start();
        include $learnkit_template_file;
        return (string) ob_get_clean();
    }

    /**
     * Render a template directly (echo).
     *
     * @param string $template
     * @param array  $variables
     */
    public static function render( $template, array $variables = [] ) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML of a LearnKit template file; each template escapes its own output.
        echo self::get( $template, $variables );
    }

    // ── Template Tags ─────────────────────────────────────────────────────
    // These can be called from theme templates in {theme}/learnkit/*.php
    /**
     * Output the course title.
     *
     * @param int  $course_id  0 = current post.
     * @param bool $echo
     * @return string|void
     */
    public static function course_title( $course_id = 0, $echo = true ) {
        $course_id = ( $course_id ?: get_the_ID() );
        // Every tag below checks the course itself: blocks, widgets and themes pass any ID (see Access).
        if ( !\LearnKit\Core\Access::can_list_course( (int) $course_id ) ) {
            return '';
        }
        $title = get_the_title( $course_id );
        if ( $echo ) {
            echo esc_html( $title );
        }
        return $title;
    }

    /**
     * Output the course thumbnail.
     *
     * @param int    $course_id
     * @param string $size       WP image size.
     * @param array  $attr       Extra img attributes.
     */
    public static function course_thumbnail( $course_id = 0, $size = 'large', $attr = [] ) {
        $course_id = ( $course_id ?: get_the_ID() );
        if ( !\LearnKit\Core\Access::can_list_course( (int) $course_id ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- image markup built and escaped by WordPress core.
        echo get_the_post_thumbnail( $course_id, $size, $attr );
    }

    /**
     * Output the course price (formatted).
     *
     * @param int  $course_id
     * @param bool $echo
     * @return string|void
     */
    public static function course_price( $course_id = 0, $echo = true ) {
        $course_id = ( $course_id ?: get_the_ID() );
        if ( !\LearnKit\Core\Access::can_list_course( (int) $course_id ) ) {
            return '';
        }
        $price = (float) get_post_meta( $course_id, '_learnkit_price', true );
        $symbol = get_option( 'learnkit_currency_symbol', '$' );
        $position = learnkit_get_currency_position();
        $formatted = ( $price > 0 ? ( 'before' === $position ? $symbol . number_format( $price, 2 ) : number_format( $price, 2 ) . $symbol ) : __( 'Free', 'learnkit' ) );
        if ( $echo ) {
            echo esc_html( $formatted );
        }
        return $formatted;
    }

    /**
     * Output the enrollment button for a course.
     *
     * @param int $course_id
     */
    public static function enrollment_button( $course_id = 0 ) {
        $course_id = ( $course_id ?: get_the_ID() );
        if ( !\LearnKit\Core\Access::can_list_course( (int) $course_id ) ) {
            return;
        }
        if ( !is_user_logged_in() ) {
            printf( '<a href="%s" class="lk-btn lk-btn-primary lk-enroll-btn">%s</a>', esc_url( wp_login_url( get_permalink( $course_id ) ) ), esc_html__( 'Login to Enroll', 'learnkit' ) );
            return;
        }
        global $wpdb;
        $enrolled = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d AND course_id = %d AND status = 'active'", get_current_user_id(), $course_id ) );
        if ( $enrolled ) {
            printf( '<a href="%s" class="lk-btn lk-btn-success lk-continue-btn">%s</a>', esc_url( get_permalink( $course_id ) ), esc_html__( 'Continue Learning', 'learnkit' ) );
        } else {
            $price = (float) get_post_meta( $course_id, '_learnkit_price', true );
            $label = ( $price > 0 ? __( 'Enroll Now', 'learnkit' ) : __( 'Enroll Free', 'learnkit' ) );
            printf(
                '<a href="%s" class="lk-btn lk-btn-primary lk-enroll-btn" data-course="%d">%s</a>',
                // The checkout action link (adds the course to the cart, then opens the checkout page): it carries its
                // nonce and is built with add_query_arg(), so it works on plain and pretty permalinks alike.
                esc_url( ( $price > 0 ? \LearnKit\Modules\Checkout::action_url( 'checkout', $course_id ) : '#' ) ),
                esc_attr( $course_id ),
                esc_html( $label )
            );
        }
    }

    /**
     * Output the course curriculum accordion.
     *
     * @param int $course_id
     */
    public static function curriculum( $course_id = 0 ) {
        $course_id = ( $course_id ?: get_the_ID() );
        if ( !\LearnKit\Core\Access::can_read_course_public( (int) $course_id ) ) {
            return;
        }
        self::render( 'courses/curriculum', [
            'course_id' => $course_id,
        ] );
    }

    /**
     * Output the course progress bar for the current user.
     *
     * @param int $course_id
     */
    public static function progress_bar( $course_id = 0 ) {
        $course_id = ( $course_id ?: get_the_ID() );
        if ( !is_user_logged_in() || !\LearnKit\Core\Access::can_list_course( (int) $course_id ) ) {
            return;
        }
        global $wpdb;
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_curriculum WHERE course_id = %d", $course_id ) );
        $completed = \LearnKit\Data\Databases\ProgressDB::instance()->count_completed( get_current_user_id(), (int) $course_id );
        $pct = ( $total > 0 ? round( $completed / $total * 100 ) : 0 );
        ?>
		<div class="lk-progress-bar-wrap" role="progressbar" aria-valuenow="<?php 
        echo esc_attr( $pct );
        ?>" aria-valuemin="0" aria-valuemax="100">
			<div class="lk-progress-bar-track">
				<div class="lk-progress-bar-fill" style="width:<?php 
        echo esc_attr( $pct );
        ?>%"></div>
			</div>
			<span class="lk-progress-bar-label"><?php 
        echo esc_html( $pct );
        ?>% <?php 
        esc_html_e( 'complete', 'learnkit' );
        ?></span>
		</div>
		<?php 
    }

    /**
     * Output the star rating display for a course.
     *
     * @param int $course_id
     */
    public static function star_rating( $course_id = 0 ) {
        $course_id = ( $course_id ?: get_the_ID() );
        if ( !\LearnKit\Core\Access::can_read_course_public( (int) $course_id ) ) {
            return;
        }
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT AVG(rating) AS avg, COUNT(*) AS count FROM {$wpdb->prefix}learnkit_reviews WHERE course_id = %d AND status = 'approved'", $course_id ) );
        $avg = ( $row ? round( (float) $row->avg, 1 ) : 0 );
        $count = ( $row ? (int) $row->count : 0 );
        if ( !$count ) {
            return;
        }
        ?>
		<div class="lk-star-rating" data-rating="<?php 
        echo esc_attr( $avg );
        ?>">
			<?php 
        for ($i = 1; $i <= 5; $i++) {
            ?>
				<span class="lk-star <?php 
            echo ( $i <= $avg ? 'lk-star-filled' : 'lk-star-empty' );
            ?>">★</span>
			<?php 
        }
        ?>
			<span class="lk-rating-avg"><?php 
        echo esc_html( $avg );
        ?></span>
			<span class="lk-rating-count">(<?php 
        echo esc_html( $count );
        ?>)</span>
		</div>
		<?php 
    }

    /**
     * Output the instructor card for a course.
     *
     * @param int $course_id
     */
    public static function instructor_card( $course_id = 0 ) {
        $course_id = ( $course_id ?: get_the_ID() );
        if ( !\LearnKit\Core\Access::can_read_course_public( (int) $course_id ) ) {
            return;
        }
        $instructor_id = (int) get_post_field( 'post_author', $course_id );
        if ( !$instructor_id ) {
            return;
        }
        $user = get_userdata( $instructor_id );
        if ( !$user ) {
            return;
        }
        ?>
		<div class="lk-instructor-card">
			<a href="<?php 
        echo esc_url( get_author_posts_url( $instructor_id ) );
        ?>">
				<?php 
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- avatar markup built and escaped by WordPress core.
        echo get_avatar(
            $instructor_id,
            64,
            '',
            '',
            [
                'class' => 'lk-instructor-avatar',
            ]
        );
        ?>
			</a>
			<div class="lk-instructor-info">
				<span class="lk-instructor-label"><?php 
        esc_html_e( 'Instructor', 'learnkit' );
        ?></span>
				<a class="lk-instructor-name" href="<?php 
        echo esc_url( get_author_posts_url( $instructor_id ) );
        ?>">
					<?php 
        echo esc_html( $user->display_name );
        ?>
				</a>
				<?php 
        if ( $bio = get_user_meta( $instructor_id, 'description', true ) ) {
            ?>
					<p class="lk-instructor-bio"><?php 
            echo esc_html( wp_trim_words( $bio, 20 ) );
            ?></p>
				<?php 
        }
        ?>
			</div>
		</div>
		<?php 
    }

    /**
     * Get the current LearnKit theme setting value.
     *
     * @param string $key     Setting key (without learnkit_ prefix).
     * @return mixed
     */
    public static function theme_setting( $key ) {
        $full_key = 'learnkit_' . $key;
        $default = \LearnKit\Modules\Customizer::DEFAULTS[$full_key] ?? '';
        return get_theme_mod( $full_key, $default );
    }

}

// ── Global template tag functions ─────────────────────────────────────────────
// These allow theme developers to call learnkit_*() directly in templates.
if ( !function_exists( 'learnkit_course_title' ) ) {
    function learnkit_course_title(  $course_id = 0  ) {
        LearnKit_Template_Loader::course_title( $course_id );
    }

}
if ( !function_exists( 'learnkit_course_thumbnail' ) ) {
    function learnkit_course_thumbnail(  $course_id = 0, $size = 'large'  ) {
        LearnKit_Template_Loader::course_thumbnail( $course_id, $size );
    }

}
if ( !function_exists( 'learnkit_course_price' ) ) {
    function learnkit_course_price(  $course_id = 0  ) {
        LearnKit_Template_Loader::course_price( $course_id );
    }

}
if ( !function_exists( 'learnkit_enrollment_button' ) ) {
    function learnkit_enrollment_button(  $course_id = 0  ) {
        LearnKit_Template_Loader::enrollment_button( $course_id );
    }

}
if ( !function_exists( 'learnkit_curriculum' ) ) {
    function learnkit_curriculum(  $course_id = 0  ) {
        LearnKit_Template_Loader::curriculum( $course_id );
    }

}
if ( !function_exists( 'learnkit_progress_bar' ) ) {
    function learnkit_progress_bar(  $course_id = 0  ) {
        LearnKit_Template_Loader::progress_bar( $course_id );
    }

}
if ( !function_exists( 'learnkit_star_rating' ) ) {
    function learnkit_star_rating(  $course_id = 0  ) {
        LearnKit_Template_Loader::star_rating( $course_id );
    }

}
if ( !function_exists( 'learnkit_instructor_card' ) ) {
    function learnkit_instructor_card(  $course_id = 0  ) {
        LearnKit_Template_Loader::instructor_card( $course_id );
    }

}
if ( !function_exists( 'learnkit_get_template' ) ) {
    function learnkit_get_template(  $template, $variables = []  ) {
        return LearnKit_Template_Loader::get( $template, $variables );
    }

}
if ( !function_exists( 'learnkit_template' ) ) {
    function learnkit_template(  $template, $variables = []  ) {
        LearnKit_Template_Loader::render( $template, $variables );
    }

}
if ( !function_exists( 'learnkit_theme' ) ) {
    function learnkit_theme(  $key  ) {
        return LearnKit_Template_Loader::theme_setting( $key );
    }

}
if ( !function_exists( 'learnkit_is_learning_mode' ) ) {
    /**
     * Returns true on the three "in-lesson" routes whose templates intentionally
     * suppress the theme header. Used by learnkit_get_header() to decide
     * whether to render the minimal isolated shell or delegate to the theme's
     * native get_header() — which is required on every other LearnKit
     * frontend page so custom theme elements (currency switcher, login icon,
     * primary nav) render exactly as the theme intends.
     *
     * Detection mirrors \LearnKit\Frontend\Frontend::template_include + \LearnKit\Modules\LessonManager::serve_quiz_or_assignment.
     */
    function learnkit_is_learning_mode() : bool {
        if ( is_singular( 'learnkit_lesson' ) ) {
            return true;
        }
        if ( (int) get_query_var( 'learnkit_quiz_id' ) > 0 ) {
            return true;
        }
        if ( (int) get_query_var( 'learnkit_assignment_id' ) > 0 ) {
            return true;
        }
        return false;
    }

}
if ( !function_exists( 'learnkit_block_template_part_html' ) ) {
    /**
     * The active block theme's "header" or "footer" template part, rendered: the part's blocks
     * from get_block_template() through do_blocks(), both available in every WordPress version
     * LearnKit supports. No wrapper element is added, as before.
     *
     * @param string $part 'header' or 'footer' (anything else renders nothing).
     */
    function learnkit_block_template_part_html(  string $part  ) : string {
        if ( !in_array( $part, ['header', 'footer'], true ) ) {
            return '';
        }
        $template = get_block_template( get_stylesheet() . '//' . $part, 'wp_template_part' );
        if ( !$template || empty( $template->content ) ) {
            return '';
        }
        return (string) do_blocks( $template->content );
    }

}
if ( !function_exists( 'learnkit_get_header' ) ) {
    /**
     * Renders the page header for a LearnKit frontend partial.
     *
     * On NON-learning pages (courses archive, single course, student
     * dashboard, certificates, instructor pages, checkout, auth, community,
     * etc.) this now delegates to the active theme's standard get_header() —
     * preserving the theme's custom header markup (currency switcher, login
     * icon, primary navigation, hero, search bar, ad slots…) untouched.
     *
     * On LEARNING-mode pages (active lesson view, quiz attempt, assignment
     * attempt) it emits a minimal plugin-owned shell with the `lk-isolated-body`
     * body class — the same behaviour as before. The decision is made by
     * learnkit_is_learning_mode(), so partials don't need to know which
     * branch they're in and the public API stays a single function call.
     */
    function learnkit_get_header() {
        if ( !learnkit_is_learning_mode() || get_option( 'learnkit_learn_page_header_footer', 0 ) ) {
            // Block themes have no header.php (get_header() would fall back to the deprecated
            // theme-compat header): open the page as core's block template canvas does and
            // render the theme's own "header" template part. Both template parts are rendered
            // before wp_head(), as core does, so the styles and script modules their blocks
            // enqueue are printed in <head> (import map included).
            if ( wp_is_block_theme() ) {
                $learnkit_header_html = learnkit_block_template_part_html( 'header' );
                $GLOBALS['learnkit_block_footer_html'] = learnkit_block_template_part_html( 'footer' );
                ?><!DOCTYPE html>
<html <?php 
                language_attributes();
                ?>>
<head>
<meta charset="<?php 
                bloginfo( 'charset' );
                ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php 
                wp_head();
                ?>
</head>
<body <?php 
                body_class();
                ?>>
<?php 
                wp_body_open();
                ?>
<div class="wp-site-blocks">
<?php 
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup rendered by core (do_blocks()) from the theme's header template part.
                echo $learnkit_header_html;
                return;
            }
            get_header();
            return;
        }
        // Minimal plugin shell — reserved for learning mode only.
        ?><!DOCTYPE html>
<html <?php 
        language_attributes();
        ?>>
<head>
<meta charset="<?php 
        bloginfo( 'charset' );
        ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php 
        wp_head();
        ?>
</head>
<body <?php 
        body_class( 'lk-isolated-body' );
        ?>>
<?php 
        wp_body_open();
    }

}
if ( !function_exists( 'learnkit_get_footer' ) ) {
    /**
     * Closes the page opened by learnkit_get_header(). Mirrors the header's
     * branching: native get_footer() on non-learning pages, minimal shell
     * close-tags on learning-mode pages.
     */
    function learnkit_get_footer() {
        if ( !learnkit_is_learning_mode() || get_option( 'learnkit_learn_page_header_footer', 0 ) ) {
            // Block themes: the theme's "footer" template part, then close what learnkit_get_header() opened.
            if ( wp_is_block_theme() ) {
                if ( !isset( $GLOBALS['learnkit_block_footer_html'] ) ) {
                    $GLOBALS['learnkit_block_footer_html'] = learnkit_block_template_part_html( 'footer' );
                }
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup rendered by core (do_blocks()) from the theme's footer template part.
                echo $GLOBALS['learnkit_block_footer_html'];
                ?>
</div>
<?php 
                wp_footer();
                ?>
</body>
</html>
<?php 
                return;
            }
            get_footer();
            return;
        }
        wp_footer();
        ?>
</body>
</html>
<?php 
    }

}