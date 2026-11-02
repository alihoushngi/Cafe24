<?php
/**
 * Plugin orchestrator.
 *
 * @package Cafe24
 */

namespace Cafe24;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
final class Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire hooks.
	 */
	public function init(): void {
		Capabilities::maybe_install();
		Settings::maybe_install();
		Migrator::maybe_migrate();

		Post_Types::register();
		Rest_Health::register();
		Rest_Config::register();
		Rest_Admin_Status::register();
		Assets::register();
		Admin_Page::register();
	}
}
