<?php

/**
 * Gutenberg Blocks
 *
 * Registers all LearnKit blocks, block patterns, and the block category.
 * Each block uses a server-side render callback (PHP) — no build step required.
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class GutenbergBlocks {
    const BLOCKS = [
        'course-grid',
        'enrollment-button',
        'instructor-card',
        'progress-bar',
        'countdown',
        'reviews'
    ];

    /** Blocks that get the LearnKit conditional-display panel in the editor. */
    const VISIBILITY_BLOCKS = ['course-grid', 'enrollment-button', 'progress-bar'];

    /**
     * Block folder names, in registration order (the premium edition adds paid-module blocks).
     *
     * @return string[]
     */
    private static function blocks() : array {
        return self::BLOCKS;
    }

    /**
     * Blocks that get the conditional-display panel (the premium edition adds the certificate button).
     *
     * @return string[]
     */
    private static function visibility_blocks() : array {
        return self::VISIBILITY_BLOCKS;
    }

    /**
     * Whether a block is registered: paid-module blocks need that module's
     * code (is_available, so the premium build is unaffected by toggles).
     *
     * @param string $block Block folder name.
     * @return bool
     */
    public static function is_block_available( string $block ) : bool {
        return true;
    }

    // ── Hook Registration ─────────────────────────────────────────────────
    public function register_hooks( $loader ) {
        $loader->add_action( 'init', $this, 'register_blocks' );
        $loader->add_action( 'init', $this, 'register_patterns' );
        $loader->add_filter(
            'block_categories_all',
            $this,
            'register_category',
            10,
            2
        );
        $loader->add_action( 'enqueue_block_editor_assets', $this, 'editor_assets' );
    }

    // ── Block Category ────────────────────────────────────────────────────
    public function register_category( $categories, $post ) {
        return array_merge( [[
            'slug'  => 'learnkit',
            'title' => __( 'LearnKit LMS', 'learnkit' ),
            'icon'  => 'welcome-learn-more',
        ]], $categories );
    }

    // ── Register Blocks ───────────────────────────────────────────────────
    public function register_blocks() {
        foreach ( self::blocks() as $block ) {
            if ( !self::is_block_available( $block ) ) {
                continue;
            }
            $block_dir = LEARNKIT_PLUGIN_DIR . 'gutenberg/blocks/' . $block;
            $json_path = $block_dir . '/block.json';
            if ( !file_exists( $json_path ) ) {
                continue;
            }
            $render = $block_dir . '/render.php';
            $args = [];
            if ( file_exists( $render ) ) {
                $args['render_callback'] = $this->make_render_callback( $block, $render );
            }
            register_block_type( $json_path, $args );
        }
    }

    // ── Render Callback Factory ───────────────────────────────────────────
    private function make_render_callback( $block_name, $render_path ) {
        return function ( $attributes, $content ) use($block_name, $render_path) {
            ob_start();
            // Expose $attributes and $content in template scope
            include $render_path;
            // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile
            return ob_get_clean();
        };
    }

    // ── Block Patterns ────────────────────────────────────────────────────
    public function register_patterns() {
        register_block_pattern_category( 'learnkit', [
            'label' => __( 'LearnKit LMS', 'learnkit' ),
        ] );
        $patterns_dir = LEARNKIT_PLUGIN_DIR . 'gutenberg/block-patterns/';
        $files = glob( $patterns_dir . '*.php' );
        if ( !$files ) {
            return;
        }
        foreach ( $files as $file ) {
            $slug = basename( $file, '.php' );
            include $file;
            // sets $pattern_title, $pattern_content, $pattern_keywords
            if ( !empty( $pattern_content ) ) {
                register_block_pattern( 'learnkit/' . $slug, [
                    'title'      => $pattern_title ?? $slug,
                    'categories' => ['learnkit'],
                    'keywords'   => $pattern_keywords ?? [],
                    'content'    => $pattern_content,
                ] );
            }
            unset($pattern_title, $pattern_content, $pattern_keywords);
        }
    }

    // ── Editor Assets ─────────────────────────────────────────────────────
    public function editor_assets() {
        // Inline editor JS that registers block variations / conditional display
        wp_enqueue_script(
            'learnkit-blocks-editor',
            LEARNKIT_PLUGIN_URL . 'gutenberg/blocks/editor.js',
            [
                'wp-blocks',
                'wp-element',
                'wp-block-editor',
                'wp-components'
            ],
            LEARNKIT_VERSION,
            true
        );
        // Only blocks that are registered get the conditional-display panel.
        $visibility = [];
        foreach ( self::visibility_blocks() as $block ) {
            if ( self::is_block_available( $block ) ) {
                $visibility[] = 'learnkit/' . $block;
            }
        }
        wp_add_inline_script( 'learnkit-blocks-editor', 'window.learnkitBlocksEditor = ' . wp_json_encode( [
            'visibilityBlocks' => $visibility,
        ] ) . ';', 'before' );
    }

}
