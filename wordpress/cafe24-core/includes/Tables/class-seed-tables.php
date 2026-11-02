<?php
/**
 * Opt-in demo tables seed (4 tables).
 *
 * @package Cafe24
 */

namespace Cafe24\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seeds four demo tables when crypto key is configured.
 */
final class Seed_Tables {
	public const DEMO_META_OPTION = 'cafe24_demo_table_ids';

	/**
	 * @return array{created:int,skipped:bool,error?:string}
	 */
	public static function run(): array {
		$existing = get_option( self::DEMO_META_OPTION, array() );
		if ( is_array( $existing ) && count( $existing ) >= 4 ) {
			$alive = 0;
			foreach ( $existing as $id ) {
				$row = Tables::fetch_row( (int) $id );
				if ( ! is_wp_error( $row ) ) {
					++$alive;
				}
			}
			if ( $alive >= 4 ) {
				return array( 'created' => 0, 'skipped' => true );
			}
		}

		$labels  = array( 'میز ۱ (دمو)', 'میز ۲ (دمو)', 'میز ۳ (دمو)', 'میز ۴ (دمو)' );
		$ids     = is_array( $existing ) ? $existing : array();
		$created = 0;
		foreach ( $labels as $label ) {
			$found = false;
			foreach ( $ids as $id ) {
				$row = Tables::fetch_row( (int) $id );
				if ( ! is_wp_error( $row ) && (string) $row['label'] === $label ) {
					$found = true;
					break;
				}
			}
			if ( $found ) {
				continue;
			}
			$res = Tables::create(
				array(
					'label'  => $label,
					'active' => true,
				)
			);
			if ( is_wp_error( $res ) ) {
				return array(
					'created' => $created,
					'skipped' => false,
					'error'   => $res->get_error_code(),
				);
			}
			$ids[] = (int) $res['id'];
			++$created;
		}
		update_option( self::DEMO_META_OPTION, array_values( array_unique( array_map( 'intval', $ids ) ) ), false );
		return array( 'created' => $created, 'skipped' => 0 === $created );
	}

	/**
	 * Archive demo tables only (soft). Does not delete historical ids.
	 *
	 * @return array{archived:int}
	 */
	public static function cleanup(): array {
		$ids = get_option( self::DEMO_META_OPTION, array() );
		$n   = 0;
		if ( is_array( $ids ) ) {
			foreach ( $ids as $id ) {
				$res = Tables::archive( (int) $id );
				if ( ! is_wp_error( $res ) ) {
					++$n;
				}
			}
		}
		return array( 'archived' => $n );
	}
}
