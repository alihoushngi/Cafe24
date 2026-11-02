<?php
/**
 * Public catalog REST routes.
 *
 * @package Cafe24
 */

namespace Cafe24;

use Cafe24\Catalog\Categories;
use Cafe24\Catalog\Limits;
use Cafe24\Catalog\Products;
use Cafe24\Catalog\Revision;
use Cafe24\Support\Http;
use Cafe24\Support\Pagination;
use Cafe24\Support\Validation;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET /categories, /products, /products/{id}
 */
final class Rest_Catalog_Public {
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
			'/categories',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_categories' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/products',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_products' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/products/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_product' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_categories( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		$key  = Revision::cache_key( 'categories', array() );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return self::cached_response( $cached );
		}
		$data = Categories::list_public();
		set_transient( $key, array( 'data' => $data ), Limits::PUBLIC_CACHE_TTL );
		return self::cached_response( array( 'data' => $data ) );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function get_products( WP_REST_Request $request ) {
		$paging = Pagination::parse( $request->get_param( 'page' ), $request->get_param( 'per_page' ) );
		if ( is_wp_error( $paging ) ) {
			return $paging;
		}

		$params = array(
			'category_id' => $request->get_param( 'category_id' ),
			'search'      => $request->get_param( 'search' ),
			'page'        => $paging['page'],
			'per_page'    => $paging['per_page'],
			'offset'      => $paging['offset'],
		);

		// Reject unknown sort attempts early.
		if ( null !== $request->get_param( 'sort' ) && '' !== $request->get_param( 'sort' ) ) {
			$sort = Validation::sort_key( $request->get_param( 'sort' ), array( 'sort_order' ) );
			if ( is_wp_error( $sort ) ) {
				return $sort;
			}
		}

		$cache_params = array(
			'category_id' => $params['category_id'],
			'search'      => $params['search'],
			'page'         => $paging['page'],
			'per_page'     => $paging['per_page'],
		);
		$key    = Revision::cache_key( 'products', $cache_params );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return self::cached_response( $cached );
		}

		$result = Products::list_public( $params );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$body = array(
			'data' => $result['items'],
			'meta' => Pagination::meta( $paging['page'], $paging['per_page'], $result['total'] ),
		);
		set_transient( $key, $body, Limits::PUBLIC_CACHE_TTL );
		return self::cached_response( $body );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function get_product( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Product not found.', 'cafe24' ), 404 );
		}
		$key    = Revision::cache_key( 'product', array( 'id' => $id ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return self::cached_response( $cached );
		}
		$dto = Products::get_public( $id );
		if ( is_wp_error( $dto ) ) {
			return $dto;
		}
		$body = array( 'data' => $dto );
		set_transient( $key, $body, Limits::PUBLIC_CACHE_TTL );
		return self::cached_response( $body );
	}

	/**
	 * @param array<string, mixed> $body Body.
	 */
	private static function cached_response( array $body ): WP_REST_Response {
		$response = new WP_REST_Response( $body, 200 );
		$response->header( 'Cache-Control', 'public, max-age=' . Limits::PUBLIC_CACHE_TTL );
		$response->header( 'X-Cafe24-Catalog-Revision', (string) Revision::current() );
		return $response;
	}
}
