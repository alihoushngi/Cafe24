<?php
/**
 * Product CPT and category taxonomy.
 *
 * @package Cafe24
 */

namespace Cafe24;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers catalog storage types without CRUD UI/API.
 */
final class Post_Types {
	public const PRODUCT   = 'c24_product';
	public const CATEGORY  = 'c24_category';

	/**
	 * Hook registration.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_types' ) );
	}

	/**
	 * Register CPT + hierarchical taxonomy bound to manage_catalog.
	 */
	public static function register_types(): void {
		$catalog_caps = array(
			'edit_post'              => Capabilities::MANAGE_CATALOG,
			'read_post'              => Capabilities::MANAGE_CATALOG,
			'delete_post'            => Capabilities::MANAGE_CATALOG,
			'edit_posts'             => Capabilities::MANAGE_CATALOG,
			'edit_others_posts'      => Capabilities::MANAGE_CATALOG,
			'publish_posts'          => Capabilities::MANAGE_CATALOG,
			'read_private_posts'     => Capabilities::MANAGE_CATALOG,
			'delete_posts'           => Capabilities::MANAGE_CATALOG,
			'delete_private_posts'   => Capabilities::MANAGE_CATALOG,
			'delete_published_posts' => Capabilities::MANAGE_CATALOG,
			'delete_others_posts'    => Capabilities::MANAGE_CATALOG,
			'edit_private_posts'     => Capabilities::MANAGE_CATALOG,
			'edit_published_posts'   => Capabilities::MANAGE_CATALOG,
			'create_posts'           => Capabilities::MANAGE_CATALOG,
		);

		register_post_type(
			self::PRODUCT,
			array(
				'labels'              => array(
					'name'          => __( 'Cafe24 Products', 'cafe24' ),
					'singular_name' => __( 'Cafe24 Product', 'cafe24' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'hierarchical'        => false,
				'supports'            => array( 'title', 'thumbnail' ),
				'capability_type'     => array( 'c24_product', 'c24_products' ),
				'map_meta_cap'        => false,
				'capabilities'        => $catalog_caps,
			)
		);

		register_taxonomy(
			self::CATEGORY,
			array( self::PRODUCT ),
			array(
				'labels'            => array(
					'name'          => __( 'Cafe24 Categories', 'cafe24' ),
					'singular_name' => __( 'Cafe24 Category', 'cafe24' ),
				),
				'public'            => false,
				'show_ui'           => false,
				'show_in_rest'      => false,
				'hierarchical'      => true,
				'rewrite'           => false,
				'capabilities'      => array(
					'manage_terms' => Capabilities::MANAGE_CATALOG,
					'edit_terms'   => Capabilities::MANAGE_CATALOG,
					'delete_terms' => Capabilities::MANAGE_CATALOG,
					'assign_terms' => Capabilities::MANAGE_CATALOG,
				),
			)
		);
	}
}
