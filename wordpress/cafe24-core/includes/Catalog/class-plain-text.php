<?php
/**
 * Plain-text sanitization and search normalization.
 *
 * @package Cafe24
 */

namespace Cafe24\Catalog;

use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Descriptions are plain text only — no executable HTML.
 */
final class Plain_Text {
	/**
	 * Strip tags and normalize whitespace. Does not invent translations.
	 *
	 * @param mixed $value Raw.
	 * @param int   $max   Max length.
	 * @param string $field Field name.
	 * @param bool  $allow_empty Allow empty string.
	 * @return string|\WP_Error
	 */
	public static function parse( $value, int $max, string $field, bool $allow_empty = true ) {
		if ( null === $value ) {
			return $allow_empty ? '' : Http::error( 'validation_error', __( 'Required text missing.', 'cafe24' ), 400, array( 'fields' => array( $field ) ) );
		}
		if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
			return Http::error( 'validation_error', __( 'Invalid text.', 'cafe24' ), 400, array( 'fields' => array( $field ) ) );
		}
		$text = wp_strip_all_tags( (string) $value );
		$text = preg_replace( "/[ \t]+/u", ' ', $text ) ?? $text;
		$text = preg_replace( "/\R+/u", "\n", $text ) ?? $text;
		$text = trim( $text );
		if ( '' === $text && ! $allow_empty ) {
			return Http::error( 'validation_error', __( 'Required text missing.', 'cafe24' ), 400, array( 'fields' => array( $field ) ) );
		}
		if ( mb_strlen( $text ) > $max ) {
			return Http::error( 'validation_error', __( 'Text too long.', 'cafe24' ), 400, array( 'fields' => array( $field ) ) );
		}
		return $text;
	}

	/**
	 * Normalize for search only (yeh/keh/digits). Does not mutate stored content.
	 */
	public static function normalize_search( string $text ): string {
		$map = array(
			'ي' => 'ی',
			'ك' => 'ک',
			'٠' => '0',
			'١' => '1',
			'٢' => '2',
			'٣' => '3',
			'٤' => '4',
			'٥' => '5',
			'٦' => '6',
			'٧' => '7',
			'٨' => '8',
			'٩' => '9',
			'۰' => '0',
			'۱' => '1',
			'۲' => '2',
			'۳' => '3',
			'۴' => '4',
			'۵' => '5',
			'۶' => '6',
			'۷' => '7',
			'۸' => '8',
			'۹' => '9',
		);
		$out = strtr( $text, $map );
		$out = mb_strtolower( $out );
		$out = preg_replace( '/\s+/u', ' ', $out ) ?? $out;
		return trim( $out );
	}

	/**
	 * Empty optional bilingual field → null in API (never fake a translation).
	 */
	public static function api_optional_string( string $value ): ?string {
		$value = trim( $value );
		return '' === $value ? null : $value;
	}
}
