<?php
/**
 * Template Name: Cafe 24 UI Lab
 * Development showcase — blocked unless WP_DEBUG is enabled.
 *
 * @package Cafe24
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
	status_header( 404 );
	nocache_headers();
	wp_die(
		esc_html__( 'UI lab is only available when WP_DEBUG is enabled.', 'cafe24' ),
		esc_html__( 'Not Found', 'cafe24' ),
		array( 'response' => 404 )
	);
}

get_header();

if ( ! cafe24_theme_plugin_active() ) {
	echo '<main class="c24-wp-fallback" style="max-width:40rem;margin:2rem auto;padding:1rem;font-family:sans-serif;">';
	echo '<h1>' . esc_html__( 'کافه ۲۴ / Cafe 24', 'cafe24' ) . '</h1>';
	echo '<p>' . esc_html__( 'افزونه cafe24-core فعال نیست.', 'cafe24' ) . '</p>';
	echo '</main>';
	get_footer();
	return;
}

$assets = cafe24_theme_entry_assets( 'ui-lab' );
if ( null === $assets || null === $assets['js'] ) {
	cafe24_theme_missing_build_notice( 'ui-lab' );
	get_footer();
	return;
}

cafe24_theme_enqueue_entry( 'ui-lab', cafe24_theme_public_bootstrap( 'ui-lab' ) );
?>
<div id="cafe24-root"></div>
<?php
get_footer();
