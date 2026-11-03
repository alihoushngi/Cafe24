<?php
/** Resumable catalog import. Existing imported products are never overwritten. */
namespace Cafe24\Catalog;

use Cafe24\Post_Types;
use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Import {
	/** One row/request keeps image processing within shared-host timeouts. */
	public static function product( array $row ) {
		if ( ! current_user_can( 'upload_files' ) ) { return Http::error( 'forbidden', 'Image upload permission required.', 403 ); }
		$key = $row['key'] ?? '';
		if ( ! is_string( $key ) || ! preg_match( '/^[a-z0-9-]{1,100}$/', $key ) ) { return Http::error( 'validation_error', 'Invalid import key.', 400 ); }
		global $wpdb;
		$lock = 'c24_import_' . substr( hash( 'sha256', $key ), 0, 40 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,5)', $lock ) ) ) { return Http::error( 'temporarily_unavailable', 'Import busy; retry.', 503 ); }
		try {
			$existing = get_posts( array( 'post_type' => Post_Types::PRODUCT, 'post_status' => array( 'publish', 'draft', 'trash', 'private', 'pending' ), 'meta_key' => '_c24_import_key', 'meta_value' => $key, 'numberposts' => 1 ) );
			if ( $existing ) { return array( 'id' => $existing[0]->ID, 'skipped' => true ); }
			$category = $row['category'] ?? null;
			$image = $row['image'] ?? null;
			if ( ! is_array( $category ) || ! is_string( $category['name_fa'] ?? null ) || '' === trim( $category['name_fa'] ) || ! is_array( $image ) || ! is_string( $image['base64'] ?? null ) || strlen( $image['base64'] ) > 2800000 ) {
				return Http::error( 'validation_error', 'Category and image required (image max 2MB).', 400 );
			}
			$bytes = base64_decode( $image['base64'], true );
			$info = false === $bytes ? false : @getimagesizefromstring( $bytes );
			$types = array( 'image/webp' => 'webp', 'image/jpeg' => 'jpg', 'image/png' => 'png' );
			if ( ! $info || ! isset( $types[ $info['mime'] ] ) || $info[0] > 4000 || $info[1] > 4000 || strlen( $bytes ) > 2000000 ) { return Http::error( 'validation_error', 'Invalid or oversized image.', 400 ); }
			$term = get_term_by( 'name', $category['name_fa'], Post_Types::CATEGORY );
			if ( $term ) { $category_id = (int) $term->term_id; }
			else {
				$created = Categories::create( array( 'name_fa' => $category['name_fa'], 'name_en' => $category['name_en'] ?? '', 'active' => true, 'sort_order' => $category['sort_order'] ?? 0 ) );
				if ( is_wp_error( $created ) ) { return $created; }
				$category_id = $created['id'];
			}
			$input = array_intersect_key( $row, array_flip( array( 'name_fa', 'name_en', 'description_fa', 'description_en', 'price_toman', 'available', 'sort_order', 'status' ) ) );
			$input['categories'] = array( $category_id );
			$input['primary_category_id'] = $category_id;
			$parsed = Products::parse_input( $input, null, (string) ( $input['status'] ?? 'draft' ), false );
			if ( is_wp_error( $parsed ) ) { return $parsed; }
			$hash = hash( 'sha256', $bytes );
			$media = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_c24_import_image_hash', 'meta_value' => $hash, 'numberposts' => 1 ) );
			if ( $media ) { $image_id = $media[0]->ID; }
			else {
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$upload = wp_upload_bits( 'cafe24-' . substr( $hash, 0, 20 ) . '.' . $types[ $info['mime'] ], null, $bytes );
				if ( $upload['error'] ) { return Http::error( 'temporarily_unavailable', 'Image could not be saved.', 503 ); }
				$image_id = wp_insert_attachment( array( 'post_mime_type' => $info['mime'], 'post_title' => sanitize_text_field( $row['name_fa'] ), 'post_status' => 'inherit' ), $upload['file'], 0, true );
				if ( is_wp_error( $image_id ) ) { wp_delete_file( $upload['file'] ); return $image_id; }
				update_post_meta( $image_id, '_c24_import_image_hash', $hash );
				update_post_meta( $image_id, '_wp_attachment_image_alt', sanitize_text_field( $row['name_fa'] ) );
				wp_update_attachment_metadata( $image_id, wp_generate_attachment_metadata( $image_id, $upload['file'] ) );
			}
			$input['image_id'] = $image_id;
			$product = Products::create( $input );
			if ( is_wp_error( $product ) ) { return $product; }
			update_post_meta( $product['id'], '_c24_import_key', $key );
			return array( 'id' => $product['id'], 'skipped' => false );
		} finally { $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
	}
}
