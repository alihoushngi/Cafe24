<?php
/**
 * Push outbox / SSRF / worker checks (remediation F07).
 */

if ( ! defined( 'ABSPATH' ) ) {
	require '/var/www/html/wp-load.php';
}

use Cafe24\Ops\Push;
use Cafe24\Ops\Push_Delivery;
use Cafe24\Ops\Push_Endpoint_Guard;
use Cafe24\Security\Origin;
use Cafe24\Support\DateTime;

$failures = 0;
function c24_assert( string $label, bool $ok, string $detail = '' ): void {
	global $failures;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label . ( $detail ? " — {$detail}" : '' ) . PHP_EOL;
	if ( ! $ok ) {
		++$failures;
	}
}

echo "Cafe24 push checks\n";
global $wpdb;
$_SERVER['HTTP_ORIGIN'] = Origin::site_origin();
$admin = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->users} ORDER BY ID ASC LIMIT 1" );
wp_set_current_user( $admin );

c24_assert( 'library loaded', class_exists( \Minishlink\WebPush\WebPush::class ) );
c24_assert( 'localhost blocked', is_wp_error( Push_Endpoint_Guard::assert_safe_url( 'https://localhost/push' ) ) );
c24_assert( 'loopback ip blocked', is_wp_error( Push_Endpoint_Guard::assert_safe_url( 'https://127.0.0.1/push' ) ) );
c24_assert( 'private ip blocked', is_wp_error( Push_Endpoint_Guard::assert_safe_url( 'https://10.0.0.5/push' ) ) );
c24_assert( 'http blocked', is_wp_error( Push_Endpoint_Guard::assert_safe_url( 'http://fcm.googleapis.com/x' ) ) );
c24_assert( 'non-443 blocked', is_wp_error( Push_Endpoint_Guard::assert_safe_url( 'https://fcm.googleapis.com:8443/x' ) ) );
c24_assert( 'ipv6 loopback blocked', ! Push_Endpoint_Guard::is_public_ip( '::1' ) );
c24_assert( 'ipv6 ula blocked', ! Push_Endpoint_Guard::is_public_ip( 'fc00::1' ) );

// Stub transport: first send ok, then gone on second subscription path.
$calls = 0;
Push_Delivery::set_transport(
	static function ( array $sub, string $payload ) use ( &$calls ) {
		++$calls;
		$decoded = json_decode( $payload, true );
		if ( ! is_array( $decoded ) || empty( $decoded['tag'] ) ) {
			return array( 'ok' => false, 'retry' => false, 'error' => 'bad_payload' );
		}
		if ( false !== strpos( (string) $sub['endpoint'], 'gone' ) ) {
			return array( 'ok' => false, 'gone' => true, 'status' => 410 );
		}
		if ( false !== strpos( (string) $sub['endpoint'], 'retry' ) ) {
			return array( 'ok' => false, 'retry' => true, 'status' => 503, 'error' => 'http_503' );
		}
		return array( 'ok' => true, 'status' => 201 );
	}
);

// Force enabled path for enqueue without real VAPID by defining public key if missing.
if ( ! defined( 'CAFE24_VAPID_PUBLIC_KEY' ) ) {
	define( 'CAFE24_VAPID_PUBLIC_KEY', 'BFakePublicKeyForUnitTestOnly__________' );
}

$now = DateTime::utc_now_mysql();
$wpdb->insert(
	$wpdb->prefix . 'c24_events',
	array(
		'order_id'      => null,
		'call_id'       => null,
		'actor_user_id' => $admin,
		'type'          => 'order_created',
		'from_state'    => null,
		'to_state'      => 'submitted',
		'metadata'      => null,
		'created_at'    => $now,
	),
	array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
);
$eid = (int) $wpdb->insert_id;
c24_assert( 'event fixture', $eid > 0 );

$wpdb->insert(
	$wpdb->prefix . 'c24_push_subscriptions',
	array(
		'user_id'       => $admin,
		'endpoint_hash' => hash( 'sha256', 'https://fcm.googleapis.com/fcm/send/test-ok' ),
		'endpoint'      => 'https://fcm.googleapis.com/fcm/send/test-ok',
		'p256dh'        => 'AAAAAAAAAAAAAAAAAAAAAA',
		'auth'          => 'BBBBBBBBBBBB',
		'created_at'    => $now,
	),
	array( '%d', '%s', '%s', '%s', '%s', '%s' )
);
$sid_ok = (int) $wpdb->insert_id;

$wpdb->insert(
	$wpdb->prefix . 'c24_push_subscriptions',
	array(
		'user_id'       => $admin,
		'endpoint_hash' => hash( 'sha256', 'https://fcm.googleapis.com/fcm/send/test-gone' ),
		'endpoint'      => 'https://fcm.googleapis.com/fcm/send/test-gone',
		'p256dh'        => 'CCCCCCCCCCCCCCCCCCCCCC',
		'auth'          => 'DDDDDDDDDDDD',
		'created_at'    => $now,
	),
	array( '%d', '%s', '%s', '%s', '%s', '%s' )
);
$sid_gone = (int) $wpdb->insert_id;

Push_Delivery::enqueue_for_event( $eid );
$cnt = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'c24_notification_deliveries WHERE event_id = %d', $eid ) );
c24_assert( 'enqueue two deliveries', 2 === $cnt );

Push_Delivery::enqueue_for_event( $eid );
$cnt2 = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'c24_notification_deliveries WHERE event_id = %d', $eid ) );
c24_assert( 'enqueue dedupe', 2 === $cnt2 );

$stats = Push_Delivery::process_batch( 10 );
c24_assert( 'processed >=2', $stats['processed'] >= 2, wp_json_encode( $stats ) );
c24_assert( 'sent >=1', $stats['sent'] >= 1 );
c24_assert( 'gone >=1', $stats['gone'] >= 1 );

$sent = (int) $wpdb->get_var(
	$wpdb->prepare(
		'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'c24_notification_deliveries WHERE event_id = %d AND status = %s',
		$eid,
		Push_Delivery::STATUS_SENT
	)
);
c24_assert( 'sent row', $sent >= 1 );

$gone_sub = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . $wpdb->prefix . 'c24_push_subscriptions WHERE id = %d', $sid_gone ) );
c24_assert( 'gone subscription cleaned', null === $gone_sub );

// Lease: claim same id twice should not double-process after sent.
$claimed = Push_Delivery::claim_batch( 5 );
c24_assert( 'no pending after success', 0 === count( $claimed ) );

$health = Push_Delivery::health();
c24_assert( 'health shape', isset( $health['pending_deliveries'], $health['library_loaded'] ) && true === $health['library_loaded'] );
c24_assert( 'public config has transport_ready', array_key_exists( 'transport_ready', Push::public_config() ) );

// Cleanup.
$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->prefix . 'c24_notification_deliveries WHERE event_id = %d', $eid ) );
$wpdb->delete( $wpdb->prefix . 'c24_events', array( 'id' => $eid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_push_subscriptions', array( 'id' => $sid_ok ), array( '%d' ) );
Push_Delivery::set_transport( null );

echo $failures === 0 ? "ALL CHECKS PASSED\n" : "FAILURES={$failures}\n";
exit( $failures === 0 ? 0 : 1 );
