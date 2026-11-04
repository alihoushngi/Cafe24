<?php
/**
 * Guest + staff + admin order routes.
 *
 * @package Cafe24
 */

namespace Cafe24;

use Cafe24\Orders\Order_Status;
use Cafe24\Orders\Orders;
use Cafe24\Security\Staff_Auth;
use Cafe24\Support\Http;
use Cafe24\Support\Pagination;
use Cafe24\Support\Validation;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order REST surface for task 06.
 */
final class Rest_Orders {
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
			'/orders',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'create' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'list_mine' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/orders/(?P<code>[A-Za-z0-9]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_by_code' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/orders/by-key/(?P<key>[A-Za-z0-9\-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_by_key' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route( 'cafe24/v1', '/orders/(?P<code>[A-Za-z0-9]+)/items', array( 'methods' => 'PATCH', 'permission_callback' => '__return_true', 'callback' => static function ( WP_REST_Request $r ) { $dto = Orders::edit_from_guest( (string) $r['code'], (array) $r->get_json_params() ); return is_wp_error( $dto ) ? $dto : Http::success( $dto ); } ) );
		register_rest_route( 'cafe24/v1', '/admin/orders/(?P<id>\d+)/delete', array( 'methods' => 'POST', 'permission_callback' => Staff_Auth::require_cap( Capabilities::VIEW_ORDERS ), 'callback' => static function ( WP_REST_Request $r ) { $body = (array) $r->get_json_params(); $version = Validation::positive_int_id( $body['version'] ?? null ); if ( is_wp_error( $version ) ) { return $version; } $dto = Orders::delete_order( (int) $r['id'], $version ); return is_wp_error( $dto ) ? $dto : Http::success( $dto ); } ) );

		$view = Staff_Auth::require_cap( Capabilities::VIEW_ORDERS );
		$upd  = Staff_Auth::require_cap( Capabilities::UPDATE_ORDERS );
		$settle = Staff_Auth::require_cap( Capabilities::SETTLE_ORDERS );

		register_rest_route(
			'cafe24/v1',
			'/staff/orders',
			array(
				array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'staff_list' ),
				'permission_callback' => $view,
				),
				array(
					'methods' => 'POST',
					'callback' => array( self::class, 'staff_create' ),
					'permission_callback' => array( self::class, 'can_create' ),
				),
			)
		);
		register_rest_route( 'cafe24/v1', '/staff/order-tables', array(
			'methods' => 'GET',
			'callback' => array( self::class, 'order_tables' ),
			'permission_callback' => array( self::class, 'can_create' ),
		) );
		register_rest_route(
			'cafe24/v1',
			'/staff/orders/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'staff_get' ),
				'permission_callback' => $view,
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/staff/orders/(?P<id>\d+)/status',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( self::class, 'staff_status' ),
				'permission_callback' => $upd,
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/admin/orders',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'staff_list' ),
				'permission_callback' => $view,
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/admin/orders/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'staff_get' ),
				'permission_callback' => $view,
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/admin/orders/(?P<id>\d+)/settle',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'admin_settle' ),
				'permission_callback' => $settle,
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function can_create() {
		$auth = Staff_Auth::authorize( Capabilities::UPDATE_ORDERS );
		return is_wp_error( $auth ) ? $auth : Staff_Auth::authorize( Capabilities::VIEW_ORDERS );
	}

	/** Active labels only, without QR credentials or table-management privileges. */
	public static function order_tables() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT id, label FROM {$wpdb->prefix}c24_tables WHERE active=1 ORDER BY id", ARRAY_A );
		if ( null === $rows ) { return Http::error( 'temporarily_unavailable', 'Could not load tables.', 503 ); }
		return Http::success( array_map( static fn( $row ) => array( 'id' => (int) $row['id'], 'label' => $row['label'] ), $rows ) );
	}

	public static function staff_create( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) { return Http::error( 'validation_error', 'JSON object required.', 400 ); }
		$result = Orders::create_from_staff( $body, (string) $request->get_header( 'Idempotency-Key' ) );
		return is_wp_error( $result ) ? $result : Http::success( $result['order'], $result['created'] ? 201 : 200 );
	}

	public static function create( WP_REST_Request $request ) {
		$key = $request->get_header( 'Idempotency-Key' );
		if ( ! is_string( $key ) || '' === $key ) {
			return Http::error( 'validation_error', __( 'Idempotency-Key required.', 'cafe24' ), 400, array( 'fields' => array( 'Idempotency-Key' ) ) );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$result = Orders::create_from_guest( $body, $key );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$status = ! empty( $result['created'] ) ? 201 : 200;
		return Http::success( $result['order'], $status );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function list_mine( WP_REST_Request $request ) {
		$paging = Pagination::parse( $request->get_param( 'page' ), $request->get_param( 'per_page' ) );
		if ( is_wp_error( $paging ) ) {
			return $paging;
		}
		$result = Orders::list_for_guest_session( $paging );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return Http::success( $result['items'], 200, Pagination::meta( $paging['page'], $paging['per_page'], $result['total'] ) );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_by_code( WP_REST_Request $request ) {
		$code = (string) $request['code'];
		$dto  = Orders::get_for_guest_by_code( $code );
		return is_wp_error( $dto ) ? $dto : Http::success( $dto );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_by_key( WP_REST_Request $request ) {
		$dto = Orders::get_for_guest_by_key( (string) $request['key'] );
		return is_wp_error( $dto ) ? $dto : Http::success( $dto );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function staff_list( WP_REST_Request $request ) {
		$result = Orders::list_staff(
			array(
				'page'     => $request->get_param( 'page' ),
				'per_page' => $request->get_param( 'per_page' ),
				'status'   => $request->get_param( 'status' ),
				'table_id' => $request->get_param( 'table_id' ),
				'from'     => $request->get_param( 'from' ),
				'to'       => $request->get_param( 'to' ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$paging = Pagination::parse( $request->get_param( 'page' ), $request->get_param( 'per_page' ) );
		if ( is_wp_error( $paging ) ) {
			return $paging;
		}
		return Http::success( $result['items'], 200, Pagination::meta( $paging['page'], $paging['per_page'], $result['total'] ) );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function staff_get( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Order not found.', 'cafe24' ), 404 );
		}
		$dto = Orders::get_dto( $id );
		return is_wp_error( $dto ) ? $dto : Http::success( $dto );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function staff_status( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Order not found.', 'cafe24' ), 404 );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$status = Validation::enum( (string) ( $body['status'] ?? '' ), Order_Status::all(), 'status' );
		if ( is_wp_error( $status ) ) {
			return $status;
		}
		$version = Validation::positive_int_id( $body['version'] ?? null );
		if ( is_wp_error( $version ) ) {
			// version can be 1+; positive_int_id works. Allow version starting at 1.
			return Http::error( 'validation_error', __( 'Invalid version.', 'cafe24' ), 400, array( 'fields' => array( 'version' ) ) );
		}
		$dto = Orders::update_status( $id, $status, $version );
		return is_wp_error( $dto ) ? $dto : Http::success( $dto );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function admin_settle( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Order not found.', 'cafe24' ), 404 );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$version = Validation::positive_int_id( $body['version'] ?? null );
		if ( is_wp_error( $version ) ) {
			return Http::error( 'validation_error', __( 'Invalid version.', 'cafe24' ), 400, array( 'fields' => array( 'version' ) ) );
		}
		$result = Orders::settle( $id, (string) ( $body['method'] ?? '' ), $version );
		return is_wp_error( $result ) ? $result : Http::success( $result );
	}
}
