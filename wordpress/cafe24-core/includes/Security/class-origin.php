<?php
/**
 * Same-origin checks for guest mutations.
 *
 * @package Cafe24
 */

namespace Cafe24\Security;

use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compare Origin/Referer against site home (scheme + host + port).
 */
final class Origin {
	/**
	 * Validate mutation origin. Fail-closed when headers missing.
	 *
	 * @return true|\WP_Error
	 */
	public static function assert_same_origin() {
		$expected = self::site_origin();
		if ( '' === $expected ) {
			return Http::error( 'configuration_error', __( 'Site URL is not configured.', 'cafe24' ), 503 );
		}

		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? (string) wp_unslash( $_SERVER['HTTP_ORIGIN'] ) : '';
		if ( '' !== $origin ) {
			return self::origins_match( $origin, $expected )
				? true
				: Http::error( 'forbidden', __( 'Origin mismatch.', 'cafe24' ), 403 );
		}

		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) : '';
		if ( '' !== $referer ) {
			$parts = wp_parse_url( $referer );
			if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				return Http::error( 'forbidden', __( 'Invalid referer.', 'cafe24' ), 403 );
			}
			$ref_origin = self::build_origin( (string) $parts['scheme'], (string) $parts['host'], isset( $parts['port'] ) ? (int) $parts['port'] : null );
			return self::origins_match( $ref_origin, $expected )
				? true
				: Http::error( 'forbidden', __( 'Referer mismatch.', 'cafe24' ), 403 );
		}

		return Http::error( 'forbidden', __( 'Missing Origin/Referer.', 'cafe24' ), 403 );
	}

	/**
	 * Site origin string.
	 */
	public static function site_origin(): string {
		$home = home_url( '/' );
		$parts = wp_parse_url( $home );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		return self::build_origin( (string) $parts['scheme'], (string) $parts['host'], isset( $parts['port'] ) ? (int) $parts['port'] : null );
	}

	/**
	 * @param string   $scheme Scheme.
	 * @param string   $host Host.
	 * @param int|null $port Port.
	 */
	public static function build_origin( string $scheme, string $host, ?int $port ): string {
		$scheme = strtolower( $scheme );
		$host   = strtolower( $host );
		$default_port = ( 'https' === $scheme ) ? 443 : 80;
		if ( null === $port || $port === $default_port ) {
			return $scheme . '://' . $host;
		}
		return $scheme . '://' . $host . ':' . $port;
	}

	/**
	 * @param string $a Origin A.
	 * @param string $b Origin B.
	 */
	private static function origins_match( string $a, string $b ): bool {
		return hash_equals( strtolower( rtrim( $a, '/' ) ), strtolower( rtrim( $b, '/' ) ) );
	}
}
