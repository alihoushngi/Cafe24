<?php
/**
 * Calls / reviews / reports / feed checks (tasks 07–09).
 */

if ( ! defined( 'ABSPATH' ) ) {
	require '/var/www/html/wp-load.php';
}

use Cafe24\Ops\Calls;
use Cafe24\Ops\Push;
use Cafe24\Ops\Reports;
use Cafe24\Ops\Reviews;
use Cafe24\Ops\Staff_Feed;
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

echo "Cafe24 ops checks\n";
global $wpdb;
$_SERVER['HTTP_ORIGIN'] = Origin::site_origin();
$admin = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->users} ORDER BY ID ASC LIMIT 1" );
wp_set_current_user( $admin );
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );

$table = Tables::create( array( 'label' => 'ops-check', 'active' => true ) );
$tid = ! is_wp_error( $table ) ? (int) $table['id'] : 0;
$sess = Guest_Session::create_for_table( $tid );
Guest_Session::set_cookie( $sess['secret'], time() + 3600 );
$_SERVER['HTTP_X_CAFE24_CSRF'] = $sess['csrf_token'];

$c1 = Calls::create_from_guest();
c24_assert( 'call create', ! is_wp_error( $c1 ) && ! empty( $c1['created'] ) );
$c2 = Calls::create_from_guest();
c24_assert( 'call reuse open', ! is_wp_error( $c2 ) && empty( $c2['created'] ) );
$cid = (int) $c1['call']['id'];
wp_set_current_user( $admin );
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
$ack = Calls::update_status( $cid, Calls::ACKNOWLEDGED );
c24_assert( 'call ack', ! is_wp_error( $ack ) );
$res = Calls::update_status( $cid, Calls::RESOLVED );
c24_assert( 'call resolve', ! is_wp_error( $res ) );

Guest_Session::set_cookie( $sess['secret'], time() + 3600 );
$_SERVER['HTTP_X_CAFE24_CSRF'] = $sess['csrf_token'];
$_SERVER['HTTP_ORIGIN'] = Origin::site_origin();
$rev = Reviews::create_from_guest( array( 'rating' => 5, 'body' => 'خوب', 'display_name' => 'تست' ) );
c24_assert( 'review create', ! is_wp_error( $rev ) );
$rev2 = Reviews::create_from_guest( array( 'rating' => 4 ) );
c24_assert( 'review unique', is_wp_error( $rev2 ) && 'review_already_exists' === $rev2->get_error_code() );
$rid = (int) $rev['id'];
wp_set_current_user( $admin );
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
$mod = Reviews::moderate( $rid, 'approved' );
c24_assert( 'review moderate', ! is_wp_error( $mod ) && 'approved' === $mod['status'] );
$sum = Reviews::public_summary();
c24_assert( 'review summary', (int) $sum['count'] >= 1 );

$from = gmdate( 'c', time() - DAY_IN_SECONDS );
$to   = gmdate( 'c', time() + HOUR_IN_SECONDS );
$rep = Reports::summary( array( 'from' => $from, 'to' => $to ) );
c24_assert( 'report summary', ! is_wp_error( $rep ) && isset( $rep['order_count'] ) );

$feed = Staff_Feed::feed( 0 );
c24_assert( 'staff feed snapshot', ! is_wp_error( $feed ) && isset( $feed['cursor'] ) );
$cfg = Push::public_config();
c24_assert( 'push config shape', isset( $cfg['enabled'] ) );


$filtered=Reviews::list_admin(array('table_id'=>$tid,'page'=>1,'per_page'=>20,'from'=>gmdate('c',time()-3600),'to'=>gmdate('c',time()+3600)));
c24_assert('review date and table filters include fixture', !is_wp_error($filtered) && in_array($rid,array_column($filtered['items'],'id')));
$future=Reviews::list_admin(array('table_id'=>$tid,'page'=>1,'per_page'=>20,'from'=>gmdate('c',time()+3600)));
c24_assert('review date filter excludes old rows', !is_wp_error($future) && $future['total']===0);
c24_assert('datetime rollover rejected', is_wp_error(\Cafe24\Support\DateTime::parse_iso8601('2026-02-31T00:00:00Z')));
foreach(array(array('open'=>'false'),array('brand_name_fa'=>array()),array('call_cooldown_sec'=>-1)) as $invalid) {
 $request=new WP_REST_Request('PATCH','/cafe24/v1/admin/settings');$request->set_header('content-type','application/json');$request->set_body(wp_json_encode($invalid));
 c24_assert('invalid settings rejected',rest_do_request($request)->get_status()===400);
}

$wpdb->delete( $wpdb->prefix . 'c24_reviews', array( 'id' => $rid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_calls', array( 'table_id' => $tid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_sessions', array( 'table_id' => $tid ), array( '%d' ) );
$wpdb->delete( $wpdb->prefix . 'c24_tables', array( 'id' => $tid ), array( '%d' ) );

echo $failures === 0 ? "ALL CHECKS PASSED\n" : "FAILURES={$failures}\n";
exit( $failures === 0 ? 0 : 1 );
