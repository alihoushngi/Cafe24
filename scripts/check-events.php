<?php
/**
 * Event atomicity + feed cursor-first checks (F02 / R07 / R15).
 */

if ( ! defined( 'ABSPATH' ) ) {
	require '/var/www/html/wp-load.php';
}

use Cafe24\Catalog\Categories;
use Cafe24\Catalog\Products;
use Cafe24\Ops\Staff_Feed;
use Cafe24\Orders\Events;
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

echo "Cafe24 events / feed checks\n";
global $wpdb;

$_SERVER['HTTP_ORIGIN'] = Origin::site_origin();
wp_set_current_user( (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->users} ORDER BY ID ASC LIMIT 1" ) );
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );

$table = Tables::create( array( 'label' => 'رویداد-چک', 'active' => true ) );
c24_assert( 'table fixture', ! is_wp_error( $table ) );
$tid = ! is_wp_error( $table ) ? (int) $table['id'] : 0;

$sess = Guest_Session::create_for_table( $tid );
c24_assert( 'session fixture', ! is_wp_error( $sess ) );
if ( ! is_wp_error( $sess ) ) {
	Guest_Session::set_cookie( $sess['secret'], time() + 3600 );
	$_SERVER['HTTP_X_CAFE24_CSRF'] = $sess['csrf_token'];
}

$cat = Categories::create( array( 'name_fa' => 'دسته رویداد', 'active' => true ) );
$cid = ! is_wp_error( $cat ) ? (int) $cat['id'] : 0;
$prod = Products::create(
	array(
		'name_fa'             => 'قلم رویداد',
		'price_toman'         => 10000,
		'available'           => true,
		'categories'          => array( $cid ),
		'primary_category_id' => $cid,
		'status'              => 'publish',
	)
);
c24_assert( 'product', ! is_wp_error( $prod ) );
$pid = ! is_wp_error( $prod ) ? (int) $prod['id'] : 0;

$orders_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}c24_orders" );
$events_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}c24_events" );
$items_before  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}c24_order_items" );

add_filter( 'cafe24_events_force_fail', '__return_true' );
$body = array(
	'items' => array(
		array(
			'product_id'                => $pid,
			'quantity'                  => 1,
			'expected_unit_price_toman' => 10000,
		),
	),
);
$fail = Orders::create_from_guest( $body, 'evt-fail-' . wp_generate_uuid4() );
remove_filter( 'cafe24_events_force_fail', '__return_true' );

c24_assert( 'create rolls back on event fail', is_wp_error( $fail ), is_wp_error( $fail ) ? $fail->get_error_code() : 'not_error' );
$orders_after = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}c24_orders" );
$events_after = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}c24_events" );
$items_after  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}c24_order_items" );
c24_assert( 'orders unchanged', $orders_after === $orders_before, "before={$orders_before} after={$orders_after}" );
c24_assert( 'items unchanged', $items_after === $items_before );
c24_assert( 'events unchanged', $events_after === $events_before );

$ok = Orders::create_from_guest( $body, 'evt-ok-' . wp_generate_uuid4() );
c24_assert( 'create ok', ! is_wp_error( $ok ) && ! empty( $ok['created'] ), is_wp_error( $ok ) ? $ok->get_error_code() : '' );
$oid = ! is_wp_error( $ok ) ? (int) $ok['order']['id'] : 0;
$ver = ! is_wp_error( $ok ) ? (int) $ok['order']['version'] : 0;
$status_before = ! is_wp_error( $ok ) ? (string) $ok['order']['status'] : '';

add_filter( 'cafe24_events_force_fail', '__return_true' );
$st = Orders::update_status( $oid, Order_Status::ACCEPTED, $ver );
remove_filter( 'cafe24_events_force_fail', '__return_true' );
c24_assert( 'status rolls back on event fail', is_wp_error( $st ) );
$dto = Orders::get_dto( $oid );
c24_assert( 'status unchanged', ! is_wp_error( $dto ) && (string) $dto['status'] === $status_before );
c24_assert( 'version unchanged', ! is_wp_error( $dto ) && (int) $dto['version'] === $ver );

$feed = Staff_Feed::feed( 0 );
c24_assert( 'feed snapshot', ! is_wp_error( $feed ) && isset( $feed['cursor'], $feed['snapshot'] ) );
c24_assert( 'feed truncated keys', ! is_wp_error( $feed ) && isset( $feed['truncated']['orders'], $feed['truncated']['calls'] ) );

add_filter( 'cafe24_events_force_fail', '__return_true' );
$bad = Events::append( null, null, null, 'test', null, null, null );
remove_filter( 'cafe24_events_force_fail', '__return_true' );
c24_assert( 'append returns error', is_wp_error( $bad ) );

// Remove only this run's fixtures; no test products in the visible menu.
foreach ( array( 'c24_notification_deliveries', 'c24_events', 'c24_order_items', 'c24_settlements' ) as $table_name ) {
    if ( 'c24_notification_deliveries' === $table_name ) {
        $wpdb->query( $wpdb->prepare( "DELETE n FROM {$wpdb->prefix}c24_notification_deliveries n JOIN {$wpdb->prefix}c24_events e ON e.id = n.event_id WHERE e.order_id = %d", $oid ) );
    } else {
        $wpdb->delete( $wpdb->prefix . $table_name, array( 'order_id' => $oid ) );
    }
}
$wpdb->delete( $wpdb->prefix . 'c24_orders', array( 'id' => $oid ) );
$wpdb->delete( $wpdb->prefix . 'c24_sessions', array( 'table_id' => $tid ) );
$wpdb->delete( $wpdb->prefix . 'c24_tables', array( 'id' => $tid ) );
if ( $pid ) wp_delete_post( $pid, true );
if ( $cid ) wp_delete_term( $cid, 'c24_category' );

if ( $failures > 0 ) {
	echo "FAILED {$failures}\n";
	exit( 1 );
}
echo "ALL CHECKS PASSED\n";
exit( 0 );
