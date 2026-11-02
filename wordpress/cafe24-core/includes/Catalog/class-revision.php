<?php
/**
 * Catalog revision bump + public cache keys.
 *
 * @package Cafe24
 */

namespace Cafe24\Catalog;

use Cafe24\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bumps catalog_revision and flushes public catalog transients.
 */
final class Revision {
	public const TRANSIENT_PREFIX = 'c24_cat_';

	/**
	 * Current revision from settings.
	 */
	public static function current(): int {
		$all = Settings::all();
		return max( 1, (int) $all['catalog_revision'] );
	}

	/**
	 * Increment revision and clear public catalog cache group.
	 */
	public static function bump(): int {
		$all = Settings::all();
		$next = max( 1, (int) $all['catalog_revision'] ) + 1;
		$all['catalog_revision'] = $next;
		update_option( Settings::OPTION, $all, true );
		self::flush_public_cache();
		return $next;
	}

	/**
	 * Delete known public catalog transient keys for current and previous revision.
	 */
	public static function flush_public_cache(): void {
		global $wpdb;
		$like = $wpdb->esc_like( '_transient_' . self::TRANSIENT_PREFIX ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		$like_timeout = $wpdb->esc_like( '_transient_timeout_' . self::TRANSIENT_PREFIX ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like_timeout ) );
	}

	/**
	 * Build a cache key including revision and filter fingerprint.
	 *
	 * @param string               $route Route name.
	 * @param array<string, mixed> $params Params.
	 */
	public static function cache_key( string $route, array $params ): string {
		ksort( $params );
		$raw = $route . '|' . self::current() . '|' . wp_json_encode( $params );
		return self::TRANSIENT_PREFIX . substr( hash( 'sha256', (string) $raw ), 0, 40 );
	}
}
