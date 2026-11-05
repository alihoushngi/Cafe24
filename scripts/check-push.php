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

// Only new orders and table calls may create OS Push deliveries.
foreach ( array( 'order_updated', 'order_settled', 'call_closed' ) as $ignored_type ) {
	$wpdb->update( $wpdb->prefix . 'c24_events', array( 'type' => $ignored_type ), array( 'id' => $eid ) );
	Push_Delivery::enqueue_for_event( $eid );
	c24_assert( $ignored_type . ' does not enqueue Push', 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}c24_notification_deliveries WHERE event_id=%d", $eid ) ) );
}
$wpdb->update( $wpdb->prefix . 'c24_events', array( 'type' => 'call_opened' ), array( 'id' => $eid ) );
Push_Delivery::enqueue_for_event( $eid );
c24_assert( 'table call enqueues Push', 2 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}c24_notification_deliveries WHERE event_id=%d", $eid ) ) );
$wpdb->delete( $wpdb->prefix . 'c24_notification_deliveries', array( 'event_id' => $eid ) );
$wpdb->update( $wpdb->prefix . 'c24_events', array( 'type' => 'order_created' ), array( 'id' => $eid ) );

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


// Terminal, lease recovery and stale-worker fencing on this fixture only.
$delivery_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}c24_notification_deliveries WHERE event_id=%d AND subscription_id=%d", $eid, $sid_ok ) );
$reset = static function ( array $values ) use ( $wpdb, $delivery_id ): void {
    $wpdb->update( $wpdb->prefix . 'c24_notification_deliveries', array_merge( array( 'status'=>'pending','attempts'=>0,'next_attempt_at'=>null,'locked_until'=>null,'claim_token'=>null ), $values ), array( 'id'=>$delivery_id ) );
};
$reset( array( 'status'=>'processing','locked_until'=>gmdate('Y-m-d H:i:s',time()-10),'claim_token'=>'old-worker' ) );
$reclaimed = Push_Delivery::claim_batch(1);
c24_assert( 'expired processing lease reclaimed', count($reclaimed)===1 && (int)$reclaimed[0]['id']===$delivery_id && (int)$reclaimed[0]['attempts']===1 );
$old = $reclaimed[0];
$wpdb->update( $wpdb->prefix.'c24_notification_deliveries', array('locked_until'=>gmdate('Y-m-d H:i:s',time()-10)), array('id'=>$delivery_id) );
$new = Push_Delivery::claim_batch(1)[0];
$before_calls = $calls;
Push_Delivery::process_one($old);
c24_assert( 'stale owner cannot send or complete', $calls===$before_calls && $wpdb->get_var($wpdb->prepare("SELECT claim_token FROM {$wpdb->prefix}c24_notification_deliveries WHERE id=%d",$delivery_id))===$new['claim_token'] );
Push_Delivery::process_one($new);
$reset(array());
Push_Delivery::set_transport(static fn()=>array('ok'=>false,'retry'=>false,'error'=>'http_400'));
Push_Delivery::process_batch(1);
c24_assert('terminal failure is not retried', $wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}c24_notification_deliveries WHERE id=%d",$delivery_id))==='dead' && count(Push_Delivery::claim_batch(1))===0);
$reset(array('attempts'=>7));
Push_Delivery::set_transport(static fn()=>array('ok'=>false,'retry'=>true,'error'=>'http_503'));
Push_Delivery::process_batch(1);
c24_assert('eighth attempt is terminal', $wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}c24_notification_deliveries WHERE id=%d",$delivery_id))==='dead' && count(Push_Delivery::claim_batch(1))===0);
$reset(array('attempts'=>8,'status'=>'processing','locked_until'=>gmdate('Y-m-d H:i:s',time()-10)));
Push_Delivery::claim_batch(1);
c24_assert('eighth crashed attempt retires', $wpdb->get_var($wpdb->prepare("SELECT status FROM {$wpdb->prefix}c24_notification_deliveries WHERE id=%d",$delivery_id))==='dead');
$reset(array());Push_Delivery::process_batch(1);
$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}c24_notification_deliveries WHERE id=%d",$delivery_id),ARRAY_A);
c24_assert('retryable failure has future backoff', $row['status']==='failed' && strtotime($row['next_attempt_at'].' UTC')>time() && count(Push_Delivery::claim_batch(1))===0);
$options=Push_Endpoint_Guard::connection_options('https://8.8.8.8/push');
c24_assert('transport pins validated address, TLS enabled, redirects and proxies disabled', !is_wp_error($options) && $options['allow_redirects']===false && $options['proxy']==='' && $options['verify']===true && $options['curl'][CURLOPT_RESOLVE]===array('8.8.8.8:443:8.8.8.8'));
foreach(array('0.1.2.3','100.64.0.1','198.18.0.1','224.0.0.1','2001:db8::1','2002:0808:0808::1','::ffff:127.0.0.1') as $ip) c24_assert('reserved IP blocked '.$ip,!Push_Endpoint_Guard::is_public_ip($ip));
$wpdb->query('START TRANSACTION');
$transaction_event=\Cafe24\Orders\Events::append(null,null,$admin,'order_created',null,'submitted');
c24_assert('event and outbox created in same transaction', !is_wp_error($transaction_event) && (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}c24_notification_deliveries WHERE event_id=%d",$transaction_event))===1);
$wpdb->query('ROLLBACK');
c24_assert('transaction rollback removes outbox', (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}c24_notification_deliveries WHERE event_id=%d",$transaction_event))===0);

// Cleanup.
$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->prefix . 'c24_notification_deliveries WHERE event_id = %d', $eid ) );
$wpdb->delete( $wpdb->prefix . 'c24_events', array( 'id' => $eid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_push_subscriptions', array( 'id' => $sid_ok ), array( '%d' ) );
Push_Delivery::set_transport( null );

echo $failures === 0 ? "ALL CHECKS PASSED\n" : "FAILURES={$failures}\n";
exit( $failures === 0 ? 0 : 1 );
