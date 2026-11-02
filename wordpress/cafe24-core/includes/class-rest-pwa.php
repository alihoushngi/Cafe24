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
		$staff = esc_url_raw( home_url( '/staff/' ) );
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
		unset( $request );
		$home = trailingslashit( home_url( '/' ) );
		$icon_base = trailingslashit( defined( 'CAFE24_THEME_URI' ) ? CAFE24_THEME_URI : home_url( '/' ) ) . 'assets/dist/icons/';
		$data = array(
			'name'             => 'Cafe 24',
			'short_name'       => 'Cafe24',
			'name_fa'          => 'کافه ۲۴',
			'description'      => 'In-hall cafe menu and staff panels',
			'start_url'        => $home,
			'scope'            => $home,
			'display'          => 'standalone',
			'background_color' => '#f7f4fb',
			'theme_color'      => '#1a5f4a',
			'lang'             => 'fa',
			'dir'              => 'rtl',
			'icons'            => array(
				array(
					'src'     => $icon_base . 'icon-192.svg',
					'sizes'   => '192x192',
					'type'    => 'image/svg+xml',
					'purpose' => 'any',
				),
				array(
					'src'     => $icon_base . 'icon-512.svg',
					'sizes'   => '512x512',
					'type'    => 'image/svg+xml',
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
		return <<<JS
/* Cafe24 service worker — generated; public shell only. */
const CACHE_PREFIX = 'cafe24-';
const CACHE = 'cafe24-shell-v2';
const HOME = {$home_js};
const STAFF = {$staff_js};
const SHELL = {$shell_js};

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE).then(async (cache) => {
      try { await cache.addAll(SHELL); } catch (e) { /* shell optional */ }
    }).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k.startsWith(CACHE_PREFIX) && k !== CACHE).map((k) => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

function isPrivate(url) {
  const u = new URL(url);
  if (u.pathname.includes('/wp-json/')) return true;
  if (u.pathname.includes('/wp-admin')) return true;
  if (u.pathname.includes('/wp-login.php')) return true;
  if (u.searchParams.has('table_token')) return true;
  return false;
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  if (isPrivate(req.url)) {
    event.respondWith(fetch(req));
    return;
  }
  const dest = req.destination;
  if (dest === 'script' || dest === 'style' || dest === 'font' || dest === 'image') {
    event.respondWith(
      caches.open(CACHE).then(async (cache) => {
        const cached = await cache.match(req);
        const network = fetch(req).then((res) => {
          if (res && res.ok) cache.put(req, res.clone());
          return res;
        }).catch(() => cached);
        return cached || network;
      })
    );
  }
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
  event.waitUntil(self.registration.showNotification(title, { body, tag, data: { url } }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const target = (event.notification.data && event.notification.data.url) || STAFF;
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
