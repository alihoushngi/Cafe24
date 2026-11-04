<?php
/**
 * Catalog meta key constants.
 *
 * @package Cafe24
 */

namespace Cafe24\Catalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post/term meta keys for bilingual catalog.
 */
final class Meta {
	public const NAME_EN              = '_c24_name_en';
	public const DESCRIPTION_FA       = '_c24_description_fa';
	public const DESCRIPTION_EN       = '_c24_description_en';
	public const PRICE_TOMAN          = '_c24_price_toman';
	public const QUANTITY_LIMIT = '_c24_quantity_limit';
	public const AVAILABLE            = '_c24_available';
	public const SORT_ORDER           = '_c24_sort_order';
	public const PRIMARY_CATEGORY_ID  = '_c24_primary_category_id';
	public const GALLERY_IDS          = '_c24_gallery_ids';
	public const SEARCH_NORM          = '_c24_search_norm';
	public const DEMO_SEED            = '_c24_demo_seed';

	public const TERM_IMAGE_ID        = '_c24_category_image_id';
	public const TERM_NAME_EN         = '_c24_name_en';
	public const TERM_DESCRIPTION_FA  = '_c24_description_fa';
	public const TERM_DESCRIPTION_EN  = '_c24_description_en';
	public const TERM_ACTIVE          = '_c24_active';
	public const TERM_SORT_ORDER      = '_c24_sort_order';
	public const TERM_DEMO_SEED       = '_c24_demo_seed';
}
