<?php
/**
 * Public guest session routes.
 *
 * @package Cafe24
 */

namespace Cafe24;

use Cafe24\Support\Http;
use Cafe24\Tables\Sessions;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * POST /sessions/exchange, GET /session
 */
final class Rest_Sessions {
	/**
	 * Register.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Routes.
	 */
	public static function register_routes(): void {
		register_rest_route(
			'cafe24/v1',
			'/sessions/exchange',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'exchange' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/session',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_session' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function exchange( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$result = Sessions::exchange( $body );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return Http::success( $result );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_session( WP_REST_Request $request ) {
		unset( $request );
		$current = Sessions::current_public();
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		return Http::success( $current );
	}
}
