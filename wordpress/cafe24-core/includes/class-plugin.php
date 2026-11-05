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
		Login::register();
		Capabilities::maybe_install();
		add_filter( 'user_has_cap', array( Capabilities::class, 'media_access' ), 10, 4 );
		add_filter( 'ajax_query_attachments_args', array( Capabilities::class, 'media_library_query' ) );
		Settings::maybe_install();
		Migrator::maybe_migrate();

		Post_Types::register();
		Catalog\Hooks::register();
		Rest_Health::register();
		Rest_Config::register();
		Rest_Admin_Status::register();
		Rest_Catalog_Public::register();
		Rest_Catalog_Admin::register();
		Rest_Sessions::register();
		Rest_Tables_Admin::register();
		Rest_Orders::register();
		Rest_Ops::register();
		Rest_Settings::register();
		Rest_Pwa::register();
		Assets::register();
		Admin_Page::register();
		Ops\Push_Delivery::register();
	}
}
