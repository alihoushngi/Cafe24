<?php
/**
 * Public config endpoint.
 *
 * @package Cafe24
 */

namespace Cafe24;

use Cafe24\Support\Http;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET /cafe24/v1/config — public allowlisted settings only.
 */
final class Rest_Config {
	/**
	 * Register routes.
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
			'/config',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_config' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 */
	public static function get_config( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		$response = new WP_REST_Response(
			array(
				'data' => Settings::public_config(),
			),
			200
		);
		// Public catalog-like config may be short-cached later; keep private for now until revision caching exists.
		return Http::private_no_store( $response );
	}
}
