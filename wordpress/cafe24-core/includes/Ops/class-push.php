<?php
/**
 * Web Push subscriptions and config.
 *
 * @package Cafe24
 */

namespace Cafe24\Ops;

use Cafe24\Capabilities;
use Cafe24\Security\Staff_Auth;
use Cafe24\Support\DateTime;
use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store push subscriptions; delivery via Push_Delivery.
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
	 * Library + private key ready for real send.
	 */
	public static function transport_ready(): bool {
		if ( ! self::is_enabled() ) {
			return false;
		}
		if ( ! defined( 'CAFE24_VAPID_PRIVATE_KEY' ) || ! is_string( CAFE24_VAPID_PRIVATE_KEY ) || '' === CAFE24_VAPID_PRIVATE_KEY ) {
			return false;
		}
		return class_exists( \Minishlink\WebPush\WebPush::class );
	}

	/**
	 * Public push config for staff.
	 *
	 * @return array{enabled:bool,vapid_public_key:?string,transport_ready:bool}
	 */
	public static function public_config(): array {
		return array(
			'enabled'          => self::is_enabled(),
			'vapid_public_key' => self::is_enabled() ? (string) CAFE24_VAPID_PUBLIC_KEY : null,
			'transport_ready'  => self::transport_ready(),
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
		$endpoint = isset( $body['endpoint'] ) ? (string) $body['endpoint'] : '';
		$safe     = Push_Endpoint_Guard::assert_safe_url( $endpoint );
		if ( is_wp_error( $safe ) ) {
			return $safe;
		}
		$keys = isset( $body['keys'] ) && is_array( $body['keys'] ) ? $body['keys'] : array();
		$p256 = isset( $keys['p256dh'] ) ? (string) $keys['p256dh'] : '';
		$auth = isset( $keys['auth'] ) ? (string) $keys['auth'] : '';
		if ( '' === $p256 || '' === $auth || strlen( $p256 ) < 16 || strlen( $auth ) < 8 ) {
			return Http::error( 'validation_error', __( 'Push keys required.', 'cafe24' ), 400, array( 'fields' => array( 'keys' ) ) );
		}
		global $wpdb;
		$hash     = hash( 'sha256', $endpoint );
		$existing = $wpdb->get_row(
			$wpdb->prepare( 'SELECT id, user_id FROM ' . $wpdb->prefix . 'c24_push_subscriptions WHERE endpoint_hash = %s', $hash ),
			ARRAY_A
		);
		if ( is_array( $existing ) ) {
			if ( (int) $existing['user_id'] !== $user_id && ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
				return Http::error( 'forbidden', __( 'Subscription belongs to another user.', 'cafe24' ), 403 );
			}
			$wpdb->update(
				$wpdb->prefix . 'c24_push_subscriptions',
				array(
					'user_id'  => $user_id,
					'endpoint' => $endpoint,
					'p256dh'   => $p256,
					'auth'     => $auth,
				),
				array( 'id' => (int) $existing['id'] ),
				array( '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);
			return array(
				'id'      => (int) $existing['id'],
				'updated' => true,
			);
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
		return array(
			'id'      => (int) $wpdb->insert_id,
			'updated' => false,
		);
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
		if ( (int) $row['user_id'] !== $user && ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return Http::error( 'forbidden', __( 'Forbidden.', 'cafe24' ), 403 );
		}
		$wpdb->delete( $wpdb->prefix . 'c24_push_subscriptions', array( 'id' => $id ), array( '%d' ) );
		return true;
	}
}
