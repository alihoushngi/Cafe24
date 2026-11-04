<?php
/**
 * Base Cafe24 settings.
 *
 * @package Cafe24
 */

namespace Cafe24;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public-safe settings with defaults. No invented contact hours.
 */
final class Settings {
	public const OPTION = 'cafe24_settings';

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'brand_name_fa'       => 'کافه ۲۴',
			'brand_name_en'       => 'Cafe 24',
			'open'                => true,
			'currency'            => 'TOMAN',
			'timezone'            => 'Asia/Tehran',
			'supported_locales'   => array( 'fa', 'en' ),
			'catalog_revision'    => 1,
			'call_cooldown_sec'   => 60,
			'item_quantity_limit' => 5,
		);
	}

	/**
	 * Ensure option exists.
	 */
	public static function maybe_install(): void {
		$current = get_option( self::OPTION, null );
		if ( ! is_array( $current ) ) {
			add_option( self::OPTION, self::defaults(), '', true );
			return;
		}
		$merged = array_merge( self::defaults(), $current );
		// Never invent contact/hours fields.
		unset( $merged['phone'], $merged['address'], $merged['hours'] );
		if ( $merged !== $current ) {
			update_option( self::OPTION, $merged, true );
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$current = get_option( self::OPTION, array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}
		return array_merge( self::defaults(), $current );
	}

	/**
	 * Public config allowlist for GET /config.
	 *
	 * @return array<string, mixed>
	 */
	public static function public_config(): array {
		$all = self::all();
		return array(
			'brand_name_fa'     => (string) $all['brand_name_fa'],
			'brand_name_en'     => (string) $all['brand_name_en'],
			'open'              => (bool) $all['open'],
			'currency'          => 'TOMAN',
			'timezone'          => 'Asia/Tehran',
			'supported_locales' => array( 'fa', 'en' ),
			'catalog_revision'  => (int) $all['catalog_revision'],
		);
	}
}
