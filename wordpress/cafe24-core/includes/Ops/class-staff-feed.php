<?php
/** Staff synchronization. @package Cafe24 */
namespace Cafe24\Ops;
use Cafe24\Support\DateTime;
use Cafe24\Support\Http;
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Staff_Feed {
	/** Full active snapshot on every poll; event IDs are hints, never a state watermark. */
	public static function feed( $after_event_id ) {
		if ( null !== $after_event_id && '' !== $after_event_id && ! preg_match( '/^\d{1,18}$/', (string) $after_event_id ) ) {
			return Http::error( 'validation_error', 'Invalid after_event_id.', 400 );
		}
		global $wpdb;
		$wpdb->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT' );
		try {
			$cursor = (int) $wpdb->get_var( "SELECT COALESCE(MAX(id),0) FROM {$wpdb->prefix}c24_events" );
			// ponytail: one cafe's live queue; move to versioned keyset snapshots if active queues exceed 1000 rows.
			$orders = $wpdb->get_results( "SELECT id,public_code,table_id,table_label_snapshot,status,payment_status,total_toman,version,note,created_at,updated_at FROM {$wpdb->prefix}c24_orders WHERE status IN ('submitted','accepted','preparing') OR (status='served' AND payment_status='unpaid') ORDER BY id DESC", ARRAY_A );
			if ( null === $orders ) { throw new \RuntimeException( 'snapshot_orders' ); }
			$calls = $wpdb->get_results( "SELECT c.id,c.table_id,t.label AS table_label,c.status,c.created_at,c.acknowledged_at,c.acknowledged_by FROM {$wpdb->prefix}c24_calls c INNER JOIN {$wpdb->prefix}c24_tables t ON t.id=c.table_id WHERE c.status IN ('open','acknowledged') ORDER BY c.id DESC", ARRAY_A );
			if ( null === $calls ) { throw new \RuntimeException( 'snapshot_calls' ); }
			foreach ( $orders as &$row ) {
				$row['created_at'] = DateTime::mysql_utc_to_api( $row['created_at'] );
				$row['updated_at'] = DateTime::mysql_utc_to_api( $row['updated_at'] );
			}
			unset( $row );
			foreach ( $calls as &$row ) { $row['created_at'] = DateTime::mysql_utc_to_api( $row['created_at'] ); }
			unset( $row );
			if ( ! current_user_can( \Cafe24\Capabilities::VIEW_ORDERS ) ) { $orders = array(); }
			if ( ! current_user_can( \Cafe24\Capabilities::HANDLE_CALLS ) ) { $calls = array(); }
			$wpdb->query( 'COMMIT' );
			return array( 'snapshot' => array( 'orders' => $orders, 'calls' => $calls ), 'events' => array(), 'cursor' => $cursor, 'has_more' => false, 'truncated' => array( 'orders' => false, 'calls' => false ), 'server_time' => gmdate( 'c' ) );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'temporarily_unavailable', 'Could not synchronize staff queue.', 503 );
		}
	}
}
