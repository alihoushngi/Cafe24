<?php
/**
 * Atomic rate limiter using c24_rate_limits.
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
 * Bucket identity is HMAC of a logical key; raw IP is not stored.
 */
final class Rate_Limiter {
	/**
	 * Attempt to consume one unit from a bucket.
	 *
	 * @param string $bucket_key Logical bucket key (no raw secrets in logs).
	 * @param int    $limit      Max count per window.
	 * @param int    $window_sec Window length seconds.
	 * @return true|\WP_Error
	 */
	public static function hit( string $bucket_key, int $limit, int $window_sec ) {
		global $wpdb;

		if ( $limit < 1 || $window_sec < 1 ) {
			return Http::error( 'configuration_error', __( 'Invalid rate limit configuration.', 'cafe24' ), 503 );
		}

		$table        = $wpdb->prefix . 'c24_rate_limits';
		$bucket_hash  = self::bucket_hash( $bucket_key );
		$now_ts       = time();
		$window_start = gmdate( 'Y-m-d H:i:s', $now_ts - ( $now_ts % $window_sec ) );
		$expires_at   = gmdate( 'Y-m-d H:i:s', strtotime( $window_start . ' UTC' ) + $window_sec );

		// Atomic upsert: reset count when window changes; otherwise increment.
		// Assign expires_at before window_start so IF() still sees the previous window.
		$sql = $wpdb->prepare(
			"INSERT INTO {$table} (bucket_hash, window_start, count, expires_at)
			VALUES (%s, %s, LAST_INSERT_ID(1), %s)
			ON DUPLICATE KEY UPDATE
				count = LAST_INSERT_ID(IF(window_start = VALUES(window_start), count + 1, 1)),
				expires_at = IF(window_start = VALUES(window_start), expires_at, VALUES(expires_at)),
				window_start = VALUES(window_start)",
			$bucket_hash,
			$window_start,
			$expires_at
		);

		$result = $wpdb->query( $sql );
		if ( false === $result ) {
			return Http::error( 'temporarily_unavailable', __( 'Rate limiter unavailable.', 'cafe24' ), 503 );
		}

		// Connection-local result of THIS atomic increment; another process cannot replace it.
		$count = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );

		if ( $count > $limit ) {
			$retry = max( 1, strtotime( $expires_at . ' UTC' ) - time() );
			return Http::error(
				'rate_limited',
				__( 'Too many requests.', 'cafe24' ),
				429,
				array( 'retry_after' => $retry )
			);
		}

		return true;
	}

	/**
	 * Network bucket from REMOTE_ADDR only (never trust X-Forwarded-For here).
	 */
	public static function network_bucket( string $scope ): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
		return $scope . '|' . $ip;
	}

	/**
	 * HMAC bucket hash; secret from WP salts (not stored with IP plaintext).
	 */
	public static function bucket_hash( string $bucket_key ): string {
		return hash_hmac( 'sha256', $bucket_key, wp_salt( 'nonce' ) );
	}

	/**
	 * Delete expired rate rows (bounded).
	 *
	 * @param int $limit Max rows to delete.
	 */
	public static function cleanup( int $limit = 500 ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'c24_rate_limits';
		$now   = DateTime::utc_now_mysql();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is prefix-controlled.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE expires_at < %s LIMIT %d",
				$now,
				max( 1, $limit )
			)
		);
		return is_int( $deleted ) ? $deleted : 0;
	}
}
