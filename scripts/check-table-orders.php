<?php
/** Disposable local check: docker compose exec -T wordpress php /scripts/check-table-orders.php */
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use Cafe24\Capabilities;
use Cafe24\Catalog\Categories;
use Cafe24\Catalog\Products;
use Cafe24\Orders\Orders;
use Cafe24\Tables\Tables;

function check31( bool $ok, string $name ): void {
	if ( ! $ok ) { throw new RuntimeException( $name ); }
	echo "PASS {$name}\n";
}
function request31( string $method, string $path, array $body = array(), string $key = 'table-order-check31' ) {
	$request = new WP_REST_Request( $method, '/cafe24/v1/' . $path );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_header( 'Idempotency-Key', $key );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
}
global $wpdb;
$user = wp_insert_user( array( 'user_login' => 'table31_' . wp_generate_password( 10, false ), 'user_pass' => wp_generate_password( 32 ), 'role' => 'waiter' ) );
$settings = get_option( 'cafe24_settings' );
$open = $settings; $open['open'] = true; update_option( 'cafe24_settings', $open );
$table = Tables::create( array( 'label' => 'Test31', 'active' => true ) );
$category = Categories::create( array( 'name_fa' => 'Test31-' . $user, 'active' => true ) );
$product = Products::create( array( 'name_fa' => 'Test31', 'price_toman' => 110000, 'categories' => array( $category['id'] ), 'primary_category_id' => $category['id'], 'status' => 'publish', 'available' => true ) );
$orders = array(); $imported = array(); $images = array(); $cats = array( $category['id'] );
try {
	wp_set_current_user( $user ); $_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
	$waiter = new WP_User( $user ); $waiter->add_cap( Capabilities::MANAGE_TABLES, false );
	$tables = request31( 'GET', 'staff/order-tables' );
	check31( 200 === $tables->get_status(), 'order tables without QR management access' );
	foreach ( $tables->get_data()['data'] as $t ) { check31( array_keys( $t ) === array( 'id', 'label' ), 'table labels never expose QR secrets' ); }
	$body = array( 'table_id' => $table['id'], 'items' => array( array( 'product_id' => $product['id'], 'quantity' => 2, 'expected_unit_price_toman' => 110000, 'note' => 'no sugar' ) ), 'note' => 'table service' );
	$r = request31( 'POST', 'staff/orders', $body );
	check31( 201 === $r->get_status(), 'waiter creates table order' );
	$dto = $r->get_data()['data']; $orders[] = $dto['id'];
	check31( $dto['total_toman'] === 220000 && $dto['table_id'] === $table['id'] && 0 === $dto['session_id'] && $dto['items'][0]['note'] === 'no sugar', 'server prices table snapshots and notes' );
	check31( $dto['events'][0]['actor_user_id'] === $user, 'creator audit records authenticated waiter' );
	$replay = request31( 'POST', 'staff/orders', $body );
	check31( 200 === $replay->get_status() && $replay->get_data()['data']['id'] === $dto['id'], 'lost-response retry returns same order' );
	$changed = $body; $changed['table_id'] = $table['id'] + 99999;
	check31( 409 === request31( 'POST', 'staff/orders', $changed )->get_status(), 'same key different table conflicts' );
	$changed = $body; $changed['items'][0]['expected_unit_price_toman'] = 1;
	check31( 409 === request31( 'POST', 'staff/orders', $changed, 'price-check31')->get_status(), 'price manipulation denied' );
	Tables::update( $table['id'], array( 'active' => false ) );
	check31( 403 === request31( 'POST', 'staff/orders', $body, 'inactive-check31' )->get_status(), 'inactive table denied' );
	Tables::update( $table['id'], array( 'active' => true ) );
	$waiter->add_cap( Capabilities::UPDATE_ORDERS, false ); wp_set_current_user( 0 ); wp_set_current_user( $user );
	check31( 403 === request31( 'POST', 'staff/orders', $body )->get_status(), 'revoked write permission denied' );
	$waiter->add_cap( Capabilities::UPDATE_ORDERS, true ); wp_set_current_user( 0 ); wp_set_current_user( $user );
	$_SERVER['HTTP_X_WP_NONCE'] = 'invalid';
	check31( 403 === request31( 'POST', 'staff/orders', $body )->get_status(), 'invalid nonce denied' );
	$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
	$png = base64_encode( file_get_contents( '/var/www/html/wp-content/plugins/cafe24-core/assets/dist/icons/icon-192.png' ) );
	$row = array( 'key' => 'check31-' . $user, 'category' => array( 'name_fa' => $category['name_fa'] ), 'name_fa' => 'واردشده چک', 'name_en' => 'Imported check', 'price_toman' => 250000, 'available' => true, 'status' => 'publish', 'image' => array( 'base64' => $png ) );
	$r = request31( 'POST', 'admin/catalog/import-product', $row );
	check31( 200 === $r->get_status(), 'catalog image import' );
	$id = $r->get_data()['data']['id']; $imported[] = $id; $images[] = get_post_thumbnail_id( $id );
	$r = request31( 'POST', 'admin/catalog/import-product', $row );
	check31( $r->get_data()['data']['skipped'] && $r->get_data()['data']['id'] === $id, 'resume import skips existing product' );
	$row['key'] .= '-bad'; $row['image']['base64'] = base64_encode( '<script>bad</script>' );
	check31( 400 === request31( 'POST', 'admin/catalog/import-product', $row )->get_status(), 'non-image upload denied' );
	$waiter->add_cap( Capabilities::MANAGE_CATALOG, false ); wp_set_current_user( 0 ); wp_set_current_user( $user );
	check31( 403 === request31( 'POST', 'admin/catalog/import-product', $row )->get_status(), 'revoked import capability denied' );
	wp_set_current_user( 0 ); unset( $_SERVER['HTTP_X_WP_NONCE'] );
	check31( 401 === request31( 'POST', 'staff/orders', $body )->get_status(), 'anonymous staff creation denied' );
	foreach ( array( 'menu', 'staff' ) as $entry ) {
		$q = new WP_REST_Request( 'GET', '/cafe24/v1/pwa/manifest.webmanifest' ); $q->set_param( 'entry', $entry );
		$m = rest_do_request( $q )->get_data();
		check31( 'cafe24' === $m['name'] && 'cafe24' === $m['short_name'] && str_contains( $m['icons'][0]['src'], 'icon-192.png?v=' ), $entry . ' branded install identity' );
		check31( $m['start_url'] === home_url( 'staff' === $entry ? '/staff/' : '/' ), $entry . ' correct launch page' );
	}
} finally {
	foreach ( $orders as $id ) {
		$events = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}c24_events WHERE order_id=%d", $id ) );
		foreach ( $events as $event ) { $wpdb->delete( $wpdb->prefix . 'c24_notification_deliveries', array( 'event_id' => $event ) ); }
		$wpdb->delete( $wpdb->prefix . 'c24_events', array( 'order_id' => $id ) );
		$wpdb->delete( $wpdb->prefix . 'c24_order_items', array( 'order_id' => $id ) );
		$wpdb->delete( $wpdb->prefix . 'c24_orders', array( 'id' => $id ) );
	}
	foreach ( array_merge( array( $product['id'] ), $imported ) as $id ) { wp_delete_post( $id, true ); }
	foreach ( array_unique( $images ) as $id ) { wp_delete_attachment( $id, true ); }
	foreach ( $cats as $id ) { wp_delete_term( $id, 'c24_category' ); }
	$wpdb->delete( $wpdb->prefix . 'c24_tables', array( 'id' => $table['id'] ) );
	wp_delete_user( $user ); update_option( 'cafe24_settings', $settings );
}
