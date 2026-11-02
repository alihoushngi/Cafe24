<?php
/**
 * Catalog field limits.
 *
 * @package Cafe24
 */

namespace Cafe24\Catalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Server-enforced catalog bounds.
 */
final class Limits {
	public const NAME_MAX         = 120;
	public const DESCRIPTION_MAX  = 2000;
	public const GALLERY_MAX      = 8;
	public const SORT_MIN         = 0;
	public const SORT_MAX         = 1000000;

	/** Price 0 is valid (free item). Missing/null is not the same as 0. */
	public const PRICE_ZERO_ALLOWED = true;

	/** Public catalog HTTP cache max-age seconds. */
	public const PUBLIC_CACHE_TTL = 60;
}
