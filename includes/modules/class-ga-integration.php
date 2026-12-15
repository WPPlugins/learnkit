<?php
/**
 * Google Analytics 4 Integration
 *
 * Fires GA4 events via gtag() for key LMS actions.
 * Measurement ID (learnkit_ga4_measurement_id) set in Settings → Advanced → Analytics.
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GAIntegration {

	// ── Hook Registration ─────────────────────────────────────────────────

	public function register_hooks( $loader ) {
		if ( ! get_option( 'learnkit_ga4_measurement_id' ) ) {
			return; // No-op when not configured
		}

		// Enqueue gtag.js (async) + init snippet in <head>
		$loader->add_action( 'wp_enqueue_scripts', $this, 'enqueue_gtag' );
		$loader->add_filter( 'script_loader_tag',  $this, 'async_gtag_tag', 10, 2 );

		// Server-side event triggers → output inline JS via wp_footer
		$loader->add_action( 'learnkit_student_enrolled',    $this, 'on_enroll',          10, 4 );
		$loader->add_action( 'learnkit_order_completed',     $this, 'on_purchase',         10, 2 );
		$loader->add_action( 'learnkit_course_completed',    $this, 'on_course_complete',  10, 2 );
		$loader->add_action( 'learnkit_video_play_frontend', $this, 'on_video_play',       10, 2 );
		$loader->add_action( 'wp_footer',                    $this, 'flush_events' );
	}

	// ── gtag Snippet ─────────────────────────────────────────────────────

	public function enqueue_gtag() {
		$mid = strtoupper( trim( (string) get_option( 'learnkit_ga4_measurement_id' ) ) );
		// Same pattern as the settings validator, checked again at use: only a G-XXXXXXXX ID reaches the page.
		if ( ! preg_match( '/^G-[A-Z0-9]{4,15}$/', $mid ) || ! learnkit_is_tracking_allowed() ) return;

		// null version: no ?ver= on Google's URL. add_query_arg() does not encode values.
		wp_enqueue_script(
			'learnkit-gtag',
			add_query_arg( 'id', rawurlencode( $mid ), 'https://www.googletagmanager.com/gtag/js' ),
			[],
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- remote gtag.js; no ?ver= on Google's URL.
			false
		);
		wp_add_inline_script(
			'learnkit-gtag',
			'window.dataLayer = window.dataLayer || [];'
			. 'function gtag(){ dataLayer.push(arguments); }'
			. "gtag('js', new Date());"
			. "gtag('config', " . wp_json_encode( $mid ) . ', { send_page_view: true });'
		);
	}

	/**
	 * Add async to the gtag.js tag (no 'strategy' arg: WP 6.0 support).
	 */
	public function async_gtag_tag( $tag, $handle ) {
		if ( 'learnkit-gtag' !== $handle || str_contains( $tag, ' async' ) ) return $tag;
		return preg_replace( '/ src=/', ' async src=', $tag, 1 );
	}

	// ── Event Queue ───────────────────────────────────────────────────────

	/** @var array */
	private static $queue = [];

	private static function queue( string $event_name, array $params ) {
		self::$queue[] = [ 'name' => $event_name, 'params' => $params ];
	}

	/**
	 * Send queued events from wp_footer: public/js/learnkit-ga-events.js with
	 * the events as data (printed with the footer scripts).
	 */
	public function flush_events() {
		if ( empty( self::$queue ) || ! learnkit_is_tracking_allowed() ) return;
		wp_enqueue_script( 'learnkit-ga-events', LEARNKIT_PLUGIN_URL . 'public/js/learnkit-ga-events.js', [], LEARNKIT_VERSION, true );
		wp_add_inline_script( 'learnkit-ga-events', 'var learnkitGaEvents = ' . wp_json_encode( self::$queue ) . ';', 'before' );
	}

	// ── LMS Event Handlers ────────────────────────────────────────────────

	/**
	 * Fires on free enrollment or after paid enrollment succeeds.
	 *
	 * learnkit_student_enrolled passes ( user, course, enrollment ID, source ) from Enrollment::enroll() and
	 * ( user, course, source ) from the manual and free-enrollment paths; the method is the source in either form.
	 *
	 * @param int        $user_id   Student.
	 * @param int        $course_id Course.
	 * @param int|string $third     Enrollment ID, or the source.
	 * @param string     $source    Source (when the enrollment ID is passed third).
	 */
	public function on_enroll( $user_id, $course_id, $third = '', $source = '' ) {
		$course = get_post( (int) $course_id );
		if ( ! $course ) return;

		$method = '' !== (string) $source ? (string) $source : ( is_numeric( $third ) ? '' : (string) $third );
		self::queue( 'lk_enrollment', [
			'course_id'    => (int) $course_id,
			'course_title' => $course->post_title,
			'method'       => sanitize_key( $method ),
		] );
	}

	/**
	 * Fires when a paid order is completed.
	 * Sends GA4 `purchase` event.
	 */
	public function on_purchase( int $order_id, array $order_data ) {
		$course = get_post( $order_data['course_id'] ?? 0 );

		self::queue( 'purchase', [
			'transaction_id' => (string) $order_id,
			'value'          => (float) ( $order_data['amount'] ?? 0 ),
			'currency'       => strtoupper( get_option( 'learnkit_currency', 'USD' ) ),
			'items'          => [
				[
					'item_id'   => 'course_' . ( $order_data['course_id'] ?? '' ),
					'item_name' => $course ? $course->post_title : '',
					'price'     => (float) ( $order_data['amount'] ?? 0 ),
					'quantity'  => 1,
				],
			],
		] );
	}

	/**
	 * Fires when a student completes a course.
	 */
	public function on_course_complete( int $user_id, int $course_id ) {
		$course = get_post( $course_id );
		if ( ! $course ) return;

		self::queue( 'lk_course_complete', [
			'course_id'    => $course_id,
			'course_title' => $course->post_title,
		] );
	}

	/**
	 * Fires when a student plays a video.
	 * Expects the learnkit_video_play_frontend action to pass (lesson_id, video_url).
	 */
	public function on_video_play( int $lesson_id, string $video_url ) {
		$lesson = get_post( $lesson_id );

		self::queue( 'lk_video_play', [
			'lesson_id'    => $lesson_id,
			'lesson_title' => $lesson ? $lesson->post_title : '',
		] );
	}
}