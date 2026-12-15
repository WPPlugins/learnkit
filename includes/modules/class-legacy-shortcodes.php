<?php
/**
 * LegacyShortcodes — render-time fallback for the shortcode tags renamed in 1.4.3.
 *
 * Activator::maybe_migrate_legacy_shortcodes() rewrites the old tags stored in
 * post content once. Content that still holds one (added later, imported, or
 * kept in a widget) is rewritten here, before do_shortcode() runs, so it keeps
 * rendering. This is a string replace of the exact old tags — the old tags are
 * not registered as shortcodes.
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LegacyShortcodes {

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		// Priority 9: before do_shortcode() at 11 on the_content and widget_block_content; widget_text
		// runs before widget_text_content, where core's do_shortcode() for text widgets sits.
		$loader->add_filter( 'the_content',          $this, 'rewrite', 9 );
		$loader->add_filter( 'widget_text',          $this, 'rewrite', 9 );
		$loader->add_filter( 'widget_block_content', $this, 'rewrite', 9 );
	}

	/**
	 * @param string $content Content about to be rendered.
	 * @return string
	 */
	public function rewrite( $content ) {
		return learnkit_rewrite_legacy_shortcodes( $content );
	}
}
