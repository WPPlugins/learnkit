<?php
/**
 * REST API base — registers the learnkit/v1 namespace and base controller.
 *
 * @package LearnKit\Core
 */

namespace LearnKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RestAPI {

	const NAMESPACE = 'learnkit/v1';

	/**
	 * Register all REST routes.
	 * Additional routes are registered by individual module controllers.
	 */
	public function register_routes() {
		// Base ping endpoint — useful for connectivity checks. Public by design:
		// returns only a status flag and the plugin version.
		register_rest_route( self::NAMESPACE, '/ping', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'ping' ],
			'permission_callback' => '__return_true',
		] );
	}

	/**
	 * Filter: rest_request_before_callbacks. Path IDs of LearnKit routes come from the URL only.
	 *
	 * @param mixed            $response Response so far.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function guard_request( $response, $handler, $request ) {
		return Access::guard_rest_request( $response, $handler, $request );
	}

	/**
	 * GET learnkit/v1/ping
	 *
	 * @return WP_REST_Response
	 */
	public function ping() {
		return rest_ensure_response( [
			'status'  => 'ok',
			'version' => LEARNKIT_VERSION,
		] );
	}

	/**
	 * Permission callback: must be logged in.
	 *
	 * @return bool|WP_Error
	 */
	public static function require_login() {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error(
				'learnkit_rest_unauthorized',
				__( 'You must be logged in.', 'learnkit' ),
				[ 'status' => 401 ]
			);
		}
		return true;
	}

	/**
	 * Permission callback: must have a specific capability.
	 *
	 * @param string $cap
	 * @return callable
	 */
	public static function require_cap( $cap ) {
		return function() use ( $cap ) {
			if ( ! current_user_can( $cap ) ) {
				return new \WP_Error(
					'learnkit_rest_forbidden',
					__( 'You do not have permission to do this.', 'learnkit' ),
					[ 'status' => 403 ]
				);
			}
			return true;
		};
	}

	/**
	 * Standard success response.
	 *
	 * @param mixed  $data
	 * @param int    $status
	 * @return WP_REST_Response
	 */
	public static function success( $data = [], $status = 200 ) {
		return new \WP_REST_Response( [
			'success' => true,
			'data'    => $data,
		], $status );
	}

	/**
	 * Standard error response.
	 *
	 * @param string $code
	 * @param string $message
	 * @param int    $status
	 * @return WP_REST_Response
	 */
	public static function error( $code, $message, $status = 400 ) {
		return new \WP_REST_Response( [
			'success' => false,
			'code'    => $code,
			'message' => $message,
		], $status );
	}
}