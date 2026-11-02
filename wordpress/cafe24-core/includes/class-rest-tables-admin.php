<?php
/**
 * Admin tables / sessions REST.
 *
 * @package Cafe24
 */

namespace Cafe24;

use Cafe24\Security\Staff_Auth;
use Cafe24\Support\Http;
use Cafe24\Support\Pagination;
use Cafe24\Support\Validation;
use Cafe24\Tables\Sessions;
use Cafe24\Tables\Tables;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin table CRUD + QR payload + session revoke.
 */
final class Rest_Tables_Admin {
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
		$cap = Staff_Auth::require_cap( Capabilities::MANAGE_TABLES );

		register_rest_route(
			'cafe24/v1',
			'/admin/tables',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'list_tables' ),
					'permission_callback' => $cap,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'create_table' ),
					'permission_callback' => $cap,
				),
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/admin/tables/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_table' ),
					'permission_callback' => $cap,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( self::class, 'patch_table' ),
					'permission_callback' => $cap,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( self::class, 'archive_table' ),
					'permission_callback' => $cap,
				),
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/admin/tables/(?P<id>\d+)/rotate-token',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'rotate_token' ),
				'permission_callback' => $cap,
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/admin/tables/(?P<id>\d+)/revoke-sessions',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'revoke_sessions' ),
				'permission_callback' => $cap,
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/admin/tables/(?P<id>\d+)/qr-payload',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'qr_payload' ),
				'permission_callback' => $cap,
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/admin/tables/(?P<id>\d+)/sessions',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'list_sessions' ),
				'permission_callback' => $cap,
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/admin/sessions/(?P<id>\d+)/revoke',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'revoke_one' ),
				'permission_callback' => $cap,
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function list_tables( WP_REST_Request $request ) {
		$paging = Pagination::parse( $request->get_param( 'page' ), $request->get_param( 'per_page' ) );
		if ( is_wp_error( $paging ) ) {
			return $paging;
		}
		$result = Tables::list_admin(
			array(
				'page'     => $paging['page'],
				'per_page' => $paging['per_page'],
				'active'   => $request->get_param( 'active' ),
				'search'   => $request->get_param( 'search' ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return Http::success( $result['items'], 200, Pagination::meta( $paging['page'], $paging['per_page'], $result['total'] ) );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create_table( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$created = Tables::create( $body );
		return is_wp_error( $created ) ? $created : Http::success( $created, 201 );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_table( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Table not found.', 'cafe24' ), 404 );
		}
		$dto = Tables::get_admin( $id );
		return is_wp_error( $dto ) ? $dto : Http::success( $dto );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function patch_table( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Table not found.', 'cafe24' ), 404 );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$updated = Tables::update( $id, $body );
		return is_wp_error( $updated ) ? $updated : Http::success( $updated );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function archive_table( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Table not found.', 'cafe24' ), 404 );
		}
		$archived = Tables::archive( $id );
		return is_wp_error( $archived ) ? $archived : Http::success( $archived );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rotate_token( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Table not found.', 'cafe24' ), 404 );
		}
		$rotated = Tables::rotate_token( $id );
		return is_wp_error( $rotated ) ? $rotated : Http::success( $rotated );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function revoke_sessions( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Table not found.', 'cafe24' ), 404 );
		}
		$n = Sessions::revoke_all_for_table( $id );
		return Http::success( array( 'revoked' => $n ) );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function qr_payload( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Table not found.', 'cafe24' ), 404 );
		}
		$payload = Tables::qr_payload( $id );
		return is_wp_error( $payload ) ? $payload : Http::success( $payload );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function list_sessions( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Table not found.', 'cafe24' ), 404 );
		}
		$list = Sessions::list_active_for_table( $id );
		return is_wp_error( $list ) ? $list : Http::success( $list );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function revoke_one( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Session not found.', 'cafe24' ), 404 );
		}
		$ok = Sessions::revoke_session_id( $id );
		return is_wp_error( $ok ) ? $ok : Http::success( array( 'revoked' => true ) );
	}
}
