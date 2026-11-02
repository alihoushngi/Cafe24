<?php
/**
 * Staff REST authentication helpers.
 *
 * @package Cafe24
 */

namespace Cafe24\Security;

use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress cookie session + wp_rest nonce + capability.
 * Nonce alone is never sufficient.
 */
final class Staff_Auth {
	/**
	 * Permission callback factory.
	 *
	 * @param string $capability Required capability.
	 * @return callable
	 */
	public static function require_cap( string $capability ): callable {
		return static function () use ( $capability ) {
			return self::authorize( $capability );
		};
	}

	/**
	 * @param string $capability Capability.
	 * @return true|\WP_Error
	 */
	public static function authorize( string $capability ) {
		if ( ! is_user_logged_in() ) {
			return Http::error( 'auth_required', __( 'Authentication required.', 'cafe24' ), 401 );
		}

		$nonce = self::request_nonce();
		if ( ! is_string( $nonce ) || '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return Http::error( 'csrf_invalid', __( 'Invalid REST nonce.', 'cafe24' ), 403 );
		}

		if ( ! current_user_can( $capability ) ) {
			return Http::error( 'forbidden', __( 'Insufficient permissions.', 'cafe24' ), 403 );
		}

		return true;
	}

	/**
	 * Current actor user id from server session only.
	 */
	public static function actor_id(): int {
		return (int) get_current_user_id();
	}

	/**
	 * Read nonce from headers / request.
	 */
	private static function request_nonce(): ?string {
		if ( isset( $_SERVER['HTTP_X_WP_NONCE'] ) ) {
			return sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_X_WP_NONCE'] ) );
		}
		if ( isset( $_REQUEST['_wpnonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return sanitize_text_field( wp_unslash( (string) $_REQUEST['_wpnonce'] ) );
		}
		return null;
	}
}
