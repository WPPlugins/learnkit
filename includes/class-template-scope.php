<?php
/**
 * Template scope.
 *
 * WordPress includes the file returned by the template_include filter from
 * wp-includes/template-loader.php, at global scope: every variable a LearnKit
 * template (or a partial it includes) sets would become a global. The last
 * template_include filter swaps a LearnKit template for a stub that calls
 * render(), which includes the real file inside this method, so its variables
 * stay local.
 *
 * @package LearnKit\Core
 */

namespace LearnKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TemplateScope {

	/** @var string The LearnKit template chosen for this request. */
	private static $template = '';

	/**
	 * template_include, last priority: hand WordPress the stub when the chosen
	 * template is a LearnKit one (the plugin's own, or a theme override from
	 * the theme's learnkit/ folder).
	 *
	 * @param string $template Template path.
	 * @return string
	 */
	public static function wrap( $template ) {
		if ( ! is_string( $template ) || '' === $template || ! self::is_learnkit_template( $template ) ) {
			return $template;
		}
		self::$template = $template;
		return LEARNKIT_PLUGIN_DIR . 'includes/template-stub.php';
	}

	/**
	 * Include the chosen template in this method's scope. Called by the stub.
	 */
	public static function render() {
		// The same globals load_template() brings into a theme template's scope,
		// so templates read and write them exactly as they did at global scope.
		global $posts, $post, $wp_did_header, $wp_query, $wp_rewrite, $wpdb, $wp_version, $wp, $id, $comment, $user_ID;

		if ( '' === self::$template ) {
			return;
		}
		// WordPress set the template global to the stub; code that reads it while
		// the page renders sees the real template, as before.
		$GLOBALS['template'] = self::$template;

		include self::$template;
	}

	/**
	 * Whether a path is a LearnKit template.
	 *
	 * @param string $path Template path.
	 * @return bool
	 */
	private static function is_learnkit_template( $path ) {
		$path = wp_normalize_path( $path );
		$stub = wp_normalize_path( LEARNKIT_PLUGIN_DIR . 'includes/template-stub.php' );
		if ( $path === $stub ) {
			return false;
		}
		$roots = [
			wp_normalize_path( LEARNKIT_PLUGIN_DIR . 'public/partials/' ),
			trailingslashit( wp_normalize_path( get_stylesheet_directory() ) ) . 'learnkit/',
			trailingslashit( wp_normalize_path( get_template_directory() ) ) . 'learnkit/',
		];
		foreach ( $roots as $root ) {
			if ( 0 === strpos( $path, $root ) ) {
				return true;
			}
		}
		return false;
	}
}
