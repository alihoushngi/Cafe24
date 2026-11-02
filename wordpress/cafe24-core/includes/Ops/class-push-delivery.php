<?php
/**
 * Web Push outbox / worker.
 *
 * @package Cafe24
 */

namespace Cafe24\Ops;

use Cafe24\Support\DateTime;
use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue and process notification deliveries.
 */
final class Push_Delivery {
	public const STATUS_PENDING    = 'pending';
	public const STATUS_PROCESSING = 'processing';
	public const STATUS_SENT       = 'sent';
	public const STATUS_FAILED     = 'failed';
	public const STATUS_GONE       = 'gone';

	public const MAX_ATTEMPTS = 8;
	public const BATCH_SIZE   = 20;
	public const LEASE_SEC    = 60;

	/** @var callable|null */
	private static $transport = null;

	/**
	 * Inject transport for tests: fn(array $sub, string $payload): array{ok:bool,status?:int,retry?:bool,gone?:bool,error?:string}
	 *
	 * @param callable|null $fn Transport.
	 */
	public static function set_transport( ?callable $fn ): void {
		self::$transport = $fn;
	}

	/**
	 * Schedule WP-Cron worker.
	 */
	public static function register(): void {
		add_action( 'cafe24_push_deliver', array( self::class, 'cron_tick' ) );
		add_filter( 'cron_schedules', array( self::class, 'cron_schedules' ) );
		if ( ! wp_next_scheduled( 'cafe24_push_deliver' ) ) {
			wp_schedule_event( time() + 30, 'cafe24_every_minute', 'cafe24_push_deliver' );
		}
	}

	/**
	 * Clear scheduled hook.
	 */
	public static function unschedule(): void {
		$ts = wp_next_scheduled( 'cafe24_push_deliver' );
		while ( $ts ) {
			wp_unschedule_event( $ts, 'cafe24_push_deliver' );
			$ts = wp_next_scheduled( 'cafe24_push_deliver' );
		}
	}

	/**
	 * @param array<string, mixed> $schedules Schedules.
	 * @return array<string, mixed>
	 */
	public static function cron_schedules( array $schedules ): array {
		$schedules['cafe24_every_minute'] = array(
			'interval' => 60,
			'display'  => 'Cafe24 every minute',
		);
		return $schedules;
	}

	/**
	 * Cron entry.
	 */
	public static function cron_tick(): void {
		self::reconcile_recent_events( 200 );
		self::process_batch( self::BATCH_SIZE );
	}

	/**
	 * Enqueue deliveries for one event to all active subscriptions.
	 */
	public static function enqueue_for_event( int $event_id ): void {
		if ( $event_id < 1 || ! Push::is_enabled() ) {
			return;
		}
		global $wpdb;
		$subs = $wpdb->get_col( 'SELECT id FROM ' . $wpdb->prefix . 'c24_push_subscriptions' );
		if ( ! is_array( $subs ) || empty( $subs ) ) {
			return;
		}
		$now = DateTime::utc_now_mysql();
		foreach ( $subs as $sid ) {
			$wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO ' . $wpdb->prefix . 'c24_notification_deliveries
					(event_id, subscription_id, status, attempts, next_attempt_at, locked_until, last_error_code, created_at)
					VALUES (%d, %d, %s, 0, %s, NULL, NULL, %s)',
					$event_id,
					(int) $sid,
					self::STATUS_PENDING,
					$now,
					$now
				)
			);
		}
	}

	/**
	 * Backfill deliveries for recent events missing outbox rows.
	 */
	public static function reconcile_recent_events( int $limit = 100 ): int {
		if ( ! Push::is_enabled() ) {
			return 0;
		}
		global $wpdb;
		$limit = max( 1, min( 500, $limit ) );
		$ids   = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT e.id FROM ' . $wpdb->prefix . 'c24_events e
				WHERE e.type IN (%s, %s, %s)
				ORDER BY e.id DESC LIMIT %d',
				'order_created',
				'call_opened',
				'call_status',
				$limit
			)
		);
		$count = 0;
		if ( is_array( $ids ) ) {
			foreach ( array_reverse( $ids ) as $eid ) {
				$before = (int) $wpdb->get_var(
					$wpdb->prepare(
						'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'c24_notification_deliveries WHERE event_id = %d',
						(int) $eid
					)
				);
				self::enqueue_for_event( (int) $eid );
				$after = (int) $wpdb->get_var(
					$wpdb->prepare(
						'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'c24_notification_deliveries WHERE event_id = %d',
						(int) $eid
					)
				);
				$count += max( 0, $after - $before );
			}
		}
		return $count;
	}

	/**
	 * Claim and process pending deliveries.
	 *
	 * @return array{processed:int,sent:int,failed:int,gone:int}
	 */
	public static function process_batch( int $limit = self::BATCH_SIZE ): array {
		$stats = array(
			'processed' => 0,
			'sent'      => 0,
			'failed'    => 0,
			'gone'      => 0,
		);
		if ( ! Push::is_enabled() && null === self::$transport ) {
			return $stats;
		}
		$claimed = self::claim_batch( $limit );
		foreach ( $claimed as $row ) {
			$result = self::process_one( $row );
			++$stats['processed'];
			if ( isset( $stats[ $result ] ) ) {
				++$stats[ $result ];
			}
		}
		return $stats;
	}

	/**
	 * @return list<array<string,mixed>>
	 */
	public static function claim_batch( int $limit ): array {
		global $wpdb;
		$limit = max( 1, min( 50, $limit ) );
		$now   = DateTime::utc_now_mysql();
		$lease = gmdate( 'Y-m-d H:i:s', time() + self::LEASE_SEC );
		$table = $wpdb->prefix . 'c24_notification_deliveries';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table}
				WHERE status IN (%s, %s)
				AND (next_attempt_at IS NULL OR next_attempt_at <= %s)
				AND (locked_until IS NULL OR locked_until < %s)
				ORDER BY id ASC LIMIT %d",
				self::STATUS_PENDING,
				self::STATUS_FAILED,
				$now,
				$now,
				$limit
			)
		);
		$out = array();
		if ( ! is_array( $ids ) ) {
			return $out;
		}
		foreach ( $ids as $id ) {
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET status = %s, locked_until = %s
					WHERE id = %d AND (locked_until IS NULL OR locked_until < %s)
					AND status IN (%s, %s)",
					self::STATUS_PROCESSING,
					$lease,
					(int) $id,
					$now,
					self::STATUS_PENDING,
					self::STATUS_FAILED
				)
			);
			if ( 1 !== (int) $updated ) {
				continue;
			}
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ), ARRAY_A );
			if ( is_array( $row ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $row Delivery row.
	 * @return string sent|failed|gone
	 */
	public static function process_one( array $row ): string {
		global $wpdb;
		$table = $wpdb->prefix . 'c24_notification_deliveries';
		$id    = (int) $row['id'];
		$sid   = (int) $row['subscription_id'];
		$eid   = (int) $row['event_id'];
		$attempts = (int) $row['attempts'] + 1;

		$sub = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'c24_push_subscriptions WHERE id = %d', $sid ),
			ARRAY_A
		);
		if ( ! is_array( $sub ) ) {
			$wpdb->update(
				$table,
				array(
					'status'          => self::STATUS_GONE,
					'attempts'        => $attempts,
					'locked_until'    => null,
					'last_error_code' => 'subscription_missing',
				),
				array( 'id' => $id ),
				array( '%s', '%d', '%s', '%s' ),
				array( '%d' )
			);
			return 'gone';
		}

		$safe = Push_Endpoint_Guard::assert_safe_url( (string) $sub['endpoint'] );
		if ( is_wp_error( $safe ) ) {
			$wpdb->update(
				$table,
				array(
					'status'          => self::STATUS_GONE,
					'attempts'        => $attempts,
					'locked_until'    => null,
					'last_error_code' => 'endpoint_blocked',
				),
				array( 'id' => $id ),
				array( '%s', '%d', '%s', '%s' ),
				array( '%d' )
			);
			$wpdb->delete( $wpdb->prefix . 'c24_push_subscriptions', array( 'id' => $sid ), array( '%d' ) );
			return 'gone';
		}

		$payload = self::build_payload( $eid );
		$result  = self::send( $sub, $payload );

		if ( ! empty( $result['gone'] ) ) {
			$wpdb->update(
				$table,
				array(
					'status'          => self::STATUS_GONE,
					'attempts'        => $attempts,
					'locked_until'    => null,
					'last_error_code' => 'gone',
				),
				array( 'id' => $id ),
				array( '%s', '%d', '%s', '%s' ),
				array( '%d' )
			);
			$wpdb->delete( $wpdb->prefix . 'c24_push_subscriptions', array( 'id' => $sid ), array( '%d' ) );
			return 'gone';
		}

		if ( ! empty( $result['ok'] ) ) {
			$wpdb->update(
				$table,
				array(
					'status'          => self::STATUS_SENT,
					'attempts'        => $attempts,
					'locked_until'    => null,
					'last_error_code' => null,
					'next_attempt_at' => null,
				),
				array( 'id' => $id ),
				array( '%s', '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);
			$wpdb->update(
				$wpdb->prefix . 'c24_push_subscriptions',
				array( 'last_success_at' => DateTime::utc_now_mysql() ),
				array( 'id' => $sid ),
				array( '%s' ),
				array( '%d' )
			);
			return 'sent';
		}

		$error = isset( $result['error'] ) ? substr( (string) $result['error'], 0, 64 ) : 'send_failed';
		if ( $attempts >= self::MAX_ATTEMPTS || empty( $result['retry'] ) ) {
			$wpdb->update(
				$table,
				array(
					'status'          => self::STATUS_FAILED,
					'attempts'        => $attempts,
					'locked_until'    => null,
					'last_error_code' => $error,
					'next_attempt_at' => null,
				),
				array( 'id' => $id ),
				array( '%s', '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);
			return 'failed';
		}

		$delay = min( 3600, (int) pow( 2, min( 8, $attempts ) ) );
		$wpdb->update(
			$table,
			array(
				'status'          => self::STATUS_FAILED,
				'attempts'        => $attempts,
				'locked_until'    => null,
				'last_error_code' => $error,
				'next_attempt_at' => gmdate( 'Y-m-d H:i:s', time() + $delay ),
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%s', '%s', '%s' ),
			array( '%d' )
		);
		return 'failed';
	}

	/**
	 * Minimal public payload.
	 *
	 * @return array{title:string,body:string,tag:string,url:string}
	 */
	public static function build_payload( int $event_id ): array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT type FROM ' . $wpdb->prefix . 'c24_events WHERE id = %d', $event_id ),
			ARRAY_A
		);
		$type = is_array( $row ) ? (string) $row['type'] : 'event';
		$is_call = str_starts_with( $type, 'call_' );
		$title   = $is_call ? 'Cafe24 call' : 'Cafe24 order';
		$body    = $is_call ? 'New waiter call' : 'New hall order';
		return array(
			'title' => $title,
			'body'  => $body,
			'tag'   => 'cafe24-event-' . $event_id,
			'url'   => home_url( '/staff/' ),
		);
	}

	/**
	 * @param array<string, mixed>         $sub Subscription row.
	 * @param array{title:string,body:string,tag:string,url:string} $payload Payload.
	 * @return array{ok:bool,status?:int,retry?:bool,gone?:bool,error?:string}
	 */
	public static function send( array $sub, array $payload ): array {
		if ( null !== self::$transport ) {
			$fn = self::$transport;
			return $fn( $sub, wp_json_encode( $payload ) );
		}
		if ( ! Push::transport_ready() ) {
			return array(
				'ok'    => false,
				'retry' => false,
				'error' => 'transport_unavailable',
			);
		}
		try {
			$auth = array(
				'VAPID' => array(
					'subject'    => defined( 'CAFE24_VAPID_SUBJECT' ) ? (string) CAFE24_VAPID_SUBJECT : 'mailto:ops@example.invalid',
					'publicKey'  => (string) CAFE24_VAPID_PUBLIC_KEY,
					'privateKey' => (string) CAFE24_VAPID_PRIVATE_KEY,
				),
			);
			$web_push = new \Minishlink\WebPush\WebPush( $auth );
			$web_push->setReuseVAPIDHeaders( true );
			$web_push->setAutomaticPadding( true );
			$subscription = \Minishlink\WebPush\Subscription::create(
				array(
					'endpoint' => (string) $sub['endpoint'],
					'keys'     => array(
						'p256dh' => (string) $sub['p256dh'],
						'auth'   => (string) $sub['auth'],
					),
				)
			);
			$report = $web_push->sendOneNotification( $subscription, wp_json_encode( $payload ), array( 'TTL' => 120 ) );
			$status = $report->getResponse() ? $report->getResponse()->getStatusCode() : 0;
			if ( $report->isSuccess() ) {
				return array(
					'ok'     => true,
					'status' => $status,
				);
			}
			if ( in_array( $status, array( 404, 410 ), true ) ) {
				return array(
					'ok'     => false,
					'gone'   => true,
					'status' => $status,
				);
			}
			$retry = $status >= 500 || 429 === $status || 0 === $status;
			return array(
				'ok'     => false,
				'retry'  => $retry,
				'status' => $status,
				'error'  => 'http_' . $status,
			);
		} catch ( \Throwable $e ) {
			return array(
				'ok'    => false,
				'retry' => true,
				'error' => 'exception',
			);
		}
	}

	/**
	 * Health snapshot without secrets.
	 *
	 * @return array<string, mixed>
	 */
	public static function health(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'c24_notification_deliveries';
		$pending = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", self::STATUS_PENDING ) );
		$failed  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", self::STATUS_FAILED ) );
		return array(
			'enabled'           => Push::is_enabled(),
			'transport_ready'   => Push::transport_ready(),
			'pending_deliveries'=> $pending,
			'failed_deliveries' => $failed,
			'cron_scheduled'    => (bool) wp_next_scheduled( 'cafe24_push_deliver' ),
			'library_loaded'    => class_exists( \Minishlink\WebPush\WebPush::class ),
		);
	}
}
