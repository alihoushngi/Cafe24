<?php
/**
 * Theme header shell.
 *
 * @package Cafe24
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cafe24_html_lang = cafe24_theme_resolve_locale();
$cafe24_html_dir  = 'fa' === $cafe24_html_lang ? 'rtl' : 'ltr';
$cafe24_boot_theme = 'light';
// Staff panel only: apply the authenticated user's preference before paint.
if ( is_page_template( 'templates/staff.php' ) && is_user_logged_in() && class_exists( '\Cafe24\User_Preferences' ) ) {
	$cafe24_boot_theme = \Cafe24\User_Preferences::get_theme( get_current_user_id() );
}
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $cafe24_html_lang ); ?>" dir="<?php echo esc_attr( $cafe24_html_dir ); ?>" data-theme="<?php echo esc_attr( $cafe24_boot_theme ); ?>">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="referrer" content="no-referrer">
	<meta name="theme-color" content="<?php echo 'dark' === $cafe24_boot_theme ? '#16141c' : '#fff0e5'; ?>">
	<script>document.documentElement.dataset.theme = <?php echo wp_json_encode( $cafe24_boot_theme ); ?>;</script>
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
