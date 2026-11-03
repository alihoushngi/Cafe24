<?php
/**
 * Template Name: Cafe 24 Staff
 *
 * @package Cafe24
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! is_user_logged_in() ) { auth_redirect(); exit; }
if ( ! current_user_can( 'c24_view_orders' ) && ! current_user_can( 'c24_handle_calls' ) ) { wp_die( esc_html__( 'دسترسی کارکنان لازم است / Staff access required.', 'cafe24' ), '', array( 'response' => 403 ) ); }
nocache_headers();
if ( cafe24_theme_plugin_active() ) { cafe24_theme_enqueue_entry( 'staff', cafe24_theme_public_bootstrap( 'staff' ) ); }
get_header();

if ( ! cafe24_theme_plugin_active() ) {
	echo '<main style="max-width:40rem;margin:2rem auto;padding:1.25rem;border:1px solid #d9d3e2;border-radius:16px;background:#fff;font-family:sans-serif;">';
	echo '<h1>' . esc_html__( 'کافه ۲۴ / Cafe 24', 'cafe24' ) . '</h1>';
	echo '<p>' . esc_html__( 'افزونه cafe24-core فعال نیست.', 'cafe24' ) . '</p>';
	echo '</main>';
	get_footer();
	return;
}

$assets = cafe24_theme_entry_assets( 'staff' );
if ( null === $assets || null === $assets['js'] ) {
	cafe24_theme_missing_build_notice( 'staff' );
	get_footer();
	return;
}


?>
<div id="cafe24-root"></div>
<?php
get_footer();
