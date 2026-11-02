<?php
/**
 * Sales reports (settled vs ordered totals).
 *
 * @package Cafe24
 */

namespace Cafe24\Ops;

use Cafe24\Orders\Order_Status;
use Cafe24\Post_Types;
use Cafe24\Support\DateTime;
use Cafe24\Support\Http;
use Cafe24\Support\Validation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report queries with from inclusive / to exclusive (UTC MySQL datetimes).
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

		$item_sql  = "SELECT COALESCE(SUM(i.quantity),0) FROM {$wpdb->prefix}c24_order_items i INNER JOIN {$wpdb->prefix}c24_orders o ON o.id = i.order_id WHERE o.created_at >= %s AND o.created_at < %s AND o.status = %s";
		$item_vals = array( $range['from'], $range['to'], Order_Status::SERVED );
		if ( null !== $range['table_id'] ) {
			$item_sql .= ' AND o.table_id = %d';
			$item_vals[] = $range['table_id'];
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$item_count = (int) $wpdb->get_var( $wpdb->prepare( $item_sql, $item_vals ) );

		$settle_sql  = "SELECT COUNT(*) AS settled_count, COALESCE(SUM(amount_toman),0) AS settled_sales_toman FROM {$wpdb->prefix}c24_settlements s INNER JOIN {$wpdb->prefix}c24_orders o ON o.id = s.order_id WHERE s.settled_at >= %s AND s.settled_at < %s";
		$settle_vals = array( $range['from'], $range['to'] );
		if ( null !== $range['table_id'] ) {
			$settle_sql .= ' AND o.table_id = %d';
			$settle_vals[] = $range['table_id'];
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$settle = $wpdb->get_row( $wpdb->prepare( $settle_sql, $settle_vals ), ARRAY_A );

		return array(
			'order_count'         => (int) ( $row['order_count'] ?? 0 ),
			'item_count'          => $item_count,
			'ordered_total_toman' => (int) ( $row['ordered_total_toman'] ?? 0 ),
			'settled_sales_toman' => (int) ( $settle['settled_sales_toman'] ?? 0 ),
			'settled_count'       => (int) ( $settle['settled_count'] ?? 0 ),
			'from'                => DateTime::mysql_utc_to_api( $range['from'] ),
			'to'                  => DateTime::mysql_utc_to_api( $range['to'] ),
			'table_id'            => $range['table_id'],
			'definitions'         => array(
				'order_count'         => 'non-cancelled orders by created_at',
				'ordered_total_toman' => 'sum total_toman of non-cancelled by created_at',
				'item_count'          => 'sum item quantities of served orders by created_at',
				'settled_sales_toman' => 'sum settlement amount_toman by settled_at',
				'settled_count'       => 'settlement rows by settled_at',
				'range'               => 'from inclusive, to exclusive (UTC)',
			),
		);
	}

	/**
	 * Popularity from served order items only; least includes active publish zeros.
	 *
	 * @param array<string, mixed> $params Params.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function products( array $params ) {
		global $wpdb;
		$range = self::parse_range( $params );
		if ( is_wp_error( $range ) ) {
			return $range;
		}

		$sold_sql = "SELECT i.product_id AS product_id, MAX(i.name_fa_snapshot) AS name_fa, SUM(i.quantity) AS qty
			FROM {$wpdb->prefix}c24_order_items i
			INNER JOIN {$wpdb->prefix}c24_orders o ON o.id = i.order_id
			WHERE o.created_at >= %s AND o.created_at < %s AND o.status = %s AND i.product_id IS NOT NULL";
		$vals = array( $range['from'], $range['to'], Order_Status::SERVED );
		if ( null !== $range['table_id'] ) {
			$sold_sql .= ' AND o.table_id = %d';
			$vals[] = $range['table_id'];
		}
		$sold_sql .= ' GROUP BY i.product_id ORDER BY qty DESC, name_fa ASC LIMIT 100';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$sold_rows = $wpdb->get_results( $wpdb->prepare( $sold_sql, $vals ), ARRAY_A );
		$qty_by_id = array();
		$popular   = array();
		if ( is_array( $sold_rows ) ) {
			foreach ( $sold_rows as $r ) {
				$pid = (int) $r['product_id'];
				$qty = (int) $r['qty'];
				$qty_by_id[ $pid ] = $qty;
				$popular[]         = array(
					'product_id' => $pid,
					'name_fa'    => (string) $r['name_fa'],
					'quantity'   => $qty,
				);
			}
		}

		$ptype = Post_Types::PRODUCT;
		$active = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' ORDER BY post_title ASC LIMIT 500",
				$ptype
			),
			ARRAY_A
		);
		$least = array();
		if ( is_array( $active ) ) {
			foreach ( $active as $p ) {
				$pid   = (int) $p['ID'];
				$least[] = array(
					'product_id' => $pid,
					'name_fa'    => (string) $p['post_title'],
					'quantity'   => (int) ( $qty_by_id[ $pid ] ?? 0 ),
					'active'     => true,
				);
			}
		}
		usort(
			$least,
			static function ( $a, $b ) {
				if ( $a['quantity'] === $b['quantity'] ) {
					return strcmp( $a['name_fa'], $b['name_fa'] );
				}
				return $a['quantity'] <=> $b['quantity'];
			}
		);
		$least = array_slice( $least, 0, 100 );

		return array(
			'popular'     => $popular,
			'least'       => $least,
			'from'        => DateTime::mysql_utc_to_api( $range['from'] ),
			'to'          => DateTime::mysql_utc_to_api( $range['to'] ),
			'table_id'    => $range['table_id'],
			'definitions' => array(
				'popular' => 'served order item quantities grouped by product_id (rename does not split rows)',
				'least'   => 'active publish products including zero quantity in range',
			),
		);
	}

	/**
	 * Hourly buckets in Asia/Tehran via SQL CONVERT_TZ (non-cancelled created_at).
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

		$sql = "SELECT DATE(CONVERT_TZ(created_at, '+00:00', 'Asia/Tehran')) AS day,
			HOUR(CONVERT_TZ(created_at, '+00:00', 'Asia/Tehran')) AS hour,
			COUNT(*) AS cnt
			FROM {$wpdb->prefix}c24_orders
			WHERE created_at >= %s AND created_at < %s AND status <> %s";
		$vals = array( $range['from'], $range['to'], Order_Status::CANCELLED );
		if ( null !== $range['table_id'] ) {
			$sql .= ' AND table_id = %d';
			$vals[] = $range['table_id'];
		}
		$sql .= ' GROUP BY day, hour ORDER BY day ASC, hour ASC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $vals ), ARRAY_A );
		if ( ! is_array( $rows ) || ( empty( $rows ) && self::convert_tz_broken() ) ) {
			return self::hourly_php_fallback( $range );
		}
		$out = array();
		foreach ( $rows as $r ) {
			if ( null === $r['day'] || null === $r['hour'] ) {
				continue;
			}
			$out[] = array(
				'day'   => (string) $r['day'],
				'hour'  => (int) $r['hour'],
				'count' => (int) $r['cnt'],
			);
		}
		if ( empty( $out ) && self::has_orders_in_range( $range ) ) {
			return self::hourly_php_fallback( $range );
		}
		return $out;
	}

	/**
	 * CSV export for summary|products|hourly.
	 *
	 * @param array<string, mixed> $params Params.
	 * @return array{filename:string,body:string}|\WP_Error
	 */
	public static function export_csv( array $params ) {
		$type = isset( $params['type'] ) ? (string) $params['type'] : 'summary';
		$ok   = Validation::enum( $type, array( 'summary', 'products', 'hourly' ), 'type' );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$range = self::parse_range( $params );
		if ( is_wp_error( $range ) ) {
			return $range;
		}

		$lines = array();
		if ( 'summary' === $type ) {
			$data = self::summary( $params );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$lines[] = array( 'metric', 'value' );
			$lines[] = array( 'order_count', (string) $data['order_count'] );
			$lines[] = array( 'item_count', (string) $data['item_count'] );
			$lines[] = array( 'ordered_total_toman', (string) $data['ordered_total_toman'] );
			$lines[] = array( 'settled_sales_toman', (string) $data['settled_sales_toman'] );
			$lines[] = array( 'settled_count', (string) $data['settled_count'] );
			$lines[] = array( 'from', (string) $data['from'] );
			$lines[] = array( 'to', (string) $data['to'] );
		} elseif ( 'products' === $type ) {
			$data = self::products( $params );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$lines[] = array( 'bucket', 'product_id', 'name_fa', 'quantity' );
			foreach ( $data['popular'] as $row ) {
				$lines[] = array( 'popular', (string) $row['product_id'], (string) $row['name_fa'], (string) $row['quantity'] );
			}
			foreach ( $data['least'] as $row ) {
				$lines[] = array( 'least', (string) $row['product_id'], (string) $row['name_fa'], (string) $row['quantity'] );
			}
		} else {
			$data = self::hourly( $params );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$lines[] = array( 'day', 'hour', 'count' );
			foreach ( $data as $row ) {
				$lines[] = array( (string) $row['day'], (string) $row['hour'], (string) $row['count'] );
			}
		}

		$body = '';
		foreach ( $lines as $line ) {
			$cells = array();
			foreach ( $line as $cell ) {
				$cells[] = self::csv_cell( (string) $cell );
			}
			$body .= implode( ',', $cells ) . "\r\n";
		}

		$stamp = gmdate( 'Ymd\THis\Z' );
		return array(
			'filename' => "cafe24-{$type}-{$stamp}.csv",
			'body'     => $body,
		);
	}

	/**
	 * Neutralize CSV injection and quote.
	 */
	public static function csv_cell( string $value ): string {
		$trimmed = ltrim( $value );
		if ( $trimmed !== '' && in_array( $trimmed[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		$value = str_replace( '"', '""', $value );
		return '"' . $value . '"';
	}

	/**
	 * @return bool
	 */
	private static function convert_tz_broken(): bool {
		global $wpdb;
		$probe = $wpdb->get_var( "SELECT CONVERT_TZ('2024-01-01 00:00:00','+00:00','Asia/Tehran')" );
		return null === $probe || '' === $probe;
	}

	/**
	 * @param array{from:string,to:string,table_id:?int} $range Range.
	 */
	private static function has_orders_in_range( array $range ): bool {
		global $wpdb;
		$sql  = "SELECT COUNT(*) FROM {$wpdb->prefix}c24_orders WHERE created_at >= %s AND created_at < %s AND status <> %s";
		$vals = array( $range['from'], $range['to'], Order_Status::CANCELLED );
		if ( null !== $range['table_id'] ) {
			$sql .= ' AND table_id = %d';
			$vals[] = $range['table_id'];
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $vals ) ) > 0;
	}

	/**
	 * PHP fallback when MySQL timezone tables missing.
	 *
	 * @param array{from:string,to:string,table_id:?int} $range Range.
	 * @return list<array<string,mixed>>
	 */
	private static function hourly_php_fallback( array $range ): array {
		global $wpdb;
		$sql  = "SELECT created_at FROM {$wpdb->prefix}c24_orders WHERE created_at >= %s AND created_at < %s AND status <> %s";
		$vals = array( $range['from'], $range['to'], Order_Status::CANCELLED );
		if ( null !== $range['table_id'] ) {
			$sql .= ' AND table_id = %d';
			$vals[] = $range['table_id'];
		}
		$sql .= ' ORDER BY created_at ASC LIMIT 20000';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_col( $wpdb->prepare( $sql, $vals ) );
		$tz   = new \DateTimeZone( 'Asia/Tehran' );
		$buckets = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $created ) {
				$dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) $created, new \DateTimeZone( 'UTC' ) );
				if ( ! $dt ) {
					continue;
				}
				$local = $dt->setTimezone( $tz );
				$key   = $local->format( 'Y-m-d' ) . '|' . $local->format( 'G' );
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
