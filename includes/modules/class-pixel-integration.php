<?php
/**
 * Meta Pixel (Facebook Pixel) Integration
 *
 * Fires Pixel events for key LMS actions.
 * Pixel ID (learnkit_meta_pixel_id) set in Settings → Advanced → Analytics.
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PixelIntegration {

	// ── Hook Registration ─────────────────────────────────────────────────

	public function register_hooks( $loader ) {
		if ( ! get_option( 'learnkit_meta_pixel_id' ) ) {
			return; // No-op when not configured
		}

		$loader->add_action( 'wp_enqueue_scripts', $this, 'enqueue_pixel' );
		$loader->add_action( 'wp_head', $this, 'print_noscript_pixel' );

		$loader->add_action( 'learnkit_student_enrolled',  $this, 'on_enroll',         10, 3 );
		$loader->add_action( 'learnkit_order_completed',   $this, 'on_purchase',        10, 2 );
		$loader->add_action( 'wp_footer',                  $this, 'flush_events' );

		// ViewContent on course pages
		$loader->add_action( 'wp',                         $this, 'on_course_view' );
	}

	// ── Pixel Snippet ─────────────────────────────────────────────────────

	/**
	 * Meta Pixel base code: public/js/learnkit-meta-pixel.js in <head> with the
	 * pixel ID as data.
	 */
	public function enqueue_pixel() {
		$pixel_id = trim( (string) get_option( 'learnkit_meta_pixel_id' ) );
		// Numeric pixel IDs only (same pattern as the settings validator).
		if ( ! preg_match( '/^[0-9]{8,20}$/', $pixel_id ) || ! learnkit_is_tracking_allowed() ) return;
		// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NotInFooter -- the pixel base code belongs in <head> so PageView is tracked before the page renders, as before.
		wp_enqueue_script( 'learnkit-meta-pixel', LEARNKIT_PLUGIN_URL . 'public/js/learnkit-meta-pixel.js', [], LEARNKIT_VERSION, false );
		wp_add_inline_script( 'learnkit-meta-pixel', 'var learnkitMetaPixel = ' . wp_json_encode( [ 'pixelId' => $pixel_id ] ) . ';', 'before' );
	}

	/**
	 * The pixel's no-JavaScript fallback image.
	 */
	public function print_noscript_pixel() {
		$pixel_id = trim( (string) get_option( 'learnkit_meta_pixel_id' ) );
		// Numeric pixel IDs only (same pattern as the settings validator).
		if ( ! preg_match( '/^[0-9]{8,20}$/', $pixel_id ) || ! learnkit_is_tracking_allowed() ) return;
		?>
		<!-- LearnKit Meta Pixel -->
		<noscript><img height="1" width="1" style="display:none"
		  src="https://www.facebook.com/tr?id=<?php echo esc_attr( $pixel_id ); ?>&ev=PageView&noscript=1"
		/></noscript>
		<?php
	}

	// ── Event Queue ───────────────────────────────────────────────────────

	/** @var array */
	private static $queue = [];

	private static function queue( string $event_name, array $params = [] ) {
		self::$queue[] = [ 'name' => $event_name, 'params' => $params ];
	}

	/**
	 * Send queued events from wp_footer: public/js/learnkit-pixel-events.js with
	 * the events as data (printed with the footer scripts).
	 */
	public function flush_events() {
		if ( empty( self::$queue ) || ! learnkit_is_tracking_allowed() ) return;
		$events = array_map(
			fn( $ev ) => [
				'name'   => $ev['name'],
				'params' => (object) $ev['params'],
			],
			self::$queue
		);
		wp_enqueue_script( 'learnkit-pixel-events', LEARNKIT_PLUGIN_URL . 'public/js/learnkit-pixel-events.js', [], LEARNKIT_VERSION, true );
		wp_add_inline_script( 'learnkit-pixel-events', 'var learnkitPixelEvents = ' . wp_json_encode( $events ) . ';', 'before' );
	}

	// ── LMS Event Handlers ────────────────────────────────────────────────

	public function on_course_view() {
		if ( ! is_singular( 'learnkit_course' ) ) return;
		$course  = get_post();
		$price   = (float) get_post_meta( $course->ID, '_learnkit_price', true );
		$currency = strtoupper( get_option( 'learnkit_currency', 'USD' ) );

		self::queue( 'ViewContent', [
			'content_ids'  => [ 'course_' . $course->ID ],
			'content_name' => $course->post_title,
			'content_type' => 'product',
			'value'        => $price,
			'currency'     => $currency,
		] );
	}

	public function on_enroll( int $user_id, int $course_id, string $type ) {
		$course   = get_post( $course_id );
		$price    = (float) get_post_meta( $course_id, '_learnkit_price', true );
		$currency = strtoupper( get_option( 'learnkit_currency', 'USD' ) );

		self::queue( 'Lead', [
			'content_ids'  => [ 'course_' . $course_id ],
			'content_name' => $course ? $course->post_title : '',
			'value'        => $price,
			'currency'     => $currency,
		] );
	}

	public function on_purchase( int $order_id, array $order_data ) {
		$course   = get_post( $order_data['course_id'] ?? 0 );
		$currency = strtoupper( get_option( 'learnkit_currency', 'USD' ) );

		self::queue( 'Purchase', [
			'value'        => (float) ( $order_data['amount'] ?? 0 ),
			'currency'     => $currency,
			'content_ids'  => [ 'course_' . ( $order_data['course_id'] ?? '' ) ],
			'content_name' => $course ? $course->post_title : '',
			'content_type' => 'product',
		] );
	}
}