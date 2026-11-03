<?php
/**
 * Table QR token encryption with OpenSSL; legacy sodium read support.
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
	 * Whether OpenSSL + valid key are available.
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
		$nonce  = random_bytes( 12 );
		$tag    = '';
		$cipher = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, 'cafe24-table-token-v1', 16 );
		if ( false === $cipher ) {
			return Http::error( 'configuration_error', __( 'Table token encryption failed.', 'cafe24' ), 503 );
		}
		$payload = 'gcm:' . base64_encode( $nonce . $tag . $cipher );
		return array(
			'ciphertext'   => $payload,
			'key_version'  => self::KEY_VERSION,
		);
	}

	/**
	 * Decrypt ciphertext payload.
	 *
	 * @param string $ciphertext gcm:Base64(nonce|tag|cipher), or legacy secretbox.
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
		$gcm = str_starts_with( $ciphertext, 'gcm:' );
		$raw = base64_decode( $gcm ? substr( $ciphertext, 4 ) : $ciphertext, true );
		if ( false === $raw || strlen( $raw ) < ( $gcm ? 28 : 40 ) ) {
			return Http::error( 'validation_error', __( 'Invalid ciphertext.', 'cafe24' ), 400 );
		}
		if ( $gcm ) {
			$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ), 'cafe24-table-token-v1' );
		} else {
			// ponytail: existing secretbox records need sodium until re-encrypted with the same token/key.
			if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
				return Http::error( 'configuration_error', __( 'Legacy table tokens need sodium for migration. Keep the original key and migrate before disabling sodium.', 'cafe24' ), 503 );
			}
			$plain = sodium_crypto_secretbox_open( substr( $raw, 24 ), substr( $raw, 0, 24 ), $key );
		}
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
		if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'openssl_decrypt' ) || ! in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			return Http::error( 'configuration_error', __( 'OpenSSL AES-256-GCM is required for table tokens.', 'cafe24' ), 503 );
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
		if ( false === $decoded || strlen( $decoded ) !== 32 ) {
			return Http::error(
				'configuration_error',
				__( 'CAFE24_TABLE_TOKEN_KEY must be base64 of 32 bytes.', 'cafe24' ),
				503
			);
		}

		return $decoded;
	}
}
