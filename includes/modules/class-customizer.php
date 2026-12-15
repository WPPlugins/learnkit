<?php
/**
 * Theme & Color Customizer
 *
 * Registers a LearnKit section in the WordPress Customizer with:
 *  - Color controls (primary, secondary, accent, text, bg, button)
 *  - Typography (Google Fonts selector, font sizes)
 *  - Layout options (card style, sidebar position, cards per row)
 *  - Dark mode toggle
 *
 * All values are applied via CSS custom properties injected into <head>.
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Customizer {

	// ── Default values ────────────────────────────────────────────────────

	const DEFAULTS = [
		// Colors
		'learnkit_color_primary'    => '#4f46e5',
		'learnkit_color_secondary'  => '#7c3aed',
		'learnkit_color_accent'     => '#06b6d4',
		'learnkit_color_text'       => '#1f2937',
		'learnkit_color_bg'         => '#ffffff',
		'learnkit_color_button_text'=> '#ffffff',
		// Typography
		'learnkit_font_heading'     => 'Inter',
		'learnkit_font_body'        => 'Inter',
		'learnkit_font_size_base'   => '16',
		'learnkit_font_size_heading'=> '32',
		// Layout
		'learnkit_card_style'       => 'grid',
		'learnkit_cards_per_row'    => '3',
		'learnkit_sidebar_position' => 'right',
		// Dark mode
		'learnkit_dark_mode'        => 'off',  // off | on | auto
	];

	// ── Hook Registration ─────────────────────────────────────────────────

	public function register_hooks( $loader ) {
		$loader->add_action( 'customize_register',          $this, 'register_customizer' );
		$loader->add_action( 'customize_preview_init',      $this, 'enqueue_preview_js' );
		$loader->add_action( 'wp_enqueue_scripts',          $this, 'enqueue_css_vars', 1 );
		$loader->add_filter( 'language_attributes',         $this, 'add_card_style_attribute' );
		$loader->add_action( 'wp_enqueue_scripts',          $this, 'enqueue_google_fonts' );
	}

	// ── Customizer Registration ───────────────────────────────────────────

	public function register_customizer( $wp_customize ) {

		// ── Panel ──
		$wp_customize->add_panel( 'learnkit', [
			'title'       => __( 'LearnKit LMS', 'learnkit' ),
			'description' => __( 'Customize the appearance of your LearnKit-powered courses and pages.', 'learnkit' ),
			'priority'    => 160,
		] );

		// ── Section: Colors ──
		$wp_customize->add_section( 'learnkit_colors', [
			'title'  => __( 'Colors', 'learnkit' ),
			'panel'  => 'learnkit',
		] );

		$color_settings = [
			'learnkit_color_primary'     => __( 'Primary Color', 'learnkit' ),
			'learnkit_color_secondary'   => __( 'Secondary Color', 'learnkit' ),
			'learnkit_color_accent'      => __( 'Accent Color', 'learnkit' ),
			'learnkit_color_text'        => __( 'Body Text Color', 'learnkit' ),
			'learnkit_color_bg'          => __( 'Page Background', 'learnkit' ),
			'learnkit_color_button_text' => __( 'Button Text Color', 'learnkit' ),
		];

		foreach ( $color_settings as $id => $label ) {
			$wp_customize->add_setting( $id, [
				'default'           => self::DEFAULTS[ $id ],
				'sanitize_callback' => 'sanitize_hex_color',
				'transport'         => 'postMessage',
			] );
			$wp_customize->add_control( new \WP_Customize_Color_Control( $wp_customize, $id, [
				'label'   => $label,
				'section' => 'learnkit_colors',
			] ) );
		}

		// ── Section: Typography ──
		$wp_customize->add_section( 'learnkit_typography', [
			'title' => __( 'Typography', 'learnkit' ),
			'panel' => 'learnkit',
		] );

		$google_fonts = $this->get_google_fonts_list();

		// Heading font
		$wp_customize->add_setting( 'learnkit_font_heading', [
			'default'           => self::DEFAULTS['learnkit_font_heading'],
			'sanitize_callback' => 'sanitize_text_field',
			'transport'         => 'postMessage',
		] );
		$wp_customize->add_control( 'learnkit_font_heading', [
			'label'   => __( 'Heading Font', 'learnkit' ),
			'section' => 'learnkit_typography',
			'type'    => 'select',
			'choices' => $google_fonts,
		] );

		// Body font
		$wp_customize->add_setting( 'learnkit_font_body', [
			'default'           => self::DEFAULTS['learnkit_font_body'],
			'sanitize_callback' => 'sanitize_text_field',
			'transport'         => 'postMessage',
		] );
		$wp_customize->add_control( 'learnkit_font_body', [
			'label'   => __( 'Body Font', 'learnkit' ),
			'section' => 'learnkit_typography',
			'type'    => 'select',
			'choices' => $google_fonts,
		] );

		// Base font size
		$wp_customize->add_setting( 'learnkit_font_size_base', [
			'default'           => self::DEFAULTS['learnkit_font_size_base'],
			'sanitize_callback' => 'absint',
			'transport'         => 'postMessage',
		] );
		$wp_customize->add_control( 'learnkit_font_size_base', [
			'label'       => __( 'Base Font Size (px)', 'learnkit' ),
			'section'     => 'learnkit_typography',
			'type'        => 'range',
			'input_attrs' => [ 'min' => 12, 'max' => 24, 'step' => 1 ],
		] );

		// Heading font size
		$wp_customize->add_setting( 'learnkit_font_size_heading', [
			'default'           => self::DEFAULTS['learnkit_font_size_heading'],
			'sanitize_callback' => 'absint',
			'transport'         => 'postMessage',
		] );
		$wp_customize->add_control( 'learnkit_font_size_heading', [
			'label'       => __( 'H1 Font Size (px)', 'learnkit' ),
			'section'     => 'learnkit_typography',
			'type'        => 'range',
			'input_attrs' => [ 'min' => 20, 'max' => 72, 'step' => 1 ],
		] );

		// ── Section: Layout ──
		$wp_customize->add_section( 'learnkit_layout', [
			'title' => __( 'Layout', 'learnkit' ),
			'panel' => 'learnkit',
		] );

		// Card style
		$wp_customize->add_setting( 'learnkit_card_style', [
			'default'           => self::DEFAULTS['learnkit_card_style'],
			'sanitize_callback' => [ $this, 'sanitize_card_style' ],
			'transport'         => 'postMessage',
		] );
		$wp_customize->add_control( 'learnkit_card_style', [
			'label'   => __( 'Course Card Style', 'learnkit' ),
			'section' => 'learnkit_layout',
			'type'    => 'select',
			'choices' => [
				'grid'    => __( 'Grid', 'learnkit' ),
				'list'    => __( 'List', 'learnkit' ),
				'masonry' => __( 'Masonry', 'learnkit' ),
			],
		] );

		// Cards per row
		$wp_customize->add_setting( 'learnkit_cards_per_row', [
			'default'           => self::DEFAULTS['learnkit_cards_per_row'],
			'sanitize_callback' => 'absint',
			'transport'         => 'postMessage',
		] );
		$wp_customize->add_control( 'learnkit_cards_per_row', [
			'label'   => __( 'Cards Per Row', 'learnkit' ),
			'section' => 'learnkit_layout',
			'type'    => 'select',
			'choices' => [ '2' => '2', '3' => '3', '4' => '4' ],
		] );

		// Sidebar position
		$wp_customize->add_setting( 'learnkit_sidebar_position', [
			'default'           => self::DEFAULTS['learnkit_sidebar_position'],
			'sanitize_callback' => [ $this, 'sanitize_sidebar_position' ],
			'transport'         => 'postMessage',
		] );
		$wp_customize->add_control( 'learnkit_sidebar_position', [
			'label'   => __( 'Sidebar Position (Course Page)', 'learnkit' ),
			'section' => 'learnkit_layout',
			'type'    => 'select',
			'choices' => [
				'right' => __( 'Right', 'learnkit' ),
				'left'  => __( 'Left', 'learnkit' ),
				'none'  => __( 'No Sidebar', 'learnkit' ),
			],
		] );

		// ── Section: Dark Mode ──
		$wp_customize->add_section( 'learnkit_dark_mode', [
			'title' => __( 'Dark Mode', 'learnkit' ),
			'panel' => 'learnkit',
		] );

		$wp_customize->add_setting( 'learnkit_dark_mode', [
			'default'           => self::DEFAULTS['learnkit_dark_mode'],
			'sanitize_callback' => [ $this, 'sanitize_dark_mode' ],
			'transport'         => 'postMessage',
		] );
		$wp_customize->add_control( 'learnkit_dark_mode', [
			'label'   => __( 'Dark Mode', 'learnkit' ),
			'section' => 'learnkit_dark_mode',
			'type'    => 'select',
			'choices' => [
				'off'  => __( 'Always Light', 'learnkit' ),
				'on'   => __( 'Always Dark', 'learnkit' ),
				'auto' => __( 'Follow OS Preference', 'learnkit' ),
			],
		] );
	}

	// ── CSS Custom Properties Output ──────────────────────────────────────

	/**
	 * Theme variables as inline CSS on a handle without a file, enqueued first
	 * on wp_enqueue_scripts so it prints before the other stylesheets (where
	 * the inline block used to print, wp_head priority 5).
	 */
	public function enqueue_css_vars() {
		$v     = $this->get_values();
		$fonts = self::get_google_fonts_list();
		$color = function ( $value, $default ) {
			return sanitize_hex_color( (string) $value ) ?: $default;
		};
		$font  = function ( $key ) use ( $v, $fonts ) {
			return isset( $fonts[ $v[ $key ] ] ) ? $v[ $key ] : self::DEFAULTS[ $key ];
		};

		$css  = ":root {\n";
		$css .= "\t--lk-color-primary:     " . $color( $v['learnkit_color_primary'], self::DEFAULTS['learnkit_color_primary'] ) . ";\n";
		$css .= "\t--lk-color-secondary:   " . $color( $v['learnkit_color_secondary'], self::DEFAULTS['learnkit_color_secondary'] ) . ";\n";
		$css .= "\t--lk-color-accent:      " . $color( $v['learnkit_color_accent'], self::DEFAULTS['learnkit_color_accent'] ) . ";\n";
		$css .= "\t--lk-color-text:        " . $color( $v['learnkit_color_text'], self::DEFAULTS['learnkit_color_text'] ) . ";\n";
		$css .= "\t--lk-color-bg:          " . $color( $v['learnkit_color_bg'], self::DEFAULTS['learnkit_color_bg'] ) . ";\n";
		$css .= "\t--lk-color-btn-text:    " . $color( $v['learnkit_color_button_text'], self::DEFAULTS['learnkit_color_button_text'] ) . ";\n";
		// Source-of-truth: Brand & Style settings options (no Customizer control).
		$css .= "\t--lk-color-gray:        " . $color( get_option( 'learnkit_color_gray', '#f6f7f9' ), '#f6f7f9' ) . ";\n";
		$css .= "\t--lk-color-border:      " . $color( get_option( 'learnkit_color_border', '#E5E4E6' ), '#E5E4E6' ) . ";\n";
		$css .= "\t--lk-font-heading:      '" . $font( 'learnkit_font_heading' ) . "', sans-serif;\n";
		$css .= "\t--lk-font-body:         '" . $font( 'learnkit_font_body' ) . "', sans-serif;\n";
		$css .= "\t--lk-font-size-base:    " . absint( $v['learnkit_font_size_base'] ) . "px;\n";
		$css .= "\t--lk-font-size-h1:      " . absint( $v['learnkit_font_size_heading'] ) . "px;\n";
		$css .= "\t--lk-cards-per-row:     " . absint( $v['learnkit_cards_per_row'] ) . ";\n";
		$css .= "}\n";

		// Dark mode
		if ( 'on' === $v['learnkit_dark_mode'] ) {
			$css .= '.lk-wrap { ' . $this->dark_mode_css() . " }\n";
		} elseif ( 'auto' === $v['learnkit_dark_mode'] ) {
			$css .= '@media (prefers-color-scheme: dark) { .lk-wrap { ' . $this->dark_mode_css() . " } }\n";
		}

		// Registered only: LearnKit's front-end stylesheets depend on this handle, so the
		// variables (and the optional Google Fonts) print only on pages that use LearnKit styles.
		$deps = get_option( 'learnkit_load_font', 0 ) ? [ 'learnkit-google-fonts' ] : [];
		wp_register_style( 'learnkit-theme-vars', false, $deps, LEARNKIT_VERSION );
		wp_add_inline_style( 'learnkit-theme-vars', $css );
	}

	/**
	 * Card layout for CSS targeting: data-lk-card-style on <html>.
	 *
	 * @param string $output Attributes of the <html> element.
	 * @return string
	 */
	public function add_card_style_attribute( $output ) {
		if ( is_admin() ) {
			return $output;
		}
		$style = sanitize_key( (string) $this->get_values()['learnkit_card_style'] );
		return $output . ' data-lk-card-style="' . esc_attr( $style ) . '"';
	}

	// ── Google Fonts Enqueue ──────────────────────────────────────────────

	public function enqueue_google_fonts() {
		if ( ! get_option( 'learnkit_load_font', 0 ) ) {
			return; // "Load LearnKit Font" off (default) — inherit the theme font, skip Google Fonts.
		}
		$v           = $this->get_values();
		$fonts       = array_unique( [ $v['learnkit_font_heading'], $v['learnkit_font_body'] ] );
		$family_str  = implode( '&family=', array_map( fn( $f ) => urlencode( $f ) . ':wght@400;500;600;700', $fonts ) );
		$url         = 'https://fonts.googleapis.com/css2?family=' . $family_str . '&display=swap';

		wp_register_style( 'learnkit-google-fonts', $url, [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
	}

	// ── Customizer Preview JS ─────────────────────────────────────────────

	public function enqueue_preview_js() {
		wp_enqueue_script(
			'learnkit-customizer-preview',
			LEARNKIT_PLUGIN_URL . 'admin/js/customizer-preview.js',
			[ 'customize-preview' ],
			LEARNKIT_VERSION,
			true
		);
	}

	// ── Helpers ───────────────────────────────────────────────────────────

	private function get_values() {
		$values = [];
		foreach ( self::DEFAULTS as $key => $default ) {
			$values[ $key ] = get_theme_mod( $key, $default );
		}
		// Bridge: the Brand & Style settings page is the source of truth for
		// colors. Prefer the saved option; fall back to the Customizer value
		// (kept for back-compat), then the default already loaded above.
		foreach ( [ 'learnkit_color_primary', 'learnkit_color_secondary', 'learnkit_color_text' ] as $ckey ) {
			$opt = get_option( $ckey, '' );
			if ( '' !== $opt && false !== $opt ) {
				$values[ $ckey ] = $opt;
			}
		}
		return $values;
	}

	private function dark_mode_css() {
		return implode( ' ', [
			'--lk-color-text: #f9fafb;',
			'--lk-color-bg: #111827;',
			'background-color: var(--lk-color-bg);',
			'color: var(--lk-color-text);',
		] );
	}

	public static function get_google_fonts_list() {
		return [
			'Inter'        => 'Inter',
			'Roboto'       => 'Roboto',
			'Open Sans'    => 'Open Sans',
			'Lato'         => 'Lato',
			'Montserrat'   => 'Montserrat',
			'Poppins'      => 'Poppins',
			'Nunito'       => 'Nunito',
			'Raleway'      => 'Raleway',
			'Source Sans 3'=> 'Source Sans 3',
			'Merriweather' => 'Merriweather',
			'Playfair Display' => 'Playfair Display',
			'DM Sans'      => 'DM Sans',
			'Plus Jakarta Sans' => 'Plus Jakarta Sans',
			'Outfit'       => 'Outfit',
			'Figtree'      => 'Figtree',
		];
	}

	// ── Sanitizers ────────────────────────────────────────────────────────

	public function sanitize_card_style( $v ) {
		return in_array( $v, [ 'grid', 'list', 'masonry' ], true ) ? $v : 'grid';
	}

	public function sanitize_sidebar_position( $v ) {
		return in_array( $v, [ 'right', 'left', 'none' ], true ) ? $v : 'right';
	}

	public function sanitize_dark_mode( $v ) {
		return in_array( $v, [ 'off', 'on', 'auto' ], true ) ? $v : 'off';
	}
}