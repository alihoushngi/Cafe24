<?php
/**
 * Report math / CSV / product aggregation checks (remediation F06).
 */

if ( ! defined( 'ABSPATH' ) ) {
	require '/var/www/html/wp-load.php';
}

use Cafe24\Catalog\Categories;
use Cafe24\Catalog\Products;
use Cafe24\Ops\Reports;
use Cafe24\Orders\Order_Status;
use Cafe24\Orders\Orders;
use Cafe24\Security\Guest_Session;
use Cafe24\Security\Origin;
use Cafe24\Tables\Tables;

$failures = 0;
function c24_assert( string $label, bool $ok, string $detail = '' ): void {
	global $failures;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label . ( $detail ? " — {$detail}" : '' ) . PHP_EOL;
	if ( ! $ok ) {
		++$failures;
	}
}

echo "Cafe24 reports checks\n";
global $wpdb;
$_SERVER['HTTP_ORIGIN'] = Origin::site_origin();
$admin = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->users} ORDER BY ID ASC LIMIT 1" );
wp_set_current_user( $admin );
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );

c24_assert( 'csv neutralize equals', '"\'=1+1"' === Reports::csv_cell( '=1+1' ) );
c24_assert( 'csv quote escape', '"a""b"' === Reports::csv_cell( 'a"b' ) );

$table = Tables::create( array( 'label' => 'rpt-check', 'active' => true ) );
c24_assert( 'table', ! is_wp_error( $table ) );
$tid = ! is_wp_error( $table ) ? (int) $table['id'] : 0;

$cat = Categories::create( array( 'name_fa' => 'دسته گزارش چک', 'active' => true ) );
$cid = ! is_wp_error( $cat ) ? (int) $cat['id'] : 0;

$sold = Products::create(
	array(
		'name_fa'             => 'محصول گزارش فروخته',
		'name_en'             => 'Rpt sold',
		'price_toman'         => 40000,
		'available'           => true,
		'categories'          => array( $cid ),
		'primary_category_id' => $cid,
		'status'              => 'publish',
	)
);
$pid = ! is_wp_error( $sold ) ? (int) $sold['id'] : 0;
c24_assert( 'sold product', $pid > 0 );

$zero = Products::create(
	array(
		'name_fa'             => 'محصول گزارش صفر',
		'name_en'             => 'Rpt zero',
		'price_toman'         => 10000,
		'available'           => true,
		'categories'          => array( $cid ),
		'primary_category_id' => $cid,
		'status'              => 'publish',
	)
);
$zero_id = ! is_wp_error( $zero ) ? (int) $zero['id'] : 0;
c24_assert( 'zero product', $zero_id > 0 );

$sess = Guest_Session::create_for_table( $tid );
c24_assert( 'session', ! is_wp_error( $sess ) );
if ( ! is_wp_error( $sess ) ) {
	Guest_Session::set_cookie( $sess['secret'], time() + 3600 );
	$_SERVER['HTTP_X_CAFE24_CSRF'] = $sess['csrf_token'];
}

$body = array(
	'items' => array(
		array(
			'product_id'                => $pid,
			'quantity'                  => 2,
			'expected_unit_price_toman' => 40000,
		),
	),
);
$created = Orders::create_from_guest( $body, 'rpt-idem-' . wp_generate_uuid4() );
c24_assert( 'create order', ! is_wp_error( $created ) && ! empty( $created['created'] ), is_wp_error( $created ) ? $created->get_error_message() : '' );
$oid = ! is_wp_error( $created ) ? (int) $created['order']['id'] : 0;
$ver = ! is_wp_error( $created ) ? (int) $created['order']['version'] : 0;

wp_set_current_user( $admin );
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
foreach ( array( Order_Status::ACCEPTED, Order_Status::PREPARING, Order_Status::SERVED ) as $st ) {
	$u = Orders::update_status( $oid, $st, $ver );
	c24_assert( "status {$st}", ! is_wp_error( $u ) );
	$ver = ! is_wp_error( $u ) ? (int) $u['version'] : $ver;
}
$settle = Orders::settle( $oid, 'card_terminal', $ver );
c24_assert( 'settle card_terminal', ! is_wp_error( $settle ) );

$from = gmdate( 'c', time() - DAY_IN_SECONDS );
$to   = gmdate( 'c', time() + HOUR_IN_SECONDS );

$sum = Reports::summary( array( 'from' => $from, 'to' => $to, 'table_id' => $tid ) );
c24_assert( 'summary ok', ! is_wp_error( $sum ) );
c24_assert( 'settled_count>=1', ! is_wp_error( $sum ) && (int) $sum['settled_count'] >= 1 );
c24_assert( 'settled_sales', ! is_wp_error( $sum ) && (int) $sum['settled_sales_toman'] === 80000 );
c24_assert( 'item_count served', ! is_wp_error( $sum ) && (int) $sum['item_count'] === 2 );

$products = Reports::products( array( 'from' => $from, 'to' => $to ) );
c24_assert( 'products shape', ! is_wp_error( $products ) && isset( $products['popular'], $products['least'] ) );
$popular_ids = array();
$dup         = false;
$sold_qty    = 0;
if ( ! is_wp_error( $products ) ) {
	foreach ( $products['popular'] as $row ) {
		$id = (int) $row['product_id'];
		if ( isset( $popular_ids[ $id ] ) ) {
			$dup = true;
		}
		$popular_ids[ $id ] = true;
		if ( $id === $pid ) {
			$sold_qty = (int) $row['quantity'];
		}
	}
}
c24_assert( 'popular unique product_id', ! $dup );
c24_assert( 'popular qty for sold', 2 === $sold_qty );

$zero_seen = false;
$zero_qty  = -1;
if ( ! is_wp_error( $products ) ) {
	foreach ( $products['least'] as $row ) {
		if ( (int) $row['product_id'] === $zero_id ) {
			$zero_seen = true;
			$zero_qty  = (int) $row['quantity'];
		}
	}
}
c24_assert( 'least includes zero product', $zero_seen && 0 === $zero_qty );

$hourly = Reports::hourly( array( 'from' => $from, 'to' => $to, 'table_id' => $tid ) );
c24_assert( 'hourly list', ! is_wp_error( $hourly ) && is_array( $hourly ) && count( $hourly ) >= 1 );

$csv = Reports::export_csv( array( 'from' => $from, 'to' => $to, 'type' => 'products' ) );
c24_assert( 'export products', ! is_wp_error( $csv ) && isset( $csv['body'] ) && false !== strpos( $csv['body'], 'product_id' ) );
$csv_sum = Reports::export_csv( array( 'from' => $from, 'to' => $to, 'type' => 'summary' ) );
c24_assert( 'export summary', ! is_wp_error( $csv_sum ) && false !== strpos( $csv_sum['body'], 'settled_sales_toman' ) );

// Regression: the 101st sold product must not become a false zero in least.
$wpdb->query( 'START TRANSACTION' );
$source_post = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $pid ), ARRAY_A );
$source_item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}c24_order_items WHERE order_id = %d LIMIT 1", $oid ), ARRAY_A );
$last_product = 0;
for ( $n = 0; $n < 101; $n++ ) {
    $post = $source_post;
    unset( $post['ID'] );
    $post['post_title'] = 'rank-fixture-' . $n;
    $wpdb->insert( $wpdb->posts, $post );
    $last_product = (int) $wpdb->insert_id;
    $item = $source_item;
    unset( $item['id'] );
    $item['product_id'] = $last_product;
    $item['quantity'] = 100 === $n ? 1 : 3;
    $wpdb->insert( $wpdb->prefix . 'c24_order_items', $item );
}
$ranked = Reports::products( array( 'from' => $from, 'to' => $to, 'table_id' => $tid ) );
$last_qty = null;
foreach ( $ranked['least'] as $row ) {
    if ( (int) $row['product_id'] === $last_product ) $last_qty = (int) $row['quantity'];
}
c24_assert( '101st sold product retains quantity in least', 1 === $last_qty );
c24_assert( 'popular response remains capped at 100', 100 === count( $ranked['popular'] ) );
$wpdb->query( 'ROLLBACK' );

$wpdb->delete( $wpdb->prefix . 'c24_settlements', array( 'order_id' => $oid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_events', array( 'order_id' => $oid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_order_items', array( 'order_id' => $oid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_orders', array( 'id' => $oid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_sessions', array( 'table_id' => $tid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_tables', array( 'id' => $tid ), array( '%d' ) );
if ( $pid > 0 ) {
	wp_delete_post( $pid, true );
}
if ( $zero_id > 0 ) {
	wp_delete_post( $zero_id, true );
}
if ( $cid > 0 ) {
	wp_delete_term( $cid, 'c24_category' );
}

echo $failures === 0 ? "ALL CHECKS PASSED\n" : "FAILURES={$failures}\n";
exit( $failures === 0 ? 0 : 1 );
