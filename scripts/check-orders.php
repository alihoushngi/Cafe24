<?php
/**
 * Orders / settlement checks (task 06).
 */

if ( ! defined( 'ABSPATH' ) ) {
	require '/var/www/html/wp-load.php';
}

use Cafe24\Catalog\Products;
use Cafe24\Orders\Order_Status;
use Cafe24\Orders\Orders;
use Cafe24\Security\Guest_Session;
use Cafe24\Security\Origin;
use Cafe24\Tables\Tables;

$failures = 0;

/**
 * @param string $label Label.
 * @param bool   $ok Ok.
 * @param string $detail Detail.
 */
function c24_assert( string $label, bool $ok, string $detail = '' ): void {
	global $failures;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label . ( $detail ? " — {$detail}" : '' ) . PHP_EOL;
	if ( ! $ok ) {
		++$failures;
	}
}

echo "Cafe24 orders checks\n";
global $wpdb;

$_SERVER['HTTP_ORIGIN'] = Origin::site_origin();
wp_set_current_user( (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->users} ORDER BY ID ASC LIMIT 1" ) );
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );

// Fixture table + session + product.
$table = Tables::create( array( 'label' => 'سفارش-چک', 'active' => true ) );
c24_assert( 'table fixture', ! is_wp_error( $table ) );
$tid = ! is_wp_error( $table ) ? (int) $table['id'] : 0;

$cat = \Cafe24\Catalog\Categories::create( array( 'name_fa' => 'دسته سفارش چک', 'active' => true ) );
$cid = ! is_wp_error( $cat ) ? (int) $cat['id'] : 0;
$prod = Products::create(
	array(
		'name_fa'             => 'قلم سفارش چک',
		'name_en'             => 'Order check item',
		'price_toman'         => 50000,
		'available'           => true,
		'categories'          => array( $cid ),
		'primary_category_id' => $cid,
		'status'              => 'publish',
	)
);
$pid = ! is_wp_error( $prod ) ? (int) $prod['id'] : 0;
c24_assert( 'product fixture', $pid > 0 );

$sess = Guest_Session::create_for_table( $tid );
c24_assert( 'session fixture', ! is_wp_error( $sess ) );
if ( ! is_wp_error( $sess ) ) {
	Guest_Session::set_cookie( $sess['secret'], time() + 3600 );
	$_SERVER['HTTP_X_CAFE24_CSRF'] = $sess['csrf_token'];
}

$body = array(
	'items' => array(
		array(
			'product_id'                => $pid,
			'quantity'                  => 2,
			'expected_unit_price_toman' => 50000,
		),
	),
	'note'  => 'check',
);

$r1 = Orders::create_from_guest( $body, 'idem-key-001' );
c24_assert( 'create order', ! is_wp_error( $r1 ) && ! empty( $r1['created'] ), is_wp_error( $r1 ) ? $r1->get_error_code() : '' );
$oid = ! is_wp_error( $r1 ) ? (int) $r1['order']['id'] : 0;

$r2 = Orders::create_from_guest( $body, 'idem-key-001' );
c24_assert( 'idempotent replay', ! is_wp_error( $r2 ) && empty( $r2['created'] ) && $oid === (int) $r2['order']['id'] );

$conflict_body = $body;
$conflict_body['note'] = 'different';
$r3 = Orders::create_from_guest( $conflict_body, 'idem-key-001' );
c24_assert( 'idempotency conflict', is_wp_error( $r3 ) && 'idempotency_conflict' === $r3->get_error_code() );

$price_body = $body;
$price_body['items'][0]['expected_unit_price_toman'] = 1;
$r4 = Orders::create_from_guest( $price_body, 'idem-key-002' );
c24_assert( 'price conflict', is_wp_error( $r4 ) && 'price_changed' === $r4->get_error_code() );

$cnt_orders = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'c24_orders WHERE id = %d', $oid ) );
$cnt_items  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'c24_order_items WHERE order_id = %d', $oid ) );
$cnt_events = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'c24_events WHERE order_id = %d', $oid ) );
c24_assert( 'row counts', 1 === $cnt_orders && 1 === $cnt_items && $cnt_events >= 1, "o={$cnt_orders} i={$cnt_items} e={$cnt_events}" );

// Status machine + version.
$o = Orders::get_dto( $oid );
$v = (int) $o['version'];
$u1 = Orders::update_status( $oid, Order_Status::ACCEPTED, $v );
c24_assert( 'accept', ! is_wp_error( $u1 ) && Order_Status::ACCEPTED === $u1['status'] );
$u_bad = Orders::update_status( $oid, Order_Status::PREPARING, $v );
c24_assert( 'version conflict', is_wp_error( $u_bad ) && 'version_conflict' === $u_bad->get_error_code() );
$v2 = (int) $u1['version'];
$u2 = Orders::update_status( $oid, Order_Status::PREPARING, $v2 );
$u3 = Orders::update_status( $oid, Order_Status::SERVED, (int) $u2['version'] );
c24_assert( 'served', ! is_wp_error( $u3 ) && Order_Status::SERVED === $u3['status'] );

$settle = Orders::settle( $oid, 'cash', (int) $u3['version'] );
c24_assert( 'settle', ! is_wp_error( $settle ) && 'paid' === $settle['order']['payment_status'] );
c24_assert( 'staff settle keeps settlement', ! is_wp_error( $settle ) && isset( $settle['order']['settlement']['method'] ) );
$settle2 = Orders::settle( $oid, 'cash', (int) $settle['order']['version'] );
c24_assert( 'settle replay', ! is_wp_error( $settle2 ) && ! empty( $settle2['settlement_replay'] ) );
$cancel = Orders::update_status( $oid, Order_Status::CANCELLED, (int) $settle['order']['version'] );
c24_assert( 'settled cannot cancel', is_wp_error( $cancel ) );

if ( ! is_wp_error( $sess ) ) {
	Guest_Session::set_cookie( $sess['secret'], time() + 3600 );
	$_SERVER['HTTP_X_CAFE24_CSRF'] = $sess['csrf_token'];
	wp_set_current_user( 0 );
	$guest_replay = Orders::create_from_guest( $body, 'idem-key-001' );
	c24_assert(
		'guest settled idempotency strips settlement',
		! is_wp_error( $guest_replay ) && empty( $guest_replay['created'] ) && ! array_key_exists( 'settlement', $guest_replay['order'] )
	);
}

// Other session cannot read.
$sess2 = Guest_Session::create_for_table( $tid );
if ( ! is_wp_error( $sess2 ) ) {
	Guest_Session::set_cookie( $sess2['secret'], time() + 3600 );
	$_SERVER['HTTP_X_CAFE24_CSRF'] = $sess2['csrf_token'];
	$code = (string) $r1['order']['public_code'];
	$deny = Orders::get_for_guest_by_code( $code );
	c24_assert( 'other session 404', is_wp_error( $deny ) && 'not_found' === $deny->get_error_code() );
}

// Cleanup fixtures.
$wpdb->delete( $wpdb->prefix . 'c24_settlements', array( 'order_id' => $oid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_order_items', array( 'order_id' => $oid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_events', array( 'order_id' => $oid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_orders', array( 'id' => $oid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_sessions', array( 'table_id' => $tid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_tables', array( 'id' => $tid ), array( '%d' ) );
if ( $pid ) {
	wp_delete_post( $pid, true );
}
if ( $cid ) {
	wp_delete_term( $cid, 'c24_category' );
}

echo $failures === 0 ? "ALL CHECKS PASSED\n" : "FAILURES={$failures}\n";
exit( $failures === 0 ? 0 : 1 );
