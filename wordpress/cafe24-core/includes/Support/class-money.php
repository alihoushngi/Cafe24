<?php
/**
 * Integer toman helpers.
 *
 * @package Cafe24
 */

namespace Cafe24\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Money is always non-negative integer toman; no float math.
 */
final class Money {
	public const MAX_ORDER_TOTAL = 100000000;
	public const MAX_LINE_QTY    = 99;
	public const MIN_LINE_QTY    = 1;
	public const MAX_LINES       = 50;

	/**
	 * Parse a positive money integer from mixed input. Rejects floats/strings with decimals.
	 *
	 * @param mixed $value Raw value.
	 * @return int|\WP_Error
	 */
	public static function parse_toman( $value ) {
		if ( is_int( $value ) ) {
			if ( $value < 0 || $value > self::MAX_ORDER_TOTAL ) {
				return Http::error( 'validation_error', __( 'Invalid money amount.', 'cafe24' ), 400, array( 'fields' => array( 'amount' ) ) );
			}
			return $value;
		}

		if ( is_string( $value ) && preg_match( '/^\d+$/', $value ) ) {
			if ( strlen( $value ) > 9 ) {
				return Http::error( 'validation_error', __( 'Invalid money amount.', 'cafe24' ), 400, array( 'fields' => array( 'amount' ) ) );
			}
			$int = (int) $value;
			if ( (string) $int !== ltrim( $value, '0' ) && '0' !== $value && (string) $int !== $value ) {
				// Keep leading-zero strings like "01" rejected for canonicalization.
				if ( preg_match( '/^0\d+$/', $value ) ) {
					return Http::error( 'validation_error', __( 'Invalid money amount.', 'cafe24' ), 400, array( 'fields' => array( 'amount' ) ) );
				}
			}
			if ( $int > self::MAX_ORDER_TOTAL ) {
				return Http::error( 'validation_error', __( 'Invalid money amount.', 'cafe24' ), 400, array( 'fields' => array( 'amount' ) ) );
			}
			return $int;
		}

		return Http::error( 'validation_error', __( 'Invalid money amount.', 'cafe24' ), 400, array( 'fields' => array( 'amount' ) ) );
	}

	/**
	 * Parse quantity 1..99.
	 *
	 * @param mixed $value Raw value.
	 * @return int|\WP_Error
	 */
	public static function parse_quantity( $value ) {
		if ( is_int( $value ) ) {
			if ( $value < self::MIN_LINE_QTY || $value > self::MAX_LINE_QTY ) {
				return Http::error( 'validation_error', __( 'Invalid quantity.', 'cafe24' ), 400, array( 'fields' => array( 'quantity' ) ) );
			}
			return $value;
		}
		if ( is_string( $value ) && preg_match( '/^[1-9]\d*$/', $value ) ) {
			$int = (int) $value;
			if ( $int < self::MIN_LINE_QTY || $int > self::MAX_LINE_QTY ) {
				return Http::error( 'validation_error', __( 'Invalid quantity.', 'cafe24' ), 400, array( 'fields' => array( 'quantity' ) ) );
			}
			return $int;
		}
		return Http::error( 'validation_error', __( 'Invalid quantity.', 'cafe24' ), 400, array( 'fields' => array( 'quantity' ) ) );
	}

	/**
	 * Multiply unit * qty with overflow guard.
	 *
	 * @param int $unit Unit price.
	 * @param int $qty  Quantity.
	 * @return int|\WP_Error
	 */
	public static function line_total( int $unit, int $qty ) {
		if ( $unit < 0 || $qty < self::MIN_LINE_QTY || $qty > self::MAX_LINE_QTY ) {
			return Http::error( 'validation_error', __( 'Invalid line total inputs.', 'cafe24' ), 400 );
		}
		if ( $unit > 0 && $qty > intdiv( self::MAX_ORDER_TOTAL, $unit ) ) {
			return Http::error( 'validation_error', __( 'Line total overflow.', 'cafe24' ), 400 );
		}
		$total = $unit * $qty;
		if ( $total > self::MAX_ORDER_TOTAL ) {
			return Http::error( 'validation_error', __( 'Line total overflow.', 'cafe24' ), 400 );
		}
		return $total;
	}
}
