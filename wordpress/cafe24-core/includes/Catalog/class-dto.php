<?php
/**
 * Catalog API DTOs.
 *
 * @package Cafe24
 */

namespace Cafe24\Catalog;

use Cafe24\Post_Types;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps WP entities to API shapes.
 *
 * Public English empty fields are null (never invented translations).
 * Public product categories[] lists only assigned ids with an active path.
 * primary_category_id stays the stored management value even if that path is inactive
 * (no silent rewrite of management data).
 */
final class Dto {
	/**
	 * @param \WP_Term $term Term.
	 * @return array<string, mixed>
	 */
	public static function category_public( \WP_Term $term ): array {
		return array(
			'id'             => (int) $term->term_id,
			'image'          => Media::to_dto( (int) get_term_meta( $term->term_id, Meta::TERM_IMAGE_ID, true ) ?: null ),
			'parent_id'      => (int) $term->parent > 0 ? (int) $term->parent : null,
			'name_fa'        => (string) $term->name,
			'name_en'        => Plain_Text::api_optional_string( (string) get_term_meta( $term->term_id, Meta::TERM_NAME_EN, true ) ),
			'description_fa' => Plain_Text::api_optional_string( (string) get_term_meta( $term->term_id, Meta::TERM_DESCRIPTION_FA, true ) ),
			'description_en' => Plain_Text::api_optional_string( (string) get_term_meta( $term->term_id, Meta::TERM_DESCRIPTION_EN, true ) ),
			'sort_order'     => (int) get_term_meta( $term->term_id, Meta::TERM_SORT_ORDER, true ),
		);
	}

	/**
	 * @param \WP_Term $term Term.
	 * @return array<string, mixed>
	 */
	public static function category_admin( \WP_Term $term ): array {
		$base = self::category_public( $term );
		$base['image_id'] = (int) get_term_meta( $term->term_id, Meta::TERM_IMAGE_ID, true ) ?: null;
		$base['active']         = Categories::is_term_active( (int) $term->term_id );
		$base['path_active']    = Categories::is_path_active( (int) $term->term_id );
		$base['description_fa'] = (string) get_term_meta( $term->term_id, Meta::TERM_DESCRIPTION_FA, true );
		$base['description_en'] = Plain_Text::api_optional_string( (string) get_term_meta( $term->term_id, Meta::TERM_DESCRIPTION_EN, true ) );
		$base['name_en']        = Plain_Text::api_optional_string( (string) get_term_meta( $term->term_id, Meta::TERM_NAME_EN, true ) );
		return $base;
	}

	/**
	 * @param \WP_Post $post Product.
	 * @param bool     $public Public shape (filter categories to active paths).
	 * @return array<string, mixed>
	 */
	public static function product( \WP_Post $post, bool $public = true ): array {
		$id         = (int) $post->ID;
		$name_en    = (string) get_post_meta( $id, Meta::NAME_EN, true );
		$desc_fa    = (string) get_post_meta( $id, Meta::DESCRIPTION_FA, true );
		$desc_en    = (string) get_post_meta( $id, Meta::DESCRIPTION_EN, true );
		$price_raw  = get_post_meta( $id, Meta::PRICE_TOMAN, true );
		$available  = get_post_meta( $id, Meta::AVAILABLE, true );
		$sort       = (int) get_post_meta( $id, Meta::SORT_ORDER, true );
		$primary    = (int) get_post_meta( $id, Meta::PRIMARY_CATEGORY_ID, true );
		$gallery    = self::gallery_ids( $id );
		$thumb      = (int) get_post_thumbnail_id( $id );

		$term_ids = wp_get_post_terms( $id, Post_Types::CATEGORY, array( 'fields' => 'ids' ) );
		if ( ! is_array( $term_ids ) ) {
			$term_ids = array();
		}
		$term_ids = array_map( 'intval', $term_ids );

		if ( $public ) {
			$term_ids = array_values(
				array_filter(
					$term_ids,
					static function ( int $tid ): bool {
						return Categories::is_path_active( $tid );
					}
				)
			);
		}

		$image = Media::to_dto( $thumb > 0 ? $thumb : null );
		$gal   = array();
		foreach ( $gallery as $gid ) {
			$dto = Media::to_dto( $gid );
			if ( null !== $dto ) {
				$gal[] = $dto;
			}
		}

		$dto = array(
			'id'                   => $id,
			'name_fa'              => (string) $post->post_title,
			'name_en'              => Plain_Text::api_optional_string( $name_en ),
			'description_fa'       => Plain_Text::api_optional_string( $desc_fa ),
			'description_en'       => Plain_Text::api_optional_string( $desc_en ),
			'price_toman'          => ( '' === $price_raw || false === $price_raw ) ? null : (int) $price_raw,
			'available'            => (string) $available !== '0',
			'quantity_limit'       => self::quantity_limit( $id ),
			'categories'           => $term_ids,
			'primary_category_id'  => $primary > 0 ? $primary : null,
			'image'                => $image,
			'gallery'              => $gal,
			'sort_order'           => $sort,
		);

		if ( ! $public ) {
			$dto['quantity_limit_override'] = (int) get_post_meta( $id, Meta::QUANTITY_LIMIT, true ) ?: null;
			$dto['status']              = (string) $post->post_status;
			$dto['image_id']            = $thumb > 0 ? $thumb : null;
			$dto['gallery_ids']         = $gallery;
			$dto['description_fa']      = $desc_fa;
			$dto['name_en']             = Plain_Text::api_optional_string( $name_en );
			$dto['description_en']      = Plain_Text::api_optional_string( $desc_en );
			$dto['categories']          = array_map( 'intval', wp_get_post_terms( $id, Post_Types::CATEGORY, array( 'fields' => 'ids' ) ) ?: array() );
		}

		return $dto;
	}

	/**
	 * @return list<int>
	 */
	public static function quantity_limit( int $id ): int {
		return max( 1, min( 99, (int) get_post_meta( $id, Meta::QUANTITY_LIMIT, true ) ?: (int) \Cafe24\Settings::all()['item_quantity_limit'] ) );
	}

	public static function gallery_ids( int $post_id ): array {
		$raw = get_post_meta( $post_id, Meta::GALLERY_IDS, true );
		if ( is_string( $raw ) && '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				return array_values( array_filter( array_map( 'intval', $decoded ) ) );
			}
		}
		if ( is_array( $raw ) ) {
			return array_values( array_filter( array_map( 'intval', $raw ) ) );
		}
		return array();
	}
}
