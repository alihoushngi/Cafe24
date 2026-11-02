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
	<meta name="theme-color" content="#7c3aed">
	<link rel="manifest" href="<?php echo esc_url( CAFE24_THEME_URI . '/assets/dist/manifest.webmanifest' ); ?>">
	<link rel="apple-touch-icon" href="<?php echo esc_url( CAFE24_THEME_URI . '/assets/dist/icons/icon-192.svg' ); ?>">
	<script>
	(function () {
		try {
			var key = "cafe24.theme";
			var pref = localStorage.getItem(key);
			if (pref !== "light" && pref !== "dark" && pref !== "system") {
				pref = "system";
			}
			var resolved = pref === "system"
				? (window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light")
				: pref;
			document.documentElement.dataset.theme = resolved;
		} catch (e) {
			document.documentElement.dataset.theme = "light";
		}
	})();
	</script>
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
