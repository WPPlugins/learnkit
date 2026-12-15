<?php
/**
 * Menu Login Icon — appends a circular login/account icon to the theme's
 * primary nav menu. Logged-out users get a login + register modal; logged-in
 * users are linked to the LearnKit dashboard.
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Menu integration service for the Login Icon feature.
 *
 * Three injection strategies are registered together so the icon renders
 * across the full spectrum of WordPress themes:
 *
 *   1. `wp_nav_menu_items` filter — classic themes that call wp_nav_menu().
 *   2. `render_block` for `core/navigation` — block / FSE themes
 *      (Twenty Twenty-Three, Twenty Twenty-Four, etc.).
 *   3. wp_footer JS fallback — appends to whichever <ul> looks most like the
 *      primary nav, but only when the previous two paths haven't injected.
 *
 * Each strategy short-circuits when the icon has already been added, so the
 * icon never appears twice on a single page.
 */
class MenuLoginIcon {

	/** @var bool */
	private $rendered_modal = false;

	/**
	 * Per-request memoised settings + nav-menu lookups. Keeps repeated reads
	 * (one per filter call) off the options table.
	 *
	 * @var array<string,mixed>|null
	 */
	private static $cache = null;

	public function register_hooks( $loader ) {
		$loader->add_filter( 'wp_nav_menu_items', $this, 'append_login_icon',          10, 2 );
		$loader->add_filter( 'render_block',      $this, 'append_to_navigation_block', 10, 2 );
		$loader->add_action( 'wp_enqueue_scripts', $this, 'enqueue_assets', 9999 );
		$loader->add_action( 'wp_footer',         $this, 'render_modal' );
		$loader->add_action( 'wp_footer',         $this, 'render_js_fallback', 99 );
		// Shared coordinator for right-side action elements — emits regardless
		// of which module owns it, so currency switcher etc. also benefit.
		$loader->add_action( 'wp_footer',         $this, 'render_nav_actions_coordinator', 100 );
	}

	/**
	 * Print a small JS coordinator that gathers every `.lk-nav-action`
	 * sibling inside each <nav> and wraps them in a single `.lk-nav-actions`
	 * flex container. Modules just emit their icon as a direct child of
	 * <nav>; this script is what keeps them visually grouped.
	 */
	public function render_nav_actions_coordinator(): void {
		// Only on pages with a nav action: the login icon (when enabled) or another module that
		// rendered one (it returns true from learnkit_nav_actions_needed). Printed here (wp_footer
		// priority 100), after the footer scripts, so it runs last as before.
		if ( ! $this->is_enabled() && ! apply_filters( 'learnkit_nav_actions_needed', false ) ) {
			return;
		}
		wp_print_scripts( 'learnkit-nav-actions' );
	}

	/* ─────────────────────────────────────────────────────────────────────
	 * Configuration service — single source of truth for the feature's
	 * settings. Every other method reads through this so direct option
	 * lookups don't proliferate across the codebase.
	 * ───────────────────────────────────────────────────────────────────── */

	/**
	 * @return array{
	 *   enabled:bool,
	 *   border_color:string,
	 *   bg_color:string,
	 *   icon_color:string,
	 *   logged_in_url:string,
	 *   trigger_id:string
	 * }
	 */
	public static function config(): array {
		if ( null === self::$cache ) {
			$size = (int) get_option( 'learnkit_menu_login_icon_size', 32 );
			if ( $size < 20 || $size > 64 ) $size = 32;
			self::$cache = [
				'enabled'       => (bool) get_option( 'learnkit_menu_login_icon', 0 ),
				'border_color'  => sanitize_hex_color( get_option( 'learnkit_menu_login_circle_border', '#4F46E5' ) ) ?: '#4F46E5',
				'bg_color'      => sanitize_hex_color( get_option( 'learnkit_menu_login_circle_bg',     '#FFFFFF' ) ) ?: '#FFFFFF',
				'icon_color'    => sanitize_hex_color( get_option( 'learnkit_menu_login_icon_color',    '#4F46E5' ) ) ?: '#4F46E5',
				'icon_size'     => $size,
				'logged_in_url' => function_exists( 'learnkit_dashboard_url' ) ? learnkit_dashboard_url() : home_url( '/' ),
				'trigger_id'    => 'lk-login-modal',
			];
		}
		return self::$cache;
	}

	private function is_enabled(): bool {
		return self::config()['enabled'];
	}

	/** Tracks whether any of the three strategies has injected during the request. */
	public static function has_injected( ?bool $set = null ): bool {
		static $injected = false;
		if ( null !== $set ) {
			$injected = $set;
		}
		return $injected;
	}

	/**
	 * Append the login icon as the last item of the primary menu.
	 *
	 * Targets the menu assigned to the `primary` theme location. If the theme
	 * uses a different slug, falls back to the first menu rendered on the page.
	 */
	private const PRIMARY_ALIASES = [ 'primary', 'primary-menu', 'main', 'main-menu', 'header', 'header-menu', 'menu-1', 'top', 'top-menu' ];
	private const SKIP_ALIASES    = [ 'footer', 'footer-menu', 'social', 'social-menu', 'mobile', 'mobile-menu', 'secondary' ];

	/**
	 * Inject into a classic-theme menu rendered via wp_nav_menu().
	 *
	 * Strategy: prefer a well-known primary location; skip footer/social
	 * menus; fall through to the first rendered menu otherwise. Locked to one
	 * injection per request via the shared `has_injected()` flag so the JS
	 * fallback knows not to double-inject.
	 *
	 * @param string   $items HTML markup for the menu items.
	 * @param stdClass $args  Arguments passed to wp_nav_menu().
	 * @return string
	 */
	public function append_login_icon( $items, $args ) {
		if ( ! $this->is_enabled() || self::has_injected() ) {
			return $items;
		}

		$theme_location = isset( $args->theme_location ) ? (string) $args->theme_location : '';

		if ( $theme_location && in_array( $theme_location, self::SKIP_ALIASES, true ) ) {
			return $items;
		}
		if ( $theme_location && ! in_array( $theme_location, self::PRIMARY_ALIASES, true ) ) {
			// Custom location — only skip when the theme actually has a known
			// primary registered elsewhere; otherwise fall through.
			$locations = $this->menu_locations();
			$has_primary_elsewhere = false;
			foreach ( self::PRIMARY_ALIASES as $alias ) {
				if ( isset( $locations[ $alias ] ) ) { $has_primary_elsewhere = true; break; }
			}
			if ( $has_primary_elsewhere ) {
				return $items;
			}
		}

		$items .= $this->build_menu_item();
		self::has_injected( true );
		return $items;
	}

	/**
	 * Inject into block themes (FSE) — Twenty Twenty-Three / -Four etc.
	 * Appends a list-item to the first <ul> of the rendered Navigation block.
	 *
	 * @param string $block_content The rendered block HTML.
	 * @param array  $block         The parsed block array.
	 * @return string
	 */
	public function append_to_navigation_block( $block_content, $block ) {
		if ( ! is_array( $block ) || ( $block['blockName'] ?? '' ) !== 'core/navigation' ) {
			return $block_content;
		}
		if ( ! $this->is_enabled() || self::has_injected() ) {
			return $block_content;
		}
		if ( '' === trim( (string) $block_content ) ) {
			return $block_content;
		}

		// Insert the icon as a SIBLING of the menu <ul>, just before the
		// closing </nav>. This sidesteps `flex-wrap: wrap` on the menu
		// container — which would otherwise push the icon onto a new row
		// when the existing items already fill the available width — and
		// keeps the icon vertically aligned with the menu via the parent
		// nav's flex/inline alignment (every block theme sets it).
		$icon = $this->build_standalone_icon();
		$pos  = strrpos( (string) $block_content, '</nav>' );
		if ( false !== $pos ) {
			$replaced = substr( (string) $block_content, 0, $pos ) . $icon . substr( (string) $block_content, $pos );
			self::has_injected( true );
			return $replaced;
		}
		// Fallback: insert before the last </div> if the block wraps in a div.
		$pos = strrpos( (string) $block_content, '</div>' );
		if ( false !== $pos ) {
			$replaced = substr( (string) $block_content, 0, $pos ) . $icon . substr( (string) $block_content, $pos );
			self::has_injected( true );
			return $replaced;
		}
		return $block_content;
	}

	/**
	 * Standalone icon (not wrapped in <li>) for use as a sibling of the
	 * menu <ul>. Used by both the block-theme path and the JS fallback so
	 * the icon never participates in the menu's flex-wrap calculation.
	 */
	private function build_standalone_icon(): string {
		$cfg       = self::config();
		$logged_in = is_user_logged_in();

		if ( $logged_in ) {
			// Direct dashboard navigation — no JS needed.
			$href  = esc_url( $cfg['logged_in_url'] );
			$aria  = esc_attr__( 'Go to dashboard', 'learnkit' );
			$attrs = ' rel="nofollow"';
		} else {
			// Bare "#" rather than "#lk-login-modal" — many themes hijack hash
			// links that point at real DOM ids (smooth-scroll handlers, page
			// builder click delegates), and our JS opens the modal via the
			// data-lk-open-login attribute regardless of href.
			$href  = '#';
			$aria  = esc_attr__( 'Sign in', 'learnkit' );
			$attrs = ' role="button" data-lk-open-login="1" rel="nofollow"';
		}

		// Material-style "account_circle" — clear, scalable, recognizable as
		// the user/account action across themes. Same icon for both auth
		// states (URL behaviour differs); keeps the visual language stable.
		$icon_svg = '<svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2Zm0 3.6a3.36 3.36 0 1 1 0 6.72 3.36 3.36 0 0 1 0-6.72ZM12 19.2c-2.27 0-4.31-1.16-5.49-2.94.39-1.55 3.12-2.4 5.49-2.4s5.1.85 5.49 2.4A6.55 6.55 0 0 1 12 19.2Z"/></svg>';

		return sprintf(
			'<a href="%1$s" class="lk-menu-login-link lk-menu-login-link--solo lk-menu-login-item lk-nav-action" aria-label="%2$s"%3$s><span class="lk-menu-login-circle">%4$s</span></a>',
			$href, $aria, $attrs, $icon_svg
		);
	}

	/** Cached wrapper around get_nav_menu_locations(). */
	private function menu_locations(): array {
		$cfg = self::config();
		if ( ! isset( $cfg['_locations'] ) ) {
			self::$cache['_locations'] = get_nav_menu_locations() ?: [];
		}
		return self::$cache['_locations'];
	}

	/**
	 * Render the menu-item markup. Output is fully escaped — the only
	 * non-static content is the dashboard URL (run through esc_url) and
	 * translated aria-label (run through esc_attr__). The SVG is a static
	 * literal, no user data flows into it.
	 */
	private function build_menu_item(): string {
		$cfg       = self::config();
		$logged_in = is_user_logged_in();

		if ( $logged_in ) {
			$href  = esc_url( $cfg['logged_in_url'] );
			$aria  = esc_attr__( 'Go to dashboard', 'learnkit' );
			$attrs = ' rel="nofollow"';
		} else {
			// Bare "#" rather than "#lk-login-modal" — many themes hijack hash
			// links pointing at real DOM ids (smooth-scroll, page-builder click
			// delegates). Our JS opens the modal via data-lk-open-login.
			$href  = '#';
			$aria  = esc_attr__( 'Sign in', 'learnkit' );
			$attrs = ' role="button" data-lk-open-login="1" rel="nofollow"';
		}

		// Material-style "account_circle" — clear, scalable, recognizable as
		// the user/account action across themes. Same icon for both auth
		// states (URL behaviour differs); keeps the visual language stable.
		$icon_svg = '<svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2Zm0 3.6a3.36 3.36 0 1 1 0 6.72 3.36 3.36 0 0 1 0-6.72ZM12 19.2c-2.27 0-4.31-1.16-5.49-2.94.39-1.55 3.12-2.4 5.49-2.4s5.1.85 5.49 2.4A6.55 6.55 0 0 1 12 19.2Z"/></svg>';

		return sprintf(
			'<li class="menu-item lk-menu-login-item"><a href="%1$s" class="lk-menu-login-link" aria-label="%2$s"%3$s><span class="lk-menu-login-circle">%4$s</span></a></li>',
			$href,
			$aria,
			$attrs,
			$icon_svg
		);
	}

	/**
	 * Icon and modal CSS with the configured colors (sanitize_hex_color() in
	 * config()) and icon size (int, 20–64), for wp_add_inline_style().
	 */
	private function styles_css(): string {
		$cfg    = self::config();
		$border = $cfg['border_color'];
		$bg     = $cfg['bg_color'];
		$icon   = $cfg['icon_color'];
		ob_start();
		?>
		/* The list item itself stays out of the way — no margins, no list bullets,
		   so it inherits the parent menu's existing spacing. */
		.lk-menu-login-item { list-style: none; padding: 0; }
		.lk-menu-login-item::before, .lk-menu-login-item::marker { content: none; }

		/* Inline-flex anchor with vertical-align so the circle sits on the menu's
		   text baseline regardless of whether the parent <ul> is flex, grid, or
		   inline-block. No top/bottom margins — themes control row spacing. */
		.lk-menu-login-link {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			vertical-align: middle;
			padding: 0;
			background: transparent;
			text-decoration: none;
			border: 0;
			line-height: 1;
		}
		.lk-menu-login-link:hover,
		.lk-menu-login-link:focus { background: transparent; text-decoration: none; }

		.lk-menu-login-circle {
			display: inline-flex; align-items: center; justify-content: center;
			width: <?php echo (int) $cfg['icon_size']; ?>px; height: <?php echo (int) $cfg['icon_size']; ?>px;
			border-radius: 50%;
			border: 2px solid <?php echo esc_html( $border ); ?>;
			background: <?php echo esc_html( $bg ); ?>;
			color: <?php echo esc_html( $icon ); ?>;
			box-sizing: border-box;
			vertical-align: middle;
			line-height: 1;
			transition: transform .15s ease, box-shadow .15s ease;
		}
		.lk-menu-login-circle svg { width: <?php echo (int) round( $cfg['icon_size'] * 0.6 ); ?>px; height: <?php echo (int) round( $cfg['icon_size'] * 0.6 ); ?>px; }
		.lk-menu-login-link:hover .lk-menu-login-circle,
		.lk-menu-login-link:focus .lk-menu-login-circle { transform: scale(1.05); box-shadow: 0 2px 8px rgba(0,0,0,.12); }
		.lk-menu-login-circle svg { display: block; }

		/* ─── Right-side action area ──────────────────────────────────
		   Both the login icon and the currency switcher render as direct
		   children of <nav> with class `lk-nav-action`. After the page
		   renders, a shared JS coordinator wraps them into a single
		   `.lk-nav-actions` flex container.

		   The wrapper itself is a non-invasive inline-flex element with
		   `margin-inline-start: auto`. In flex-based nav layouts (every
		   block theme, Astra, Kadence, GP, etc.) that auto margin pushes
		   the actions to the right edge without touching the menu's own
		   layout. In non-flex parents the wrapper simply lands at the end
		   of the nav's flow — still on the right. No CSS Grid is imposed
		   on the <nav>, so the theme's existing layout is preserved. */
		.lk-nav-actions {
			display: inline-flex;
			align-items: center;
			gap: 18px;
			margin-inline-start: auto;
			flex: 0 0 auto;
		}

		/* The icon itself — sized to align vertically with menu text and
		   inherit the parent's spacing instead of using fixed offsets. */
		a.lk-menu-login-link--solo {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			line-height: 1;
			text-decoration: none;
			border: 0;
			background: transparent;
			padding: 4px; /* small hit-area buffer */
			flex-shrink: 0;
		}
		a.lk-menu-login-link--solo:hover,
		a.lk-menu-login-link--solo:focus { background: transparent; text-decoration: none; }

		/* Tighten on small screens so a wrapped row stays balanced. */
		@media (max-width: 600px) {
			.lk-menu-login-circle { width: 28px; height: 28px; }
		}

		/* ── Modal ─────────────────────────────────────────────────── */
		.lk-login-modal { position: fixed; inset: 0; z-index: 99999; display: none; align-items: center; justify-content: center; background: rgba(15, 23, 42, .55); padding: 16px; }
		.lk-login-modal.is-open { display: flex; }
		.lk-login-modal__dialog { background: #fff; width: 100%; max-width: 420px; border-radius: 12px; box-shadow: 0 20px 50px rgba(0,0,0,.25); padding: 28px; position: relative; max-height: 92vh; overflow: auto; }
		.lk-login-modal__close { position: absolute; top: 10px; right: 12px; display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box; width: 32px; height: 32px; min-width: 0; min-height: 0; margin: 0; padding: 0; border: 0; border-radius: 6px; background: transparent; box-shadow: none; -webkit-appearance: none; appearance: none; font-size: 22px; line-height: 1; cursor: pointer; color: #64748b; }
		.lk-login-modal__close:hover, .lk-login-modal__close:focus { background: transparent; box-shadow: none; outline: none; color: #0f172a; }
		.lk-login-modal__tabs { display: flex; gap: 4px; background: #f1f5f9; border-radius: 8px; padding: 4px; margin-bottom: 18px; }
		.lk-login-modal__tab { flex: 1; border: 0; background: transparent; padding: 8px 12px; border-radius: 6px; font-weight: 600; color: #475569; cursor: pointer; font-size: 14px; }
		.lk-login-modal__tab.is-active { background: #fff; color: #0f172a; box-shadow: 0 1px 2px rgba(0,0,0,.06); }
		.lk-login-modal__panel { display: none; }
		.lk-login-modal__panel.is-active { display: block; }
		.lk-login-modal h3 { margin: 0 0 16px; font-size: 20px; font-weight: 700; color: #0f172a; }
		.lk-login-modal label { display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px; }
		.lk-login-modal input[type=text], .lk-login-modal input[type=email], .lk-login-modal input[type=password] {
			width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px;
			font-size: 14px; margin-bottom: 12px; background: #fff; color: #0f172a;
		}
		.lk-login-modal input:focus { outline: none; border-color: <?php echo esc_html( $border ); ?>; box-shadow: 0 0 0 3px rgba(79,70,229,.15); }
		.lk-login-modal__submit {
			width: 100%; padding: 11px 14px; border: 0; border-radius: 8px; font-size: 14px; font-weight: 600;
			background: <?php echo esc_html( $border ); ?>; color: #fff; cursor: pointer;
		}
		.lk-login-modal__submit:disabled { opacity: .65; cursor: progress; }
		.lk-login-modal__notice { display: none; padding: 10px 12px; border-radius: 8px; font-size: 13px; margin-bottom: 12px; }
		.lk-login-modal__notice.is-error   { display: block; background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
		.lk-login-modal__notice.is-success { display: block; background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
		.lk-login-modal__row { display: flex; gap: 8px; }
		.lk-login-modal__row > * { flex: 1; }
		.lk-login-modal__forgot { font-size: 12px; text-align: right; margin: -6px 0 12px; }
		.lk-login-modal__forgot a { color: #475569; text-decoration: none; }
		.lk-login-modal__forgot a:hover { color: <?php echo esc_html( $border ); ?>; }
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Last-chance JS fallback. Runs after the page has rendered; if neither
	 * the classic-menu filter nor the navigation-block filter injected, this
	 * picks the most plausible primary <ul> on the page and appends a clone
	 * of the login icon. Theme-agnostic — works for headers built with raw
	 * HTML, custom walkers, page builders, etc.
	 */
	public function render_js_fallback(): void {
		if ( ! $this->is_enabled() ) return;

		$cfg       = self::config();
		$logged_in = is_user_logged_in();
		// Bare "#" for logged-out — themes frequently hijack hash links that
		// point at real DOM ids; our JS opens the modal via data-lk-open-login.
		$href      = $logged_in ? esc_url( $cfg['logged_in_url'] ) : '#';
		$aria      = $logged_in ? esc_attr__( 'Go to dashboard', 'learnkit' ) : esc_attr__( 'Sign in', 'learnkit' );
		$svg       = '<svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2Zm0 3.6a3.36 3.36 0 1 1 0 6.72 3.36 3.36 0 0 1 0-6.72ZM12 19.2c-2.27 0-4.31-1.16-5.49-2.94.39-1.55 3.12-2.4 5.49-2.4s5.1.85 5.49 2.4A6.55 6.55 0 0 1 12 19.2Z"/></svg>';
		$open_attr = $logged_in ? ' rel="nofollow"' : ' role="button" data-lk-open-login="1" rel="nofollow"';

		// Skip emitting the fallback when a server-side path already injected.
		if ( self::has_injected() ) return;

		// Standalone icon (anchor, not <li>) so it sits next to the menu instead of
		// being subject to the menu's flex-wrap calculation; the list item is used
		// only if no nav element is found. Printed here (wp_footer priority 99).
		wp_add_inline_script(
			'learnkit-menu-login-fallback',
			'var learnkitMenuLoginFallback = ' . wp_json_encode(
				[
					'solo' => '<a href="' . $href . '" class="lk-menu-login-link lk-menu-login-link--solo lk-menu-login-item lk-nav-action" aria-label="' . $aria . '"' . $open_attr . '><span class="lk-menu-login-circle">' . $svg . '</span></a>',
					'item' => '<li class="menu-item lk-menu-login-item"><a href="' . $href . '" class="lk-menu-login-link" aria-label="' . $aria . '"' . $open_attr . '><span class="lk-menu-login-circle">' . $svg . '</span></a></li>',
				]
			) . ';',
			'before'
		);
		wp_print_scripts( 'learnkit-menu-login-fallback' );
	}

	public function render_modal(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}
		if ( $this->rendered_modal || is_user_logged_in() ) {
			return;
		}
		$this->rendered_modal = true;

		$nonce            = wp_create_nonce( 'learnkit_auth_nonce' );
		$ajax_url         = esc_url( admin_url( 'admin-ajax.php' ) );
		$dashboard_url    = esc_url( learnkit_dashboard_url() );
		$lostpassword_url = function_exists( 'wp_lostpassword_url' ) ? esc_url( wp_lostpassword_url() ) : '';
		?>
		<div id="lk-login-modal" class="lk-login-modal" role="dialog" aria-modal="true" aria-labelledby="lk-login-modal-title">
			<div class="lk-login-modal__dialog">
				<button type="button" class="lk-login-modal__close" aria-label="<?php esc_attr_e( 'Close', 'learnkit' ); ?>" data-lk-close>&times;</button>

				<div class="lk-login-modal__tabs" role="tablist">
					<button type="button" class="lk-login-modal__tab is-active" data-lk-tab="login" role="tab"><?php esc_html_e( 'Sign In', 'learnkit' ); ?></button>
					<button type="button" class="lk-login-modal__tab"            data-lk-tab="register" role="tab"><?php esc_html_e( 'Register', 'learnkit' ); ?></button>
				</div>

				<!-- ── Login ─────────────────────────────────────────── -->
				<div class="lk-login-modal__panel is-active" data-lk-panel="login">
					<h3 id="lk-login-modal-title"><?php esc_html_e( 'Welcome back', 'learnkit' ); ?></h3>
					<div class="lk-login-modal__notice" data-lk-notice="login"></div>
					<form data-lk-form="login" novalidate>
						<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
						<label for="lk-mli-log"><?php esc_html_e( 'Username or Email', 'learnkit' ); ?></label>
						<input type="text" id="lk-mli-log" name="log" required autocomplete="username">

						<label for="lk-mli-pwd"><?php esc_html_e( 'Password', 'learnkit' ); ?></label>
						<input type="password" id="lk-mli-pwd" name="pwd" required autocomplete="current-password">

						<?php if ( $lostpassword_url ) : ?>
						<div class="lk-login-modal__forgot"><a href="<?php echo esc_url( $lostpassword_url ); ?>"><?php esc_html_e( 'Forgot password?', 'learnkit' ); ?></a></div>
						<?php endif; ?>

						<button type="submit" class="lk-login-modal__submit"><?php esc_html_e( 'Sign In', 'learnkit' ); ?></button>
					</form>
				</div>

				<!-- ── Register ──────────────────────────────────────── -->
				<div class="lk-login-modal__panel" data-lk-panel="register">
					<h3><?php esc_html_e( 'Create your account', 'learnkit' ); ?></h3>
					<div class="lk-login-modal__notice" data-lk-notice="register"></div>
					<?php if ( ! get_option( 'users_can_register' ) ) : ?>
						<p style="color:#475569;font-size:14px;"><?php esc_html_e( 'Registration is currently disabled. Please contact the site administrator.', 'learnkit' ); ?></p>
					<?php else : ?>
					<form data-lk-form="register" novalidate>
						<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
						<input type="hidden" name="role" value="learnkit_student">

						<div class="lk-login-modal__row">
							<div>
								<label for="lk-mli-fn"><?php esc_html_e( 'First Name', 'learnkit' ); ?></label>
								<input type="text" id="lk-mli-fn" name="first_name" required>
							</div>
							<div>
								<label for="lk-mli-ln"><?php esc_html_e( 'Last Name', 'learnkit' ); ?></label>
								<input type="text" id="lk-mli-ln" name="last_name">
							</div>
						</div>

						<label for="lk-mli-em"><?php esc_html_e( 'Email', 'learnkit' ); ?></label>
						<input type="email" id="lk-mli-em" name="email" required autocomplete="email">

						<label for="lk-mli-rpwd"><?php esc_html_e( 'Password', 'learnkit' ); ?></label>
						<input type="password" id="lk-mli-rpwd" name="password" required autocomplete="new-password">

						<label for="lk-mli-rpwd2"><?php esc_html_e( 'Confirm Password', 'learnkit' ); ?></label>
						<input type="password" id="lk-mli-rpwd2" name="password_confirm" required autocomplete="new-password">

						<button type="submit" class="lk-login-modal__submit"><?php esc_html_e( 'Create Account', 'learnkit' ); ?></button>
					</form>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
		wp_enqueue_script( 'learnkit-login-modal' );
		wp_add_inline_script(
			'learnkit-login-modal',
			'var learnkitLoginModal = ' . wp_json_encode(
				[
					'ajaxUrl'      => $ajax_url,
					'dashboardUrl' => $dashboard_url,
				]
			) . ';',
			'before'
		);
	}

	/**
	 * Register the module's scripts and the icon / modal styles. The styles
	 * carry the configured colors and size as inline CSS and are enqueued last
	 * so they print after the other stylesheets, where the block used to print.
	 */
	public function enqueue_assets(): void {
		wp_register_script( 'learnkit-nav-actions', LEARNKIT_PLUGIN_URL . 'public/js/learnkit-nav-actions.js', [], LEARNKIT_VERSION, true );
		wp_register_script( 'learnkit-menu-login-fallback', LEARNKIT_PLUGIN_URL . 'public/js/learnkit-menu-login-fallback.js', [], LEARNKIT_VERSION, true );
		wp_register_script( 'learnkit-login-modal', LEARNKIT_PLUGIN_URL . 'public/js/learnkit-login-modal.js', [], LEARNKIT_VERSION, true );

		if ( ! $this->is_enabled() ) {
			return;
		}
		wp_register_style( 'learnkit-menu-login-icon', false, [], LEARNKIT_VERSION );
		wp_enqueue_style( 'learnkit-menu-login-icon' );
		wp_add_inline_style( 'learnkit-menu-login-icon', $this->styles_css() );
	}
}