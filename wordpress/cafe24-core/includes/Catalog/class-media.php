<?php
/**
 * Media Library attachment validation for catalog images.
 *
 * @package Cafe24
 */

namespace Cafe24\Catalog;

use Cafe24\Support\Http;
use Cafe24\Support\Validation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only valid image attachments; never arbitrary URLs.
 */
final class Media {
	/**
	 * Validate a single image attachment id for catalog use.
	 *
	 * @param mixed $value Raw id.
	 * @param string $field Field name.
	 * @return int|\WP_Error
	 */
	public static function parse_image_id( $value, string $field ) {
		$id = Validation::positive_int_id( $value );
		if ( is_wp_error( $id ) ) {
			return Http::error( 'validation_error', __( 'Invalid image id.', 'cafe24' ), 400, array( 'fields' => array( $field ) ) );
		}

		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return Http::error( 'validation_error', __( 'Attachment not found.', 'cafe24' ), 400, array( 'fields' => array( $field ) ) );
		}

		$mime = (string) get_post_mime_type( $id );
		if ( 0 !== strpos( $mime, 'image/' ) ) {
			return Http::error( 'validation_error', __( 'Attachment must be an image.', 'cafe24' ), 400, array( 'fields' => array( $field ) ) );
		}

		if ( ! current_user_can( 'read_post', $id ) && ! current_user_can( 'edit_post', $id ) ) {
			// Staff with manage_catalog may still lack attachment caps; allow if attachment is image and published/inherit.
			if ( ! in_array( $post->post_status, array( 'inherit', 'private', 'publish' ), true ) ) {
				return Http::error( 'forbidden', __( 'Cannot use this attachment.', 'cafe24' ), 403, array( 'fields' => array( $field ) ) );
			}
		}

		return $id;
	}

	/**
	 * @param mixed $value Null or id.
	 * @return int|null|\WP_Error
	 */
	public static function parse_optional_image_id( $value, string $field ) {
		if ( null === $value || '' === $value || false === $value ) {
			return null;
		}
		return self::parse_image_id( $value, $field );
	}

	/**
	 * @param mixed $value List of ids.
	 * @return list<int>|\WP_Error
	 */
	public static function parse_gallery( $value ) {
		if ( null === $value ) {
			return array();
		}
		if ( ! is_array( $value ) ) {
			return Http::error( 'validation_error', __( 'Gallery must be an array of ids.', 'cafe24' ), 400, array( 'fields' => array( 'gallery' ) ) );
		}
		if ( count( $value ) > Limits::GALLERY_MAX ) {
			return Http::error( 'validation_error', __( 'Gallery exceeds max images.', 'cafe24' ), 400, array( 'fields' => array( 'gallery' ) ) );
		}
		$ids = array();
		foreach ( $value as $raw ) {
			$id = self::parse_image_id( $raw, 'gallery' );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$ids[] = $id;
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Public image DTO or null.
	 *
	 * @return array{url:string,alt:string,width:int,height:int}|null
	 */
	public static function to_dto( ?int $attachment_id ): ?array {
		if ( null === $attachment_id || $attachment_id < 1 ) {
			return null;
		}
		$src = wp_get_attachment_image_src( $attachment_id, 'full' );
		if ( ! is_array( $src ) || empty( $src[0] ) ) {
			return null;
		}
		$alt = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		return array(
			'url'    => (string) $src[0],
			'alt'    => $alt,
			'width'  => isset( $src[1] ) ? (int) $src[1] : 0,
			'height' => isset( $src[2] ) ? (int) $src[2] : 0,
		);
	}
}
