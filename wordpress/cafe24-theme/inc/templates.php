<?php
/**
 * Page template registration helpers.
 *
 * @package Cafe24
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register custom page templates.
 *
 * @param array<string, string> $templates Templates map.
 * @return array<string, string>
 */
function cafe24_theme_register_templates( array $templates ): array {
	$templates['templates/menu.php']   = __( 'Cafe 24 Menu', 'cafe24' );
	$templates['templates/staff.php']  = __( 'Cafe 24 Staff', 'cafe24' );
	$templates['templates/ui-lab.php'] = __( 'Cafe 24 UI Lab (debug)', 'cafe24' );
	return $templates;
}
add_filter( 'theme_page_templates', 'cafe24_theme_register_templates' );

/**
 * Resolve UI locale: valid ?lang= first, otherwise WP locale.
 */
function cafe24_theme_resolve_locale(): string {
	return 'fa';
}

/**
 * Shared bootstrap for public React shells.
 *
 * @param string $entry menu|staff|ui-lab.
 * @return array<string, mixed>
 */
function cafe24_theme_public_bootstrap( string $entry ): array {
	$staff_page = get_page_by_path( 'staff' );
	$staff_url = $staff_page ? get_permalink( $staff_page ) : home_url( '/staff/' );
	$settings = class_exists( '\Cafe24\Settings' ) ? \Cafe24\Settings::all() : array();
	$panel_theme = 'light';
	if ( 'staff' === $entry && is_user_logged_in() && class_exists( '\Cafe24\User_Preferences' ) ) {
		$panel_theme = \Cafe24\User_Preferences::get_theme( get_current_user_id() );
	}
	return array(
		'logoutUrl' => html_entity_decode( wp_logout_url( $staff_url ), ENT_QUOTES, 'UTF-8' ),
		'restUrl'      => esc_url_raw( rest_url( 'cafe24/v1/' ) ),
		'nonce'        => wp_create_nonce( 'wp_rest' ),
		'locale'       => cafe24_theme_resolve_locale(),
		'theme'        => $panel_theme,
		'brandNameFa'  => $settings['brand_name_fa'] ?? 'کافه ۲۴',
		'brandNameEn'  => $settings['brand_name_en'] ?? 'Cafe 24',
		'entry'        => $entry,
		'userId' => get_current_user_id(),
		'canDeleteOrders' => class_exists( '\Cafe24\Orders\Orders' ) && \Cafe24\Orders\Orders::can_delete(),
		'pluginActive' => cafe24_theme_plugin_active(),
		'homeUrl'      => home_url( '/' ),
		'staffUrl'     => $staff_url,
		'themeUrl'     => CAFE24_THEME_URI,
		'capabilities' => class_exists( '\Cafe24\Capabilities' ) ? \Cafe24\Capabilities::current() : array(),
		'logoUrl' => CAFE24_THEME_URI . '/assets/brand/logo.webp',
		'usersUrl' => is_user_logged_in() && current_user_can( 'manage_options' ) && current_user_can( 'edit_users' ) ? admin_url( 'users.php?role=waiter' ) : null,
		'profileUrl' => is_user_logged_in() ? admin_url( 'profile.php' ) : null,
		'androidApkUrl' => defined( 'CAFE24_CORE_DIR' ) && is_file( CAFE24_CORE_DIR . 'assets/android/cafe24.apk' ) ? CAFE24_CORE_URL . 'assets/android/cafe24.apk' : null,
		'androidManageApkUrl' => defined( 'CAFE24_CORE_DIR' ) && is_file( CAFE24_CORE_DIR . 'assets/android/cafe24-manage.apk' ) ? CAFE24_CORE_URL . 'assets/android/cafe24-manage.apk' : null,
		'adminUrl' => admin_url( 'admin.php?page=cafe24' ),
		'manifestUrl'  => rest_url( 'cafe24/v1/pwa/manifest.webmanifest' ),
		'swUrl'        => rest_url( 'cafe24/v1/pwa/sw.js' ),
		'swScope'      => trailingslashit( (string) ( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' ) ),
	);
}
