<?php
/** Cafe-branded entry point; authentication remains in WordPress core. */
namespace Cafe24;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Login {
	public static function register(): void {
		add_action( 'init', array( self::class, 'toolbar' ), -1 );
		add_filter( 'show_admin_bar', static function ( $show ) { return self::is_owner() && $show; }, PHP_INT_MAX );
		add_action( 'wp_loaded', array( self::class, 'route' ), 0 );
		add_filter( 'site_url', array( self::class, 'url' ), 10, 1 );
		add_filter( 'network_site_url', array( self::class, 'url' ), 10, 1 );
		add_filter( 'login_headerurl', static function () { return home_url( '/' ); } );
		add_filter( 'login_headertext', static function () { return 'کافه ۲۴'; } );
		add_filter( 'login_title', static function () { return 'ورود | کافه ۲۴'; } );
		add_action( 'login_enqueue_scripts', static function () {
			wp_enqueue_style( 'cafe24-login', CAFE24_CORE_URL . 'assets/login.css', array(), CAFE24_CORE_VERSION );
		} );
	}

	public static function is_owner(): bool {
		return 'blumy' === wp_get_current_user()->user_login;
	}

	public static function toolbar(): void {
		if ( self::is_owner() ) { return; }
		remove_action( 'init', '_wp_admin_bar_init', 0 );
		remove_action( 'wp_body_open', 'wp_admin_bar_render', 0 );
		remove_action( 'wp_footer', 'wp_admin_bar_render', 1000 );
		remove_action( 'in_admin_header', 'wp_admin_bar_render', 0 );
		add_action( 'admin_head', static function () {
			echo '<style>html.wp-toolbar{padding-top:0!important}#wpadminbar{display:none!important}</style>';
		} );
	}

	/** Rewrite only the core login filename, preserving action, nonce and redirect parameters. */
	public static function url( string $url ): string {
		return (string) preg_replace( '~/wp-login\.php(?=[?#]|$)~', '/login', $url );
	}

	public static function route(): void {
		$path = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH );
		$login_path = wp_parse_url( site_url( '/login' ), PHP_URL_PATH );
		if ( rtrim( (string) $path, '/' ) === rtrim( (string) $login_path, '/' ) ) {
			global $pagenow, $action, $error, $errors, $interim_login, $user_login;
			$pagenow = 'wp-login.php';
			nocache_headers();
			// Core handles login, logout, password reset, validation, cookies and safe redirects.
			require ABSPATH . 'wp-login.php';
			exit;
		}
		$core_path = wp_parse_url( rtrim( get_option( 'siteurl' ), '/' ) . '/wp-login.php', PHP_URL_PATH );
		if ( $path === $core_path ) {
			$query = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY );
			wp_safe_redirect( site_url( '/login', 'login' ) . ( $query ? '?' . $query : '' ), 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ? 307 : 302 );
			exit;
		}
	}
}
