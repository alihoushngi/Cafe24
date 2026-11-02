<?php
/**
 * Template Name: Cafe 24 Menu
 *
 * @package Cafe24
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( cafe24_theme_plugin_active() ) { cafe24_theme_enqueue_entry( 'menu', cafe24_theme_public_bootstrap( 'menu' ) ); }
get_header();

if ( ! cafe24_theme_plugin_active() ) {
	echo '<main style="max-width:40rem;margin:2rem auto;padding:1.25rem;border:1px solid #d9d3e2;border-radius:16px;background:#fff;font-family:sans-serif;">';
	echo '<h1>' . esc_html__( 'کافه ۲۴ / Cafe 24', 'cafe24' ) . '</h1>';
	echo '<p>' . esc_html__( 'افزونه cafe24-core فعال نیست. برای اتصال واقعی REST ابتدا افزونه را فعال کنید.', 'cafe24' ) . '</p>';
	echo '</main>';
	get_footer();
	return;
}

$assets = cafe24_theme_entry_assets( 'menu' );
if ( null === $assets || null === $assets['js'] ) {
	cafe24_theme_missing_build_notice( 'menu' );
	get_footer();
	return;
}


?>
<div id="cafe24-root"></div>
<?php
get_footer();
