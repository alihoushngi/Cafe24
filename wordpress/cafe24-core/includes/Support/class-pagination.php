<?php
/**
 * Pagination helpers.
 *
 * @package Cafe24
 */

namespace Cafe24\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default 20, max 100.
 */
final class Pagination {
	public const DEFAULT_PER_PAGE = 20;
	public const MAX_PER_PAGE     = 100;

	/**
	 * @param mixed $page     Page number.
	 * @param mixed $per_page Per page.
	 * @return array{page:int,per_page:int,offset:int}|\WP_Error
	 */
	public static function parse( $page, $per_page ) {
		$page_n = self::positive_int( $page, 1 );
		$per_n  = self::positive_int( $per_page, self::DEFAULT_PER_PAGE );
		if ( is_wp_error( $page_n ) || is_wp_error( $per_n ) ) {
			return Http::error( 'validation_error', __( 'Invalid pagination.', 'cafe24' ), 400, array( 'fields' => array( 'page', 'per_page' ) ) );
		}
		if ( $per_n > self::MAX_PER_PAGE ) {
			return Http::error( 'validation_error', __( 'per_page exceeds maximum.', 'cafe24' ), 400, array( 'fields' => array( 'per_page' ) ) );
		}
		return array(
			'page'     => $page_n,
			'per_page' => $per_n,
			'offset'   => ( $page_n - 1 ) * $per_n,
		);
	}

	/**
	 * @param mixed $value   Raw.
	 * @param int   $default Default when null/empty.
	 * @return int|\WP_Error
	 */
	private static function positive_int( $value, int $default ) {
		if ( null === $value || '' === $value ) {
			return $default;
		}
		if ( is_int( $value ) && $value >= 1 ) {
			return $value;
		}
		if ( is_string( $value ) && preg_match( '/^[1-9]\d*$/', $value ) ) {
			return (int) $value;
		}
		return Http::error( 'validation_error', __( 'Invalid integer.', 'cafe24' ), 400 );
	}

	/**
	 * Meta block.
	 *
	 * @param int $page Page.
	 * @param int $per_page Per page.
	 * @param int $total Total rows.
	 * @return array{page:int,per_page:int,total:int,total_pages:int}
	 */
	public static function meta( int $page, int $per_page, int $total ): array {
		$pages = $per_page > 0 ? (int) ceil( $total / $per_page ) : 0;
		return array(
			'page'        => $page,
			'per_page'    => $per_page,
			'total'       => $total,
			'total_pages' => $pages,
		);
	}
}
