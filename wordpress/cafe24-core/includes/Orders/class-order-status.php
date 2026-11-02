<?php
/**
 * Order status machine.
 *
 * @package Cafe24
 */

namespace Cafe24\Orders;

use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Operational statuses (payment_status separate).
 */
final class Order_Status {
	public const SUBMITTED  = 'submitted';
	public const ACCEPTED   = 'accepted';
	public const PREPARING  = 'preparing';
	public const SERVED     = 'served';
	public const CANCELLED  = 'cancelled';

	/**
	 * @return list<string>
	 */
	public static function all(): array {
		return array( self::SUBMITTED, self::ACCEPTED, self::PREPARING, self::SERVED, self::CANCELLED );
	}

	/**
	 * Allowed transitions.
	 *
	 * @return array<string, list<string>>
	 */
	public static function transitions(): array {
		return array(
			self::SUBMITTED => array( self::ACCEPTED, self::CANCELLED ),
			self::ACCEPTED  => array( self::PREPARING, self::CANCELLED ),
			self::PREPARING => array( self::SERVED, self::CANCELLED ),
			self::SERVED    => array(),
			self::CANCELLED => array(),
		);
	}

	/**
	 * @return true|\WP_Error
	 */
	public static function assert_transition( string $from, string $to ) {
		$map = self::transitions();
		if ( ! isset( $map[ $from ] ) || ! in_array( $to, $map[ $from ], true ) ) {
			return Http::error( 'invalid_transition', __( 'Invalid order status transition.', 'cafe24' ), 409 );
		}
		return true;
	}
}
