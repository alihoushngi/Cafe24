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
?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $cafe24_html_lang ); ?>" dir="<?php echo esc_attr( $cafe24_html_dir ); ?>">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="referrer" content="no-referrer">
	<meta name="theme-color" content="#172b4d">
	<script>document.documentElement.dataset.theme = "light";</script>
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
