<?php
/**
 * Tables / guest session checks (task 05).
 *
 * Usage: docker compose exec -T wordpress php /scripts/check-tables.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	require '/var/www/html/wp-load.php';
}

use Cafe24\Capabilities;
use Cafe24\Security\Guest_Session;
use Cafe24\Security\Origin;
use Cafe24\Security\Staff_Auth;
use Cafe24\Security\Table_Token_Crypto;
use Cafe24\Tables\Sessions;
use Cafe24\Tables\Tables;

$failures = 0;
$cleanup_ids = array();

/**
 * @param string $label Label.
 * @param bool   $ok Ok.
 * @param string $detail Detail.
 */
function c24_assert( string $label, bool $ok, string $detail = '' ): void {
	global $failures;
	if ( $ok ) {
		echo "PASS  {$label}" . ( $detail ? " — {$detail}" : '' ) . PHP_EOL;
		return;
	}
	++$failures;
	echo "FAIL  {$label}" . ( $detail ? " — {$detail}" : '' ) . PHP_EOL;
}

echo "Cafe24 tables/session checks\n";

global $wpdb;
$admin_id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->users} ORDER BY ID ASC LIMIT 1" );
wp_set_current_user( $admin_id );
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
$_SERVER['HTTP_ORIGIN']     = Origin::site_origin();

c24_assert( 'crypto key ready', Table_Token_Crypto::is_ready() );

$t1 = Tables::create( array( 'label' => 'چک میز A', 'active' => true ) );
c24_assert( 'create table A', ! is_wp_error( $t1 ), is_wp_error( $t1 ) ? $t1->get_error_code() : '' );
$id1 = ! is_wp_error( $t1 ) ? (int) $t1['id'] : 0;
if ( $id1 ) {
	$cleanup_ids[] = $id1;
}

$t2 = Tables::create( array( 'label' => 'چک میز B', 'active' => true ) );
c24_assert( 'create table B', ! is_wp_error( $t2 ) );
$id2 = ! is_wp_error( $t2 ) ? (int) $t2['id'] : 0;
if ( $id2 ) {
	$cleanup_ids[] = $id2;
}

$list = Tables::list_admin( array( 'page' => 1, 'per_page' => 100 ) );
c24_assert( 'admin list has no token fields', ! is_wp_error( $list ) );
if ( ! is_wp_error( $list ) ) {
	$json = wp_json_encode( $list['items'] );
	c24_assert( 'list omits ciphertext/hash', false === stripos( (string) $json, 'token_hash' ) && false === stripos( (string) $json, 'ciphertext' ) );
}

$qr1 = Tables::qr_payload( $id1 );
c24_assert( 'qr payload ok', ! is_wp_error( $qr1 ) && ! empty( $qr1['url'] ) );
$token1 = '';
if ( ! is_wp_error( $qr1 ) ) {
	$parts = wp_parse_url( $qr1['url'] );
	parse_str( isset( $parts['query'] ) ? (string) $parts['query'] : '', $q );
	$token1 = isset( $q['t'] ) ? rawurldecode( (string) $q['t'] ) : '';
	c24_assert( 'qr url has opaque token', strlen( $token1 ) >= 32 );
}

$hash_only = Tables::find_by_token( 'not-a-real-token-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' );
c24_assert( 'bad token not found', is_wp_error( $hash_only ) );

// Exchange reuse same table.
$ex1 = Sessions::exchange( array( 'table_token' => $token1 ) );
c24_assert( 'exchange creates session', ! is_wp_error( $ex1 ), is_wp_error( $ex1 ) ? $ex1->get_error_code() : '' );
$ex1b = Sessions::exchange( array( 'table_token' => $token1 ) );
c24_assert( 'same table reuses session', ! is_wp_error( $ex1b ) && ! empty( $ex1b['reused'] ) );

$qr2 = Tables::qr_payload( $id2 );
$token2 = '';
if ( ! is_wp_error( $qr2 ) ) {
	$parts = wp_parse_url( $qr2['url'] );
	parse_str( isset( $parts['query'] ) ? (string) $parts['query'] : '', $q );
	$token2 = isset( $q['t'] ) ? rawurldecode( (string) $q['t'] ) : '';
}

$change = Sessions::exchange( array( 'table_token' => $token2 ) );
c24_assert( 'table change needs confirm', is_wp_error( $change ) && 'table_change_requires_confirmation' === $change->get_error_code() );

$changed = Sessions::exchange( array( 'table_token' => $token2, 'confirm_table_change' => true ) );
c24_assert( 'confirmed table change ok', ! is_wp_error( $changed ) && empty( $changed['reused'] ) );

$cur = Sessions::current_public();
c24_assert( 'GET session shape', is_array( $cur ) && isset( $cur['csrf_token'], $cur['table']['id'] ) );

// Inactive table.
Tables::update( $id2, array( 'active' => false ) );
$inactive = Sessions::exchange( array( 'table_token' => $token2, 'confirm_table_change' => true ) );
c24_assert( 'inactive table rejected', is_wp_error( $inactive ) && 'table_inactive' === $inactive->get_error_code() );
Tables::update( $id2, array( 'active' => true ) );

// Rotate invalidates old token.
$old_token = $token1;
$rot = Tables::rotate_token( $id1 );
c24_assert( 'rotate ok', ! is_wp_error( $rot ) );
$old_ex = Sessions::exchange( array( 'table_token' => $old_token, 'confirm_table_change' => true ) );
c24_assert( 'old token after rotate fails', is_wp_error( $old_ex ) );

$qr1n = Tables::qr_payload( $id1 );
$new_token = '';
if ( ! is_wp_error( $qr1n ) ) {
	$parts = wp_parse_url( $qr1n['url'] );
	parse_str( isset( $parts['query'] ) ? (string) $parts['query'] : '', $q );
	$new_token = isset( $q['t'] ) ? rawurldecode( (string) $q['t'] ) : '';
}
$new_ex = Sessions::exchange( array( 'table_token' => $new_token, 'confirm_table_change' => true ) );
c24_assert( 'new token works', ! is_wp_error( $new_ex ) );

// Revoke current.
$sess = Guest_Session::current();
if ( is_array( $sess ) ) {
	Sessions::revoke_session_id( (int) $sess['id'] );
	$after = Guest_Session::current();
	c24_assert( 'revoked session rejected', is_wp_error( $after ) );
}

// Archive soft.
$arch = Tables::archive( $id2 );
c24_assert( 'archive soft-deactivates', ! is_wp_error( $arch ) && false === $arch['active'] );
$row2 = Tables::fetch_row( $id2 );
c24_assert( 'archived row retained', ! is_wp_error( $row2 ) );

// Auth: explicit per-user revocation denies table management.
$waiter = get_user_by( 'login', 'c24_tbl_waiter' );
if ( ! $waiter ) {
	$wid = wp_insert_user(
		array(
			'user_login' => 'c24_tbl_waiter',
			'user_pass'  => wp_generate_password( 24 ),
			'role'       => 'waiter',
			'user_email' => 'c24-tbl-waiter@example.local',
		)
	);
	$waiter = ! is_wp_error( $wid ) ? get_user_by( 'id', $wid ) : false;
}
if ( $waiter ) {
	$waiter->add_cap( \Cafe24\Capabilities::MANAGE_TABLES, false );
	wp_set_current_user( $waiter->ID );
	$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
	$denied = Staff_Auth::authorize( Capabilities::MANAGE_TABLES );
	c24_assert( 'restricted waiter cannot manage tables', is_wp_error( $denied ) && 'forbidden' === $denied->get_error_code() );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $waiter->ID );
}

// REST no-store on qr-payload
wp_set_current_user( $admin_id );
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
$req = new WP_REST_Request( 'GET', '/cafe24/v1/admin/tables/' . $id1 . '/qr-payload' );
$res = rest_do_request( $req );
c24_assert( 'qr-payload 200', 200 === $res->get_status(), 'status=' . $res->get_status() );
$hdr = $res->get_headers();
$cc  = isset( $hdr['Cache-Control'] ) ? (string) $hdr['Cache-Control'] : ( isset( $hdr['cache-control'] ) ? (string) $hdr['cache-control'] : '' );
c24_assert( 'qr-payload no-store', false !== stripos( $cc, 'no-store' ) );
$payload_data = $res->get_data();
$enc = wp_json_encode( $payload_data );
c24_assert( 'qr response has no ciphertext field', false === stripos( (string) $enc, 'ciphertext' ) );

$session_req = new WP_REST_Request( 'GET', '/cafe24/v1/session' );
$session_res = rest_do_request( $session_req );
c24_assert( 'GET /session responds', in_array( $session_res->get_status(), array( 200, 401 ), true ) );

// Cleanup fixtures: archive + leave rows (soft). Optionally hard-delete test rows for cleanliness.
foreach ( $cleanup_ids as $cid ) {
	$wpdb->delete( $wpdb->prefix . 'c24_sessions', array( 'table_id' => (int) $cid ), array( '%d' ) );
	$wpdb->delete( $wpdb->prefix . 'c24_tables', array( 'id' => (int) $cid ), array( '%d' ) );
}

wp_set_current_user( 0 );
unset( $_SERVER['HTTP_X_WP_NONCE'], $_SERVER['HTTP_ORIGIN'], $_COOKIE[ Guest_Session::COOKIE_NAME ] );

echo $failures === 0 ? "ALL CHECKS PASSED\n" : "FAILURES={$failures}\n";
exit( $failures === 0 ? 0 : 1 );
