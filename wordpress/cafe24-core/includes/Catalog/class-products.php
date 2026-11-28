<?php
/**
 * Product CPT service.
 *
 * @package Cafe24
 */

namespace Cafe24\Catalog;

use Cafe24\Post_Types;
use Cafe24\Support\Http;
use Cafe24\Support\Money;
use Cafe24\Support\Validation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product CRUD + public queries.
 */
final class Products {
	private const ALLOWED_STATUS = array( 'draft', 'publish', 'trash' );
	private const MUTABLE_KEYS   = array(
		'name_fa',
		'name_en',
		'description_fa',
		'description_en',
		'price_toman',
		'available',
		'quantity_limit',
		'sort_order',
		'categories',
		'primary_category_id',
		'image_id',
		'gallery_ids',
		'status',
	);

	/**
	 * Public product list with filters applied before pagination.
	 *
	 * @param array<string, mixed> $params Params.
	 * @return array{items:list<array<string,mixed>>,total:int,queries:int}|\WP_Error
	 */
	public static function list_public( array $params ) {
		global $wpdb;
		$queries_before = $wpdb->num_queries;

		$category_id = null;
		if ( isset( $params['category_id'] ) && '' !== $params['category_id'] && null !== $params['category_id'] ) {
			$cid = Validation::positive_int_id( $params['category_id'] );
			if ( is_wp_error( $cid ) ) {
				return Http::error( 'validation_error', __( 'Invalid category_id.', 'cafe24' ), 400, array( 'fields' => array( 'category_id' ) ) );
			}
			$category_id = $cid;
		}

		$search = isset( $params['search'] ) ? trim( (string) $params['search'] ) : '';
		if ( strlen( $search ) > 200 ) {
			return Http::error( 'validation_error', __( 'Search too long.', 'cafe24' ), 400, array( 'fields' => array( 'search' ) ) );
		}

		$page     = (int) $params['page'];
		$per_page = (int) $params['per_page'];
		$offset   = (int) $params['offset'];

		$ids = self::query_public_ids( $category_id, $search );
		$total = count( $ids );
		$slice = array_slice( $ids, $offset, $per_page );
		$items = array();
		foreach ( $slice as $pid ) {
			$post = get_post( $pid );
			if ( $post instanceof \WP_Post ) {
				$items[] = Dto::product( $post, true );
			}
		}

		return array(
			'items'   => $items,
			'total'   => $total,
			'queries' => max( 0, $wpdb->num_queries - $queries_before ),
		);
	}

	/**
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function get_public( int $id ) {
		$post = get_post( $id );
		if ( ! $post || Post_Types::PRODUCT !== $post->post_type || 'publish' !== $post->post_status ) {
			return Http::error( 'not_found', __( 'Product not found.', 'cafe24' ), 404 );
		}
		if ( ! self::is_publicly_visible( $id ) ) {
			return Http::error( 'not_found', __( 'Product not found.', 'cafe24' ), 404 );
		}
		return Dto::product( $post, true );
	}

	/**
	 * Product has at least one assigned category with active path.
	 */
	public static function is_publicly_visible( int $post_id ): bool {
		$terms = wp_get_post_terms( $post_id, Post_Types::CATEGORY, array( 'fields' => 'ids' ) );
		if ( ! is_array( $terms ) || empty( $terms ) ) {
			return false;
		}
		foreach ( $terms as $tid ) {
			if ( Categories::is_path_active( (int) $tid ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Admin list.
	 *
	 * @param array<string, mixed> $params Params.
	 * @return array{items:list<array<string,mixed>>,total:int}|\WP_Error
	 */
	public static function list_admin( array $params ) {
		$status = $params['status'] ?? 'any';
		if ( null === $status || '' === $status ) {
			$status = 'any';
		}
		$status = (string) $status;
		if ( 'any' !== $status && ! in_array( $status, array( 'draft', 'publish', 'trash' ), true ) ) {
			return Http::error( 'validation_error', __( 'Invalid status filter.', 'cafe24' ), 400, array( 'fields' => array( 'status' ) ) );
		}

		$args = array(
			'post_type'      => Post_Types::PRODUCT,
			'post_status'    => 'any' === $status ? array( 'draft', 'publish', 'trash' ) : $status,
			'posts_per_page' => (int) $params['per_page'],
			'paged'          => (int) $params['page'],
			'orderby'        => 'meta_value_num',
			'meta_key'       => Meta::SORT_ORDER,
			'order'          => 'ASC',
			'fields'         => 'ids',
		);

		$tax_query = array();
		if ( isset( $params['category_id'] ) && '' !== $params['category_id'] && null !== $params['category_id'] ) {
			$cid = Validation::positive_int_id( $params['category_id'] );
			if ( is_wp_error( $cid ) ) {
				return Http::error( 'validation_error', __( 'Invalid category_id.', 'cafe24' ), 400, array( 'fields' => array( 'category_id' ) ) );
			}
			$tax_query[] = array(
				'taxonomy' => Post_Types::CATEGORY,
				'field'    => 'term_id',
				'terms'    => array( $cid ),
			);
		}
		if ( ! empty( $tax_query ) ) {
			$args['tax_query'] = $tax_query;
		}

		$meta_query = array();
		if ( array_key_exists( 'available', $params ) && null !== $params['available'] && '' !== $params['available'] ) {
			$want = filter_var( $params['available'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			if ( null === $want ) {
				return Http::error( 'validation_error', __( 'Invalid available filter.', 'cafe24' ), 400, array( 'fields' => array( 'available' ) ) );
			}
			$meta_query[] = array(
				'key'   => Meta::AVAILABLE,
				'value' => $want ? '1' : '0',
			);
		}
		if ( ! empty( $params['search'] ) ) {
			$norm = Plain_Text::normalize_search( (string) $params['search'] );
			$meta_query[] = array(
				'key'     => Meta::SEARCH_NORM,
				'value'   => $norm,
				'compare' => 'LIKE',
			);
		}
		if ( ! empty( $meta_query ) ) {
			$args['meta_query'] = $meta_query;
		}

		// Secondary stable order by ID via filter.
		add_filter( 'posts_orderby', array( self::class, 'orderby_sort_then_id' ), 10, 2 );
		$q = new \WP_Query( $args );
		remove_filter( 'posts_orderby', array( self::class, 'orderby_sort_then_id' ), 10 );

		$items = array();
		foreach ( $q->posts as $pid ) {
			$post = get_post( (int) $pid );
			if ( $post instanceof \WP_Post ) {
				$items[] = Dto::product( $post, false );
			}
		}
		return array(
			'items' => $items,
			'total' => (int) $q->found_posts,
		);
	}

	/**
	 * @param string    $orderby Orderby.
	 * @param \WP_Query $query Query.
	 */
	public static function orderby_sort_then_id( string $orderby, \WP_Query $query ): string {
		if ( Post_Types::PRODUCT !== $query->get( 'post_type' ) && ! ( is_array( $query->get( 'post_type' ) ) && in_array( Post_Types::PRODUCT, $query->get( 'post_type' ), true ) ) ) {
			return $orderby;
		}
		global $wpdb;
		return "{$wpdb->postmeta}.meta_value+0 ASC, {$wpdb->posts}.ID ASC";
	}

	/**
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function get_admin( int $id ) {
		$post = get_post( $id );
		if ( ! $post || Post_Types::PRODUCT !== $post->post_type ) {
			return Http::error( 'not_found', __( 'Product not found.', 'cafe24' ), 404 );
		}
		return Dto::product( $post, false );
	}

	/**
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function create( array $input ) {
		$input = self::strip_unknown( $input );
		$status = isset( $input['status'] ) ? (string) $input['status'] : 'draft';
		$parsed = self::parse_input( $input, null, $status, false );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		Hooks::begin_service_write();
		$post_id = wp_insert_post(
			array(
				'post_type'   => Post_Types::PRODUCT,
				'post_status' => $parsed['status'],
				'post_title'  => $parsed['name_fa'] !== '' ? $parsed['name_fa'] : 'draft',
			),
			true
		);
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			Hooks::end_service_write();
			return Http::error( 'temporarily_unavailable', __( 'Could not create product.', 'cafe24' ), 503 );
		}
		$post_id = (int) $post_id;
		$ok      = self::apply_parsed( $post_id, $parsed );
		if ( is_wp_error( $ok ) ) {
			wp_delete_post( $post_id, true );
			Hooks::end_service_write();
			return $ok;
		}
		Hooks::end_service_write();
		Revision::bump();
		return self::get_admin( $post_id );
	}

	/**
	 * PATCH — only provided keys.
	 *
	 * @param int                  $id Id.
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function update( int $id, array $input ) {
		$post = get_post( $id );
		if ( ! $post || Post_Types::PRODUCT !== $post->post_type ) {
			return Http::error( 'not_found', __( 'Product not found.', 'cafe24' ), 404 );
		}
		$input = self::strip_unknown( $input );
		if ( empty( $input ) ) {
			return self::get_admin( $id );
		}

		$current = self::read_raw( $post );
		$merged  = $current;
		foreach ( self::MUTABLE_KEYS as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$merged[ $key ] = $input[ $key ];
			}
		}
		$target_status = isset( $merged['status'] ) ? (string) $merged['status'] : (string) $post->post_status;
		$parsed        = self::parse_input( $merged, $id, $target_status, true );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		$snapshot = $current;
		Hooks::begin_service_write();
		$upd = wp_update_post(
			array(
				'ID'          => $id,
				'post_title'  => $parsed['name_fa'] !== '' ? $parsed['name_fa'] : $post->post_title,
				'post_status' => $parsed['status'],
			),
			true
		);
		if ( is_wp_error( $upd ) ) {
			Hooks::end_service_write();
			return Http::error( 'temporarily_unavailable', __( 'Could not update product.', 'cafe24' ), 503 );
		}
		$ok = self::apply_parsed( $id, $parsed );
		if ( is_wp_error( $ok ) ) {
			self::restore( $id, $snapshot );
			Hooks::end_service_write();
			return $ok;
		}
		Hooks::end_service_write();
		Revision::bump();
		return self::get_admin( $id );
	}

	/**
	 * Trash product (idempotent if already trash).
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function delete( int $id ) {
		$post = get_post( $id );
		if ( ! $post || Post_Types::PRODUCT !== $post->post_type ) {
			return Http::error( 'not_found', __( 'Product not found.', 'cafe24' ), 404 );
		}
		if ( 'trash' === $post->post_status ) {
			return Dto::product( $post, false );
		}
		Hooks::begin_service_write();
		$result = wp_trash_post( $id );
		Hooks::end_service_write();
		if ( ! $result ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not trash product.', 'cafe24' ), 503 );
		}
		Revision::bump();
		$trashed = get_post( $id );
		return Dto::product( $trashed instanceof \WP_Post ? $trashed : $post, false );
	}

	/**
	 * @param int|null             $self_id Self.
	 * @param string               $status Target status.
	 * @param bool                 $is_patch Full merged document for patch.
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function parse_input( array $input, ?int $self_id, string $status, bool $is_patch ) {
		unset( $self_id, $is_patch );
		$status_v = Validation::enum( $status, self::ALLOWED_STATUS, 'status' );
		if ( is_wp_error( $status_v ) ) {
			return $status_v;
		}

		$require_publish = ( 'publish' === $status_v );

		$name_fa = Plain_Text::parse( $input['name_fa'] ?? '', Limits::NAME_MAX, 'name_fa', ! $require_publish );
		if ( is_wp_error( $name_fa ) ) {
			return $name_fa;
		}
		$name_en = Plain_Text::parse( $input['name_en'] ?? '', Limits::NAME_MAX, 'name_en', true );
		if ( is_wp_error( $name_en ) ) {
			return $name_en;
		}
		$desc_fa = Plain_Text::parse( $input['description_fa'] ?? '', Limits::DESCRIPTION_MAX, 'description_fa', true );
		if ( is_wp_error( $desc_fa ) ) {
			return $desc_fa;
		}
		$desc_en = Plain_Text::parse( $input['description_en'] ?? '', Limits::DESCRIPTION_MAX, 'description_en', true );
		if ( is_wp_error( $desc_en ) ) {
			return $desc_en;
		}

		$price = null;
		if ( array_key_exists( 'price_toman', $input ) ) {
			if ( null === $input['price_toman'] || '' === $input['price_toman'] ) {
				if ( $require_publish ) {
					return Http::error( 'validation_error', __( 'price_toman is required to publish.', 'cafe24' ), 400, array( 'fields' => array( 'price_toman' ) ) );
				}
				$price = null;
			} else {
				$parsed_price = Money::parse_toman( $input['price_toman'] );
				if ( is_wp_error( $parsed_price ) ) {
					$err = $parsed_price;
					$err->add_data( array( 'fields' => array( 'price_toman' ) ) );
					return Http::error( 'validation_error', __( 'Invalid price_toman.', 'cafe24' ), 400, array( 'fields' => array( 'price_toman' ) ) );
				}
				$price = $parsed_price;
			}
		} elseif ( $require_publish ) {
			return Http::error( 'validation_error', __( 'price_toman is required to publish.', 'cafe24' ), 400, array( 'fields' => array( 'price_toman' ) ) );
		}

		$limit = $input['quantity_limit'] ?? null;
		if ( null !== $limit && ( ! is_int( $limit ) || $limit < 1 || $limit > 99 ) ) { return Http::error( 'validation_error', 'سقف محصول باید بین ۱ تا ۹۹ یا خالی باشد.', 400, array( 'fields' => array( 'quantity_limit' ) ) ); }

		$available = true;
		if ( array_key_exists( 'available', $input ) ) {
			$available = (bool) $input['available'];
		}

		$sort = 0;
		if ( array_key_exists( 'sort_order', $input ) ) {
			$sort = Categories::parse_sort( $input['sort_order'] );
			if ( is_wp_error( $sort ) ) {
				return $sort;
			}
		}

		$categories = array();
		if ( array_key_exists( 'categories', $input ) ) {
			if ( ! is_array( $input['categories'] ) ) {
				return Http::error( 'validation_error', __( 'categories must be an array of ids.', 'cafe24' ), 400, array( 'fields' => array( 'categories' ) ) );
			}
			foreach ( $input['categories'] as $raw ) {
				$tid = Validation::positive_int_id( $raw );
				if ( is_wp_error( $tid ) ) {
					return Http::error( 'validation_error', __( 'Invalid category id.', 'cafe24' ), 400, array( 'fields' => array( 'categories' ) ) );
				}
				$term = get_term( $tid, Post_Types::CATEGORY );
				if ( ! $term || is_wp_error( $term ) ) {
					return Http::error( 'validation_error', __( 'Category not found.', 'cafe24' ), 400, array( 'fields' => array( 'categories' ) ) );
				}
				$categories[] = $tid;
			}
			$categories = array_values( array_unique( $categories ) );
		}

		$primary = null;
		if ( array_key_exists( 'primary_category_id', $input ) ) {
			if ( null === $input['primary_category_id'] || '' === $input['primary_category_id'] ) {
				$primary = null;
			} else {
				$pid = Validation::positive_int_id( $input['primary_category_id'] );
				if ( is_wp_error( $pid ) ) {
					return Http::error( 'validation_error', __( 'Invalid primary_category_id.', 'cafe24' ), 400, array( 'fields' => array( 'primary_category_id' ) ) );
				}
				$primary = $pid;
			}
		}

		if ( null !== $primary && ! in_array( $primary, $categories, true ) ) {
			return Http::error( 'validation_error', __( 'primary_category_id must belong to categories.', 'cafe24' ), 400, array( 'fields' => array( 'primary_category_id' ) ) );
		}
		if ( null === $primary && count( $categories ) > 0 ) {
			$primary = $categories[0];
		}

		if ( $require_publish ) {
			if ( empty( $categories ) ) {
				return Http::error( 'validation_error', __( 'At least one category is required to publish.', 'cafe24' ), 400, array( 'fields' => array( 'categories' ) ) );
			}
			$has_active = false;
			foreach ( $categories as $cid ) {
				if ( Categories::is_path_active( $cid ) ) {
					$has_active = true;
					break;
				}
			}
			if ( ! $has_active ) {
				return Http::error( 'validation_error', __( 'Publish requires a category with an active path.', 'cafe24' ), 400, array( 'fields' => array( 'categories' ) ) );
			}
			if ( null === $price ) {
				return Http::error( 'validation_error', __( 'price_toman is required to publish.', 'cafe24' ), 400, array( 'fields' => array( 'price_toman' ) ) );
			}
		}

		$image_id = null;
		if ( array_key_exists( 'image_id', $input ) ) {
			$image_id = Media::parse_optional_image_id( $input['image_id'], 'image_id' );
			if ( is_wp_error( $image_id ) ) {
				return $image_id;
			}
		}

		$gallery = array();
		if ( array_key_exists( 'gallery_ids', $input ) ) {
			$gallery = Media::parse_gallery( $input['gallery_ids'] );
			if ( is_wp_error( $gallery ) ) {
				return $gallery;
			}
		} elseif ( array_key_exists( 'gallery', $input ) ) {
			// Accept gallery as ids in admin payload alias.
			$gallery = Media::parse_gallery( $input['gallery'] );
			if ( is_wp_error( $gallery ) ) {
				return $gallery;
			}
		}

		return array(
			'name_fa'             => $name_fa,
			'name_en'             => $name_en,
			'description_fa'      => $desc_fa,
			'description_en'      => $desc_en,
			'price_toman'         => $price,
			'available'           => $available,
			'quantity_limit'      => $limit,
			'sort_order'          => $sort,
			'categories'          => $categories,
			'primary_category_id' => $primary,
			'image_id'            => $image_id,
			'gallery_ids'         => $gallery,
			'status'              => $status_v,
		);
	}

	/**
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	private static function strip_unknown( array $input ): array {
		$out = array();
		foreach ( self::MUTABLE_KEYS as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$out[ $key ] = $input[ $key ];
			}
		}
		// Reject sensitive keys silently by omission (author, capability, arbitrary meta).
		return $out;
	}

	/**
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private static function read_raw( \WP_Post $post ): array {
		$id = (int) $post->ID;
		$price_raw = get_post_meta( $id, Meta::PRICE_TOMAN, true );
		return array(
			'name_fa'             => (string) $post->post_title,
			'name_en'             => (string) get_post_meta( $id, Meta::NAME_EN, true ),
			'description_fa'      => (string) get_post_meta( $id, Meta::DESCRIPTION_FA, true ),
			'description_en'      => (string) get_post_meta( $id, Meta::DESCRIPTION_EN, true ),
			'price_toman'         => ( '' === $price_raw || false === $price_raw ) ? null : (int) $price_raw,
			'quantity_limit'      => (int) get_post_meta( $id, Meta::QUANTITY_LIMIT, true ) ?: null,
			'available'           => (string) get_post_meta( $id, Meta::AVAILABLE, true ) !== '0',
			'sort_order'          => (int) get_post_meta( $id, Meta::SORT_ORDER, true ),
			'categories'          => array_map( 'intval', wp_get_post_terms( $id, Post_Types::CATEGORY, array( 'fields' => 'ids' ) ) ?: array() ),
			'primary_category_id' => ( (int) get_post_meta( $id, Meta::PRIMARY_CATEGORY_ID, true ) ) ?: null,
			'image_id'            => ( (int) get_post_thumbnail_id( $id ) ) ?: null,
			'gallery_ids'         => Dto::gallery_ids( $id ),
			'status'              => (string) $post->post_status,
		);
	}

	/**
	 * @param int                  $post_id Id.
	 * @param array<string, mixed> $parsed Parsed.
	 * @return true|\WP_Error
	 */
	private static function apply_parsed( int $post_id, array $parsed ) {
		update_post_meta( $post_id, Meta::NAME_EN, $parsed['name_en'] );
		update_post_meta( $post_id, Meta::DESCRIPTION_FA, $parsed['description_fa'] );
		update_post_meta( $post_id, Meta::DESCRIPTION_EN, $parsed['description_en'] );
		if ( null === $parsed['price_toman'] ) {
			delete_post_meta( $post_id, Meta::PRICE_TOMAN );
		} else {
			update_post_meta( $post_id, Meta::PRICE_TOMAN, (string) (int) $parsed['price_toman'] );
		}
		if ( null === ( $parsed['quantity_limit'] ?? null ) ) { delete_post_meta( $post_id, Meta::QUANTITY_LIMIT ); } else { update_post_meta( $post_id, Meta::QUANTITY_LIMIT, $parsed['quantity_limit'] ); }
		update_post_meta( $post_id, Meta::AVAILABLE, $parsed['available'] ? '1' : '0' );
		update_post_meta( $post_id, Meta::SORT_ORDER, (string) (int) $parsed['sort_order'] );
		if ( null === $parsed['primary_category_id'] ) {
			delete_post_meta( $post_id, Meta::PRIMARY_CATEGORY_ID );
		} else {
			update_post_meta( $post_id, Meta::PRIMARY_CATEGORY_ID, (string) (int) $parsed['primary_category_id'] );
		}
		update_post_meta( $post_id, Meta::GALLERY_IDS, wp_json_encode( array_values( $parsed['gallery_ids'] ) ) );

		$blob = Plain_Text::normalize_search(
			$parsed['name_fa'] . ' ' . $parsed['name_en'] . ' ' . $parsed['description_fa'] . ' ' . $parsed['description_en']
		);
		update_post_meta( $post_id, Meta::SEARCH_NORM, $blob );

		$set = wp_set_post_terms( $post_id, $parsed['categories'], Post_Types::CATEGORY, false );
		if ( is_wp_error( $set ) ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not save product categories.', 'cafe24' ), 503 );
		}

		if ( null === $parsed['image_id'] ) {
			delete_post_thumbnail( $post_id );
		} elseif ( (int) get_post_thumbnail_id( $post_id ) !== (int) $parsed['image_id'] ) {
			$thumb = set_post_thumbnail( $post_id, (int) $parsed['image_id'] );
			if ( false === $thumb ) {
				return Http::error( 'temporarily_unavailable', __( 'Could not set product image.', 'cafe24' ), 503 );
			}
		}
		return true;
	}

	/**
	 * @param int                  $post_id Id.
	 * @param array<string, mixed> $snapshot Snapshot.
	 */
	private static function restore( int $post_id, array $snapshot ): void {
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_title'  => (string) $snapshot['name_fa'],
				'post_status' => (string) $snapshot['status'],
			)
		);
		self::apply_parsed(
			$post_id,
			array(
				'name_fa'             => (string) $snapshot['name_fa'],
				'name_en'             => (string) $snapshot['name_en'],
				'description_fa'      => (string) $snapshot['description_fa'],
				'description_en'      => (string) $snapshot['description_en'],
				'price_toman'         => $snapshot['price_toman'],
				'available'           => (bool) $snapshot['available'],
				'quantity_limit'      => $snapshot['quantity_limit'],
				'sort_order'          => (int) $snapshot['sort_order'],
				'categories'          => array_map( 'intval', (array) $snapshot['categories'] ),
				'primary_category_id' => $snapshot['primary_category_id'],
				'image_id'            => $snapshot['image_id'],
				'gallery_ids'         => array_map( 'intval', (array) $snapshot['gallery_ids'] ),
				'status'              => (string) $snapshot['status'],
			)
		);
	}

	/**
	 * Distinct published product ids with active-path category, ordered stably.
	 *
	 * @return list<int>
	 */
	private static function query_public_ids( ?int $category_id, string $search ): array {
		global $wpdb;

		if ( null !== $category_id ) {
			$scope = Categories::active_descendants_inclusive( $category_id );
			if ( empty( $scope ) ) {
				// Valid but inactive/missing path → empty public list, no private leak.
				return array();
			}
		} else {
			$scope = null;
		}

		$tax = Post_Types::CATEGORY;
		$sql = "
			SELECT DISTINCT p.ID, COALESCE(sort.meta_value+0, 0) AS sort_ord
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
			INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
			LEFT JOIN {$wpdb->postmeta} sort ON sort.post_id = p.ID AND sort.meta_key = %s
		";
		$params = array( $tax, Meta::SORT_ORDER );

		if ( '' !== $search ) {
			$sql     .= " INNER JOIN {$wpdb->postmeta} sn ON sn.post_id = p.ID AND sn.meta_key = %s AND sn.meta_value LIKE %s ";
			$params[] = Meta::SEARCH_NORM;
			$params[] = '%' . $wpdb->esc_like( Plain_Text::normalize_search( $search ) ) . '%';
		}

		$sql .= " WHERE p.post_type = %s AND p.post_status = 'publish' ";
		$params[] = Post_Types::PRODUCT;

		if ( is_array( $scope ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $scope ), '%d' ) );
			$sql         .= " AND tt.term_id IN ($placeholders) ";
			foreach ( $scope as $sid ) {
				$params[] = $sid;
			}
		}

		$sql .= ' ORDER BY sort_ord ASC, p.ID ASC';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$prepared = $wpdb->prepare( $sql, $params );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $prepared, ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$ids = array();
		foreach ( $rows as $row ) {
			$pid = (int) $row['ID'];
			if ( isset( $ids[ $pid ] ) ) {
				continue;
			}
			// Ensure at least one active-path category (product may be joined via inactive term too).
			if ( ! self::is_publicly_visible( $pid ) ) {
				continue;
			}
			if ( is_array( $scope ) ) {
				$terms = wp_get_post_terms( $pid, Post_Types::CATEGORY, array( 'fields' => 'ids' ) );
				$ok    = false;
				if ( is_array( $terms ) ) {
					foreach ( $terms as $tid ) {
						if ( in_array( (int) $tid, $scope, true ) && Categories::is_path_active( (int) $tid ) ) {
							$ok = true;
							break;
						}
					}
				}
				if ( ! $ok ) {
					continue;
				}
			}
			$ids[ $pid ] = $pid;
		}
		return array_values( $ids );
	}
}
