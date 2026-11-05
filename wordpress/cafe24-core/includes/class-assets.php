<?php
/**
 * Admin asset loading from Vite manifest.
 *
 * @package Cafe24
 */

namespace Cafe24;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads admin React bundle only on Cafe 24 admin screens.
 */
final class Assets {
	/**
	 * Hook registration.
	 */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_admin' ) );
		add_filter( 'script_loader_tag', array( self::class, 'module_script_tag' ), 100, 3 );
	}

	/**
	 * Read plugin Vite manifest.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function manifest(): ?array {
		$path = CAFE24_CORE_DIR . 'assets/dist/manifest.json';
		if ( ! is_readable( $path ) ) {
			return null;
		}

		$raw = file_get_contents( $path );
		if ( false === $raw ) {
			return null;
		}

		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Resolve admin entry assets.
	 *
	 * @return array{js:?string,css:array<int,string>}|null
	 */
	public static function admin_assets(): ?array {
		$manifest = self::manifest();
		if ( null === $manifest ) {
			return null;
		}

		$key = 'src/entries/admin.tsx';
		if ( ! isset( $manifest[ $key ] ) || ! is_array( $manifest[ $key ] ) ) {
			return null;
		}

		$item = $manifest[ $key ];
		$file = isset( $item['file'] ) && is_string( $item['file'] ) ? $item['file'] : null;
		$css = array();
		$seen = array();
		$visit = static function ( string $node ) use ( &$visit, &$css, &$seen, $manifest ): void {
			if ( isset( $seen[$node] ) || ! isset( $manifest[$node] ) ) { return; }
			$seen[$node] = true;
			foreach ( $manifest[$node]['imports'] ?? array() as $child ) { $visit( $child ); }
			foreach ( $manifest[$node]['css'] ?? array() as $asset ) {
				if ( is_string( $asset ) && ! in_array( $asset, $css, true ) ) { $css[] = $asset; }
			}
		};
		$visit( $key );

		return array(
			'js'  => $file,
			'css' => $css,
		);
	}

	/**
	 * Enqueue admin bundle only on plugin pages.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public static function enqueue_admin( string $hook_suffix ): void {
		if ( 'toplevel_page_cafe24' !== $hook_suffix ) {
			return;
		}

		$assets = self::admin_assets();
		if ( null === $assets || null === $assets['js'] ) {
			return;
		}

		if ( current_user_can( 'upload_files' ) ) { wp_enqueue_media(); }

		$base_uri = CAFE24_CORE_URL . 'assets/dist/';
		$handle   = 'cafe24-admin';

		foreach ( $assets['css'] as $index => $css_file ) {
			wp_enqueue_style(
				$handle . '-css-' . $index,
				$base_uri . ltrim( $css_file, '/' ),
				array(),
				CAFE24_CORE_VERSION
			);
		}

		wp_enqueue_script(
			$handle,
			$base_uri . ltrim( $assets['js'], '/' ),
			array( 'jquery' ),
			CAFE24_CORE_VERSION,
			true
		);

		$user_id = get_current_user_id();
		$panel_theme = class_exists( __NAMESPACE__ . '\\User_Preferences' )
			? User_Preferences::get_theme( $user_id )
			: 'light';
		$bootstrap = array(
			'restUrl'     => esc_url_raw( rest_url( 'cafe24/v1/' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'locale'      => 'fa',
			'theme'       => $panel_theme,
			'brandNameFa' => 'کافه ۲۴',
			'brandNameEn' => 'Cafe 24',
			'entry'       => 'admin',
			'userId' => $user_id,
			'capabilities' => Capabilities::current(),
			'canDeleteOrders' => \Cafe24\Orders\Orders::can_delete(),
			'usersUrl' => current_user_can( 'manage_options' ) && current_user_can( 'edit_users' ) ? admin_url( 'users.php?role=waiter' ) : null,
			'profileUrl' => is_user_logged_in() ? admin_url( 'profile.php' ) : null,
			'logoutUrl' => html_entity_decode( wp_logout_url(), ENT_QUOTES, 'UTF-8' ),
			'logoUrl' => CAFE24_CORE_URL . 'assets/brand/logo.webp',
			'androidApkUrl' => is_file( CAFE24_CORE_DIR . 'assets/android/cafe24.apk' ) ? CAFE24_CORE_URL . 'assets/android/cafe24.apk' : null,
			'androidManageApkUrl' => is_file( CAFE24_CORE_DIR . 'assets/android/cafe24-manage.apk' ) ? CAFE24_CORE_URL . 'assets/android/cafe24-manage.apk' : null,
			'manifestUrl' => rest_url( 'cafe24/v1/pwa/manifest.webmanifest' ),
			'swUrl' => rest_url( 'cafe24/v1/pwa/sw.js' ),
			'swScope' => trailingslashit( (string) ( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' ) ),
		);

		$payload = wp_json_encode( $bootstrap );
		if ( false === $payload ) {
			return;
		}

		wp_add_inline_script(
			$handle,
			'window.cafe24Bootstrap = ' . $payload . ';',
			'before'
		);
	}

	/**
	 * Mark Cafe 24 bundles as ES modules.
	 *
	 * @param string $tag    Script tag HTML.
	 * @param string $handle Script handle.
	 * @param string $src    Script source.
	 */
	public static function module_script_tag( string $tag, string $handle, string $src ): string {
		unset( $src );
		if ( 0 !== strpos( $handle, 'cafe24-' ) ) {
			return $tag;
		}

		return (string) preg_replace_callback(
			'/<script\b([^>]*)>/i',
			static function ( array $matches ): string {
				$attrs = $matches[1];
				if ( ! preg_match( '/\ssrc=/i', $attrs ) ) {
					return $matches[0];
				}
				if ( preg_match( '/\stype=(["\'])[^"\']*\1/i', $attrs ) ) {
					$attrs = (string) preg_replace( '/\stype=(["\'])[^"\']*\1/i', ' type="module"', $attrs, 1 );
				} else {
					$attrs .= ' type="module"';
				}
				return '<script' . $attrs . '>';
			},
			$tag
		);
	}
}
