<?php
/**
 * Opt-in demo catalog seed (idempotent).
 *
 * @package Cafe24
 */

namespace Cafe24\Catalog;

use Cafe24\Post_Types;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seeds marked demo categories/products. Never runs on activation.
 * Does not create tables (task 05). Re-run does not duplicate.
 */
final class Seed {
	public const VERSION = 1;

	/**
	 * Seed demo catalog if missing.
	 *
	 * @return array{created_categories:int,created_products:int,skipped:bool}
	 */
	public static function run(): array {
		$existing = self::count_demo_products();
		if ( $existing >= 12 ) {
			return array(
				'created_categories' => 0,
				'created_products'   => 0,
				'skipped'            => true,
			);
		}

		Hooks::begin_service_write();

		$cats = array();
		$defs = array(
			'drinks'   => array( 'name_fa' => 'نوشیدنی‌ها', 'name_en' => 'Drinks', 'parent' => 0, 'sort' => 10 ),
			'food'     => array( 'name_fa' => 'غذاها', 'name_en' => 'Food', 'parent' => 0, 'sort' => 20 ),
			'desserts' => array( 'name_fa' => 'دسرها', 'name_en' => 'Desserts', 'parent' => 0, 'sort' => 30 ),
			'specials' => array( 'name_fa' => 'ویژه', 'name_en' => 'Specials', 'parent' => 0, 'sort' => 40 ),
		);

		$created_cats = 0;
		foreach ( $defs as $key => $def ) {
			$res = self::ensure_category( $key, $def['name_fa'], $def['name_en'], 0, $def['sort'] );
			if ( $res['id'] > 0 ) {
				$cats[ $key ] = $res['id'];
				$created_cats += $res['created'] ? 1 : 0;
			}
		}

		$hot = self::ensure_category( 'hot-drinks', 'گرم', 'Hot', $cats['drinks'] ?? 0, 11 );
		$cold = self::ensure_category( 'cold-drinks', 'سرد', 'Cold', $cats['drinks'] ?? 0, 12 );
		if ( $hot['id'] > 0 ) {
			$cats['hot'] = $hot['id'];
			$created_cats += $hot['created'] ? 1 : 0;
		}
		if ( $cold['id'] > 0 ) {
			$cats['cold'] = $cold['id'];
			$created_cats += $cold['created'] ? 1 : 0;
		}

		// Depth fixture under hot (3 levels: drinks → hot → espresso).
		$espresso = self::ensure_category( 'espresso-bar', 'اسپرسو بار', 'Espresso bar', $cats['hot'] ?? 0, 13 );
		if ( $espresso['id'] > 0 ) {
			$cats['espresso'] = $espresso['id'];
			$created_cats += $espresso['created'] ? 1 : 0;
		}

		$products = array(
			array( 'slug' => 'demo-latte', 'name_fa' => 'لاته', 'name_en' => 'Latte', 'price' => 180000, 'cats' => array( 'hot', 'drinks' ), 'primary' => 'hot', 'available' => true, 'sort' => 1 ),
			array( 'slug' => 'demo-americano', 'name_fa' => 'آمریکانو', 'name_en' => 'Americano', 'price' => 150000, 'cats' => array( 'hot' ), 'primary' => 'hot', 'available' => true, 'sort' => 2 ),
			array( 'slug' => 'demo-mocha', 'name_fa' => 'موکا', 'name_en' => 'Mocha', 'price' => 195000, 'cats' => array( 'hot', 'specials' ), 'primary' => 'hot', 'available' => true, 'sort' => 3 ),
			array( 'slug' => 'demo-ice-tea', 'name_fa' => 'چای سرد', 'name_en' => 'Iced tea', 'price' => 120000, 'cats' => array( 'cold' ), 'primary' => 'cold', 'available' => true, 'sort' => 4 ),
			array( 'slug' => 'demo-lemonade', 'name_fa' => 'لیموناد', 'name_en' => 'Lemonade', 'price' => 130000, 'cats' => array( 'cold' ), 'primary' => 'cold', 'available' => true, 'sort' => 5 ),
			array( 'slug' => 'demo-salad', 'name_fa' => 'سالاد فصل', 'name_en' => 'Season salad', 'price' => 220000, 'cats' => array( 'food' ), 'primary' => 'food', 'available' => true, 'sort' => 6 ),
			array( 'slug' => 'demo-pasta', 'name_fa' => 'پاستا', 'name_en' => 'Pasta', 'price' => 280000, 'cats' => array( 'food' ), 'primary' => 'food', 'available' => true, 'sort' => 7 ),
			array( 'slug' => 'demo-cake', 'name_fa' => 'کیک روز', 'name_en' => 'Cake of day', 'price' => 160000, 'cats' => array( 'desserts' ), 'primary' => 'desserts', 'available' => true, 'sort' => 8 ),
			array( 'slug' => 'demo-cookie', 'name_fa' => 'کوكي', 'name_en' => 'Cookie', 'price' => 90000, 'cats' => array( 'desserts' ), 'primary' => 'desserts', 'available' => true, 'sort' => 9 ),
			array( 'slug' => 'demo-unavailable', 'name_fa' => 'آیس لاته', 'name_en' => 'Iced latte', 'price' => 185000, 'cats' => array( 'cold' ), 'primary' => 'cold', 'available' => false, 'sort' => 10 ),
			array( 'slug' => 'demo-fa-only', 'name_fa' => 'شیک موز', 'name_en' => '', 'price' => 170000, 'cats' => array( 'cold', 'specials' ), 'primary' => 'cold', 'available' => true, 'sort' => 11 ),
			array( 'slug' => 'demo-no-image', 'name_fa' => 'آب معدنی', 'name_en' => 'Mineral water', 'price' => 40000, 'cats' => array( 'drinks' ), 'primary' => 'drinks', 'available' => true, 'sort' => 12 ),
		);

		$created_products = 0;
		foreach ( $products as $p ) {
			if ( self::find_demo_product( $p['slug'] ) ) {
				continue;
			}
			$cat_ids = array();
			foreach ( $p['cats'] as $ck ) {
				if ( ! empty( $cats[ $ck ] ) ) {
					$cat_ids[] = (int) $cats[ $ck ];
				}
			}
			$primary = ! empty( $cats[ $p['primary'] ] ) ? (int) $cats[ $p['primary'] ] : ( $cat_ids[0] ?? null );
			$created = Products::create(
				array(
					'name_fa'             => $p['name_fa'],
					'name_en'             => $p['name_en'],
					'description_fa'      => 'نمونه دمو — ' . $p['name_fa'],
					'description_en'      => '' === $p['name_en'] ? '' : ( 'Demo sample — ' . $p['name_en'] ),
					'price_toman'         => $p['price'],
					'available'           => $p['available'],
					'sort_order'          => $p['sort'],
					'categories'          => $cat_ids,
					'primary_category_id' => $primary,
					'image_id'            => null,
					'gallery_ids'         => array(),
					'status'              => 'publish',
				)
			);
			if ( ! is_wp_error( $created ) ) {
				update_post_meta( (int) $created['id'], Meta::DEMO_SEED, (string) self::VERSION );
				update_post_meta( (int) $created['id'], '_c24_demo_slug', $p['slug'] );
				++$created_products;
			}
		}

		Hooks::end_service_write();
		Revision::bump();

		return array(
			'created_categories' => $created_cats,
			'created_products'   => $created_products,
			'skipped'            => false,
		);
	}

	/**
	 * Remove only demo-marked seed data without dependents outside seed.
	 *
	 * @return array{deleted_products:int,deleted_categories:int}
	 */
	public static function cleanup(): array {
		$deleted_products = 0;
		$q = new \WP_Query(
			array(
				'post_type'      => Post_Types::PRODUCT,
				'post_status'    => array( 'publish', 'draft', 'trash' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => Meta::DEMO_SEED,
				'meta_compare'   => 'EXISTS',
			)
		);
		Hooks::begin_service_write();
		foreach ( $q->posts as $pid ) {
			wp_delete_post( (int) $pid, true );
			++$deleted_products;
		}

		$deleted_categories = 0;
		$terms = get_terms(
			array(
				'taxonomy'   => Post_Types::CATEGORY,
				'hide_empty' => false,
				'meta_query' => array(
					array(
						'key'     => Meta::TERM_DEMO_SEED,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		if ( is_array( $terms ) ) {
			// Delete deepest first.
			usort(
				$terms,
				static function ( $a, $b ) {
					return self::term_depth( (int) $b->term_id ) <=> self::term_depth( (int) $a->term_id );
				}
			);
			foreach ( $terms as $term ) {
				$children = get_terms(
					array(
						'taxonomy'   => Post_Types::CATEGORY,
						'parent'     => (int) $term->term_id,
						'hide_empty' => false,
						'fields'     => 'ids',
					)
				);
				$linked = get_objects_in_term( (int) $term->term_id, Post_Types::CATEGORY );
				if ( ( is_array( $children ) && count( $children ) > 0 ) || ( is_array( $linked ) && count( $linked ) > 0 ) ) {
					continue;
				}
				wp_delete_term( (int) $term->term_id, Post_Types::CATEGORY );
				++$deleted_categories;
			}
		}
		Hooks::end_service_write();
		Revision::bump();

		return array(
			'deleted_products'   => $deleted_products,
			'deleted_categories' => $deleted_categories,
		);
	}

	/**
	 * @param string $key Stable key.
	 * @param string $name_fa FA.
	 * @param string $name_en EN.
	 * @param int    $parent Parent.
	 * @param int    $sort Sort.
	 */
	/**
	 * @return array{id:int,created:bool}
	 */
	private static function ensure_category( string $key, string $name_fa, string $name_en, int $parent, int $sort ): array {
		$existing = self::find_demo_category( $key );
		if ( $existing ) {
			return array( 'id' => $existing, 'created' => false );
		}
		$created = Categories::create(
			array(
				'name_fa'        => $name_fa,
				'name_en'        => $name_en,
				'description_fa' => 'دسته نمونه دمو',
				'description_en' => 'Demo category',
				'parent_id'      => $parent > 0 ? $parent : null,
				'active'         => true,
				'sort_order'     => $sort,
			)
		);
		if ( is_wp_error( $created ) ) {
			return array( 'id' => 0, 'created' => false );
		}
		$term_id = (int) $created['id'];
		update_term_meta( $term_id, Meta::TERM_DEMO_SEED, (string) self::VERSION );
		update_term_meta( $term_id, '_c24_demo_key', $key );
		return array( 'id' => $term_id, 'created' => true );
	}

	private static function find_demo_category( string $key ): int {
		$terms = get_terms(
			array(
				'taxonomy'   => Post_Types::CATEGORY,
				'hide_empty' => false,
				'meta_query' => array(
					array(
						'key'   => '_c24_demo_key',
						'value' => $key,
					),
				),
				'number'     => 1,
			)
		);
		if ( is_array( $terms ) && isset( $terms[0] ) ) {
			return (int) $terms[0]->term_id;
		}
		return 0;
	}

	private static function find_demo_product( string $slug ): int {
		$q = new \WP_Query(
			array(
				'post_type'      => Post_Types::PRODUCT,
				'post_status'    => array( 'publish', 'draft', 'trash' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_c24_demo_slug',
				'meta_value'     => $slug,
			)
		);
		return ! empty( $q->posts[0] ) ? (int) $q->posts[0] : 0;
	}

	private static function count_demo_products(): int {
		$q = new \WP_Query(
			array(
				'post_type'      => Post_Types::PRODUCT,
				'post_status'    => array( 'publish', 'draft', 'trash' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => Meta::DEMO_SEED,
				'meta_compare'   => 'EXISTS',
			)
		);
		return (int) $q->found_posts;
	}

	private static function term_depth( int $term_id ): int {
		$depth = 0;
		while ( $term_id > 0 && $depth < 50 ) {
			$term = get_term( $term_id, Post_Types::CATEGORY );
			if ( ! $term || is_wp_error( $term ) ) {
				break;
			}
			$term_id = (int) $term->parent;
			++$depth;
		}
		return $depth;
	}
}
