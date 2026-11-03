<?php
/**
 * Runnable catalog checks for Cafe24 task 04.
 *
 * Usage: docker compose exec -T wordpress php /scripts/check-catalog.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	require '/var/www/html/wp-load.php';
}

use Cafe24\Capabilities;
use Cafe24\Catalog\Categories;
use Cafe24\Catalog\Plain_Text;
use Cafe24\Catalog\Products;
use Cafe24\Catalog\Revision;
use Cafe24\Security\Staff_Auth;
use Cafe24\Settings;

$failures = 0;
$cleanup_product_ids = array();
$cleanup_term_ids    = array();

/**
 * @param string $label Label.
 * @param bool   $ok Pass.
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

/**
 * REST helper as current user.
 *
 * @param string               $method Method.
 * @param string               $route Route.
 * @param array<string, mixed> $body Body.
 */
function c24_rest( string $method, string $route, array $body = array() ): WP_REST_Response {
	$request = new WP_REST_Request( $method, $route );
	if ( ! empty( $body ) ) {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		foreach ( $body as $k => $v ) {
			$request->set_param( $k, $v );
		}
	}
	return rest_do_request( $request );
}

echo "Cafe24 catalog checks\n";

global $wpdb;
$admin_id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->users} ORDER BY ID ASC LIMIT 1" );

// --- Auth gates ---
wp_set_current_user( 0 );
unset( $_SERVER['HTTP_X_WP_NONCE'] );
$guest = c24_rest( 'GET', '/cafe24/v1/admin/products' );
c24_assert( 'guest admin products denied', in_array( $guest->get_status(), array( 401, 403 ), true ), 'status=' . $guest->get_status() );

wp_set_current_user( $admin_id );
$_SERVER['HTTP_X_WP_NONCE'] = 'bad';
$bad_nonce = Staff_Auth::authorize( Capabilities::MANAGE_CATALOG );
c24_assert( 'bad nonce csrf_invalid', is_wp_error( $bad_nonce ) && 'csrf_invalid' === $bad_nonce->get_error_code() );

$waiter = get_user_by( 'login', 'c24_cat_waiter' );
if ( ! $waiter ) {
	$wid = wp_insert_user(
		array(
			'user_login' => 'c24_cat_waiter',
			'user_pass'  => wp_generate_password( 24 ),
			'role'       => 'waiter',
			'user_email' => 'c24-cat-waiter@example.local',
		)
	);
	$waiter = ! is_wp_error( $wid ) ? get_user_by( 'id', $wid ) : false;
}
if ( $waiter ) {
	$waiter->add_cap( \Cafe24\Capabilities::MANAGE_CATALOG, false );
	wp_set_current_user( $waiter->ID );
	$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
	$wres = c24_rest( 'GET', '/cafe24/v1/admin/products' );
	c24_assert( 'restricted waiter admin products forbidden', 403 === $wres->get_status(), 'status=' . $wres->get_status() );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $waiter->ID );
} else {
	c24_assert( 'waiter fixture', false );
}

// Admin CRUD
wp_set_current_user( $admin_id );
$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );

$rev_before = Revision::current();

$c1 = Categories::create(
	array(
		'name_fa'    => 'چک ریشه',
		'name_en'    => 'Check root',
		'active'     => true,
		'sort_order' => 1,
	)
);
c24_assert( 'create root category', ! is_wp_error( $c1 ), is_wp_error( $c1 ) ? $c1->get_error_code() : '' );
$root_id = ! is_wp_error( $c1 ) ? (int) $c1['id'] : 0;
if ( $root_id ) {
	$cleanup_term_ids[] = $root_id;
}

$c2 = Categories::create(
	array(
		'name_fa'    => 'چک فرزند',
		'name_en'    => 'Check child',
		'parent_id'  => $root_id,
		'active'     => true,
		'sort_order' => 2,
	)
);
$child_id = ! is_wp_error( $c2 ) ? (int) $c2['id'] : 0;
if ( $child_id ) {
	$cleanup_term_ids[] = $child_id;
}
c24_assert( 'create child category', $child_id > 0 );

$c3 = Categories::create(
	array(
		'name_fa'    => 'چک نوه',
		'name_en'    => 'Check grandchild',
		'parent_id'  => $child_id,
		'active'     => true,
		'sort_order' => 3,
	)
);
$grand_id = ! is_wp_error( $c3 ) ? (int) $c3['id'] : 0;
if ( $grand_id ) {
	$cleanup_term_ids[] = $grand_id;
}
c24_assert( 'create 3-level category', $grand_id > 0 );

$self_parent = Categories::update( $root_id, array( 'parent_id' => $root_id ) );
c24_assert( 'reject self parent', is_wp_error( $self_parent ) );

$cycle = Categories::update( $root_id, array( 'parent_id' => $grand_id ) );
c24_assert( 'reject cycle parent', is_wp_error( $cycle ) );

$alt = Categories::create(
	array(
		'name_fa' => 'چک مسیر دوم',
		'name_en' => 'Alt path',
		'active'  => true,
	)
);
$alt_id = ! is_wp_error( $alt ) ? (int) $alt['id'] : 0;
if ( $alt_id ) {
	$cleanup_term_ids[] = $alt_id;
}

// Incomplete publish
$bad_pub = Products::create(
	array(
		'name_fa' => '',
		'status'  => 'publish',
	)
);
c24_assert( 'reject incomplete publish', is_wp_error( $bad_pub ) );

$draft = Products::create(
	array(
		'name_fa' => 'پیش‌نویس چک',
		'status'  => 'draft',
	)
);
c24_assert( 'create incomplete draft', ! is_wp_error( $draft ) );
$draft_id = ! is_wp_error( $draft ) ? (int) $draft['id'] : 0;
if ( $draft_id ) {
	$cleanup_product_ids[] = $draft_id;
}

$prod = Products::create(
	array(
		'name_fa'             => 'محصول چنددسته',
		'name_en'             => '',
		'description_fa'      => 'توضیح فارسی',
		'description_en'      => '',
		'price_toman'         => 0,
		'available'           => true,
		'sort_order'          => 5,
		'categories'          => array( $grand_id, $alt_id ),
		'primary_category_id' => $grand_id,
		'status'              => 'publish',
		'gallery_ids'         => array(),
	)
);
c24_assert( 'create publish price zero + empty en', ! is_wp_error( $prod ), is_wp_error( $prod ) ? $prod->get_error_message() : '' );
$prod_id = ! is_wp_error( $prod ) ? (int) $prod['id'] : 0;
if ( $prod_id ) {
	$cleanup_product_ids[] = $prod_id;
}
if ( ! is_wp_error( $prod ) ) {
	c24_assert( 'empty name_en is null', null === $prod['name_en'] );
	c24_assert( 'price zero stored', 0 === $prod['price_toman'] );
	c24_assert( 'empty gallery []', is_array( $prod['gallery'] ) && 0 === count( $prod['gallery'] ) );
	c24_assert( 'null image', null === $prod['image'] );
}

// Invalid image id
$bad_img = Products::update(
	$prod_id,
	array(
		'image_id' => 99999999,
	)
);
c24_assert( 'reject invalid image', is_wp_error( $bad_img ) );
$after_bad = Products::get_admin( $prod_id );
c24_assert( 'invalid mutation preserves product', ! is_wp_error( $after_bad ) && 0 === ( $after_bad['price_toman'] ?? -1 ) );

// PATCH partial
$patched = Products::update( $prod_id, array( 'price_toman' => 125000 ) );
c24_assert( 'patch price only', ! is_wp_error( $patched ) && 125000 === $patched['price_toman'] );
c24_assert( 'patch keeps categories', ! is_wp_error( $patched ) && in_array( $grand_id, $patched['categories'], true ) );

$rev_mid = Revision::current();
c24_assert( 'revision bumped after mutations', $rev_mid > $rev_before, "before={$rev_before} mid={$rev_mid}" );

// Public visibility
$pub = Products::get_public( $prod_id );
c24_assert( 'public product visible', ! is_wp_error( $pub ) );
$draft_pub = Products::get_public( $draft_id );
c24_assert( 'draft not public', is_wp_error( $draft_pub ) && 'not_found' === $draft_pub->get_error_code() );

// Inactive parent hides descendants from public categories, but alt path keeps product.
Categories::update( $root_id, array( 'active' => false ) );
$pub_cats = Categories::list_public();
$pub_ids  = array_map(
	static function ( $row ) {
		return (int) $row['id'];
	},
	$pub_cats
);
c24_assert( 'inactive parent hides grandchild category', ! in_array( $grand_id, $pub_ids, true ) );
c24_assert( 'alt category still public', in_array( $alt_id, $pub_ids, true ) );

$pub2 = Products::get_public( $prod_id );
c24_assert( 'multi-cat product still public via alt path', ! is_wp_error( $pub2 ) );
if ( ! is_wp_error( $pub2 ) ) {
	c24_assert( 'public categories only active paths', in_array( $alt_id, $pub2['categories'], true ) && ! in_array( $grand_id, $pub2['categories'], true ) );
	c24_assert( 'primary_category_id unchanged when path inactive', $grand_id === (int) $pub2['primary_category_id'] );
}

// Restore active for later checks
Categories::update( $root_id, array( 'active' => true ) );

// Delete category with product → 409
$del_linked = Categories::delete( $alt_id );
c24_assert( 'delete linked category conflict', is_wp_error( $del_linked ) && 409 === (int) $del_linked->get_error_data()['status'] );

$del_parent = Categories::delete( $root_id );
c24_assert( 'delete parent with children conflict', is_wp_error( $del_parent ) );

// Trash product
$trashed = Products::delete( $prod_id );
c24_assert( 'trash product', ! is_wp_error( $trashed ) && 'trash' === $trashed['status'] );
$trashed_pub = Products::get_public( $prod_id );
c24_assert( 'trashed not public', is_wp_error( $trashed_pub ) );
$trashed2 = Products::delete( $prod_id );
c24_assert( 'trash again idempotent', ! is_wp_error( $trashed2 ) && 'trash' === $trashed2['status'] );

// Recreate published product for search/pagination
$search_prod = Products::create(
	array(
		'name_fa'             => 'چاي سبز',
		'name_en'             => 'Green tea',
		'description_fa'      => 'نوشیدنی گرم',
		'description_en'      => 'Hot drink',
		'price_toman'         => 90000,
		'categories'          => array( $alt_id ),
		'primary_category_id' => $alt_id,
		'status'              => 'publish',
		'available'           => true,
		'sort_order'          => 50,
	)
);
$search_id = ! is_wp_error( $search_prod ) ? (int) $search_prod['id'] : 0;
if ( $search_id ) {
	$cleanup_product_ids[] = $search_id;
}
c24_assert( 'search fixture product', $search_id > 0 );

// Arabic yeh search against Persian yeh content
$norm_q = Plain_Text::normalize_search( 'چاي' );
$found  = Products::list_public(
	array(
		'category_id' => null,
		'search'      => 'چاي',
		'page'        => 1,
		'per_page'    => 20,
		'offset'      => 0,
	)
);
c24_assert( 'search yeh normalize', ! is_wp_error( $found ) && $found['total'] >= 1, 'norm=' . $norm_q );

$found_en = Products::list_public(
	array(
		'category_id' => null,
		'search'      => 'Green tea',
		'page'        => 1,
		'per_page'    => 20,
		'offset'      => 0,
	)
);
c24_assert( 'search english', ! is_wp_error( $found_en ) && $found_en['total'] >= 1 );

$inactive_filter = Products::list_public(
	array(
		'category_id' => $grand_id,
		'search'      => '',
		'page'        => 1,
		'per_page'    => 20,
		'offset'      => 0,
	)
);
// grand path active again — may be empty of products after trash
c24_assert( 'category filter returns array', ! is_wp_error( $inactive_filter ) );

Categories::update( $alt_id, array( 'active' => false ) );
$empty_inactive = Products::list_public(
	array(
		'category_id' => $alt_id,
		'search'      => '',
		'page'        => 1,
		'per_page'    => 20,
		'offset'      => 0,
	)
);
c24_assert( 'inactive category_id yields empty public list', ! is_wp_error( $empty_inactive ) && 0 === $empty_inactive['total'] );
Categories::update( $alt_id, array( 'active' => true ) );

// Pagination >20 with unique sort, no duplicates
$bulk_ids = array();
for ( $i = 0; $i < 22; $i++ ) {
	$p = Products::create(
		array(
			'name_fa'             => 'صفحه‌بندی ' . $i,
			'name_en'             => 'Page item ' . $i,
			'price_toman'         => 1000 + $i,
			'categories'          => array( $alt_id ),
			'primary_category_id' => $alt_id,
			'status'              => 'publish',
			'sort_order'          => 100 + $i,
			'available'           => true,
		)
	);
	if ( ! is_wp_error( $p ) ) {
		$bulk_ids[]            = (int) $p['id'];
		$cleanup_product_ids[] = (int) $p['id'];
	}
}
c24_assert( 'bulk create >=20', count( $bulk_ids ) >= 20, 'n=' . count( $bulk_ids ) );

$page1 = Products::list_public(
	array(
		'category_id' => $alt_id,
		'search'      => '',
		'page'        => 1,
		'per_page'    => 20,
		'offset'      => 0,
	)
);
$page2 = Products::list_public(
	array(
		'category_id' => $alt_id,
		'search'      => '',
		'page'        => 2,
		'per_page'    => 20,
		'offset'      => 20,
	)
);
c24_assert( 'pagination total accurate', ! is_wp_error( $page1 ) && $page1['total'] >= 21, 'total=' . ( is_wp_error( $page1 ) ? 0 : $page1['total'] ) );
if ( ! is_wp_error( $page1 ) && ! is_wp_error( $page2 ) ) {
	$ids1 = array_map(
		static function ( $r ) {
			return (int) $r['id'];
		},
		$page1['items']
	);
	$ids2 = array_map(
		static function ( $r ) {
			return (int) $r['id'];
		},
		$page2['items']
	);
	c24_assert( 'no duplicate across pages', 0 === count( array_intersect( $ids1, $ids2 ) ) );
	c24_assert( 'page1 size 20', 20 === count( $ids1 ) );
	$ordered = true;
	$prev    = -1;
	foreach ( $page1['items'] as $row ) {
		$key = ( (int) $row['sort_order'] ) * 1000000000 + (int) $row['id'];
		if ( $key < $prev ) {
			$ordered = false;
		}
		$prev = $key;
	}
	c24_assert( 'stable sort_order then id', $ordered );
	echo 'INFO  public list queries page1=' . (int) $page1['queries'] . ' items=' . count( $page1['items'] ) . PHP_EOL;
}

// REST public + admin with cache headers
$rest_pub = c24_rest( 'GET', '/cafe24/v1/products' );
c24_assert( 'GET /products 200', 200 === $rest_pub->get_status() );
$cc = $rest_pub->get_headers();
$ccv = isset( $cc['Cache-Control'] ) ? (string) $cc['Cache-Control'] : ( isset( $cc['cache-control'] ) ? (string) $cc['cache-control'] : '' );
c24_assert( 'public products cacheable', false !== stripos( $ccv, 'max-age' ) );

$rest_admin = c24_rest( 'GET', '/cafe24/v1/admin/products' );
c24_assert( 'GET admin/products 200', 200 === $rest_admin->get_status() );
$ach = $rest_admin->get_headers();
$acv = isset( $ach['Cache-Control'] ) ? (string) $ach['Cache-Control'] : ( isset( $ach['cache-control'] ) ? (string) $ach['cache-control'] : '' );
c24_assert( 'admin products no-store', false !== stripos( $acv, 'no-store' ) );

// SQL/XSS-ish search should not 500
$xss = Products::list_public(
	array(
		'category_id' => null,
		'search'      => "'; DROP TABLE wp_posts;-- <script>",
		'page'        => 1,
		'per_page'    => 20,
		'offset'      => 0,
	)
);
c24_assert( 'hostile search safe', ! is_wp_error( $xss ) );

$bad_sort = c24_rest( 'GET', '/cafe24/v1/products' );
// manually set sort via request
$req = new WP_REST_Request( 'GET', '/cafe24/v1/products' );
$req->set_param( 'sort', 'password' );
$bad_sort_res = rest_do_request( $req );
c24_assert( 'invalid sort rejected', 400 === $bad_sort_res->get_status() );

// Config revision
$cfg = c24_rest( 'GET', '/cafe24/v1/config' );
$cfg_data = $cfg->get_data();
c24_assert( 'config has catalog_revision', isset( $cfg_data['data']['catalog_revision'] ) && (int) $cfg_data['data']['catalog_revision'] >= 1 );

$health = c24_rest( 'GET', '/cafe24/v1/health' );
c24_assert( 'health still ok', 200 === $health->get_status() );

// Cleanup fixtures only
foreach ( $cleanup_product_ids as $pid ) {
	wp_delete_post( (int) $pid, true );
}
usort(
	$cleanup_term_ids,
	static function ( $a, $b ) {
		$da = 0;
		$x  = (int) $a;
		while ( $x > 0 && $da < 20 ) {
			$t = get_term( $x, 'c24_category' );
			if ( ! $t || is_wp_error( $t ) ) {
				break;
			}
			$x = (int) $t->parent;
			++$da;
		}
		$db = 0;
		$y  = (int) $b;
		while ( $y > 0 && $db < 20 ) {
			$t = get_term( $y, 'c24_category' );
			if ( ! $t || is_wp_error( $t ) ) {
				break;
			}
			$y = (int) $t->parent;
			++$db;
		}
		return $db <=> $da;
	}
);
foreach ( $cleanup_term_ids as $tid ) {
	$linked = get_objects_in_term( (int) $tid, 'c24_category' );
	$kids   = get_terms(
		array(
			'taxonomy'   => 'c24_category',
			'parent'     => (int) $tid,
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);
	if ( ( is_array( $linked ) && count( $linked ) > 0 ) || ( is_array( $kids ) && count( $kids ) > 0 ) ) {
		continue;
	}
	wp_delete_term( (int) $tid, 'c24_category' );
}

wp_set_current_user( 0 );
unset( $_SERVER['HTTP_X_WP_NONCE'] );

echo $failures === 0 ? "ALL CHECKS PASSED\n" : "FAILURES={$failures}\n";
exit( $failures === 0 ? 0 : 1 );
