<?php
/**
 * Append-only order/call events.
 *
 * @package Cafe24
 */

namespace Cafe24\Orders;

use Cafe24\Support\DateTime;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event log writer.
 */
final class Events {
	/**
	 * @param array<string, mixed>|null $metadata Safe metadata.
	 */
	public static function append( ?int $order_id, ?int $call_id, ?int $actor_user_id, string $type, ?string $from, ?string $to, ?array $metadata = null ): int {
		global $wpdb;
		$meta_json = null;
		if ( null !== $metadata ) {
			$meta_json = wp_json_encode( $metadata );
		}
		$wpdb->insert(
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
		return (int) $wpdb->insert_id;
	}
}
