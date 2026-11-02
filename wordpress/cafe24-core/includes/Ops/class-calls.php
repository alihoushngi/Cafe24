<?php
/**
 * Waiter call service.
 *
 * @package Cafe24
 */

namespace Cafe24\Ops;

use Cafe24\Orders\Events;
use Cafe24\Security\Guest_Session;
use Cafe24\Security\Staff_Auth;
use Cafe24\Settings;
use Cafe24\Support\DateTime;
use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One open call per table; cooldown after resolve.
 */
final class Calls {
	public const OPEN         = 'open';
	public const ACKNOWLEDGED = 'acknowledged';
	public const RESOLVED     = 'resolved';

	/**
	 * Guest create/reuse open call.
	 *
	 * @return array{call:array<string,mixed>,created:bool}|\WP_Error
	 */
	public static function create_from_guest() {
		$session = Guest_Session::authorize_mutation();
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		$settings = Settings::all();
		if ( empty( $settings['open'] ) ) {
			return Http::error( 'cafe_closed', __( 'Cafe is closed.', 'cafe24' ), 409 );
		}
		$table_id = (int) $session['table_id'];
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		// Lock table row as call mutex.
		$locked = $wpdb->get_row(
			$wpdb->prepare( 'SELECT id FROM ' . $wpdb->prefix . 'c24_tables WHERE id = %d FOR UPDATE', $table_id ),
			ARRAY_A
		);
		if ( ! is_array( $locked ) ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'table_inactive', __( 'Table not found.', 'cafe24' ), 403 );
		}
		$open = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . $wpdb->prefix . "c24_calls WHERE table_id = %d AND status IN ('open','acknowledged') ORDER BY id DESC LIMIT 1 FOR UPDATE",
				$table_id
			),
			ARRAY_A
		);
		if ( is_array( $open ) ) {
			$wpdb->query( 'COMMIT' );
			return array( 'call' => self::dto( $open ), 'created' => false, 'already_open' => true );
		}
		$cooldown = (int) ( $settings['call_cooldown_sec'] ?? 60 );
		$last = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT resolved_at FROM ' . $wpdb->prefix . 'c24_calls WHERE table_id = %d AND status = %s ORDER BY id DESC LIMIT 1',
				$table_id,
				self::RESOLVED
			),
			ARRAY_A
		);
		if ( is_array( $last ) && ! empty( $last['resolved_at'] ) ) {
			$elapsed = time() - strtotime( $last['resolved_at'] . ' UTC' );
			if ( $elapsed < $cooldown ) {
				$wpdb->query( 'ROLLBACK' );
				return Http::error(
					'rate_limited',
					__( 'Please wait before calling again.', 'cafe24' ),
					429,
					array( 'retry_after' => max( 1, $cooldown - $elapsed ) )
				);
			}
		}
		$now = DateTime::utc_now_mysql();
		$ok  = $wpdb->insert(
			$wpdb->prefix . 'c24_calls',
			array(
				'table_id'             => $table_id,
				'opened_by_session_id' => (int) $session['id'],
				'status'               => self::OPEN,
				'created_at'           => $now,
			),
			array( '%d', '%d', '%s', '%s' )
		);
		if ( false === $ok ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'temporarily_unavailable', __( 'Could not create call.', 'cafe24' ), 503 );
		}
		$cid = (int) $wpdb->insert_id;
		$ev  = Events::append( null, $cid, null, 'call_opened', null, self::OPEN, null );
		if ( is_wp_error( $ev ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $ev;
		}
		$wpdb->query( 'COMMIT' );
		Push_Delivery::enqueue_for_event( (int) $ev );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'c24_calls WHERE id = %d', $cid ), ARRAY_A );
		return array( 'call' => self::dto( is_array( $row ) ? $row : array() ), 'created' => true );
	}

	/**
	 * Current call for guest table.
	 *
	 * @return array<string, mixed>|null|\WP_Error
	 */
	public static function current_for_guest() {
		$session = Guest_Session::require_current();
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . $wpdb->prefix . "c24_calls WHERE table_id = %d ORDER BY id DESC LIMIT 1",
				(int) $session['table_id']
			),
			ARRAY_A
		);
		return is_array( $row ) ? self::dto( $row ) : null;
	}

	/**
	 * Staff patch status.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function update_status( int $id, string $status ) {
		if ( ! in_array( $status, array( self::ACKNOWLEDGED, self::RESOLVED ), true ) ) {
			return Http::error( 'validation_error', __( 'Invalid call status.', 'cafe24' ), 400, array( 'fields' => array( 'status' ) ) );
		}
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'c24_calls WHERE id = %d FOR UPDATE', $id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'not_found', __( 'Call not found.', 'cafe24' ), 404 );
		}
		$from = (string) $row['status'];
		if ( self::ACKNOWLEDGED === $status && self::OPEN !== $from ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'invalid_transition', __( 'Invalid call transition.', 'cafe24' ), 409 );
		}
		if ( self::RESOLVED === $status && ! in_array( $from, array( self::OPEN, self::ACKNOWLEDGED ), true ) ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'invalid_transition', __( 'Invalid call transition.', 'cafe24' ), 409 );
		}
		$now = DateTime::utc_now_mysql();
		$fields = array( 'status' => $status );
		$formats = array( '%s' );
		if ( self::ACKNOWLEDGED === $status ) {
			$fields['acknowledged_by'] = Staff_Auth::actor_id();
			$fields['acknowledged_at'] = $now;
			$formats[] = '%d';
			$formats[] = '%s';
		}
		if ( self::RESOLVED === $status ) {
			$fields['resolved_at'] = $now;
			$formats[] = '%s';
			if ( empty( $row['acknowledged_by'] ) ) {
				$fields['acknowledged_by'] = Staff_Auth::actor_id();
				$fields['acknowledged_at'] = $now;
				$formats[] = '%d';
				$formats[] = '%s';
			}
		}
		$wpdb->update( $wpdb->prefix . 'c24_calls', $fields, array( 'id' => $id ), $formats, array( '%d' ) );
		$ev = Events::append( null, $id, Staff_Auth::actor_id(), 'call_status', $from, $status, null );
		if ( is_wp_error( $ev ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $ev;
		}
		$wpdb->query( 'COMMIT' );
		$fresh = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'c24_calls WHERE id = %d', $id ), ARRAY_A );
		return self::dto( is_array( $fresh ) ? $fresh : $row );
	}

	/**
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	public static function dto( array $row ): array {
		return array(
			'id'         => (int) ( $row['id'] ?? 0 ),
			'table_id'   => (int) ( $row['table_id'] ?? 0 ),
			'status'     => (string) ( $row['status'] ?? '' ),
			'created_at' => ! empty( $row['created_at'] ) ? DateTime::mysql_utc_to_api( (string) $row['created_at'] ) : null,
			'acknowledged_at' => ! empty( $row['acknowledged_at'] ) ? DateTime::mysql_utc_to_api( (string) $row['acknowledged_at'] ) : null,
			'resolved_at'     => ! empty( $row['resolved_at'] ) ? DateTime::mysql_utc_to_api( (string) $row['resolved_at'] ) : null,
		);
	}
}
