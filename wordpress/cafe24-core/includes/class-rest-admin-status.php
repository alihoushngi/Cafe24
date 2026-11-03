<?php
/**
 * Private schema/status endpoint for staff with manage_settings.
 *
 * @package Cafe24
 */

namespace Cafe24;

use Cafe24\Ops\Push_Delivery;
use Cafe24\Security\Staff_Auth;
use Cafe24\Security\Table_Token_Crypto;
use Cafe24\Support\Http;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Authenticated status for task-03 verification — no secrets.
 */
final class Rest_Admin_Status {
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
			'/admin/schema-status',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_status' ),
				'permission_callback' => Staff_Auth::require_cap( Capabilities::MANAGE_SETTINGS ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function get_status( WP_REST_Request $request ) {
		unset( $request );

		$missing = Migrator::missing_tables();
		$data    = array(
			'schema_version'      => Migrator::current_version(),
			'schema_target'       => Migrator::TARGET_VERSION,
			'roles_version'       => (int) get_option( 'cafe24_roles_version', 0 ),
			'tables_ok'           => empty( $missing ),
			'missing_tables'      => $missing,
			'sodium_available'    => function_exists( 'sodium_crypto_secretbox' ),
			'table_token_crypto'  => 'openssl-aes-256-gcm',
			'table_token_key_set' => Table_Token_Crypto::is_ready(),
			'actor_user_id'       => Staff_Auth::actor_id(),
			'push'                => Push_Delivery::health(),
		);

		return Http::success( $data );
	}
}
