<?php
/** Local regression: docker compose exec -T wordpress php /scripts/check-task47.php */
require '/var/www/html/wp-load.php';

use Cafe24\Catalog\Products;
use Cafe24\Catalog\Revision;

if ( wp_parse_url( home_url(), PHP_URL_HOST ) !== 'localhost' ) {
	throw new RuntimeException( 'Local fixtures only.' );
}
function verify47( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	echo "PASS {$label}\n";
}
function patch47( $id, $body ) {
	$request = new WP_REST_Request( 'PATCH', '/cafe24/v1/admin/products/' . $id );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
}
$id = $image = 0;
$upload = wp_upload_bits( 'task47.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aH1cAAAAASUVORK5CYII=' ) );
verify47( ! $upload['error'], 'image fixture uploaded' );
try {
	$image = wp_insert_attachment( array( 'post_title' => 'Task47 fixture', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), $upload['file'] );
	verify47( $image > 0, 'image fixture created' );
	$product = Products::create( array( 'name_fa' => 'آزمون موقت ذخیره', 'price_toman' => 1000, 'image_id' => $image ) );
	verify47( ! is_wp_error( $product ), 'product with image created' );
	$id = $product['id'];
	$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
	wp_set_current_user( $admin->ID );
	$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );
	$revision = Revision::current();
	$response = patch47( $id, array( 'price_toman' => 2500, 'name_fa' => 'ویرایش ذخیره شد', 'available' => false, 'image_id' => $image ) );
	verify47( $response->get_status() === 200, 'REST edit with unchanged image succeeds: ' . wp_json_encode( $response->get_data() ) );
	$saved = Products::get_admin( $id );
	verify47( $saved['price_toman'] === 2500 && $saved['name_fa'] === 'ویرایش ذخیره شد' && ! $saved['available'] && $saved['image_id'] === $image, 'read-back retains all edits and image' );
	verify47( Revision::current() > $revision, 'catalog revision invalidated' );
	verify47( patch47( $id, array( 'price_toman' => 3000 ) )->get_status() === 200, 'price-only PATCH preserves existing image' );
	verify47( patch47( $id, array( 'price_toman' => 9000, 'image_id' => 99999999 ) )->get_status() === 400, 'invalid image rejected' );
	verify47( Products::get_admin( $id )['price_toman'] === 3000, 'rejected edit preserves saved price' );
	verify47( patch47( $id, array( 'image_id' => null ) )->get_status() === 200 && Products::get_admin( $id )['image_id'] === null, 'explicit image removal succeeds' );
} finally {
	if ( $id ) { wp_delete_post( $id, true ); }
	if ( $image ) { wp_delete_attachment( $image, true ); }
	if ( file_exists( $upload['file'] ) ) { unlink( $upload['file'] ); }
	wp_set_current_user( 0 );
	unset( $_SERVER['HTTP_X_WP_NONCE'] );
}
