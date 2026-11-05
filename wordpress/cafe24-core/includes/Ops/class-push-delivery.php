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
	public const STATUS_DEAD = 'dead';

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
		add_action( 'wp_logout', array( self::class, 'logout' ) );
		add_action( 'deleted_user', array( self::class, 'logout' ) );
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
		if ( $event_id < 1 ) { return; }
		self::reconcile_recent_events( 500, $event_id );
	}

	/** Part of the caller's order/call transaction: no commit-to-enqueue crash gap. */
	public static function enqueue_transactional( int $event_id ): bool {
		global $wpdb;
		$p = $wpdb->prefix;
		$now = DateTime::utc_now_mysql();
		$sql = "INSERT IGNORE INTO {$p}c24_notification_deliveries (event_id,subscription_id,status,attempts,next_attempt_at,created_at)
			SELECT e.id,s.id,'pending',0,%s,%s FROM {$p}c24_events e
			INNER JOIN {$p}c24_push_subscriptions s ON s.created_at <= e.created_at
			WHERE e.id=%d AND e.type IN ('order_created','call_opened')";
		return false !== $wpdb->query( $wpdb->prepare( $sql, $now, $now, $event_id ) );
	}

	/** Fill missing event/subscription pairs, never a cursor based on commit order.
	 * Notifications older than 2 minutes are intentionally not replayed; polling owns state.
	 */
	public static function reconcile_recent_events( int $limit = 100, int $event_id = 0 ): int {
		global $wpdb;
		$p = $wpdb->prefix;
		$now = DateTime::utc_now_mysql();
		$since = gmdate( 'Y-m-d H:i:s', time() - 120 );
		$sql = "INSERT IGNORE INTO {$p}c24_notification_deliveries (event_id,subscription_id,status,attempts,next_attempt_at,created_at)
			SELECT e.id,s.id,'pending',0,%s,%s FROM {$p}c24_events e
			INNER JOIN {$p}c24_push_subscriptions s ON s.created_at <= e.created_at
			LEFT JOIN {$p}c24_notification_deliveries d ON d.event_id=e.id AND d.subscription_id=s.id
			WHERE d.id IS NULL AND e.created_at >= %s AND e.type IN ('order_created','call_opened')";
		$args = array( $now, $now, $since );
		if ( $event_id ) { $sql .= ' AND e.id = %d'; $args[] = $event_id; }
		$sql .= ' ORDER BY e.id,s.id LIMIT %d';
		$args[] = max( 1, min( 500, $limit ) );
		$count = $wpdb->query( $wpdb->prepare( $sql, $args ) );
		return false === $count ? 0 : (int) $count;
	}

	/** Shared-device safety: logout revokes all this account's push subscriptions. */
	public static function logout( int $user_id ): void {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'c24_push_subscriptions', array( 'user_id' => $user_id ), array( '%d' ) );
	}

	/**
	 * Claim and process pending deliveries.
	 *
	 * @return array{processed:int,sent:int,failed:int,gone:int}
	 */
	public static function process_batch( int $limit = self::BATCH_SIZE ): array {
		$stats = array( 'processed' => 0, 'sent' => 0, 'failed' => 0, 'gone' => 0 );
		if ( ! Push::transport_ready() && ! FCM::ready() && null === self::$transport ) { return $stats; }
		$deadline = microtime( true ) + 20;
		for ( $i = 0; $i < max( 1, min( 50, $limit ) ) && microtime( true ) < $deadline; ++$i ) {
			// Claim just in time: later jobs cannot lose their lease while waiting in this batch.
			$claimed = self::claim_batch( 1 );
			if ( ! $claimed ) { break; }
			$result = self::process_one( $claimed[0] );
			++$stats['processed'];
			if ( isset( $stats[$result] ) ) { ++$stats[$result]; }
		}
		return $stats;
	}

	/** Atomic claim with lease recovery and a fencing token for completion. */
	public static function claim_batch( int $limit ): array {
		global $wpdb;
		$t = $wpdb->prefix . 'c24_notification_deliveries';
		$now = DateTime::utc_now_mysql();
		$lease = gmdate( 'Y-m-d H:i:s', time() + self::LEASE_SEC );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status='dead',locked_until=NULL,claim_token=NULL,next_attempt_at=NULL WHERE status='processing' AND attempts >= 8 AND locked_until < %s", $now ) );
		$eligible = "attempts < 8 AND (locked_until IS NULL OR locked_until < %s) AND (status='pending' OR status='processing' OR (status='failed' AND next_attempt_at IS NOT NULL AND next_attempt_at <= %s))";
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE {$eligible} ORDER BY id LIMIT %d", $now, $now, max( 1, min( 50, $limit ) ) ) );
		$out = array();
		foreach ( (array) $ids as $id ) {
			$token = bin2hex( random_bytes( 16 ) );
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status='processing',attempts=attempts+1,locked_until=%s,claim_token=%s WHERE id=%d AND {$eligible}", $lease, $token, $id, $now, $now ) );
			if ( 1 === (int) $changed ) {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id=%d AND claim_token=%s", $id, $token ), ARRAY_A );
				if ( $row ) { $out[] = $row; }
			}
		}
		return $out;
	}

	/** @param array<string,mixed> $row Claimed delivery. */
	public static function process_one( array $row ): string {
		global $wpdb;
		$t = $wpdb->prefix . 'c24_notification_deliveries';
		$owner = $wpdb->get_var( $wpdb->prepare( "SELECT claim_token FROM {$t} WHERE id=%d AND status='processing' AND locked_until > %s", $row['id'], DateTime::utc_now_mysql() ) );
		if ( ! is_string( $owner ) || ! hash_equals( $owner, (string) $row['claim_token'] ) ) { return 'failed'; }
		$sub = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}c24_push_subscriptions WHERE id=%d", $row['subscription_id'] ), ARRAY_A );
		if ( ! $sub || ( ! user_can( (int) $sub['user_id'], 'c24_view_orders' ) && ! user_can( (int) $sub['user_id'], 'c24_handle_calls' ) ) ) {
			$result = array( 'gone' => true );
		} else {
			$type = $wpdb->get_var( $wpdb->prepare( "SELECT type FROM {$wpdb->prefix}c24_events WHERE id=%d", $row['event_id'] ) );
			$cap = 'call_opened' === $type ? 'c24_handle_calls' : 'c24_view_orders';
			$result = user_can( (int) $sub['user_id'], $cap ) ? self::send( $sub, self::build_payload( (int) $row['event_id'] ) ) : array( 'error' => 'permission_revoked' );
		}
		$attempts = (int) $row['attempts'];
		$status = ! empty( $result['ok'] ) ? self::STATUS_SENT : ( ! empty( $result['gone'] ) ? self::STATUS_GONE : ( ! empty( $result['retry'] ) && $attempts < self::MAX_ATTEMPTS ? self::STATUS_FAILED : self::STATUS_DEAD ) );
		$next = self::STATUS_FAILED === $status ? gmdate( 'Y-m-d H:i:s', time() + min( 3600, 15 * ( 2 ** $attempts ) ) ) : null;
		$updated = $wpdb->update( $t,
			array( 'status' => $status, 'attempts' => $attempts, 'next_attempt_at' => $next, 'locked_until' => null, 'claim_token' => null, 'last_error_code' => ! empty( $result['ok'] ) ? null : substr( (string) ( $result['error'] ?? 'send_failed' ), 0, 64 ) ),
			array( 'id' => (int) $row['id'], 'claim_token' => (string) $row['claim_token'], 'status' => self::STATUS_PROCESSING )
		);
		if ( 1 === (int) $updated && $sub ) {
			if ( self::STATUS_GONE === $status ) { $wpdb->delete( $wpdb->prefix . 'c24_push_subscriptions', array( 'id' => (int) $sub['id'] ) ); }
			if ( self::STATUS_SENT === $status ) { $wpdb->update( $wpdb->prefix . 'c24_push_subscriptions', array( 'last_success_at' => DateTime::utc_now_mysql() ), array( 'id' => (int) $sub['id'] ) ); }
		}
		return self::STATUS_SENT === $status ? 'sent' : ( self::STATUS_GONE === $status ? 'gone' : 'failed' );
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
		$title   = $is_call ? 'کافه ۲۴ · فراخوان / Call' : 'کافه ۲۴ · سفارش / Order';
		$body    = $is_call ? 'فراخوان تازه گارسون / New waiter call' : 'سفارش تازه سالن / New hall order';
		return array(
			'title' => $title,
			'body'  => $body,
			'tag'   => 'cafe24-event-' . $event_id,
			'url'   => ( $staff_page = get_page_by_path( 'staff' ) ) ? get_permalink( $staff_page ) : home_url( '/staff/' ),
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
		if ( str_starts_with( (string) $sub['endpoint'], 'fcm:' ) ) { return FCM::send( substr( $sub['endpoint'], 4 ), $payload ); }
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
			$options = Push_Endpoint_Guard::connection_options( (string) $sub['endpoint'] );
			if ( is_wp_error( $options ) ) { return array( 'ok' => false, 'retry' => false, 'error' => 'endpoint_blocked' ); }
			$web_push = new \Minishlink\WebPush\WebPush( $auth, array(), 10, $options );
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
