<?php
/**
 * Staff event feed (polling primary path).
 *
 * @package Cafe24
 */

namespace Cafe24\Ops;

use Cafe24\Support\DateTime;
use Cafe24\Support\Http;
use Cafe24\Support\Validation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cursor feed over c24_events.
 *
 * Snapshot protocol (R07): read cursor FIRST inside a transaction, then
 * active orders/calls. Clients poll after that cursor; any commit that raced
 * after the cursor read appears as a later event and triggers resync.
 */
final class Staff_Feed {
	public const ORDER_LIMIT = 100;
	public const CALL_LIMIT  = 50;

	/**
	 * @param mixed $after_event_id After id (0 = snapshot).
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function feed( $after_event_id ) {
		global $wpdb;
		$after = 0;
		if ( null !== $after_event_id && '' !== $after_event_id ) {
			$parsed = Validation::positive_int_id( $after_event_id );
			if ( is_wp_error( $parsed ) ) {
				if ( '0' === (string) $after_event_id || 0 === $after_event_id ) {
					$after = 0;
				} else {
					return Http::error( 'validation_error', __( 'Invalid after_event_id.', 'cafe24' ), 400 );
				}
			} else {
				$after = $parsed;
			}
		}

		$server_time = gmdate( 'c' );
		if ( 0 === $after ) {
			$wpdb->query( 'START TRANSACTION' );
			// Cursor-first: bounds the snapshot so commits after this id are polled.
			$cursor = (int) $wpdb->get_var( "SELECT COALESCE(MAX(id),0) FROM {$wpdb->prefix}c24_events" );
			$orders = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, public_code, table_id, table_label_snapshot, status, payment_status, total_toman, version, updated_at
					FROM {$wpdb->prefix}c24_orders
					WHERE status IN ('submitted','accepted','preparing') OR (status = 'served' AND payment_status = 'unpaid')
					ORDER BY id DESC LIMIT %d",
					self::ORDER_LIMIT + 1
				),
				ARRAY_A
			);
			$calls = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, table_id, status, created_at FROM {$wpdb->prefix}c24_calls WHERE status IN ('open','acknowledged') ORDER BY id DESC LIMIT %d",
					self::CALL_LIMIT + 1
				),
				ARRAY_A
			);
			$wpdb->query( 'COMMIT' );

			$orders_list = is_array( $orders ) ? $orders : array();
			$calls_list  = is_array( $calls ) ? $calls : array();
			$orders_trunc = count( $orders_list ) > self::ORDER_LIMIT;
			$calls_trunc  = count( $calls_list ) > self::CALL_LIMIT;
			if ( $orders_trunc ) {
				$orders_list = array_slice( $orders_list, 0, self::ORDER_LIMIT );
			}
			if ( $calls_trunc ) {
				$calls_list = array_slice( $calls_list, 0, self::CALL_LIMIT );
			}

			return array(
				'snapshot'    => array(
					'orders' => $orders_list,
					'calls'  => $calls_list,
				),
				'events'      => array(),
				'cursor'      => $cursor,
				'truncated'  => array(
					'orders' => $orders_trunc,
					'calls'  => $calls_trunc,
				),
				'server_time' => $server_time,
			);
		}

		$min_keep = (int) $wpdb->get_var( "SELECT COALESCE(MAX(id),0) FROM {$wpdb->prefix}c24_events" ) - 5000;
		if ( $after < max( 0, $min_keep ) ) {
			return Http::error( 'requires_full_refresh', __( 'Cursor too old; request snapshot.', 'cafe24' ), 409 );
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, order_id, call_id, type, from_state, to_state, created_at FROM {$wpdb->prefix}c24_events WHERE id > %d ORDER BY id ASC LIMIT 100",
				$after
			),
			ARRAY_A
		);
		$events = array();
		$cursor = $after;
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$events[] = array(
					'id'         => (int) $r['id'],
					'order_id'   => null !== $r['order_id'] ? (int) $r['order_id'] : null,
					'call_id'    => null !== $r['call_id'] ? (int) $r['call_id'] : null,
					'type'       => (string) $r['type'],
					'from_state' => $r['from_state'],
					'to_state'   => $r['to_state'],
					'created_at' => DateTime::mysql_utc_to_api( (string) $r['created_at'] ),
				);
				$cursor = (int) $r['id'];
			}
		}
		return array(
			'events'      => $events,
			'cursor'      => $cursor,
			'has_more'    => count( $events ) >= 100,
			'server_time' => $server_time,
		);
	}
}
