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
	if ( isset( $_GET['lang'] ) ) {
		$lang = sanitize_key( wp_unslash( (string) $_GET['lang'] ) );
		if ( 'fa' === $lang || 'en' === $lang ) {
			return $lang;
		}
	}

	$locale = determine_locale();
	return ( is_string( $locale ) && 0 === strpos( $locale, 'en' ) ) ? 'en' : 'fa';
}

/**
 * Shared bootstrap for public React shells.
 *
 * @param string $entry menu|staff|ui-lab.
 * @return array<string, mixed>
 */
function cafe24_theme_public_bootstrap( string $entry ): array {
	return array(
		'restUrl'      => esc_url_raw( rest_url( 'cafe24/v1/' ) ),
		'nonce'        => wp_create_nonce( 'wp_rest' ),
		'locale'       => cafe24_theme_resolve_locale(),
		'theme'        => 'system',
		'brandNameFa'  => 'کافه ۲۴',
		'brandNameEn'  => 'Cafe 24',
		'entry'        => $entry,
		'pluginActive' => cafe24_theme_plugin_active(),
		'homeUrl'      => home_url( '/' ),
		'staffUrl'     => home_url( '/staff/' ),
		'themeUrl'     => CAFE24_THEME_URI,
		'manifestUrl'  => rest_url( 'cafe24/v1/pwa/manifest.webmanifest' ),
		'swUrl'        => rest_url( 'cafe24/v1/pwa/sw.js' ),
		'swScope'      => trailingslashit( (string) ( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' ) ),
	);
}
