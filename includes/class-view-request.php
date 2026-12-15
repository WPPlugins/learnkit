<?php
/**
 * Read-only request parameters for logged-in screens (admin lists and detail
 * screens, student / instructor dashboard tabs).
 *
 * Every filter, pagination value or object ID such a screen reads from the URL
 * comes from args(): it reads $_GET only inside that method, verifies the
 * `_lknonce` parameter for the screen's action before reading anything else,
 * and sanitizes each value by its schema type. Links and GET forms that target
 * those screens are built with url() / form_fields(), so they carry the nonce.
 *
 * A URL with parameters but no valid nonce (bookmarked, expired, tampered, made
 * for another user or screen):
 *  - list / filter screens ignore the parameters, show the defaults and a short
 *    "link expired" notice (notice());
 *  - detail screens (mode 'detail') stop with a 403 "This link has expired"
 *    page that links back to the list.
 * Authorization (\LearnKit\Core\Access) still runs afterwards in every screen.
 *
 * Public screens that guests see do not use this class (cached pages would
 * serve stale nonces); they read registered query vars instead.
 *
 * @package LearnKit\Core
 */

namespace LearnKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ViewRequest {

	/** Query parameter holding the nonce. */
	const FIELD = '_lknonce';

	/** @var string[] Screens whose parameters were dropped in this request (for notice()). */
	private static $expired = [];

	/**
	 * Nonce action of a screen.
	 *
	 * @param string $action Screen key, e.g. 'course-report'.
	 * @return string
	 */
	public static function nonce_action( string $action ): string {
		return 'learnkit_view_' . $action;
	}

	/**
	 * Read the screen's parameters.
	 *
	 * Schema: name => type, or name => [ type, default, allowed values ].
	 * Types: 'int' (absint), 'key' (sanitize_key), 'text' (sanitize_text_field),
	 * 'bool', 'date' (Y-m-d, else default), 'enum' (one of the allowed values,
	 * else default).
	 *
	 * @param array  $schema Parameters of the screen.
	 * @param string $action Screen key (see nonce_action()).
	 * @param string   $mode          'filter' (drop parameters on a bad nonce) or 'detail' (403 on a bad nonce).
	 * @param string   $back          For 'detail': the list URL offered on the 403 page.
	 * @param string[] $detail_params For 'filter': parameters that open a detail view; when one is present
	 *                                the request is handled as 'detail'.
	 * @return array name => sanitized value (defaults when absent or not verified).
	 */
	public static function args( array $schema, string $action, string $mode = 'filter', string $back = '', array $detail_params = [] ): array {
		$defaults = [];
		foreach ( $schema as $name => $def ) {
			$def               = (array) $def;
			$defaults[ $name ] = array_key_exists( 1, $def ) ? $def[1] : self::empty_value( (string) $def[0] );
		}

		// Presence only (nothing is read or used before the nonce below verifies).
		$present = false;
		foreach ( array_keys( $schema ) as $name ) {
			if ( isset( $_GET[ $name ] ) ) {
				$present = true;
				break;
			}
		}
		if ( ! $present ) {
			return $defaults;
		}
		foreach ( $detail_params as $name ) {
			if ( isset( $_GET[ $name ] ) ) {
				$mode = 'detail';
				break;
			}
		}

		// Parameters are present: they are used only with a valid nonce for this screen and user.
		if ( ! isset( $_GET[ self::FIELD ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET[ self::FIELD ] ) ), self::nonce_action( $action ) ) ) {
			if ( 'detail' === $mode ) {
				self::expired_page( $back );
			}
			self::$expired[ $action ] = true;
			return $defaults;
		}

		$out = $defaults;
		foreach ( $schema as $name => $def ) {
			if ( ! isset( $_GET[ $name ] ) || is_array( $_GET[ $name ] ) ) {
				continue;
			}
			$def          = (array) $def;
			$raw          = sanitize_text_field( wp_unslash( $_GET[ $name ] ) );
			$out[ $name ] = self::clean( $raw, (string) $def[0], $defaults[ $name ], (array) ( $def[2] ?? [] ) );
		}
		return $out;
	}

	/**
	 * Whether this request dropped the parameters of a screen (bad or missing nonce).
	 *
	 * @param string $action Screen key ('' = any screen).
	 * @return bool
	 */
	public static function expired( string $action = '' ): bool {
		return '' === $action ? (bool) self::$expired : ! empty( self::$expired[ $action ] );
	}

	/**
	 * The "link expired" notice for a list screen whose parameters were dropped
	 * ('' when nothing was dropped).
	 *
	 * @param string $action Screen key.
	 * @return string HTML.
	 */
	public static function notice( string $action ): string {
		if ( ! self::expired( $action ) ) {
			return '';
		}
		return '<div class="notice notice-warning lk-view-expired" role="status"><p>'
			. esc_html__( 'This link has expired. Filters were reset.', 'learnkit' )
			. '</p></div>';
	}

	/**
	 * A link to a screen with parameters, carrying the screen's nonce. Empty
	 * values are left out; without any parameter no nonce is added.
	 *
	 * @param string $base   Screen URL (may already hold its own `page` / `tab` routing argument).
	 * @param array  $args   Parameters.
	 * @param string $action Screen key.
	 * @return string Unescaped URL.
	 */
	public static function url( string $base, array $args, string $action ): string {
		$args = array_filter( $args, static fn( $v ) => null !== $v && '' !== $v && false !== $v );
		if ( ! $args ) {
			return remove_query_arg( self::FIELD, $base );
		}
		$args[ self::FIELD ] = wp_create_nonce( self::nonce_action( $action ) );
		return add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), $base );
	}

	/**
	 * Hidden fields for a GET filter form of a screen: the nonce and the routing
	 * arguments (admin `page`, dashboard `tab`, …).
	 *
	 * @param string $action  Screen key.
	 * @param array  $routing Routing arguments, e.g. [ 'page' => 'learnkit-lessons' ].
	 * @return string HTML.
	 */
	public static function form_fields( string $action, array $routing = [] ): string {
		$html = '<input type="hidden" name="' . esc_attr( self::FIELD ) . '" value="' . esc_attr( wp_create_nonce( self::nonce_action( $action ) ) ) . '">';
		foreach ( $routing as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		return $html;
	}

	/**
	 * Clean one value by type.
	 *
	 * @param string $raw      Already sanitize_text_field()-ed value.
	 * @param string $type     Schema type.
	 * @param mixed  $default  Default value.
	 * @param array  $allowed  Allowed values for 'enum'.
	 * @return mixed
	 */
	private static function clean( string $raw, string $type, $default, array $allowed ) {
		switch ( $type ) {
			case 'int':
				return absint( $raw );
			case 'key':
				return sanitize_key( $raw );
			case 'bool':
				return in_array( strtolower( $raw ), [ '1', 'true', 'yes', 'on' ], true );
			case 'date':
				return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : $default;
			case 'enum':
				return in_array( $raw, array_map( 'strval', $allowed ), true ) ? $raw : $default;
			default:
				return $raw;
		}
	}

	/**
	 * Default value of a type when the schema gives none.
	 *
	 * @param string $type Schema type.
	 * @return mixed
	 */
	private static function empty_value( string $type ) {
		if ( 'int' === $type ) {
			return 0;
		}
		return 'bool' === $type ? false : '';
	}

	/**
	 * Stop a detail screen whose link is not valid any more.
	 *
	 * @param string $back URL of the list screen.
	 */
	private static function expired_page( string $back ): void {
		$html = '<p>' . esc_html__( 'This link has expired. Please open the page again from the list.', 'learnkit' ) . '</p>';
		if ( '' !== $back ) {
			$html .= '<p><a class="button" href="' . esc_url( $back ) . '">' . esc_html__( 'Back to the list', 'learnkit' ) . '</a></p>';
		}
		wp_die( wp_kses_post( $html ), esc_html__( 'This link has expired', 'learnkit' ), [ 'response' => 403 ] );
	}
}
