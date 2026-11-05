<?php
/**
 * PWA service worker and manifest endpoints.
 *
 * @package Cafe24
 */

namespace Cafe24;

use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serve SW/manifest with correct scope and URLs (not theme assets directory).
 */
final class Rest_Pwa {
	/**
	 * Register.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		add_filter( 'rest_pre_serve_request', array( self::class, 'serve_javascript' ), 10, 4 );
		add_action( 'wp_head', array( self::class, 'brand_head' ), 100 );
		add_action( 'admin_head', array( self::class, 'brand_head' ), 100 );
	}

	/** Browser and iOS home-screen identity; scoped to our admin page. */
	public static function brand_head(): void {
		if ( is_admin() && ( ! function_exists( 'get_current_screen' ) || 'toplevel_page_cafe24' !== get_current_screen()->id ) ) { return; }
		$staff = is_admin() || is_page( 'staff' ) || is_page_template( 'templates/staff.php' );
		$base = CAFE24_CORE_URL . 'assets/dist/icons/';
		echo '<link rel="icon" type="image/png" sizes="32x32" href="' . esc_url( $base . 'favicon-32.png?v=' . CAFE24_CORE_VERSION ) . '">';
		echo '<link rel="apple-touch-icon" sizes="180x180" href="' . esc_url( $base . 'apple-touch-icon.png?v=' . CAFE24_CORE_VERSION ) . '">';
		echo '<meta name="apple-mobile-web-app-title" content="cafe24"><meta name="apple-mobile-web-app-capable" content="yes">';
		echo '<link rel="manifest" href="' . esc_url( add_query_arg( 'entry', $staff ? 'staff' : 'menu', rest_url( 'cafe24/v1/pwa/manifest.webmanifest' ) ) ) . '">';
	}

	/** Output JavaScript without REST JSON string serialization. */
	public static function serve_javascript( $served, $result, $request, $server ) {
		if ( '/cafe24/v1/pwa/sw.js' !== $request->get_route() || 200 !== $result->get_status() ) {
			return $served;
		}
		echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted generated JavaScript.
		return true;
	}

	/**
	 * Routes.
	 */
	public static function register_routes(): void {
		register_rest_route(
			'cafe24/v1',
			'/pwa/sw.js',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'service_worker' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'cafe24/v1',
			'/pwa/manifest.webmanifest',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'manifest' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Dynamic service worker.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function service_worker( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		$home  = esc_url_raw( home_url( '/' ) );
		$staff_page = get_page_by_path( 'staff' );
		$staff = esc_url_raw( $staff_page ? get_permalink( $staff_page ) : home_url( '/staff/' ) );
		$shell = esc_url_raw( home_url( '/' ) );
		$js    = self::sw_source( $home, $staff, $shell );
		$response = new WP_REST_Response( $js, 200 );
		$response->header( 'Content-Type', 'application/javascript; charset=utf-8' );
		$response->header( 'Service-Worker-Allowed', self::scope_path() );
		$response->header( 'Cache-Control', 'no-cache' );
		return $response;
	}

	/**
	 * Dynamic web manifest.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function manifest( WP_REST_Request $request ): WP_REST_Response {
		$home = trailingslashit( home_url( '/' ) );
		$staff_page = get_page_by_path( 'staff' );
		$start = 'staff' === $request->get_param( 'entry' ) ? ( $staff_page ? get_permalink( $staff_page ) : home_url( '/staff/' ) ) : $home;
		$icon_base = trailingslashit( defined( 'CAFE24_THEME_URI' ) ? CAFE24_THEME_URI : home_url( '/' ) ) . 'assets/dist/icons/';
		$data = array(
			'name'             => 'cafe24',
			'short_name'       => 'cafe24',
			'id'               => $start,
			'name_fa'          => 'کافه ۲۴',
			'description'      => 'In-hall cafe menu and staff panels',
			'start_url'        => $start,
			'scope'            => $home,
			'display'          => 'standalone',
			'background_color' => '#fffdfa',
			'theme_color'      => '#fff0e5',
			'lang'             => 'fa',
			'dir'              => 'rtl',
			'icons'            => array(
				array(
					'src'     => $icon_base . 'icon-192.png?v=' . CAFE24_CORE_VERSION,
					'sizes'   => '192x192',
					'type'    => 'image/png',
					'purpose' => 'any',
				),
				array(
					'src'     => $icon_base . 'icon-512.png?v=' . CAFE24_CORE_VERSION,
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'any maskable',
				),
			),
		);
		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'Content-Type', 'application/manifest+json; charset=utf-8' );
		$response->header( 'Cache-Control', 'no-cache' );
		return $response;
	}

	/**
	 * Scope path for Service-Worker-Allowed (site home path).
	 */
	public static function scope_path(): string {
		$path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return '/';
		}
		return trailingslashit( $path );
	}

	/**
	 * @param string $home Home URL.
	 * @param string $staff Staff URL.
	 * @param string $shell Shell URL to precache.
	 */
	private static function sw_source( string $home, string $staff, string $shell ): string {
		$home_js  = wp_json_encode( $home );
		$staff_js = wp_json_encode( $staff );
		$shell_js = wp_json_encode( array( $shell ) );
		$version_js = wp_json_encode( CAFE24_CORE_VERSION );
		return <<<JS
/* Cafe24 service worker — generated; public shell only. */
const CACHE_PREFIX = 'cafe24-' + new URL({$home_js}).pathname.replace(/[^a-z0-9]/gi, '_') + '-';
const CACHE = CACHE_PREFIX + 'assets-' + {$version_js};
const HOME = {$home_js};
const STAFF = {$staff_js};
const OFFLINE = '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Cafe24 · Offline</title><body style="font:18px sans-serif;padding:32px;line-height:2"><h1>اتصال اینترنت قطع است</h1><p>سبد شما در همین مرورگر حفظ شده است. برای ثبت یا پیگیری سفارش دوباره متصل شوید.</p><p lang="en" dir="ltr">You are offline. Your cart stays on this device. Reconnect to place or track an order.</p><button onclick="location.reload()">تلاش دوباره / Retry</button></body></html>';
self.addEventListener('install', (event) => { event.waitUntil(self.skipWaiting()); });
self.addEventListener('activate', (event) => {
  event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k.startsWith(CACHE_PREFIX) && k !== CACHE).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (event) => {
  const req = event.request;
  const u = new URL(req.url);
  if (req.method !== 'GET' || u.origin !== new URL(HOME).origin) return;
  // Private HTML, REST (including plain permalinks), QR and WP auth always use network.
  if (u.pathname.includes('/wp-admin') || u.pathname.includes('/wp-login.php') || u.pathname.includes('/wp-json/') || u.searchParams.has('rest_route') || u.searchParams.has('t') || u.searchParams.has('table')) return;
  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(() => new Response(OFFLINE, {status: 503, headers: {'Content-Type':'text/html; charset=utf-8','Cache-Control':'no-store'}})));
    return;
  }
  if (!/\/wp-content\/(themes\/cafe24-theme|plugins\/cafe24-core)\/assets\/dist\//.test(u.pathname)) return;
  event.respondWith(caches.open(CACHE).then(async cache => {
    const cached = await cache.match(req);
    if (cached) return cached;
    const response = await fetch(req);
    if (response.ok && !/no-store|private/i.test(response.headers.get('Cache-Control') || '')) await cache.put(req, response.clone());
    return response;
  }));
});
self.addEventListener('push', (event) => {
  let title = 'Cafe 24';
  let body = 'New staff event';
  let tag = 'cafe24-staff';
  let url = STAFF;
  try {
    const data = event.data ? event.data.json() : {};
    if (data.title) title = String(data.title);
    if (data.body) body = String(data.body);
    if (data.tag) tag = String(data.tag);
    if (data.url) url = String(data.url);
  } catch (e) { /* ignore */ }
  event.waitUntil(self.registration.showNotification(title, {
    body,
    tag,
    data: { url },
    silent: false,
    renotify: true,
    vibrate: [120, 60, 120],
  }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const candidate = new URL((event.notification.data && event.notification.data.url) || STAFF, HOME);
  const target = candidate.origin === new URL(HOME).origin && candidate.href.startsWith(HOME) ? candidate.href : STAFF;
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
      for (const client of clients) {
        if (client.url && client.url.indexOf(HOME) === 0 && 'focus' in client) {
          if ('navigate' in client) client.navigate(target);
          return client.focus();
        }
      }
      if (self.clients.openWindow) return self.clients.openWindow(target);
      return undefined;
    })
  );
});
JS;
	}
}
