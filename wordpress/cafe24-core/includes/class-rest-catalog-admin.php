<?php
/**
 * Admin catalog REST routes.
 *
 * @package Cafe24
 */

namespace Cafe24;

use Cafe24\Catalog\Categories;
use Cafe24\Catalog\Products;
use Cafe24\Security\Staff_Auth;
use Cafe24\Support\Http;
use Cafe24\Support\Pagination;
use Cafe24\Support\Validation;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin product/category CRUD under cookie + nonce + c24_manage_catalog.
 */
final class Rest_Catalog_Admin {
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
		$cap = Staff_Auth::require_cap( Capabilities::MANAGE_CATALOG );
		register_rest_route( 'cafe24/v1', '/admin/catalog/import-product', array(
			'methods' => 'POST',
			'permission_callback' => $cap,
			'callback' => static function ( WP_REST_Request $request ) {
				if ( strlen( $request->get_body() ) > 3000000 ) { return Http::error( 'validation_error', 'Import row too large.', 413 ); }
				$body = $request->get_json_params();
				if ( ! is_array( $body ) ) { return Http::error( 'validation_error', 'JSON object required.', 400 ); }
				$result = Catalog\Import::product( $body );
				return is_wp_error( $result ) ? $result : Http::success( $result );
			},
		) );

		register_rest_route(
			'cafe24/v1',
			'/admin/products',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'list_products' ),
					'permission_callback' => $cap,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'create_product' ),
					'permission_callback' => $cap,
				),
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/admin/products/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_product' ),
					'permission_callback' => $cap,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( self::class, 'patch_product' ),
					'permission_callback' => $cap,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( self::class, 'delete_product' ),
					'permission_callback' => $cap,
				),
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/admin/categories',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'list_categories' ),
					'permission_callback' => $cap,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'create_category' ),
					'permission_callback' => $cap,
				),
			)
		);

		register_rest_route(
			'cafe24/v1',
			'/admin/categories/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_category' ),
					'permission_callback' => $cap,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( self::class, 'patch_category' ),
					'permission_callback' => $cap,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( self::class, 'delete_category' ),
					'permission_callback' => $cap,
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function list_products( WP_REST_Request $request ) {
		$paging = Pagination::parse( $request->get_param( 'page' ), $request->get_param( 'per_page' ) );
		if ( is_wp_error( $paging ) ) {
			return $paging;
		}
		$result = Products::list_admin(
			array(
				'page'        => $paging['page'],
				'per_page'    => $paging['per_page'],
				'status'      => $request->get_param( 'status' ),
				'category_id' => $request->get_param( 'category_id' ),
				'available'   => $request->get_param( 'available' ),
				'search'      => $request->get_param( 'search' ),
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
	public static function create_product( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$created = Products::create( $body );
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		return Http::success( $created, 201 );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_product( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Product not found.', 'cafe24' ), 404 );
		}
		$dto = Products::get_admin( $id );
		return is_wp_error( $dto ) ? $dto : Http::success( $dto );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function patch_product( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Product not found.', 'cafe24' ), 404 );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$updated = Products::update( $id, $body );
		return is_wp_error( $updated ) ? $updated : Http::success( $updated );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function delete_product( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Product not found.', 'cafe24' ), 404 );
		}
		$deleted = Products::delete( $id );
		return is_wp_error( $deleted ) ? $deleted : Http::success( $deleted );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function list_categories( WP_REST_Request $request ) {
		$paging = Pagination::parse( $request->get_param( 'page' ), $request->get_param( 'per_page' ) );
		if ( is_wp_error( $paging ) ) {
			return $paging;
		}
		$active = $request->get_param( 'active' );
		$active_filter = null;
		if ( null !== $active && '' !== $active ) {
			$parsed = filter_var( $active, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			if ( null === $parsed ) {
				return Http::error( 'validation_error', __( 'Invalid active filter.', 'cafe24' ), 400, array( 'fields' => array( 'active' ) ) );
			}
			$active_filter = $parsed;
		}
		$result = Categories::list_admin(
			array(
				'page'     => $paging['page'],
				'per_page' => $paging['per_page'],
				'search'   => (string) ( $request->get_param( 'search' ) ?? '' ),
				'active'   => $active_filter,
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
	public static function create_category( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$created = Categories::create( $body );
		return is_wp_error( $created ) ? $created : Http::success( $created, 201 );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_category( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Category not found.', 'cafe24' ), 404 );
		}
		$dto = Categories::get_admin( $id );
		return is_wp_error( $dto ) ? $dto : Http::success( $dto );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function patch_category( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Category not found.', 'cafe24' ), 404 );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$updated = Categories::update( $id, $body );
		return is_wp_error( $updated ) ? $updated : Http::success( $updated );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function delete_category( WP_REST_Request $request ) {
		$id = Validation::positive_int_id( $request['id'] );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'not_found', __( 'Category not found.', 'cafe24' ), 404 );
		}
		$deleted = Categories::delete( $id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		return Http::success( array( 'deleted' => true ) );
	}
}
