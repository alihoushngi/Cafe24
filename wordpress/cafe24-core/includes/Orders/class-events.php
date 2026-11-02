<?php
/**
 * Append-only order/call events.
 *
 * @package Cafe24
 */

namespace Cafe24\Orders;

use Cafe24\Support\DateTime;
use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event log writer.
 */
final class Events {
	/**
	 * Append event; failure is explicit (never return a stale insert_id).
	 *
	 * @param array<string, mixed>|null $metadata Safe metadata.
	 * @return int|\WP_Error New event id.
	 */
	public static function append( ?int $order_id, ?int $call_id, ?int $actor_user_id, string $type, ?string $from, ?string $to, ?array $metadata = null ) {
		/**
		 * Test-only fault injection. Must never be enabled in production.
		 *
		 * @param bool $fail Whether to force failure.
		 */
		if ( (bool) apply_filters( 'cafe24_events_force_fail', false ) ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not record event.', 'cafe24' ), 503 );
		}

		global $wpdb;
		$meta_json = null;
		if ( null !== $metadata ) {
			$meta_json = wp_json_encode( $metadata );
			if ( false === $meta_json ) {
				return Http::error( 'temporarily_unavailable', __( 'Could not record event.', 'cafe24' ), 503 );
			}
		}
		$ok = $wpdb->insert(
			$wpdb->prefix . 'c24_events',
			array(
				'order_id'      => $order_id,
				'call_id'       => $call_id,
				'actor_user_id' => $actor_user_id,
				'type'          => $type,
				'from_state'    => $from,
				'to_state'      => $to,
				'metadata'      => $meta_json,
				'created_at'    => DateTime::utc_now_mysql(),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( false === $ok ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not record event.', 'cafe24' ), 503 );
		}
		$id = (int) $wpdb->insert_id;
		if ( $id < 1 ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not record event.', 'cafe24' ), 503 );
		}
		if ( in_array( $type, array( 'order_created', 'call_opened' ), true ) && ! \Cafe24\Ops\Push_Delivery::enqueue_transactional( $id ) ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not queue staff notification.', 'cafe24' ), 503 );
		}
		return $id;
	}

	/**
	 * Append or throw RuntimeException for transactional try/catch callers.
	 *
	 * @param array<string, mixed>|null $metadata Meta.
	 * @throws \RuntimeException On failure.
	 */
	public static function append_or_throw( ?int $order_id, ?int $call_id, ?int $actor_user_id, string $type, ?string $from, ?string $to, ?array $metadata = null ): int {
		$result = self::append( $order_id, $call_id, $actor_user_id, $type, $from, $to, $metadata );
		if ( is_wp_error( $result ) ) {
			throw new \RuntimeException( 'event_insert' );
		}
		return $result;
	}
}
