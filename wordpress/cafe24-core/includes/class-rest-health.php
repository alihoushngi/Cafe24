<?php
/**
 * Public health endpoint.
 *
 * @package Cafe24
 */

namespace Cafe24;

use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Minimal public health route for foundation connectivity checks.
 */
final class Rest_Health {
	/**
	 * Register routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Route definitions.
	 */
	public static function register_routes(): void {
		register_rest_route(
			'cafe24/v1',
			'/health',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_health' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Health payload without secrets or private diagnostics.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function get_health( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );

		$response = new WP_REST_Response(
			array(
				'data' => array(
					'plugin'  => 'cafe24-core',
					'version' => CAFE24_CORE_VERSION,
					'status'  => 'ok',
					'time'    => gmdate( 'c' ),
				),
			),
			200
		);
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
}
