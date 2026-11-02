<?php
/**
 * Table QR token encryption with libsodium.
 *
 * @package Cafe24
 */

namespace Cafe24\Security;

use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encrypt/decrypt opaque table tokens for QR reprint.
 * Missing/invalid key fails closed for QR ops only — never invents a temporary key.
 */
final class Table_Token_Crypto {
	public const KEY_VERSION = 1;
	public const ENV_NAME    = 'CAFE24_TABLE_TOKEN_KEY';

	/**
	 * Whether sodium + valid key are available.
	 */
	public static function is_ready(): bool {
		return ! is_wp_error( self::load_key() );
	}

	/**
	 * Encrypt plaintext token.
	 *
	 * @param string $plaintext Token plaintext.
	 * @return array{ciphertext:string,key_version:int}|\WP_Error
	 */
	public static function encrypt( string $plaintext ) {
		$key = self::load_key();
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return Http::error( 'configuration_error', __( 'libsodium is required for table tokens.', 'cafe24' ), 503 );
		}

		$nonce      = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher     = sodium_crypto_secretbox( $plaintext, $nonce, $key );
		$payload    = base64_encode( $nonce . $cipher );
		return array(
			'ciphertext'   => $payload,
			'key_version'  => self::KEY_VERSION,
		);
	}

	/**
	 * Decrypt ciphertext payload.
	 *
	 * @param string $ciphertext Base64(nonce|cipher).
	 * @param int    $key_version Key version.
	 * @return string|\WP_Error
	 */
	public static function decrypt( string $ciphertext, int $key_version = self::KEY_VERSION ) {
		if ( $key_version !== self::KEY_VERSION ) {
			return Http::error( 'configuration_error', __( 'Unsupported table token key version.', 'cafe24' ), 503 );
		}
		$key = self::load_key();
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$raw = base64_decode( $ciphertext, true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return Http::error( 'validation_error', __( 'Invalid ciphertext.', 'cafe24' ), 400 );
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
		if ( false === $plain ) {
			return Http::error( 'validation_error', __( 'Ciphertext authentication failed.', 'cafe24' ), 400 );
		}
		return $plain;
	}

	/**
	 * One-way digest for lookup (independent from ciphertext).
	 */
	public static function hash_token( string $plaintext ): string {
		return hash( 'sha256', $plaintext );
	}

	/**
	 * Generate a new opaque table token (>=32 bytes entropy).
	 */
	public static function generate_token(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Load and validate key material from constant/env.
	 *
	 * @return string|\WP_Error Binary key.
	 */
	public static function load_key() {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return Http::error( 'configuration_error', __( 'libsodium extension is missing.', 'cafe24' ), 503 );
		}

		$raw = '';
		if ( defined( 'CAFE24_TABLE_TOKEN_KEY' ) && is_string( CAFE24_TABLE_TOKEN_KEY ) ) {
			$raw = CAFE24_TABLE_TOKEN_KEY;
		} elseif ( getenv( self::ENV_NAME ) ) {
			$raw = (string) getenv( self::ENV_NAME );
		}

		$raw = trim( $raw );
		if ( '' === $raw ) {
			return Http::error(
				'configuration_error',
				__( 'CAFE24_TABLE_TOKEN_KEY is not configured.', 'cafe24' ),
				503
			);
		}

		$decoded = base64_decode( $raw, true );
		if ( false === $decoded || strlen( $decoded ) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES ) {
			return Http::error(
				'configuration_error',
				__( 'CAFE24_TABLE_TOKEN_KEY must be base64 of 32 bytes.', 'cafe24' ),
				503
			);
		}

		return $decoded;
	}
}
