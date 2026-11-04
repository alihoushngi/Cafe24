<?php
/**
 * Cafe 24 theme bootstrap.
 *
 * @package Cafe24
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CAFE24_THEME_VERSION', '1.4.0' );
define( 'CAFE24_THEME_DIR', get_template_directory() );
define( 'CAFE24_THEME_URI', get_template_directory_uri() );

require_once CAFE24_THEME_DIR . '/inc/assets.php';
require_once CAFE24_THEME_DIR . '/inc/templates.php';

/**
 * Theme supports.
 */
function cafe24_theme_setup(): void {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	load_theme_textdomain( 'cafe24', CAFE24_THEME_DIR . '/languages' );
}
add_action( 'after_setup_theme', 'cafe24_theme_setup' );

/**
 * Whether cafe24-core is available.
 */
function cafe24_theme_plugin_active(): bool {
	return defined( 'CAFE24_CORE_VERSION' );
}
