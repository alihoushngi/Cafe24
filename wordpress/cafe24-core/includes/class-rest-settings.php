<?php
/**
 * Admin settings GET/PATCH.
 *
 * @package Cafe24
 */

namespace Cafe24;

use Cafe24\Security\Staff_Auth;
use Cafe24\Support\Http;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings for task 21 subset (usable from admin UI earlier).
 */
final class Rest_Settings {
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
		$cap = Staff_Auth::require_cap( Capabilities::MANAGE_SETTINGS );
		register_rest_route(
			'cafe24/v1',
			'/admin/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get' ),
					'permission_callback' => $cap,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( self::class, 'patch' ),
					'permission_callback' => $cap,
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 */
	public static function get( WP_REST_Request $request ) {
		unset( $request );
		$all = Settings::all();
		return Http::success(
			array(
				'brand_name_fa' => (string) $all['brand_name_fa'],
				'brand_name_en' => (string) $all['brand_name_en'],
				'open'          => (bool) $all['open'],
				'timezone'      => (string) $all['timezone'],
				'currency'      => 'TOMAN',
				'call_cooldown_sec' => (int) $all['call_cooldown_sec'],
				'item_quantity_limit' => (int) $all['item_quantity_limit'],
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 */
	public static function patch( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		foreach ( array( 'brand_name_fa', 'brand_name_en' ) as $key ) {
			if ( array_key_exists( $key, $body ) && ( ! is_string( $body[$key] ) || '' === trim( $body[$key] ) || mb_strlen( $body[$key] ) > 100 ) ) { return Http::error( 'validation_error', 'Brand name must be 1..100 characters.', 400, array( 'fields'=>array($key) ) ); }
		}
		if ( array_key_exists( 'open', $body ) && ! is_bool( $body['open'] ) ) { return Http::error( 'validation_error', 'Open must be boolean.', 400, array( 'fields'=>array('open') ) ); }
		if ( array_key_exists( 'call_cooldown_sec', $body ) && ( ! is_int( $body['call_cooldown_sec'] ) || $body['call_cooldown_sec'] < 0 || $body['call_cooldown_sec'] > 3600 ) ) { return Http::error( 'validation_error', 'Cooldown must be an integer from 0 to 3600.', 400, array( 'fields'=>array('call_cooldown_sec') ) ); }
		if ( array_key_exists( 'item_quantity_limit', $body ) && ( ! is_int( $body['item_quantity_limit'] ) || $body['item_quantity_limit'] < 1 || $body['item_quantity_limit'] > 99 ) ) { return Http::error( 'validation_error', 'سقف تعداد باید عدد صحیح بین ۱ تا ۹۹ باشد.', 400 ); }
		$all = Settings::all();
		if ( isset( $body['item_quantity_limit'] ) ) { $all['item_quantity_limit'] = $body['item_quantity_limit']; }
		if ( array_key_exists( 'brand_name_fa', $body ) ) {
			$all['brand_name_fa'] = sanitize_text_field( (string) $body['brand_name_fa'] );
		}
		if ( array_key_exists( 'brand_name_en', $body ) ) {
			$all['brand_name_en'] = sanitize_text_field( (string) $body['brand_name_en'] );
		}
		if ( array_key_exists( 'open', $body ) ) {
			$all['open'] = (bool) $body['open'];
		}
		if ( array_key_exists( 'call_cooldown_sec', $body ) ) {
			$n = (int) $body['call_cooldown_sec'];
			if ( $n >= 0 && $n <= 3600 ) {
				$all['call_cooldown_sec'] = $n;
			}
		}
		update_option( Settings::OPTION, $all, true );
		if ( array_key_exists( 'item_quantity_limit', $body ) ) { \Cafe24\Catalog\Revision::bump(); }
		return self::get( $request );
	}
}
