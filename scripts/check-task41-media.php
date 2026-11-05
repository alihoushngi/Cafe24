<?php
/** Disposable local check: php /scripts/check-task41-media.php. Never run on hosting. */
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

use Cafe24\Capabilities;
use Cafe24\Catalog\Products;
use Cafe24\Catalog\Categories;

function verify_media(bool $ok, string $name): void {
	if ( ! $ok ) {
		throw new RuntimeException( $name );
	}
	echo "PASS {$name}\n";
}

$login = 'task41m_' . wp_generate_password( 8, false );
$pass  = wp_generate_password( 32 );
$id    = wp_insert_user(
	array(
		'user_login'   => $login,
		'user_pass'    => $pass,
		'display_name' => 'آوا تست',
		'role'         => 'waiter',
	)
);
verify_media( ! is_wp_error( $id ), 'create disposable waiter' );
$attachment_ids = array();
$product_id     = 0;
$category_id    = 0;
$admin_attachment = 0;

try {
	$waiter = get_userdata( $id );
	verify_media( user_can( $waiter, Capabilities::MANAGE_CATALOG ), 'waiter has catalog' );
	verify_media( user_can( $waiter, 'upload_files' ), 'derived upload_files' );
	verify_media( ! user_can( $waiter, 'manage_options' ), 'still not administrator' );

	$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
	wp_set_current_user( $admin->ID );
	$png  = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' );
	$file = wp_upload_bits( 'task41-admin.png', null, $png );
	verify_media( empty( $file['error'] ), 'admin seed image upload' );
	$admin_attachment = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/png',
			'post_title'     => 'task41-admin',
			'post_content'   => '',
			'post_status'    => 'inherit',
		),
		$file['file']
	);
	verify_media( $admin_attachment > 0, 'admin seed attachment' );
	wp_generate_attachment_metadata( $admin_attachment, $file['file'] );
	$attachment_ids[] = $admin_attachment;

	wp_set_current_user( $id );
	$_SERVER['HTTP_X_WP_NONCE'] = wp_create_nonce( 'wp_rest' );

	$query = apply_filters( 'ajax_query_attachments_args', array( 'author' => $id ) );
	verify_media( empty( $query['author'] ), 'shared media query for catalog waiter' );

	$waiter_file = wp_upload_bits( 'task41-waiter.png', null, $png );
	verify_media( empty( $waiter_file['error'] ), 'waiter image upload' );
	$waiter_attachment = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/png',
			'post_title'     => 'task41-waiter',
			'post_content'   => '',
			'post_status'    => 'inherit',
			'post_author'    => $id,
		),
		$waiter_file['file']
	);
	verify_media( $waiter_attachment > 0, 'waiter attachment created' );
	$attachment_ids[] = $waiter_attachment;

	$category = Categories::create(
		array(
			'name_fa' => 'دسته تسک۴۱',
			'active'  => true,
		)
	);
	verify_media( ! is_wp_error( $category ), 'category create' );
	$category_id = (int) $category['id'];

	$product = Products::create(
		array(
			'name_fa'             => 'محصول تسک۴۱',
			'price_toman'         => 12000,
			'categories'          => array( $category_id ),
			'primary_category_id' => $category_id,
			'status'              => 'publish',
			'available'           => true,
			'image_id'            => $admin_attachment,
			'gallery_ids'         => array( $waiter_attachment ),
		)
	);
	verify_media( ! is_wp_error( $product ), 'product save with featured+gallery' );
	$product_id = (int) $product['id'];
	verify_media( (int) $product['image_id'] === $admin_attachment, 'featured image from shared library' );
	verify_media( $product['gallery_ids'] === array( $waiter_attachment ), 'gallery retained' );

	echo "PASS task41 media for local waiter role\n";
	echo "NOTE production accounts ava / mohammadnikkar still require live verification\n";
} finally {
	wp_set_current_user( $admin->ID ?? 1 );
	if ( $product_id ) {
		wp_delete_post( $product_id, true );
	}
	if ( $category_id ) {
		wp_delete_term( $category_id, 'c24_category' );
	}
	foreach ( $attachment_ids as $aid ) {
		wp_delete_attachment( $aid, true );
	}
	wp_delete_user( $id );
}
