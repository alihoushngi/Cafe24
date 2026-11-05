<?php
/**
 * Theme asset loading from Vite manifest.
 *
 * @package Cafe24
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ensure Cafe 24 public scripts load as ES modules.
 */
function cafe24_theme_register_asset_filters(): void {
	add_filter( 'script_loader_tag', 'cafe24_theme_module_script_tag', 100, 3 );
}
add_action( 'wp_loaded', 'cafe24_theme_register_asset_filters' );

/**
 * Mark Cafe 24 entry bundles as ES modules (src scripts only).
 *
 * WP may pass a combined HTML string that already includes inline before/after tags.
 *
 * @param string $tag    The `<script>` tag HTML (possibly with inline siblings).
 * @param string $handle Script handle.
 * @param string $src    Script source URL.
 */
function cafe24_theme_module_script_tag( string $tag, string $handle, string $src ): string {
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

/**
 * Read Vite manifest for the theme build.
 *
 * @return array<string, mixed>|null
 */
function cafe24_theme_manifest(): ?array {
	$path = CAFE24_THEME_DIR . '/assets/dist/manifest.json';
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
 * Resolve a Vite entry from the theme manifest.
 *
 * @param string $entry Entry name: menu|staff.
 * @return array{js:?string,css:array<int,string>}|null
 */
function cafe24_theme_entry_assets( string $entry ): ?array {
	$manifest = cafe24_theme_manifest();
	if ( null === $manifest ) {
		return null;
	}

	$key = 'src/entries/' . $entry . '.tsx';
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
 * Enqueue a React entry for public templates.
 *
 * @param string               $entry Entry name.
 * @param array<string, mixed> $bootstrap Bootstrap payload.
 */
function cafe24_theme_enqueue_entry( string $entry, array $bootstrap ): void {
	$assets = cafe24_theme_entry_assets( $entry );
	if ( null === $assets || null === $assets['js'] ) {
		return;
	}

	$base_uri = CAFE24_THEME_URI . '/assets/dist/';
	$handle   = 'cafe24-' . $entry;
	$deps     = array();

	// Staff/admin SPA on the public /staff/ route still needs the native Media Library.
	if ( 'staff' === $entry && current_user_can( 'upload_files' ) ) {
		wp_enqueue_media();
		$deps[] = 'jquery';
	}

	foreach ( $assets['css'] as $index => $css_file ) {
		wp_enqueue_style(
			$handle . '-css-' . $index,
			$base_uri . ltrim( $css_file, '/' ),
			array(),
			CAFE24_THEME_VERSION
		);
	}

	wp_enqueue_script(
		$handle,
		$base_uri . ltrim( $assets['js'], '/' ),
		$deps,
		CAFE24_THEME_VERSION,
		true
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
 * Print a readable missing-build notice.
 *
 * @param string $entry Entry label.
 */
function cafe24_theme_missing_build_notice( string $entry ): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		echo '<main style="max-width:36rem;margin:2rem auto;padding:1rem;font-family:sans-serif;">';
		echo '<h1>' . esc_html__( 'کافه ۲۴ / Cafe 24', 'cafe24' ) . '</h1>';
		echo '<p>' . esc_html__( 'رابط هنوز آماده نیست. لطفاً بعداً دوباره تلاش کنید.', 'cafe24' ) . '</p>';
		echo '</main>';
		return;
	}

	echo '<main style="max-width:40rem;margin:2rem auto;padding:1.25rem;border:1px solid #d9d3e2;border-radius:16px;background:#fff;font-family:sans-serif;">';
	echo '<h1>' . esc_html__( 'Build دارایی‌ها موجود نیست', 'cafe24' ) . '</h1>';
	echo '<p>' . esc_html(
		sprintf(
			/* translators: %s: entry name */
			__( 'برای صفحه «%s» فایل‌های Vite پیدا نشد. از ریشه پروژه اجرا کنید: npm --prefix frontend run build', 'cafe24' ),
			$entry
		)
	) . '</p>';
	echo '</main>';
}
