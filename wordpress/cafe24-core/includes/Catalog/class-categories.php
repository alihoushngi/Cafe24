<?php
/**
 * Category taxonomy service.
 *
 * @package Cafe24
 */

namespace Cafe24\Catalog;

use Cafe24\Post_Types;
use Cafe24\Support\Http;
use Cafe24\Support\Validation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hierarchical categories with active path semantics.
 */
final class Categories {
	/**
	 * Whether term and all ancestors are active.
	 */
	public static function is_path_active( int $term_id ): bool {
		$guard = 0;
		while ( $term_id > 0 && $guard < 50 ) {
			$term = get_term( $term_id, Post_Types::CATEGORY );
			if ( ! $term || is_wp_error( $term ) ) {
				return false;
			}
			if ( ! self::is_term_active( $term_id ) ) {
				return false;
			}
			$term_id = (int) $term->parent;
			++$guard;
		}
		return true;
	}

	/**
	 * Term-level active flag (default true when unset).
	 */
	public static function is_term_active( int $term_id ): bool {
		$raw = get_term_meta( $term_id, Meta::TERM_ACTIVE, true );
		if ( '' === $raw || false === $raw ) {
			return true;
		}
		return (string) $raw === '1' || true === $raw || 1 === $raw;
	}

	/**
	 * Active-path category ids including the root and active descendants.
	 *
	 * @return list<int>
	 */
	public static function active_descendants_inclusive( int $term_id ): array {
		if ( ! self::is_path_active( $term_id ) ) {
			return array();
		}
		$ids   = array( $term_id );
		$child = get_term_children( $term_id, Post_Types::CATEGORY );
		if ( is_array( $child ) ) {
			foreach ( $child as $cid ) {
				$cid = (int) $cid;
				if ( self::is_path_active( $cid ) ) {
					$ids[] = $cid;
				}
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * All publicly visible categories (active path).
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function list_public(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => Post_Types::CATEGORY,
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return array();
		}
		$out = array();
		foreach ( $terms as $term ) {
			if ( ! self::is_path_active( (int) $term->term_id ) ) {
				continue;
			}
			$out[] = Dto::category_public( $term );
		}
		usort(
			$out,
			static function ( array $a, array $b ): int {
				if ( $a['sort_order'] === $b['sort_order'] ) {
					return $a['id'] <=> $b['id'];
				}
				return $a['sort_order'] <=> $b['sort_order'];
			}
		);
		return $out;
	}

	/**
	 * Admin list (all statuses of active flag).
	 *
	 * @param array<string, mixed> $args Args.
	 * @return array{items:list<array<string,mixed>>,total:int}|\WP_Error
	 */
	public static function list_admin( array $args ) {
		$page     = isset( $args['page'] ) ? $args['page'] : 1;
		$per_page = isset( $args['per_page'] ) ? $args['per_page'] : 20;
		$search   = isset( $args['search'] ) ? (string) $args['search'] : '';
		$active   = array_key_exists( 'active', $args ) ? $args['active'] : null;

		$terms = get_terms(
			array(
				'taxonomy'   => Post_Types::CATEGORY,
				'hide_empty' => false,
				'number'     => 0,
				'search'     => $search,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		if ( ! is_array( $terms ) ) {
			$terms = array();
		}

		$items = array();
		foreach ( $terms as $term ) {
			$row = Dto::category_admin( $term );
			if ( null !== $active && (bool) $active !== (bool) $row['active'] ) {
				continue;
			}
			$items[] = $row;
		}
		usort(
			$items,
			static function ( array $a, array $b ): int {
				if ( $a['sort_order'] === $b['sort_order'] ) {
					return $a['id'] <=> $b['id'];
				}
				return $a['sort_order'] <=> $b['sort_order'];
			}
		);
		$total  = count( $items );
		$offset = ( (int) $page - 1 ) * (int) $per_page;
		$slice  = array_slice( $items, $offset, (int) $per_page );
		return array(
			'items' => $slice,
			'total' => $total,
		);
	}

	/**
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function get_admin( int $id ) {
		$term = get_term( $id, Post_Types::CATEGORY );
		if ( ! $term || is_wp_error( $term ) ) {
			return Http::error( 'not_found', __( 'Category not found.', 'cafe24' ), 404 );
		}
		return Dto::category_admin( $term );
	}

	/**
	 * Create category.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function create( array $input ) {
		$parsed = self::parse_input( $input, null );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		Hooks::begin_service_write();
		$result = wp_insert_term(
			$parsed['name_fa'],
			Post_Types::CATEGORY,
			array(
				'parent' => $parsed['parent_id'],
				'slug'   => sanitize_title( $parsed['name_fa'] . '-' . wp_generate_password( 4, false ) ),
			)
		);
		if ( is_wp_error( $result ) ) {
			Hooks::end_service_write();
			return Http::error( 'temporarily_unavailable', __( 'Could not create category.', 'cafe24' ), 503 );
		}
		$term_id = (int) $result['term_id'];
		$meta_ok = self::write_meta( $term_id, $parsed );
		if ( is_wp_error( $meta_ok ) ) {
			wp_delete_term( $term_id, Post_Types::CATEGORY );
			Hooks::end_service_write();
			return $meta_ok;
		}
		Hooks::end_service_write();
		Revision::bump();
		return self::get_admin( $term_id );
	}

	/**
	 * Patch category (only provided fields).
	 *
	 * @param int                  $id Id.
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function update( int $id, array $input ) {
		$term = get_term( $id, Post_Types::CATEGORY );
		if ( ! $term || is_wp_error( $term ) ) {
			return Http::error( 'not_found', __( 'Category not found.', 'cafe24' ), 404 );
		}

		$current = self::read_raw( $term );
		$merged  = self::merge_patch( $current, $input );
		$parsed  = self::parse_input( $merged, $id );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		$snapshot = $current;
		Hooks::begin_service_write();
		$upd = wp_update_term(
			$id,
			Post_Types::CATEGORY,
			array(
				'name'   => $parsed['name_fa'],
				'parent' => $parsed['parent_id'],
			)
		);
		if ( is_wp_error( $upd ) ) {
			Hooks::end_service_write();
			return Http::error( 'temporarily_unavailable', __( 'Could not update category.', 'cafe24' ), 503 );
		}
		$meta_ok = self::write_meta( $id, $parsed );
		if ( is_wp_error( $meta_ok ) ) {
			self::restore( $id, $snapshot );
			Hooks::end_service_write();
			return $meta_ok;
		}
		Hooks::end_service_write();
		Revision::bump();
		return self::get_admin( $id );
	}

	/**
	 * Delete only when no children and no product links (any status).
	 *
	 * @return true|\WP_Error
	 */
	public static function delete( int $id ) {
		$term = get_term( $id, Post_Types::CATEGORY );
		if ( ! $term || is_wp_error( $term ) ) {
			return Http::error( 'not_found', __( 'Category not found.', 'cafe24' ), 404 );
		}

		$children = get_terms(
			array(
				'taxonomy'   => Post_Types::CATEGORY,
				'parent'     => $id,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		if ( is_array( $children ) && count( $children ) > 0 ) {
			return Http::error(
				'conflict',
				__( 'Category has child categories; reassign or delete children first.', 'cafe24' ),
				409,
				array( 'fields' => array( 'parent_id' ) )
			);
		}

		$linked = get_objects_in_term( $id, Post_Types::CATEGORY );
		if ( is_array( $linked ) && count( $linked ) > 0 ) {
			// Include draft/trash products — never leave broken references.
			return Http::error(
				'conflict',
				__( 'Category is linked to products; reassign products first.', 'cafe24' ),
				409,
				array( 'fields' => array( 'categories' ) )
			);
		}

		Hooks::begin_service_write();
		$del = wp_delete_term( $id, Post_Types::CATEGORY );
		Hooks::end_service_write();
		if ( true !== $del && ! is_array( $del ) ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not delete category.', 'cafe24' ), 503 );
		}
		Revision::bump();
		return true;
	}

	/**
	 * Validate parent does not create cycle / self.
	 *
	 * @param array<string, mixed> $input Input (full after merge).
	 * @param int|null             $self_id Self id when updating.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function parse_input( array $input, ?int $self_id ) {
		$name_fa = Plain_Text::parse( $input['name_fa'] ?? null, Limits::NAME_MAX, 'name_fa', false );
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

		$parent_id = 0;
		if ( array_key_exists( 'parent_id', $input ) && null !== $input['parent_id'] && '' !== $input['parent_id'] && 0 !== $input['parent_id'] && '0' !== $input['parent_id'] ) {
			$pid = Validation::positive_int_id( $input['parent_id'] );
			if ( is_wp_error( $pid ) ) {
				return Http::error( 'validation_error', __( 'Invalid parent_id.', 'cafe24' ), 400, array( 'fields' => array( 'parent_id' ) ) );
			}
			$parent = get_term( $pid, Post_Types::CATEGORY );
			if ( ! $parent || is_wp_error( $parent ) ) {
				return Http::error( 'validation_error', __( 'Parent category not found.', 'cafe24' ), 400, array( 'fields' => array( 'parent_id' ) ) );
			}
			if ( null !== $self_id && $pid === $self_id ) {
				return Http::error( 'validation_error', __( 'Category cannot be its own parent.', 'cafe24' ), 400, array( 'fields' => array( 'parent_id' ) ) );
			}
			if ( null !== $self_id ) {
				$desc = get_term_children( $self_id, Post_Types::CATEGORY );
				if ( is_array( $desc ) && in_array( $pid, array_map( 'intval', $desc ), true ) ) {
					return Http::error( 'validation_error', __( 'Category parent would create a cycle.', 'cafe24' ), 400, array( 'fields' => array( 'parent_id' ) ) );
				}
			}
			$parent_id = $pid;
		}

		$active = true;
		if ( array_key_exists( 'active', $input ) ) {
			$active = (bool) $input['active'];
		}

		$sort = 0;
		if ( array_key_exists( 'sort_order', $input ) ) {
			$sort = self::parse_sort( $input['sort_order'] );
			if ( is_wp_error( $sort ) ) {
				return $sort;
			}
		}

		$image_id = Media::parse_optional_image_id( $input['image_id'] ?? null, 'image_id' );
		if ( is_wp_error( $image_id ) ) { return $image_id; }

		return array(
			'name_fa'         => $name_fa,
			'image_id'        => $image_id,
			'name_en'         => $name_en,
			'description_fa'  => $desc_fa,
			'description_en'  => $desc_en,
			'parent_id'       => $parent_id,
			'active'          => $active,
			'sort_order'      => $sort,
		);
	}

	/**
	 * @param mixed $value Sort.
	 * @return int|\WP_Error
	 */
	public static function parse_sort( $value ) {
		if ( is_int( $value ) && $value >= Limits::SORT_MIN && $value <= Limits::SORT_MAX ) {
			return $value;
		}
		if ( is_string( $value ) && preg_match( '/^\d+$/', $value ) ) {
			$int = (int) $value;
			if ( $int <= Limits::SORT_MAX ) {
				return $int;
			}
		}
		return Http::error( 'validation_error', __( 'Invalid sort_order.', 'cafe24' ), 400, array( 'fields' => array( 'sort_order' ) ) );
	}

	/**
	 * @param \WP_Term $term Term.
	 * @return array<string, mixed>
	 */
	private static function read_raw( \WP_Term $term ): array {
		return array(
			'image_id'       => (int) get_term_meta( $term->term_id, Meta::TERM_IMAGE_ID, true ) ?: null,
			'name_fa'        => (string) $term->name,
			'name_en'        => (string) get_term_meta( $term->term_id, Meta::TERM_NAME_EN, true ),
			'description_fa' => (string) get_term_meta( $term->term_id, Meta::TERM_DESCRIPTION_FA, true ),
			'description_en' => (string) get_term_meta( $term->term_id, Meta::TERM_DESCRIPTION_EN, true ),
			'parent_id'      => (int) $term->parent,
			'active'         => self::is_term_active( (int) $term->term_id ),
			'sort_order'     => (int) get_term_meta( $term->term_id, Meta::TERM_SORT_ORDER, true ),
		);
	}

	/**
	 * @param array<string, mixed> $current Current.
	 * @param array<string, mixed> $patch Patch.
	 * @return array<string, mixed>
	 */
	private static function merge_patch( array $current, array $patch ): array {
		$allowed = array( 'name_fa', 'name_en', 'description_fa', 'description_en', 'parent_id', 'active', 'sort_order', 'image_id' );
		foreach ( $allowed as $key ) {
			if ( array_key_exists( $key, $patch ) ) {
				$current[ $key ] = $patch[ $key ];
			}
		}
		return $current;
	}

	/**
	 * @param int                  $term_id Id.
	 * @param array<string, mixed> $parsed Parsed.
	 * @return true|\WP_Error
	 */
	private static function write_meta( int $term_id, array $parsed ) {
		$ops = array(
			update_term_meta( $term_id, Meta::TERM_IMAGE_ID, $parsed['image_id'] ?? '' ),
			update_term_meta( $term_id, Meta::TERM_NAME_EN, $parsed['name_en'] ),
			update_term_meta( $term_id, Meta::TERM_DESCRIPTION_FA, $parsed['description_fa'] ),
			update_term_meta( $term_id, Meta::TERM_DESCRIPTION_EN, $parsed['description_en'] ),
			update_term_meta( $term_id, Meta::TERM_ACTIVE, $parsed['active'] ? '1' : '0' ),
			update_term_meta( $term_id, Meta::TERM_SORT_ORDER, (string) (int) $parsed['sort_order'] ),
		);
		foreach ( $ops as $op ) {
			if ( is_wp_error( $op ) ) {
				return Http::error( 'temporarily_unavailable', __( 'Could not save category meta.', 'cafe24' ), 503 );
			}
		}
		return true;
	}

	/**
	 * @param int                  $term_id Id.
	 * @param array<string, mixed> $snapshot Snapshot.
	 */
	private static function restore( int $term_id, array $snapshot ): void {
		wp_update_term(
			$term_id,
			Post_Types::CATEGORY,
			array(
				'name'   => (string) $snapshot['name_fa'],
				'parent' => (int) $snapshot['parent_id'],
			)
		);
		self::write_meta( $term_id, $snapshot );
	}
}
