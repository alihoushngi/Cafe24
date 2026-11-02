<?php
/**
 * Invalidate catalog revision when products/categories change outside REST.
 *
 * @package Cafe24
 */

namespace Cafe24\Catalog;

use Cafe24\Post_Types;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP hooks for cache/revision invalidation.
 */
final class Hooks {
	/** @var int Nested service-write depth. */
	private static $depth = 0;

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'save_post_' . Post_Types::PRODUCT, array( self::class, 'on_product_saved' ), 20, 3 );
		add_action( 'trashed_post', array( self::class, 'on_product_trashed' ), 20, 1 );
		add_action( 'untrashed_post', array( self::class, 'on_product_trashed' ), 20, 1 );
		add_action( 'created_' . Post_Types::CATEGORY, array( self::class, 'on_term_changed' ), 20, 1 );
		add_action( 'edited_' . Post_Types::CATEGORY, array( self::class, 'on_term_changed' ), 20, 1 );
		add_action( 'delete_' . Post_Types::CATEGORY, array( self::class, 'on_term_changed' ), 20, 1 );
		add_action( 'set_object_terms', array( self::class, 'on_object_terms' ), 20, 6 );
	}

	/**
	 * Avoid double-bump when our services already bumped.
	 */
	public static function begin_service_write(): void {
		++self::$depth;
	}

	/**
	 * End service write suppression.
	 */
	public static function end_service_write(): void {
		self::$depth = max( 0, self::$depth - 1 );
	}

	/**
	 * Whether external hooks should skip bumping.
	 */
	private static function suppressed(): bool {
		return self::$depth > 0;
	}

	/**
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post Post.
	 * @param bool     $update Update.
	 */
	public static function on_product_saved( int $post_id, $post, bool $update ): void {
		unset( $post, $update );
		if ( self::suppressed() || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		Revision::bump();
	}

	/**
	 * @param int $post_id Post id.
	 */
	public static function on_product_trashed( int $post_id ): void {
		if ( self::suppressed() ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post || Post_Types::PRODUCT !== $post->post_type ) {
			return;
		}
		Revision::bump();
	}

	/**
	 * @param int $term_id Term id.
	 */
	public static function on_term_changed( int $term_id ): void {
		unset( $term_id );
		if ( self::suppressed() ) {
			return;
		}
		Revision::bump();
	}

	/**
	 * @param int    $object_id Object id.
	 * @param mixed  $terms Terms.
	 * @param array  $tt_ids Tt ids.
	 * @param string $taxonomy Taxonomy.
	 * @param bool   $append Append.
	 * @param array  $old_tt Old.
	 */
	public static function on_object_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt ): void {
		unset( $object_id, $terms, $tt_ids, $append, $old_tt );
		if ( self::suppressed() || Post_Types::CATEGORY !== $taxonomy ) {
			return;
		}
		Revision::bump();
	}
}
