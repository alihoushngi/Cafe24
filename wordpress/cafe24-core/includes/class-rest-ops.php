<?php
/**
 * Calls, reviews, reports, staff feed, push REST.
 *
 * @package Cafe24
 */

namespace Cafe24;

use Cafe24\Ops\Calls;
use Cafe24\Ops\Push;
use Cafe24\Ops\Reports;
use Cafe24\Ops\Reviews;
use Cafe24\Ops\Staff_Feed;
use Cafe24\Security\Staff_Auth;
use Cafe24\Support\Http;
use Cafe24\Support\Pagination;
use Cafe24\Support\Validation;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Operational REST routes (tasks 07–09).
 */
final class Rest_Ops {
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
			'/calls',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'create_call' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/calls/current',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'current_call' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/staff/calls/(?P<id>\d+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( self::class, 'patch_call' ),
				'permission_callback' => Staff_Auth::require_cap( Capabilities::HANDLE_CALLS ),
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/reviews',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'create_review' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/reviews/summary',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'review_summary' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/reviews/public',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'review_public' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/admin/reviews',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'admin_reviews' ),
				'permission_callback' => Staff_Auth::require_cap( Capabilities::MODERATE_REVIEWS ),
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/admin/reviews/(?P<id>\d+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( self::class, 'moderate_review' ),
				'permission_callback' => Staff_Auth::require_cap( Capabilities::MODERATE_REVIEWS ),
			)
		);

		$reports = Staff_Auth::require_cap( Capabilities::VIEW_REPORTS );
		register_rest_route( 'cafe24/v1', '/admin/reports/summary', array( 'methods' => 'GET', 'callback' => array( self::class, 'report_summary' ), 'permission_callback' => $reports ) );
		register_rest_route( 'cafe24/v1', '/admin/reports/products', array( 'methods' => 'GET', 'callback' => array( self::class, 'report_products' ), 'permission_callback' => $reports ) );
		register_rest_route( 'cafe24/v1', '/admin/reports/hourly', array( 'methods' => 'GET', 'callback' => array( self::class, 'report_hourly' ), 'permission_callback' => $reports ) );
		register_rest_route( 'cafe24/v1', '/admin/reports/export', array( 'methods' => 'GET', 'callback' => array( self::class, 'report_export' ), 'permission_callback' => $reports ) );

		register_rest_route(
			'cafe24/v1',
			'/staff/feed',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'staff_feed' ),
				'permission_callback' => static function () { return Staff_Auth::authorize( current_user_can( Capabilities::VIEW_ORDERS ) ? Capabilities::VIEW_ORDERS : Capabilities::HANDLE_CALLS ); },
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/staff/push-config',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'push_config' ),
				'permission_callback' => static function () { return Staff_Auth::authorize( current_user_can( Capabilities::VIEW_ORDERS ) ? Capabilities::VIEW_ORDERS : Capabilities::HANDLE_CALLS ); },
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/staff/push-subscriptions',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'push_subscribe' ),
				'permission_callback' => static function () { return Staff_Auth::authorize( current_user_can( Capabilities::VIEW_ORDERS ) ? Capabilities::VIEW_ORDERS : Capabilities::HANDLE_CALLS ); },
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/staff/push-subscriptions/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( self::class, 'push_unsubscribe' ),
				'permission_callback' => static function () { return Staff_Auth::authorize( current_user_can( Capabilities::VIEW_ORDERS ) ? Capabilities::VIEW_ORDERS : Capabilities::HANDLE_CALLS ); },
			)
		);

		register_rest_route( 'cafe24/v1', '/push/native-token', array(
			'methods' => 'POST',
			'permission_callback' => '__return_true',
			'callback' => static function ( WP_REST_Request $request ) {
				$result = Push::rotate_native( (array) $request->get_json_params() );
				return is_wp_error( $result ) ? $result : Http::success( $result );
			},
		) );

		$prefs_auth = static function () {
			return Staff_Auth::authorize(
				current_user_can( Capabilities::VIEW_ORDERS )
					? Capabilities::VIEW_ORDERS
					: ( current_user_can( Capabilities::HANDLE_CALLS ) ? Capabilities::HANDLE_CALLS : Capabilities::MANAGE_SETTINGS )
			);
		};
		register_rest_route(
			'cafe24/v1',
			'/staff/preferences',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_preferences' ),
					'permission_callback' => $prefs_auth,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( self::class, 'patch_preferences' ),
					'permission_callback' => $prefs_auth,
				),
			)
		);
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function create_call( WP_REST_Request $request ) {
		unset( $request );
		$result = Calls::create_from_guest();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$status = ! empty( $result['created'] ) ? 201 : 200;
		return Http::success( $result, $status );
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function current_call( WP_REST_Request $request ) {
		unset( $request );
		$cur = Calls::current_for_guest();
		return is_wp_error( $cur ) ? $cur : Http::success( $cur );
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function patch_call( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Call not found.', 'cafe24' ), 404 );
		}
		$body = $request->get_json_params();
		$status = is_array( $body ) ? (string) ( $body['status'] ?? '' ) : '';
		$dto = Calls::update_status( $id, $status );
		return is_wp_error( $dto ) ? $dto : Http::success( $dto );
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function create_review( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$dto = Reviews::create_from_guest( $body );
		return is_wp_error( $dto ) ? $dto : Http::success( $dto, 201 );
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response */
	public static function review_summary( WP_REST_Request $request ) {
		unset( $request );
		$response = new \WP_REST_Response( array( 'data' => Reviews::public_summary() ), 200 );
		$response->header( 'Cache-Control', 'public, max-age=60' );
		return $response;
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function review_public( WP_REST_Request $request ) {
		$paging = Pagination::parse( $request->get_param( 'page' ), $request->get_param( 'per_page' ) );
		if ( is_wp_error( $paging ) ) {
			return $paging;
		}
		$result = Reviews::public_list( $paging );
		$response = new \WP_REST_Response(
			array(
				'data' => $result['items'],
				'meta' => Pagination::meta( $paging['page'], $paging['per_page'], $result['total'] ),
			),
			200
		);
		$response->header( 'Cache-Control', 'public, max-age=60' );
		return $response;
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function admin_reviews( WP_REST_Request $request ) {
		$result = Reviews::list_admin(
			array(
				'page'     => $request->get_param( 'page' ),
				'per_page' => $request->get_param( 'per_page' ),
				'status'   => $request->get_param( 'status' ),
				'table_id' => $request->get_param( 'table_id' ),
				'from' => $request->get_param( 'from' ),
				'to' => $request->get_param( 'to' ),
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

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function moderate_review( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Review not found.', 'cafe24' ), 404 );
		}
		$body = $request->get_json_params();
		$status = is_array( $body ) ? (string) ( $body['status'] ?? '' ) : '';
		$dto = Reviews::moderate( $id, $status );
		return is_wp_error( $dto ) ? $dto : Http::success( $dto );
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function report_summary( WP_REST_Request $request ) {
		$data = Reports::summary( $request->get_params() );
		return is_wp_error( $data ) ? $data : Http::success( $data );
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function report_products( WP_REST_Request $request ) {
		$data = Reports::products( $request->get_params() );
		return is_wp_error( $data ) ? $data : Http::success( $data );
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function report_hourly( WP_REST_Request $request ) {
		$data = Reports::hourly( $request->get_params() );
		return is_wp_error( $data ) ? $data : Http::success( $data );
	}

	/**
	 * CSV export (no JSON envelope).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function report_export( WP_REST_Request $request ) {
		$result = Reports::export_csv( $request->get_params() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = new \WP_REST_Response( $result['body'], 200 );
		$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="' . $result['filename'] . '"' );
		return Http::private_no_store( $response );
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function staff_feed( WP_REST_Request $request ) {
		$data = Staff_Feed::feed( $request->get_param( 'after_event_id' ) );
		return is_wp_error( $data ) ? $data : Http::success( $data );
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response */
	public static function push_config( WP_REST_Request $request ) {
		unset( $request );
		return Http::success( Push::public_config() );
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function push_subscribe( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$dto = Push::subscribe( $body );
		return is_wp_error( $dto ) ? $dto : Http::success( $dto, 201 );
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function push_unsubscribe( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Subscription not found.', 'cafe24' ), 404 );
		}
		$ok = Push::unsubscribe( $id );
		return is_wp_error( $ok ) ? $ok : Http::success( array( 'deleted' => true ) );
	}

	/** Own-account UI preferences only (not global cafe settings). */
	public static function get_preferences( WP_REST_Request $request ) {
		unset( $request );
		$user_id = get_current_user_id();
		return Http::success( User_Preferences::for_user( $user_id ) );
	}

	/** @param WP_REST_Request $request Request. @return \WP_REST_Response|\WP_Error */
	public static function patch_preferences( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return Http::error( 'invalid_payload', __( 'Invalid preference payload.', 'cafe24' ), 400 );
		}
		$user_id = get_current_user_id();
		if ( array_key_exists( 'theme', $body ) ) {
			$result = User_Preferences::set_theme( $user_id, $body['theme'] );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return Http::success( User_Preferences::for_user( $user_id ) );
	}
}
