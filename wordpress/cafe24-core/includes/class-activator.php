<?php
/**
 * Activation routines.
 *
 * @package Cafe24
 */

namespace Cafe24;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs on plugin activation. Never deletes data on deactivation.
 */
final class Activator {
	/**
	 * Activation callback.
	 */
	public static function activate(): void {
		Capabilities::install();
		Settings::maybe_install();
		$result = Migrator::migrate();
		if ( is_wp_error( $result ) ) {
			// Surface failure without claiming success; leave schema version untouched.
			update_option( 'cafe24_last_migration_error', $result->get_error_code(), false );
			return;
		}
		delete_option( 'cafe24_last_migration_error' );
		Post_Types::register_types();
		Ops\Push_Delivery::register();
		flush_rewrite_rules( false );
	}

	/**
	 * Deactivation: keep all data and roles; clear push cron only.
	 */
	public static function deactivate(): void {
		Ops\Push_Delivery::unschedule();
		flush_rewrite_rules( false );
	}
}
