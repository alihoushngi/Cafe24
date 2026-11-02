<?php
/**
 * Web Push subscription storage (send is best-effort / optional).
 *
 * @package Cafe24
 */

namespace Cafe24\Ops;

use Cafe24\Security\Staff_Auth;
use Cafe24\Support\DateTime;
use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store push subscriptions; delivery worker is optional.
 */
final class Push {
	public const MAX_PER_USER = 5;

	/**
	 * Whether VAPID public is configured.
	 */
	public static function is_enabled(): bool {
		return defined( 'CAFE24_VAPID_PUBLIC_KEY' ) && is_string( CAFE24_VAPID_PUBLIC_KEY ) && '' !== CAFE24_VAPID_PUBLIC_KEY;
	}

	/**
	 * Public push config for staff.
	 *
	 * @return array{enabled:bool,vapid_public_key:?string}
	 */
	public static function public_config(): array {
		return array(
			'enabled'          => self::is_enabled(),
			'vapid_public_key' => self::is_enabled() ? (string) CAFE24_VAPID_PUBLIC_KEY : null,
		);
	}

	/**
	 * @param array<string, mixed> $body Body.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function subscribe( array $body ) {
		$user_id = Staff_Auth::actor_id();
		if ( $user_id < 1 ) {
			return Http::error( 'auth_required', __( 'Authentication required.', 'cafe24' ), 401 );
		}
		$endpoint = isset( $body['endpoint'] ) ? esc_url_raw( (string) $body['endpoint'] ) : '';
		if ( '' === $endpoint || 0 !== strpos( $endpoint, 'https://' ) ) {
			return Http::error( 'validation_error', __( 'Invalid push endpoint.', 'cafe24' ), 400, array( 'fields' => array( 'endpoint' ) ) );
		}
		$host = wp_parse_url( $endpoint, PHP_URL_HOST );
		if ( ! is_string( $host ) || in_array( strtolower( $host ), array( 'localhost', '127.0.0.1' ), true ) ) {
			return Http::error( 'validation_error', __( 'Endpoint host not allowed.', 'cafe24' ), 400 );
		}
		$keys = isset( $body['keys'] ) && is_array( $body['keys'] ) ? $body['keys'] : array();
		$p256 = isset( $keys['p256dh'] ) ? (string) $keys['p256dh'] : '';
		$auth = isset( $keys['auth'] ) ? (string) $keys['auth'] : '';
		if ( '' === $p256 || '' === $auth ) {
			return Http::error( 'validation_error', __( 'Push keys required.', 'cafe24' ), 400 );
		}
		global $wpdb;
		$hash = hash( 'sha256', $endpoint );
		$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . $wpdb->prefix . 'c24_push_subscriptions WHERE endpoint_hash = %s', $hash ) );
		if ( $existing ) {
			$wpdb->update(
				$wpdb->prefix . 'c24_push_subscriptions',
				array(
					'user_id'  => $user_id,
					'endpoint' => $endpoint,
					'p256dh'   => $p256,
					'auth'     => $auth,
				),
				array( 'id' => (int) $existing ),
				array( '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);
			return array( 'id' => (int) $existing, 'updated' => true );
		}
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'c24_push_subscriptions WHERE user_id = %d', $user_id ) );
		if ( $count >= self::MAX_PER_USER ) {
			return Http::error( 'validation_error', __( 'Too many push subscriptions.', 'cafe24' ), 400 );
		}
		$ok = $wpdb->insert(
			$wpdb->prefix . 'c24_push_subscriptions',
			array(
				'user_id'       => $user_id,
				'endpoint_hash' => $hash,
				'endpoint'      => $endpoint,
				'p256dh'        => $p256,
				'auth'          => $auth,
				'created_at'    => DateTime::utc_now_mysql(),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( false === $ok ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not save subscription.', 'cafe24' ), 503 );
		}
		return array( 'id' => (int) $wpdb->insert_id, 'updated' => false );
	}

	/**
	 * Delete own subscription.
	 *
	 * @return true|\WP_Error
	 */
	public static function unsubscribe( int $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'c24_push_subscriptions WHERE id = %d', $id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return Http::error( 'not_found', __( 'Subscription not found.', 'cafe24' ), 404 );
		}
		$user = Staff_Auth::actor_id();
		if ( (int) $row['user_id'] !== $user && ! current_user_can( 'c24_manage_settings' ) ) {
			return Http::error( 'forbidden', __( 'Forbidden.', 'cafe24' ), 403 );
		}
		$wpdb->delete( $wpdb->prefix . 'c24_push_subscriptions', array( 'id' => $id ), array( '%d' ) );
		return true;
	}
}
