<?php
/**
 * Timezone-aware datetime helpers.
 *
 * @package Cafe24
 */

namespace Cafe24\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store UTC in DB; accept only timezone-aware ISO8601 inputs.
 */
final class DateTime {
	public const TZ = 'Asia/Tehran';

	/**
	 * Parse ISO8601 with timezone/offset into UTC DateTimeImmutable.
	 *
	 * @param mixed $value Raw value.
	 * @return \DateTimeImmutable|\WP_Error
	 */
	public static function parse_iso8601( $value ) {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return Http::error( 'validation_error', __( 'Invalid datetime.', 'cafe24' ), 400, array( 'fields' => array( 'datetime' ) ) );
		}

		// Reject naive timestamps without timezone/Z/offset.
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(Z|[+-]\d{2}:?\d{2})$/', $value ) ) {
			return Http::error( 'validation_error', __( 'Datetime must include a timezone.', 'cafe24' ), 400, array( 'fields' => array( 'datetime' ) ) );
		}

		try {
			$dt = new \DateTimeImmutable( $value );
			$errors = \DateTimeImmutable::getLastErrors();
			if ( $errors && ( $errors["warning_count"] || $errors["error_count"] ) ) { throw new \RuntimeException("Invalid datetime"); }
		} catch ( \Exception $e ) {
			unset( $e );
			return Http::error( 'validation_error', __( 'Invalid datetime.', 'cafe24' ), 400, array( 'fields' => array( 'datetime' ) ) );
		}

		return $dt->setTimezone( new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Format UTC DateTime for API (ISO8601 with Z).
	 */
	public static function to_api( \DateTimeInterface $dt ): string {
		return ( new \DateTimeImmutable( '@' . $dt->getTimestamp() ) )
			->setTimezone( new \DateTimeZone( 'UTC' ) )
			->format( 'Y-m-d\TH:i:s\Z' );
	}

	/**
	 * Current UTC MySQL datetime string.
	 */
	public static function utc_now_mysql(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Convert UTC mysql datetime to API Z string.
	 */
	public static function mysql_utc_to_api( string $mysql ): string {
		$dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $mysql, new \DateTimeZone( 'UTC' ) );
		if ( ! $dt ) {
			return gmdate( 'Y-m-d\TH:i:s\Z' );
		}
		return self::to_api( $dt );
	}
}
