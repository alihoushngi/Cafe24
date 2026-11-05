<?php
/**
 * Per-account staff/admin UI preferences (theme).
 *
 * @package Cafe24
 */

namespace Cafe24;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Authenticated user preferences — never global cafe settings.
 */
final class User_Preferences {
	public const META_THEME = 'cafe24_panel_theme';
	public const THEME_LIGHT = 'light';
	public const THEME_DARK  = 'dark';

	/**
	 * @return list<string>
	 */
	public static function allowed_themes(): array {
		return array( self::THEME_LIGHT, self::THEME_DARK );
	}

	public static function normalize_theme( mixed $value ): string {
		$theme = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		return in_array( $theme, self::allowed_themes(), true ) ? $theme : self::THEME_LIGHT;
	}

	public static function get_theme( int $user_id ): string {
		if ( $user_id < 1 ) {
			return self::THEME_LIGHT;
		}
		$raw = get_user_meta( $user_id, self::META_THEME, true );
		return self::normalize_theme( $raw );
	}

	/**
	 * @return true|\WP_Error
	 */
	public static function set_theme( int $user_id, mixed $value ) {
		if ( $user_id < 1 ) {
			return new \WP_Error( 'auth_required', __( 'Authentication required.', 'cafe24' ), array( 'status' => 401 ) );
		}
		if ( ! is_string( $value ) || ! in_array( strtolower( trim( $value ) ), self::allowed_themes(), true ) ) {
			return new \WP_Error(
				'invalid_theme',
				__( 'Theme must be light or dark.', 'cafe24' ),
				array( 'status' => 400, 'fields' => array( 'theme' ) )
			);
		}
		$theme = self::normalize_theme( $value );
		update_user_meta( $user_id, self::META_THEME, $theme );
		return true;
	}

	/**
	 * @return array{theme:string}
	 */
	public static function for_user( int $user_id ): array {
		return array(
			'theme' => self::get_theme( $user_id ),
		);
	}
}
