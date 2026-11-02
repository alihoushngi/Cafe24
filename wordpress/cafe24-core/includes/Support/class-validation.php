<?php
/**
 * Allowlist helpers.
 *
 * @package Cafe24
 */

namespace Cafe24\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enum / sort allowlists.
 */
final class Validation {
	/**
	 * @param mixed        $value Value.
	 * @param list<string> $allowed Allowed values.
	 * @param string       $field Field name.
	 * @return string|\WP_Error
	 */
	public static function enum( $value, array $allowed, string $field ) {
		if ( ! is_string( $value ) || ! in_array( $value, $allowed, true ) ) {
			return Http::error( 'validation_error', __( 'Invalid enum value.', 'cafe24' ), 400, array( 'fields' => array( $field ) ) );
		}
		return $value;
	}

	/**
	 * @param mixed        $value Sort key.
	 * @param list<string> $allowed Allowed column keys.
	 * @return string|\WP_Error
	 */
	public static function sort_key( $value, array $allowed ) {
		if ( null === $value || '' === $value ) {
			return $allowed[0] ?? 'id';
		}
		return self::enum( $value, $allowed, 'sort' );
	}

	/**
	 * Positive integer id.
	 *
	 * @param mixed $value Raw.
	 * @return int|\WP_Error
	 */
	public static function positive_int_id( $value ) {
		if ( is_int( $value ) && $value >= 1 ) {
			return $value;
		}
		if ( is_string( $value ) && preg_match( '/^[1-9]\d*$/', $value ) ) {
			return (int) $value;
		}
		return Http::error( 'validation_error', __( 'Invalid id.', 'cafe24' ), 400, array( 'fields' => array( 'id' ) ) );
	}
}
