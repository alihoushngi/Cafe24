<?php
/**
 * Guest session exchange and admin revoke.
 *
 * @package Cafe24
 */

namespace Cafe24\Tables;

use Cafe24\Security\Guest_Session;
use Cafe24\Security\Origin;
use Cafe24\Security\Rate_Limiter;
use Cafe24\Support\DateTime;
use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public session exchange + admin revoke helpers.
 */
final class Sessions {
	/**
	 * Exchange table token for guest session cookie.
	 *
	 * @param array<string, mixed> $body Body.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function exchange( array $body ) {
		$origin = Origin::assert_same_origin();
		if ( is_wp_error( $origin ) ) {
			return $origin;
		}

		$rate = Rate_Limiter::hit( Rate_Limiter::network_bucket( 'session_exchange' ), 30, 600 );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}

		$token = isset( $body['table_token'] ) ? (string) $body['table_token'] : '';
		$confirm = ! empty( $body['confirm_table_change'] );

		$table = Tables::find_by_token( $token );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		if ( empty( $table['active'] ) ) {
			return Http::error( 'table_inactive', __( 'Table is inactive.', 'cafe24' ), 403 );
		}
		$table_id = (int) $table['id'];

		$current = Guest_Session::current();
		if ( is_wp_error( $current ) ) {
			// Expired/revoked cookie → clear and continue as new.
			self::clear_cookie();
			$current = null;
		}

		if ( is_array( $current ) ) {
			$cur_table = (int) $current['table_id'];
			if ( $cur_table === $table_id ) {
				// Reuse same-table session.
				$exp_ts = strtotime( (string) $current['expires_at'] . ' UTC' );
				Guest_Session::set_cookie( (string) $current['secret'], (int) $exp_ts );
				return array(
					'table'      => array(
						'id'    => $table_id,
						'label' => (string) $table['label'],
					),
					'expires_at' => DateTime::mysql_utc_to_api( (string) $current['expires_at'] ),
					'csrf_token' => Guest_Session::csrf_token_for( (string) $current['secret'] ),
					'reused'     => true,
					'session_ref' => (string) $current['id'],
				);
			}
			if ( ! $confirm ) {
				return Http::error(
					'table_change_requires_confirmation',
					__( 'Confirm table change to replace the current session.', 'cafe24' ),
					409,
					array(
						'current' => array(
							'table_id'    => $cur_table,
							'table_label' => (string) ( $current['table_label'] ?? '' ),
						),
					)
				);
			}
			self::revoke_session_id( (int) $current['id'] );
			self::clear_cookie();
		}

		$created = Guest_Session::create_for_table( $table_id );
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		$exp_ts = strtotime( gmdate( 'Y-m-d H:i:s', time() + Guest_Session::DEFAULT_TTL_SEC ) . ' UTC' );
		// Use expires from created response.
		$exp_api = (string) $created['expires_at'];
		$exp_ts  = strtotime( $exp_api );
		if ( false === $exp_ts ) {
			$exp_ts = time() + Guest_Session::DEFAULT_TTL_SEC;
		}
		Guest_Session::set_cookie( (string) $created['secret'], (int) $exp_ts );

		return array(
			'table'      => array(
				'id'    => $table_id,
				'label' => (string) $table['label'],
			),
			'expires_at' => $exp_api,
			'csrf_token' => (string) $created['csrf_token'],
			'reused'     => false,
			'session_ref' => (string) $created['session_id'],
		);
	}

	/**
	 * Current session public DTO or null.
	 *
	 * @return array<string, mixed>|null|\WP_Error
	 */
	public static function current_public() {
		$session = Guest_Session::current();
		if ( null === $session ) {
			return null;
		}
		if ( is_wp_error( $session ) ) {
			$code = $session->get_error_code();
			if ( 'session_expired' === $code ) {
				return Http::error( 'session_expired', __( 'Session expired.', 'cafe24' ), 401 );
			}
			if ( 'table_inactive' === $code ) {
				return $session;
			}
			return $session;
		}

		return array(
			'table'      => array(
				'id'    => (int) $session['table_id'],
				'label' => (string) ( $session['table_label'] ?? '' ),
			),
			'session_ref' => (string) $session['id'],
			'expires_at' => DateTime::mysql_utc_to_api( (string) $session['expires_at'] ),
			'csrf_token' => (string) $session['csrf_token'],
		);
	}

	/**
	 * List active sessions for a table (admin).
	 *
	 * @return list<array<string, mixed>>|\WP_Error
	 */
	public static function list_active_for_table( int $table_id ) {
		global $wpdb;
		$table = Tables::fetch_row( $table_id );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$now = DateTime::utc_now_mysql();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, table_id, expires_at, created_at FROM ' . $wpdb->prefix . 'c24_sessions
				WHERE table_id = %d AND revoked_at IS NULL AND expires_at > %s
				ORDER BY id DESC',
				$table_id,
				$now
			),
			ARRAY_A
		);
		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$out[] = array(
					'id'         => (int) $row['id'],
					'table_id'   => (int) $row['table_id'],
					'expires_at' => DateTime::mysql_utc_to_api( (string) $row['expires_at'] ),
					'created_at' => DateTime::mysql_utc_to_api( (string) $row['created_at'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * Revoke one session by id.
	 *
	 * @return true|\WP_Error
	 */
	public static function revoke_session_id( int $session_id ) {
		global $wpdb;
		if ( $session_id < 1 ) {
			return Http::error( 'not_found', __( 'Session not found.', 'cafe24' ), 404 );
		}
		$now = DateTime::utc_now_mysql();
		$ok  = $wpdb->update(
			$wpdb->prefix . 'c24_sessions',
			array( 'revoked_at' => $now ),
			array( 'id' => $session_id ),
			array( '%s' ),
			array( '%d' )
		);
		if ( false === $ok ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not revoke session.', 'cafe24' ), 503 );
		}
		return true;
	}

	/**
	 * Revoke all sessions for a table.
	 */
	public static function revoke_all_for_table( int $table_id ): int {
		global $wpdb;
		$now = DateTime::utc_now_mysql();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$n = $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . $wpdb->prefix . 'c24_sessions SET revoked_at = %s WHERE table_id = %d AND revoked_at IS NULL',
				$now,
				$table_id
			)
		);
		return is_int( $n ) ? $n : 0;
	}

	/**
	 * Clear guest cookie.
	 */
	public static function clear_cookie(): void {
		if ( ! headers_sent() ) {
			setcookie(
				Guest_Session::COOKIE_NAME,
				'',
				array(
					'expires'  => time() - 3600,
					'path'     => Guest_Session::cookie_path(),
					'secure'   => is_ssl() || Guest_Session::allow_insecure_localhost(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		unset( $_COOKIE[ Guest_Session::COOKIE_NAME ] );
	}
}
