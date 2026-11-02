<?php
/**
 * Sales reports (settled vs ordered totals).
 *
 * @package Cafe24
 */

namespace Cafe24\Ops;

use Cafe24\Orders\Order_Status;
use Cafe24\Support\DateTime;
use Cafe24\Support\Http;
use Cafe24\Support\Validation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report queries with from inclusive / to exclusive.
 */
final class Reports {
	/**
	 * @param array<string, mixed> $params Params.
	 * @return array{from:string,to:string,table_id:?int}|\WP_Error
	 */
	public static function parse_range( array $params ) {
		if ( empty( $params['from'] ) || empty( $params['to'] ) ) {
			return Http::error( 'validation_error', __( 'from and to required.', 'cafe24' ), 400, array( 'fields' => array( 'from', 'to' ) ) );
		}
		$from = DateTime::parse_iso8601( $params['from'] );
		$to   = DateTime::parse_iso8601( $params['to'] );
		if ( is_wp_error( $from ) || is_wp_error( $to ) ) {
			return Http::error( 'validation_error', __( 'Invalid datetime range.', 'cafe24' ), 400, array( 'fields' => array( 'from', 'to' ) ) );
		}
		if ( $to->getTimestamp() <= $from->getTimestamp() ) {
			return Http::error( 'validation_error', __( 'to must be after from.', 'cafe24' ), 400 );
		}
		if ( ( $to->getTimestamp() - $from->getTimestamp() ) > 93 * DAY_IN_SECONDS ) {
			return Http::error( 'validation_error', __( 'Range exceeds 93 days.', 'cafe24' ), 400 );
		}
		$table_id = null;
		if ( ! empty( $params['table_id'] ) ) {
			$table_id = Validation::positive_int_id( $params['table_id'] );
			if ( is_wp_error( $table_id ) ) {
				return $table_id;
			}
		}
		return array(
			'from'     => $from->format( 'Y-m-d H:i:s' ),
			'to'       => $to->format( 'Y-m-d H:i:s' ),
			'table_id' => $table_id,
		);
	}

	/**
	 * @param array<string, mixed> $params Params.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function summary( array $params ) {
		global $wpdb;
		$range = self::parse_range( $params );
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		$where = 'created_at >= %s AND created_at < %s AND status <> %s';
		$vals  = array( $range['from'], $range['to'], Order_Status::CANCELLED );
		if ( null !== $range['table_id'] ) {
			$where .= ' AND table_id = %d';
			$vals[] = $range['table_id'];
		}
		$sql = "SELECT COUNT(*) AS order_count, COALESCE(SUM(total_toman),0) AS ordered_total_toman FROM {$wpdb->prefix}c24_orders WHERE {$where}";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $vals ), ARRAY_A );

		$item_sql = "SELECT COALESCE(SUM(i.quantity),0) FROM {$wpdb->prefix}c24_order_items i INNER JOIN {$wpdb->prefix}c24_orders o ON o.id = i.order_id WHERE o.created_at >= %s AND o.created_at < %s AND o.status = %s";
		$item_vals = array( $range['from'], $range['to'], Order_Status::SERVED );
		if ( null !== $range['table_id'] ) {
			$item_sql .= ' AND o.table_id = %d';
			$item_vals[] = $range['table_id'];
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$item_count = (int) $wpdb->get_var( $wpdb->prepare( $item_sql, $item_vals ) );

		$settle_sql = "SELECT COUNT(*) AS settled_count, COALESCE(SUM(amount_toman),0) AS settled_sales_toman FROM {$wpdb->prefix}c24_settlements s INNER JOIN {$wpdb->prefix}c24_orders o ON o.id = s.order_id WHERE s.settled_at >= %s AND s.settled_at < %s";
		$settle_vals = array( $range['from'], $range['to'] );
		if ( null !== $range['table_id'] ) {
			$settle_sql .= ' AND o.table_id = %d';
			$settle_vals[] = $range['table_id'];
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$settle = $wpdb->get_row( $wpdb->prepare( $settle_sql, $settle_vals ), ARRAY_A );

		return array(
			'order_count'          => (int) ( $row['order_count'] ?? 0 ),
			'item_count'           => $item_count,
			'ordered_total_toman'  => (int) ( $row['ordered_total_toman'] ?? 0 ),
			'settled_sales_toman'  => (int) ( $settle['settled_sales_toman'] ?? 0 ),
			'settled_count'        => (int) ( $settle['settled_count'] ?? 0 ),
		);
	}

	/**
	 * Product popularity from non-cancelled order items in range.
	 *
	 * @param array<string, mixed> $params Params.
	 * @return list<array<string,mixed>>|\WP_Error
	 */
	public static function products( array $params ) {
		global $wpdb;
		$range = self::parse_range( $params );
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		$sql = "SELECT i.product_id, i.name_fa_snapshot AS name_fa, SUM(i.quantity) AS qty
			FROM {$wpdb->prefix}c24_order_items i
			INNER JOIN {$wpdb->prefix}c24_orders o ON o.id = i.order_id
			WHERE o.created_at >= %s AND o.created_at < %s AND o.status <> %s";
		$vals = array( $range['from'], $range['to'], Order_Status::CANCELLED );
		if ( null !== $range['table_id'] ) {
			$sql .= ' AND o.table_id = %d';
			$vals[] = $range['table_id'];
		}
		$sql .= ' GROUP BY i.product_id, i.name_fa_snapshot ORDER BY qty DESC, name_fa ASC LIMIT 100';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $vals ), ARRAY_A );
		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$out[] = array(
					'product_id' => null !== $r['product_id'] ? (int) $r['product_id'] : null,
					'name_fa'    => (string) $r['name_fa'],
					'quantity'   => (int) $r['qty'],
				);
			}
		}
		return $out;
	}

	/**
	 * Hourly buckets in Asia/Tehran.
	 *
	 * @param array<string, mixed> $params Params.
	 * @return list<array<string,mixed>>|\WP_Error
	 */
	public static function hourly( array $params ) {
		global $wpdb;
		$range = self::parse_range( $params );
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		$sql = "SELECT created_at FROM {$wpdb->prefix}c24_orders WHERE created_at >= %s AND created_at < %s AND status <> %s";
		$vals = array( $range['from'], $range['to'], Order_Status::CANCELLED );
		if ( null !== $range['table_id'] ) {
			$sql .= ' AND table_id = %d';
			$vals[] = $range['table_id'];
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_col( $wpdb->prepare( $sql, $vals ) );
		$tz = new \DateTimeZone( 'Asia/Tehran' );
		$buckets = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $created ) {
				$dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) $created, new \DateTimeZone( 'UTC' ) );
				if ( ! $dt ) {
					continue;
				}
				$local = $dt->setTimezone( $tz );
				$key = $local->format( 'Y-m-d' ) . '|' . $local->format( 'G' );
				if ( ! isset( $buckets[ $key ] ) ) {
					$buckets[ $key ] = array(
						'day'   => $local->format( 'Y-m-d' ),
						'hour'  => (int) $local->format( 'G' ),
						'count' => 0,
					);
				}
				++$buckets[ $key ]['count'];
			}
		}
		$out = array_values( $buckets );
		usort(
			$out,
			static function ( $a, $b ) {
				if ( $a['day'] === $b['day'] ) {
					return $a['hour'] <=> $b['hour'];
				}
				return $a['day'] <=> $b['day'];
			}
		);
		return $out;
	}
}
