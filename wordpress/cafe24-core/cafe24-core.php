<?php
/**
 * Plugin Name: Cafe 24 Core
 * Description: Core data, REST API, roles, and admin for Cafe 24. Keep enabled when switching themes.
 * Version: 1.4.6
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Author: Cafe 24
 * Text Domain: cafe24
 *
 * @package Cafe24
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CAFE24_CORE_VERSION', '1.4.6' );
define( 'CAFE24_CORE_FILE', __FILE__ );
define( 'CAFE24_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'CAFE24_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once CAFE24_CORE_DIR . 'includes/class-capabilities.php';
require_once CAFE24_CORE_DIR . 'includes/class-migrator.php';
require_once CAFE24_CORE_DIR . 'includes/class-settings.php';
require_once CAFE24_CORE_DIR . 'includes/class-user-preferences.php';
require_once CAFE24_CORE_DIR . 'includes/class-post-types.php';
require_once CAFE24_CORE_DIR . 'includes/class-activator.php';
require_once CAFE24_CORE_DIR . 'includes/Support/class-http.php';
require_once CAFE24_CORE_DIR . 'includes/Support/class-money.php';
require_once CAFE24_CORE_DIR . 'includes/Support/class-datetime.php';
require_once CAFE24_CORE_DIR . 'includes/Support/class-pagination.php';
require_once CAFE24_CORE_DIR . 'includes/Support/class-validation.php';
require_once CAFE24_CORE_DIR . 'includes/Security/class-origin.php';
require_once CAFE24_CORE_DIR . 'includes/Security/class-staff-auth.php';
require_once CAFE24_CORE_DIR . 'includes/Security/class-guest-session.php';
require_once CAFE24_CORE_DIR . 'includes/Security/class-rate-limiter.php';
require_once CAFE24_CORE_DIR . 'includes/Security/class-table-token-crypto.php';
require_once CAFE24_CORE_DIR . 'includes/Catalog/class-meta.php';
require_once CAFE24_CORE_DIR . 'includes/Catalog/class-limits.php';
require_once CAFE24_CORE_DIR . 'includes/Catalog/class-plain-text.php';
require_once CAFE24_CORE_DIR . 'includes/Catalog/class-media.php';
require_once CAFE24_CORE_DIR . 'includes/Catalog/class-revision.php';
require_once CAFE24_CORE_DIR . 'includes/Catalog/class-dto.php';
require_once CAFE24_CORE_DIR . 'includes/Catalog/class-hooks.php';
require_once CAFE24_CORE_DIR . 'includes/Catalog/class-categories.php';
require_once CAFE24_CORE_DIR . 'includes/Catalog/class-products.php';
require_once CAFE24_CORE_DIR . 'includes/Catalog/class-import.php';
require_once CAFE24_CORE_DIR . 'includes/Catalog/class-seed.php';
require_once CAFE24_CORE_DIR . 'includes/Tables/class-tables.php';
require_once CAFE24_CORE_DIR . 'includes/Tables/class-sessions.php';
require_once CAFE24_CORE_DIR . 'includes/Tables/class-seed-tables.php';
require_once CAFE24_CORE_DIR . 'includes/Orders/class-events.php';
require_once CAFE24_CORE_DIR . 'includes/Orders/class-order-status.php';
require_once CAFE24_CORE_DIR . 'includes/Orders/class-orders.php';
require_once CAFE24_CORE_DIR . 'includes/Ops/class-calls.php';
require_once CAFE24_CORE_DIR . 'includes/Ops/class-reviews.php';
require_once CAFE24_CORE_DIR . 'includes/Ops/class-reports.php';
require_once CAFE24_CORE_DIR . 'includes/Ops/class-staff-feed.php';
require_once CAFE24_CORE_DIR . 'includes/Ops/class-fcm.php';
require_once CAFE24_CORE_DIR . 'includes/Ops/class-push.php';
require_once CAFE24_CORE_DIR . 'includes/Ops/class-push-endpoint-guard.php';
require_once CAFE24_CORE_DIR . 'includes/Ops/class-push-delivery.php';
if ( file_exists( CAFE24_CORE_DIR . 'vendor/autoload.php' ) ) {
	require_once CAFE24_CORE_DIR . 'vendor/autoload.php';
}
require_once CAFE24_CORE_DIR . 'includes/class-plugin.php';
require_once CAFE24_CORE_DIR . 'includes/class-login.php';
require_once CAFE24_CORE_DIR . 'includes/class-rest-health.php';
require_once CAFE24_CORE_DIR . 'includes/class-rest-config.php';
require_once CAFE24_CORE_DIR . 'includes/class-rest-admin-status.php';
require_once CAFE24_CORE_DIR . 'includes/class-rest-catalog-public.php';
require_once CAFE24_CORE_DIR . 'includes/class-rest-catalog-admin.php';
require_once CAFE24_CORE_DIR . 'includes/class-rest-sessions.php';
require_once CAFE24_CORE_DIR . 'includes/class-rest-tables-admin.php';
require_once CAFE24_CORE_DIR . 'includes/class-rest-orders.php';
require_once CAFE24_CORE_DIR . 'includes/class-rest-ops.php';
require_once CAFE24_CORE_DIR . 'includes/class-rest-settings.php';
require_once CAFE24_CORE_DIR . 'includes/class-rest-pwa.php';
require_once CAFE24_CORE_DIR . 'includes/class-assets.php';
require_once CAFE24_CORE_DIR . 'admin/class-admin-page.php';

register_activation_hook( __FILE__, array( '\Cafe24\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\Cafe24\Activator', 'deactivate' ) );

/**
 * Boot the plugin.
 */
function cafe24_core_bootstrap(): void {
	\Cafe24\Plugin::instance()->init();
}
add_action( 'plugins_loaded', 'cafe24_core_bootstrap' );
