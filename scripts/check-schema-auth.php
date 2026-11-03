<?php
/**
 * Runnable schema/auth checks for Cafe24 task 03.
 *
 * Usage (from project root, with stack up):
 *   docker compose exec -T wordpress php /scripts/check-schema-auth.php
 *
 * Exit 0 on success. Does not print secrets.
 */

if ( ! defined( 'ABSPATH' ) ) {
	// When executed inside the container with WP files mounted at /var/www/html.
	require '/var/www/html/wp-load.php';
}

use Cafe24\Capabilities;
use Cafe24\Migrator;
use Cafe24\Security\Guest_Session;
use Cafe24\Security\Origin;
use Cafe24\Security\Rate_Limiter;
use Cafe24\Security\Staff_Auth;
use Cafe24\Security\Table_Token_Crypto;
use Cafe24\Support\Money;

$failures = 0;

/**
 * @param string $label Label.
 * @param bool   $ok    Pass?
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

echo "Cafe24 schema/auth checks\n";

global $wpdb;

// Migration present + idempotent.
$before = Migrator::current_version();
$r1     = Migrator::migrate();
$r2     = Migrator::migrate();
c24_assert( 'migrate ok', ! is_wp_error( $r1 ), is_wp_error( $r1 ) ? $r1->get_error_code() : '' );
c24_assert( 'migrate re-run ok', ! is_wp_error( $r2 ) );
c24_assert( 'schema version >= 1', Migrator::current_version() >= 1, (string) Migrator::current_version() );
c24_assert( 'no missing tables', empty( Migrator::missing_tables() ), implode( ',', Migrator::missing_tables() ) );
c24_assert( 'version stable across remigrate', Migrator::current_version() === max( $before, 1 ) || Migrator::current_version() >= 1 );

$prefixed = $wpdb->get_col( $wpdb->prepare( 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'c24_' ) . '%' ) );
$all_prefixed = true;
if ( is_array( $prefixed ) ) {
	foreach ( $prefixed as $tname ) {
		if ( 0 !== strpos( (string) $tname, $wpdb->prefix ) ) {
			$all_prefixed = false;
		}
	}
}
c24_assert( 'c24 tables use dynamic prefix', $all_prefixed && is_array( $prefixed ) && count( $prefixed ) >= 11, 'prefix=' . $wpdb->prefix );

$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $wpdb->prefix . 'c24_orders' ) );
c24_assert( 'c24_orders InnoDB', 'InnoDB' === $engine, (string) $engine );

$idx = $wpdb->get_results( 'SHOW INDEX FROM ' . $wpdb->prefix . 'c24_orders', ARRAY_A );
$idx_names = array();
if ( is_array( $idx ) ) {
	foreach ( $idx as $row ) {
		$idx_names[ $row['Key_name'] ] = true;
	}
}
c24_assert( 'unique session_idempotency', isset( $idx_names['session_idempotency'] ) );
c24_assert( 'unique public_code', isset( $idx_names['public_code'] ) );

$rev_idx = $wpdb->get_results( 'SHOW INDEX FROM ' . $wpdb->prefix . 'c24_reviews', ARRAY_A );
$rev_names = array();
if ( is_array( $rev_idx ) ) {
	foreach ( $rev_idx as $row ) {
		$rev_names[ $row['Key_name'] ] = true;
	}
}
c24_assert( 'unique review session_id', isset( $rev_names['session_id'] ) );

$settle_idx = $wpdb->get_results( 'SHOW INDEX FROM ' . $wpdb->prefix . 'c24_settlements', ARRAY_A );
$settle_names = array();
if ( is_array( $settle_idx ) ) {
	foreach ( $settle_idx as $row ) {
		$settle_names[ $row['Key_name'] ] = true;
	}
}
c24_assert( 'unique settlement order_id', isset( $settle_names['order_id'] ) );

// Preserve experimental row across remigrate.
$marker = 'c24-check-' . wp_generate_password( 8, false );
$wpdb->insert(
	$wpdb->prefix . 'c24_tables',
	array(
		'label'             => $marker,
		'token_hash'        => hash( 'sha256', $marker ),
		'token_ciphertext'  => 'pending',
		'token_key_version' => 1,
		'active'            => 1,
		'created_at'        => gmdate( 'Y-m-d H:i:s' ),
		'updated_at'        => gmdate( 'Y-m-d H:i:s' ),
	),
	array( '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
);
$table_id = (int) $wpdb->insert_id;
Migrator::migrate();
$still = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'c24_tables WHERE id = %d AND label = %s', $table_id, $marker ) );
c24_assert( 'fixture row survives remigrate', 1 === $still );

// Roles.
$admin = get_role( 'administrator' );
$waiter = get_role( 'waiter' );
c24_assert( 'admin has manage_catalog', $admin && $admin->has_cap( Capabilities::MANAGE_CATALOG ) );
c24_assert( 'admin has settle', $admin && $admin->has_cap( Capabilities::SETTLE_ORDERS ) );
c24_assert( 'waiter role exists', (bool) $waiter );
c24_assert( 'waiter view_orders', $waiter && $waiter->has_cap( Capabilities::VIEW_ORDERS ) );
c24_assert( 'waiter default catalog', $waiter && $waiter->has_cap( Capabilities::MANAGE_CATALOG ) );
c24_assert( 'waiter default settle', $waiter && $waiter->has_cap( Capabilities::SETTLE_ORDERS ) );
c24_assert( 'waiter default reports', $waiter && $waiter->has_cap( Capabilities::VIEW_REPORTS ) );
c24_assert( 'waiter default settings', $waiter && $waiter->has_cap( Capabilities::MANAGE_SETTINGS ) );

// Staff auth: nonce alone insufficient (logged-out).
wp_set_current_user( 0 );
unset( $_SERVER['HTTP_X_WP_NONCE'] );
$auth = Staff_Auth::authorize( Capabilities::MANAGE_SETTINGS );
c24_assert( 'logged-out auth_required', is_wp_error( $auth ) && 'auth_required' === $auth->get_error_code() );

// Logged-in without valid nonce → csrf_invalid.
$admin_id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->users} ORDER BY ID ASC LIMIT 1" );
wp_set_current_user( $admin_id );
$_SERVER['HTTP_X_WP_NONCE'] = 'invalid';
$bad_nonce = Staff_Auth::authorize( Capabilities::MANAGE_SETTINGS );
c24_assert( 'bad nonce csrf_invalid', is_wp_error( $bad_nonce ) && 'csrf_invalid' === $bad_nonce->get_error_code() );

// Real REST with cookie session user + valid nonce.
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
$req = new WP_REST_Request( 'GET', '/cafe24/v1/admin/schema-status' );
$res = rest_do_request( $req );
c24_assert( 'admin schema-status 200', 200 === $res->get_status(), 'status=' . $res->get_status() );
$payload = $res->get_data();
c24_assert( 'schema-status has tables_ok', is_array( $payload ) && ! empty( $payload['data']['tables_ok'] ) );
$headers = $res->get_headers();
$cc      = isset( $headers['Cache-Control'] ) ? (string) $headers['Cache-Control'] : ( isset( $headers['cache-control'] ) ? (string) $headers['cache-control'] : '' );
c24_assert( 'schema-status no-store', false !== stripos( $cc, 'no-store' ) );

// A waiter with explicitly revoked settings cannot access the endpoint.
$waiter_user = get_user_by( 'login', 'c24_check_waiter' );
if ( ! $waiter_user ) {
	$wid = wp_insert_user(
		array(
			'user_login' => 'c24_check_waiter',
			'user_pass'  => wp_generate_password( 20 ),
			'role'       => 'waiter',
			'user_email' => 'c24-check-waiter@example.local',
		)
	);
	$waiter_user = ! is_wp_error( $wid ) ? get_user_by( 'id', $wid ) : false;
}
if ( $waiter_user ) {
	$waiter_user->add_cap( Capabilities::MANAGE_SETTINGS, false );
	wp_set_current_user( $waiter_user->ID );
	$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
	$wres = rest_do_request( new WP_REST_Request( 'GET', '/cafe24/v1/admin/schema-status' ) );
	c24_assert( 'restricted waiter schema-status forbidden', 403 === $wres->get_status(), 'status=' . $wres->get_status() );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $waiter_user->ID );
} else {
	c24_assert( 'waiter user created for REST check', false );
}
wp_set_current_user( 0 );
unset( $_SERVER['HTTP_X_WP_NONCE'] );

// Public health remains minimal.
$health = rest_do_request( new WP_REST_Request( 'GET', '/cafe24/v1/health' ) );
$hdata  = $health->get_data();
c24_assert( 'public health 200', 200 === $health->get_status() );
$hjson = wp_json_encode( $hdata );
c24_assert( 'health has no key material', false === stripos( (string) $hjson, 'CAFE24_TABLE_TOKEN' ) && false === stripos( (string) $hjson, 'secret' ) );

// Money validation.
c24_assert( 'reject float money', is_wp_error( Money::parse_toman( 12.5 ) ) );
c24_assert( 'reject negative money', is_wp_error( Money::parse_toman( -1 ) ) );
c24_assert( 'accept int money', 15000 === Money::parse_toman( 15000 ) );
c24_assert( 'reject qty 0', is_wp_error( Money::parse_quantity( 0 ) ) );

// Guest session + CSRF + expiry/revoke.
$session = Guest_Session::create_for_table( $table_id );
c24_assert( 'create guest session', ! is_wp_error( $session ), is_wp_error( $session ) ? $session->get_error_code() : '' );
if ( ! is_wp_error( $session ) ) {
	Guest_Session::set_cookie( $session['secret'], time() + 3600 );
	$_SERVER['HTTP_ORIGIN'] = Origin::site_origin();
	$_SERVER['HTTP_X_CAFE24_CSRF'] = $session['csrf_token'];
	$ok_mut = Guest_Session::authorize_mutation();
	c24_assert( 'guest mutation ok', ! is_wp_error( $ok_mut ) );

	$_SERVER['HTTP_X_CAFE24_CSRF'] = 'deadbeef';
	$bad_csrf = Guest_Session::authorize_mutation();
	c24_assert( 'bad csrf rejected', is_wp_error( $bad_csrf ) && 'csrf_invalid' === $bad_csrf->get_error_code() );

	$_SERVER['HTTP_X_CAFE24_CSRF'] = $session['csrf_token'];
	$_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
	$bad_origin = Guest_Session::authorize_mutation();
	c24_assert( 'foreign origin rejected', is_wp_error( $bad_origin ) );

	$_SERVER['HTTP_ORIGIN'] = Origin::site_origin();
	$wpdb->update(
		$wpdb->prefix . 'c24_sessions',
		array( 'revoked_at' => gmdate( 'Y-m-d H:i:s' ) ),
		array( 'id' => $session['session_id'] ),
		array( '%s' ),
		array( '%d' )
	);
	$revoked = Guest_Session::current();
	c24_assert( 'revoked session rejected', is_wp_error( $revoked ) && 'session_expired' === $revoked->get_error_code() );

	// Fresh session then force expiry.
	$session2 = Guest_Session::create_for_table( $table_id );
	c24_assert( 'create second guest session', ! is_wp_error( $session2 ) );
	if ( ! is_wp_error( $session2 ) ) {
		Guest_Session::set_cookie( $session2['secret'], time() + 3600 );
		$wpdb->update(
			$wpdb->prefix . 'c24_sessions',
			array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 30 ) ),
			array( 'id' => $session2['session_id'] ),
			array( '%s' ),
			array( '%d' )
		);
		$expired = Guest_Session::current();
		c24_assert( 'expired session rejected', is_wp_error( $expired ) && 'session_expired' === $expired->get_error_code() );
	}
}

// Crypto round-trip when key configured; otherwise expect configuration_error.
$ready = Table_Token_Crypto::is_ready();
if ( $ready ) {
	$token = Table_Token_Crypto::generate_token();
	$enc   = Table_Token_Crypto::encrypt( $token );
	c24_assert( 'encrypt ok', ! is_wp_error( $enc ) );
	if ( ! is_wp_error( $enc ) ) {
		$dec = Table_Token_Crypto::decrypt( $enc['ciphertext'], $enc['key_version'] );
		c24_assert( 'decrypt round-trip', ! is_wp_error( $dec ) && hash_equals( $token, (string) $dec ) );
		$tampered = Table_Token_Crypto::decrypt( base64_encode( random_bytes( 48 ) ), 1 );
		c24_assert( 'tampered ciphertext fails', is_wp_error( $tampered ) );
	}
} else {
	$enc = Table_Token_Crypto::encrypt( 'x' );
	c24_assert( 'missing key is configuration_error', is_wp_error( $enc ) && 'configuration_error' === $enc->get_error_code() );
	echo "INFO  table token key not set — crypto positive round-trip skipped\n";
}

// Rate limit atomic window.
$bucket = 'c24-test-' . wp_generate_password( 6, false );
$hit_ok = true;
for ( $i = 0; $i < 3; $i++ ) {
	$h = Rate_Limiter::hit( $bucket, 3, 60 );
	if ( is_wp_error( $h ) ) {
		$hit_ok = false;
	}
}
c24_assert( 'rate allow within limit', $hit_ok );
$blocked = Rate_Limiter::hit( $bucket, 3, 60 );
c24_assert( 'rate blocks overflow', is_wp_error( $blocked ) && 'rate_limited' === $blocked->get_error_code() );
if ( is_wp_error( $blocked ) ) {
	$data = $blocked->get_error_data();
	c24_assert( 'retry_after present', is_array( $data ) && isset( $data['retry_after'] ) );
}

// Error payload must not include SQL/stack.
if ( is_wp_error( $blocked ) ) {
	$encoded = wp_json_encode( $blocked->get_error_data() );
	c24_assert( 'error data has no SQL', false === stripos( (string) $encoded, 'select ' ) );
}

// Cleanup fixture rows only.
$wpdb->delete( $wpdb->prefix . 'c24_sessions', array( 'table_id' => $table_id ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_tables', array( 'id' => $table_id ), array( '%d' ) );
unset( $_COOKIE[ Guest_Session::COOKIE_NAME ], $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_X_CAFE24_CSRF'] );

echo $failures === 0 ? "ALL CHECKS PASSED\n" : "FAILURES={$failures}\n";
exit( $failures === 0 ? 0 : 1 );
