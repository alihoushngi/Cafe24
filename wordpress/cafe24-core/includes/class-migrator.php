<?php
/**
 * Versioned database migrations.
 *
 * @package Cafe24
 */

namespace Cafe24;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates operational tables with dynamic prefix. Non-destructive.
 *
 * MySQL/MariaDB DDL is not transactional; version is written only after success.
 */
final class Migrator {
	public const TARGET_VERSION = 2;
	public const OPTION_KEY     = 'cafe24_schema_version';
	public const LOCK_KEY       = 'cafe24_schema_migrate_lock';

	/**
	 * Run pending migrations if needed.
	 *
	 * @return true|\WP_Error
	 */
	public static function maybe_migrate() {
		$current = (int) get_option( self::OPTION_KEY, 0 );
		if ( $current >= self::TARGET_VERSION ) {
			return true;
		}
		return self::migrate();
	}

	/**
	 * Acquire lock and migrate to target version.
	 *
	 * @return true|\WP_Error
	 */
	public static function migrate() {
		global $wpdb;

		$lock = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::LOCK_KEY, 15 ) );
		if ( '1' !== (string) $lock ) {
			return new \WP_Error(
				'temporarily_unavailable',
				__( 'Schema migration is already running.', 'cafe24' ),
				array( 'status' => 503 )
			);
		}

		try {
			$current = (int) get_option( self::OPTION_KEY, 0 );
			if ( $current >= self::TARGET_VERSION ) {
				return true;
			}

			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			if ( $current < 1 ) {
				$result = self::migrate_to_1();
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				update_option( self::OPTION_KEY, 1, true );
			}

			if ( $current < 2 ) {
				$column = $wpdb->get_var( "SHOW COLUMNS FROM {$wpdb->prefix}c24_notification_deliveries LIKE 'claim_token'" );
				if ( ! $column && false === $wpdb->query( "ALTER TABLE {$wpdb->prefix}c24_notification_deliveries ADD claim_token CHAR(32) NULL" ) ) {
					return new \WP_Error( 'configuration_error', 'Could not upgrade push queue.', array( 'status' => 503 ) );
				}
				update_option( self::OPTION_KEY, 2, true );
			}
			return true;
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK_KEY ) );
		}
	}

	/**
	 * Initial schema.
	 *
	 * @return true|\WP_Error
	 */
	private static function migrate_to_1() {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		$sql = array();

		$sql[] = "CREATE TABLE {$p}c24_tables (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			label VARCHAR(191) NOT NULL,
			token_hash CHAR(64) NOT NULL,
			token_ciphertext TEXT NOT NULL,
			token_key_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
			active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY active_updated (active, updated_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}c24_sessions (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			table_id BIGINT UNSIGNED NOT NULL,
			secret_hash CHAR(64) NOT NULL,
			expires_at DATETIME NOT NULL,
			revoked_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY secret_hash (secret_hash),
			KEY table_id (table_id),
			KEY expires_at (expires_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}c24_orders (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			public_code VARCHAR(32) NOT NULL,
			session_id BIGINT UNSIGNED NOT NULL,
			table_id BIGINT UNSIGNED NOT NULL,
			table_label_snapshot VARCHAR(191) NOT NULL,
			status VARCHAR(32) NOT NULL,
			payment_status VARCHAR(32) NOT NULL DEFAULT 'unpaid',
			total_toman INT UNSIGNED NOT NULL,
			note TEXT NULL,
			idempotency_key VARCHAR(64) NOT NULL,
			request_hash CHAR(64) NOT NULL,
			version INT UNSIGNED NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY public_code (public_code),
			UNIQUE KEY session_idempotency (session_id, idempotency_key),
			KEY table_created (table_id, created_at),
			KEY status_created (status, created_at),
			KEY payment_created (payment_status, created_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}c24_order_items (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			order_id BIGINT UNSIGNED NOT NULL,
			product_id BIGINT UNSIGNED NULL,
			name_fa_snapshot VARCHAR(255) NOT NULL,
			name_en_snapshot VARCHAR(255) NOT NULL DEFAULT '',
			unit_price_toman INT UNSIGNED NOT NULL,
			quantity SMALLINT UNSIGNED NOT NULL,
			line_total_toman INT UNSIGNED NOT NULL,
			note VARCHAR(300) NULL,
			PRIMARY KEY  (id),
			KEY order_id (order_id)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}c24_events (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			order_id BIGINT UNSIGNED NULL,
			call_id BIGINT UNSIGNED NULL,
			actor_user_id BIGINT UNSIGNED NULL,
			type VARCHAR(64) NOT NULL,
			from_state VARCHAR(64) NULL,
			to_state VARCHAR(64) NULL,
			metadata TEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY order_event (order_id, id),
			KEY call_event (call_id, id)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}c24_settlements (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			order_id BIGINT UNSIGNED NOT NULL,
			amount_toman INT UNSIGNED NOT NULL,
			method VARCHAR(32) NOT NULL,
			actor_user_id BIGINT UNSIGNED NOT NULL,
			settled_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_id (order_id),
			KEY settled_at (settled_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}c24_calls (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			table_id BIGINT UNSIGNED NOT NULL,
			opened_by_session_id BIGINT UNSIGNED NOT NULL,
			status VARCHAR(32) NOT NULL,
			acknowledged_by BIGINT UNSIGNED NULL,
			created_at DATETIME NOT NULL,
			acknowledged_at DATETIME NULL,
			resolved_at DATETIME NULL,
			PRIMARY KEY  (id),
			KEY table_status (table_id, status),
			KEY created_at (created_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}c24_reviews (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			session_id BIGINT UNSIGNED NOT NULL,
			table_id BIGINT UNSIGNED NOT NULL,
			rating TINYINT UNSIGNED NOT NULL,
			body TEXT NULL,
			display_name VARCHAR(60) NULL,
			status VARCHAR(32) NOT NULL DEFAULT 'pending',
			created_at DATETIME NOT NULL,
			moderated_at DATETIME NULL,
			moderated_by BIGINT UNSIGNED NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY session_id (session_id),
			KEY status_created (status, created_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}c24_push_subscriptions (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL,
			endpoint_hash CHAR(64) NOT NULL,
			endpoint TEXT NOT NULL,
			p256dh TEXT NOT NULL,
			auth TEXT NOT NULL,
			created_at DATETIME NOT NULL,
			last_success_at DATETIME NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY endpoint_hash (endpoint_hash),
			KEY user_id (user_id)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}c24_notification_deliveries (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			event_id BIGINT UNSIGNED NOT NULL,
			subscription_id BIGINT UNSIGNED NOT NULL,
			status VARCHAR(32) NOT NULL,
			attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			next_attempt_at DATETIME NULL,
			locked_until DATETIME NULL,
			last_error_code VARCHAR(64) NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY event_subscription (event_id, subscription_id),
			KEY status_next (status, next_attempt_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$p}c24_rate_limits (
			bucket_hash CHAR(64) NOT NULL,
			window_start DATETIME NOT NULL,
			count INT UNSIGNED NOT NULL DEFAULT 0,
			expires_at DATETIME NOT NULL,
			PRIMARY KEY  (bucket_hash),
			KEY expires_at (expires_at)
		) {$charset};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		$missing = self::missing_tables();
		if ( ! empty( $missing ) ) {
			return new \WP_Error(
				'configuration_error',
				sprintf(
					/* translators: %s: table names */
					__( 'Failed to create Cafe24 tables: %s', 'cafe24' ),
					implode( ', ', $missing )
				),
				array( 'status' => 503 )
			);
		}

		return true;
	}

	/**
	 * List expected logical table suffixes.
	 *
	 * @return list<string>
	 */
	public static function expected_table_suffixes(): array {
		return array(
			'c24_tables',
			'c24_sessions',
			'c24_orders',
			'c24_order_items',
			'c24_events',
			'c24_settlements',
			'c24_calls',
			'c24_reviews',
			'c24_push_subscriptions',
			'c24_notification_deliveries',
			'c24_rate_limits',
		);
	}

	/**
	 * @return list<string>
	 */
	public static function missing_tables(): array {
		global $wpdb;
		$missing = array();
		foreach ( self::expected_table_suffixes() as $suffix ) {
			$table = $wpdb->prefix . $suffix;
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
			if ( $found !== $table ) {
				$missing[] = $suffix;
			}
		}
		return $missing;
	}

	/**
	 * Current installed schema version.
	 */
	public static function current_version(): int {
		return (int) get_option( self::OPTION_KEY, 0 );
	}
}
