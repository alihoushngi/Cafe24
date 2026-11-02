<?php
/**
 * Guest table-session helpers (no public exchange yet).
 *
 * @package Cafe24
 */

namespace Cafe24\Security;

use Cafe24\Support\DateTime;
use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guest sessions are independent from WP login.
 * Secret is random; only hash is stored. Cookie holds opaque secret.
 */
final class Guest_Session {
	public const COOKIE_NAME     = 'cafe24_session';
	public const DEFAULT_TTL_SEC = 14400; // 4 hours.
	public const CSRF_HEADER     = 'X-Cafe24-CSRF';

	/**
	 * Create a session row for a table (CLI/tests/future exchange).
	 *
	 * @param int $table_id Table id.
	 * @param int $ttl_sec  TTL seconds.
	 * @return array{session_id:int,secret:string,expires_at:string,csrf_token:string}|\WP_Error
	 */
	public static function create_for_table( int $table_id, int $ttl_sec = self::DEFAULT_TTL_SEC ) {
		global $wpdb;

		if ( $table_id < 1 ) {
			return Http::error( 'validation_error', __( 'Invalid table.', 'cafe24' ), 400 );
		}

		$table = $wpdb->prefix . 'c24_tables';
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, active FROM {$table} WHERE id = %d", $table_id ),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return Http::error( 'not_found', __( 'Table not found.', 'cafe24' ), 404 );
		}
		if ( empty( $row['active'] ) ) {
			return Http::error( 'table_inactive', __( 'Table is inactive.', 'cafe24' ), 403 );
		}

		$secret = self::random_token( 32 );
		$hash   = self::hash_secret( $secret );
		$now    = DateTime::utc_now_mysql();
		$exp    = gmdate( 'Y-m-d H:i:s', time() + max( 60, $ttl_sec ) );

		$sessions = $wpdb->prefix . 'c24_sessions';
		$ok       = $wpdb->insert(
			$sessions,
			array(
				'table_id'    => $table_id,
				'secret_hash' => $hash,
				'expires_at'  => $exp,
				'created_at'  => $now,
			),
			array( '%d', '%s', '%s', '%s' )
		);

		if ( false === $ok ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not create session.', 'cafe24' ), 503 );
		}

		$session_id = (int) $wpdb->insert_id;
		$csrf       = self::csrf_token_for( $secret );

		return array(
			'session_id' => $session_id,
			'secret'     => $secret,
			'expires_at' => DateTime::mysql_utc_to_api( $exp ),
			'csrf_token' => $csrf,
		);
	}

	/**
	 * Issue session cookie for a plaintext secret.
	 */
	public static function set_cookie( string $secret, int $expires_at_ts ): void {
		$secure = is_ssl();
		if ( ! $secure && ! self::allow_insecure_localhost() ) {
			// Production-like HTTP: still set without Secure only when documented localhost exception applies.
			$secure = false;
		}

		$path = self::cookie_path();
		if ( ! headers_sent() ) {
			setcookie(
				self::COOKIE_NAME,
				$secret,
				array(
					'expires'  => $expires_at_ts,
					'path'     => $path,
					'secure'   => $secure,
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		$_COOKIE[ self::COOKIE_NAME ] = $secret;
	}

	/**
	 * Load current valid session from cookie.
	 *
	 * @return array<string, mixed>|\WP_Error|null Null when no cookie; WP_Error when expired/revoked/inactive.
	 */
	public static function current() {
		if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) || ! is_string( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return null;
		}
		$secret = (string) wp_unslash( $_COOKIE[ self::COOKIE_NAME ] );
		if ( strlen( $secret ) < 32 ) {
			return Http::error( 'session_expired', __( 'Session is invalid.', 'cafe24' ), 401 );
		}

		global $wpdb;
		$hash     = self::hash_secret( $secret );
		$sessions = $wpdb->prefix . 'c24_sessions';
		$tables   = $wpdb->prefix . 'c24_tables';

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT s.id, s.table_id, s.expires_at, s.revoked_at, t.active AS table_active, t.label AS table_label
				FROM {$sessions} s
				INNER JOIN {$tables} t ON t.id = s.table_id
				WHERE s.secret_hash = %s
				LIMIT 1",
				$hash
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return Http::error( 'session_expired', __( 'Session not found.', 'cafe24' ), 401 );
		}
		if ( ! empty( $row['revoked_at'] ) ) {
			return Http::error( 'session_expired', __( 'Session revoked.', 'cafe24' ), 401 );
		}
		if ( strtotime( $row['expires_at'] . ' UTC' ) <= time() ) {
			return Http::error( 'session_expired', __( 'Session expired.', 'cafe24' ), 401 );
		}
		if ( empty( $row['table_active'] ) ) {
			return Http::error( 'table_inactive', __( 'Table is inactive.', 'cafe24' ), 403 );
		}

		$row['secret']     = $secret;
		$row['csrf_token'] = self::csrf_token_for( $secret );
		return $row;
	}

	/**
	 * Require a valid guest session (fail-closed).
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function require_current() {
		$session = self::current();
		if ( null === $session ) {
			return Http::error( 'auth_required', __( 'Guest session required.', 'cafe24' ), 401 );
		}
		return $session;
	}

	/**
	 * CSRF token derived from session secret (not stored).
	 */
	public static function csrf_token_for( string $secret ): string {
		return hash_hmac( 'sha256', 'cafe24-csrf-v1', $secret . wp_salt( 'auth' ) );
	}

	/**
	 * Verify CSRF header against session.
	 *
	 * @param array<string, mixed> $session Session row with secret.
	 * @return true|\WP_Error
	 */
	public static function verify_csrf( array $session ) {
		$header = isset( $_SERVER['HTTP_X_CAFE24_CSRF'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_CAFE24_CSRF'] ) : '';
		if ( '' === $header || empty( $session['secret'] ) || ! is_string( $session['secret'] ) ) {
			return Http::error( 'csrf_invalid', __( 'CSRF token missing.', 'cafe24' ), 403 );
		}
		$expected = self::csrf_token_for( $session['secret'] );
		if ( ! hash_equals( $expected, $header ) ) {
			return Http::error( 'csrf_invalid', __( 'CSRF token invalid.', 'cafe24' ), 403 );
		}
		return true;
	}

	/**
	 * Full guest mutation gate: session + CSRF + origin.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function authorize_mutation() {
		$origin = Origin::assert_same_origin();
		if ( is_wp_error( $origin ) ) {
			return $origin;
		}
		$session = self::require_current();
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		$csrf = self::verify_csrf( $session );
		if ( is_wp_error( $csrf ) ) {
			return $csrf;
		}
		return $session;
	}

	/**
	 * Hash secret for DB lookup.
	 */
	public static function hash_secret( string $secret ): string {
		return hash( 'sha256', $secret );
	}

	/**
	 * Cryptographically secure token (hex).
	 */
	public static function random_token( int $bytes ): string {
		return bin2hex( random_bytes( max( 32, $bytes ) ) );
	}

	/**
	 * Cookie path derived from site home path (subdirectory safe).
	 */
	public static function cookie_path(): string {
		$home  = home_url( '/' );
		$parts = wp_parse_url( $home );
		$path  = ( is_array( $parts ) && ! empty( $parts['path'] ) ) ? (string) $parts['path'] : '/';
		if ( '' === $path || '/' !== substr( $path, 0, 1 ) ) {
			$path = '/';
		}
		return $path;
	}

	/**
	 * Documented localhost HTTP exception for local Docker/dev only.
	 */
	public static function allow_insecure_localhost(): bool {
		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( ! is_string( $host ) ) {
			return false;
		}
		$host = strtolower( $host );
		return in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true );
	}
}
