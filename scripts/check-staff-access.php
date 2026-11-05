<?php
/** Disposable local check: php /scripts/check-staff-access.php. Never run on hosting. */
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
use Cafe24\Capabilities;
use Cafe24\Admin_Page;

function verify_access( bool $ok, string $name ): void {
	if ( ! $ok ) { throw new RuntimeException( $name ); }
	echo "PASS {$name}\n";
}
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
$id = wp_insert_user( array( 'user_login' => 'access29_' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password( 32 ), 'role' => 'waiter' ) );
verify_access( ! is_wp_error( $id ), 'create disposable waiter' );
global $wpdb;
$wpdb->insert( $wpdb->prefix . 'c24_tables', array( 'label' => 'Access29 fixture', 'token_hash' => hash( 'sha256', wp_generate_password( 32 ) ), 'token_ciphertext' => 'fixture', 'token_key_version' => 1, 'active' => 1, 'created_at' => gmdate( 'Y-m-d H:i:s' ), 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ) );
$table_id = (int) $wpdb->insert_id;
$wpdb->insert( $wpdb->prefix . 'c24_calls', array( 'table_id' => $table_id, 'opened_by_session_id' => 1, 'status' => 'open', 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
$call_id = (int) $wpdb->insert_id;
verify_access( $table_id > 0 && $call_id > 0, 'call fixture' );
$event_ids = array(); $delivery_ids = array(); $sub_id = 0;
try {
	$waiter = get_userdata( $id );
	foreach ( Capabilities::all() as $cap ) { verify_access( user_can( $waiter, $cap ), 'waiter default ' . $cap ); }
	verify_access( ! user_can( $waiter, 'manage_options' ) && ! user_can( $waiter, 'edit_users' ) && ! user_can( $waiter, 'install_plugins' ), 'no WordPress administrator privilege' );
	verify_access( user_can( $waiter, 'upload_files' ), 'catalog permits native image picker' );
	wp_set_current_user( $id );
	$query = apply_filters( 'ajax_query_attachments_args', array( 'author' => $id, 'post_mime_type' => 'image' ) );
	verify_access( empty( $query['author'] ), 'catalog media library lists shared images' );
	verify_access( Admin_Page::login_redirect( '', '', $waiter ) === admin_url( 'admin.php?page=cafe24' ), 'waiter login opens cafe dashboard' );
	verify_access( Admin_Page::login_redirect( '', '', $admin ) === admin_url( 'admin.php?page=cafe24' ), 'admin login opens cafe dashboard' );
	wp_set_current_user( $admin->ID );
	ob_start(); Admin_Page::access_fields( $waiter ); $fields = ob_get_clean();
	verify_access( str_contains( $fields, 'cafe24_access_nonce' ) && str_contains( $fields, 'c24_manage_catalog' ), 'admin sees permission editor' );
	$enabled = array( Capabilities::VIEW_ORDERS, Capabilities::HANDLE_CALLS );
	$_POST = array( 'cafe24_access_nonce' => wp_create_nonce( 'cafe24_access_' . $id ), 'cafe24_caps' => $enabled );
	Admin_Page::save_access( $id );
	Capabilities::install(); // Role sync must not undo per-user denials.
	$waiter = new WP_User( $id );
	foreach ( Capabilities::all() as $cap ) { verify_access( user_can( $waiter, $cap ) === in_array( $cap, $enabled, true ), 'per-user access retained after role sync ' . $cap ); }
	verify_access( ! user_can( $waiter, 'upload_files' ), 'catalog revocation removes derived media permission' );
	wp_set_current_user( $id );
	$restricted = apply_filters( 'ajax_query_attachments_args', array( 'author' => $id, 'post_mime_type' => 'image' ) );
	verify_access( isset( $restricted['author'] ) && (int) $restricted['author'] === $id, 'revoked catalog keeps media author filter' );
	$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
	foreach ( array( 'admin/products', 'admin/tables', 'admin/reports/summary', 'admin/reviews', 'admin/settings' ) as $route ) {
		$response = rest_do_request( new WP_REST_Request( 'GET', '/cafe24/v1/' . $route ) );
		verify_access( $response->get_status() === 403, 'REST denied ' . $route );
	}
	verify_access( rest_do_request( new WP_REST_Request( 'GET', '/cafe24/v1/staff/feed' ) )->get_status() === 200, 'operational feed retained' );
	$feed = rest_do_request( new WP_REST_Request( 'GET', '/cafe24/v1/staff/feed' ) )->get_data();
	verify_access( in_array( $call_id, array_map( 'intval', array_column( $feed['data']['snapshot']['calls'], 'id' ) ), true ), 'allowed calls visible in feed' );
	$waiter->add_cap( Capabilities::HANDLE_CALLS, false );
	wp_set_current_user( 0 ); wp_set_current_user( $id );
	$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
	$feed = rest_do_request( new WP_REST_Request( 'GET', '/cafe24/v1/staff/feed' ) )->get_data();
	verify_access( empty( $feed['data']['snapshot']['calls'] ), 'revoked calls redacted at server' );
	$waiter->add_cap( Capabilities::HANDLE_CALLS, true );
	$waiter->add_cap( Capabilities::VIEW_ORDERS, false );
	wp_set_current_user( 0 ); wp_set_current_user( $id );
	$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
	$feed_response = rest_do_request( new WP_REST_Request( 'GET', '/cafe24/v1/staff/feed' ) );
	$feed = $feed_response->get_data();
	verify_access( 200 === $feed_response->get_status() && empty( $feed['data']['snapshot']['orders'] ) && ! empty( $feed['data']['snapshot']['calls'] ), 'calls-only access redacts orders' );

	// Test actual delivery permission checks without any network transmission.
	$now = gmdate( 'Y-m-d H:i:s' );
	$wpdb->insert( $wpdb->prefix . 'c24_push_subscriptions', array( 'user_id' => $id, 'endpoint_hash' => hash( 'sha256', wp_generate_password( 32 ) ), 'endpoint' => 'https://fcm.googleapis.com/access29', 'p256dh' => 'local-test-only', 'auth' => 'local-test-only', 'created_at' => $now ) );
	$sub_id = (int) $wpdb->insert_id;
	$sent = 0;
	\Cafe24\Ops\Push_Delivery::set_transport( static function () use ( &$sent ) { ++$sent; return array( 'ok' => true ); } );
	foreach ( array( 'call_opened', 'order_created' ) as $type ) {
		$wpdb->insert( $wpdb->prefix . 'c24_events', array( 'type' => $type, 'created_at' => $now ) );
		$event_id = (int) $wpdb->insert_id; $event_ids[] = $event_id;
		$token = bin2hex( random_bytes( 16 ) );
		$wpdb->insert( $wpdb->prefix . 'c24_notification_deliveries', array( 'event_id' => $event_id, 'subscription_id' => $sub_id, 'status' => 'processing', 'attempts' => 1, 'locked_until' => gmdate( 'Y-m-d H:i:s', time() + 60 ), 'claim_token' => $token, 'created_at' => $now ) );
		$delivery_id = (int) $wpdb->insert_id; $delivery_ids[] = $delivery_id;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}c24_notification_deliveries WHERE id=%d", $delivery_id ), ARRAY_A );
		\Cafe24\Ops\Push_Delivery::process_one( $row );
	}
	verify_access( 1 === $sent, 'calls-only subscription receives call, never revoked order notification' );
	verify_access( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}c24_push_subscriptions WHERE id=%d", $sub_id ) ) === 1, 'revoked event does not delete valid subscription' );
	// A waiter cannot grant themselves catalog/settings, even with a valid nonce.
	$_POST = array( 'cafe24_access_nonce' => wp_create_nonce( 'cafe24_access_' . $id ), 'cafe24_caps' => Capabilities::all() );
	Admin_Page::save_access( $id );
	verify_access( ! user_can( new WP_User( $id ), Capabilities::MANAGE_SETTINGS ), 'waiter cannot self-escalate' );
	wp_set_current_user( $admin->ID );
	$_POST['cafe24_access_nonce'] = 'invalid';
	Admin_Page::save_access( $id );
	verify_access( ! user_can( new WP_User( $id ), Capabilities::MANAGE_SETTINGS ), 'invalid profile nonce rejected' );
	$_POST['cafe24_access_nonce'] = wp_create_nonce( 'cafe24_access_' . $id );
	Admin_Page::save_access( $id );
	verify_access( user_can( new WP_User( $id ), Capabilities::MANAGE_SETTINGS ), 'admin can restore access' );
} finally {
	\Cafe24\Ops\Push_Delivery::set_transport( null );
	foreach ( $delivery_ids as $delivery_id ) { $wpdb->delete( $wpdb->prefix . 'c24_notification_deliveries', array( 'id' => $delivery_id ) ); }
	foreach ( $event_ids as $event_id ) { $wpdb->delete( $wpdb->prefix . 'c24_events', array( 'id' => $event_id ) ); }
	$wpdb->delete( $wpdb->prefix . 'c24_push_subscriptions', array( 'id' => $sub_id ) );
	wp_set_current_user( $admin->ID );
	wp_delete_user( $id );
	$wpdb->delete( $wpdb->prefix . 'c24_calls', array( 'id' => $call_id ) );
	$wpdb->delete( $wpdb->prefix . 'c24_tables', array( 'id' => $table_id ) );
}
echo "PASS staff access checks\n";
