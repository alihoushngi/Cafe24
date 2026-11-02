<?php
/**
 * Cafe reviews.
 *
 * @package Cafe24
 */

namespace Cafe24\Ops;

use Cafe24\Security\Guest_Session;
use Cafe24\Security\Staff_Auth;
use Cafe24\Support\DateTime;
use Cafe24\Support\Http;
use Cafe24\Support\Pagination;
use Cafe24\Support\Validation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One review per session; moderation by admin.
 */
final class Reviews {
	/**
	 * Guest create.
	 *
	 * @param array<string, mixed> $body Body.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function create_from_guest( array $body ) {
		$session = Guest_Session::authorize_mutation();
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		$rating = Validation::positive_int_id( $body['rating'] ?? null );
		if ( is_wp_error( $rating ) || $rating > 5 ) {
			return Http::error( 'validation_error', __( 'Rating must be 1..5.', 'cafe24' ), 400, array( 'fields' => array( 'rating' ) ) );
		}
		$body_text = null;
		if ( isset( $body['body'] ) && '' !== $body['body'] && null !== $body['body'] ) {
			$body_text = trim( wp_strip_all_tags( (string) $body['body'] ) );
			if ( mb_strlen( $body_text ) > 1000 ) {
				return Http::error( 'validation_error', __( 'Review too long.', 'cafe24' ), 400, array( 'fields' => array( 'body' ) ) );
			}
		}
		$display = null;
		if ( isset( $body['display_name'] ) && '' !== $body['display_name'] ) {
			$display = trim( wp_strip_all_tags( (string) $body['display_name'] ) );
			if ( mb_strlen( $display ) > 60 ) {
				return Http::error( 'validation_error', __( 'Display name too long.', 'cafe24' ), 400, array( 'fields' => array( 'display_name' ) ) );
			}
		}
		global $wpdb;
		$exists = $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM ' . $wpdb->prefix . 'c24_reviews WHERE session_id = %d', (int) $session['id'] )
		);
		if ( $exists ) {
			return Http::error( 'review_already_exists', __( 'Review already submitted.', 'cafe24' ), 409 );
		}
		$ok = $wpdb->insert(
			$wpdb->prefix . 'c24_reviews',
			array(
				'session_id'   => (int) $session['id'],
				'table_id'     => (int) $session['table_id'],
				'rating'       => $rating,
				'body'         => $body_text,
				'display_name' => $display,
				'status'       => 'pending',
				'created_at'   => DateTime::utc_now_mysql(),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		if ( false === $ok ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not save review.', 'cafe24' ), 503 );
		}
		return self::get_admin( (int) $wpdb->insert_id );
	}

	/**
	 * Public summary of approved reviews.
	 *
	 * @return array<string, mixed>
	 */
	public static function public_summary(): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT rating, COUNT(*) AS c FROM {$wpdb->prefix}c24_reviews WHERE status = 'approved' GROUP BY rating",
			ARRAY_A
		);
		$dist = array( 1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0 );
		$count = 0;
		$sum = 0;
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$rating = (int) $r['rating'];
				$c = (int) $r['c'];
				if ( isset( $dist[ $rating ] ) ) {
					$dist[ $rating ] = $c;
					$count += $c;
					$sum += $rating * $c;
				}
			}
		}
		return array(
			'count'        => $count,
			'average'      => $count > 0 ? round( $sum / $count, 2 ) : null,
			'distribution' => $dist,
		);
	}

	/**
	 * Public approved list.
	 *
	 * @return array{items:list<array<string,mixed>>,total:int}
	 */
	public static function public_list( array $paging ): array {
		global $wpdb;
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}c24_reviews WHERE status = 'approved'" );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT rating, body, display_name, created_at FROM {$wpdb->prefix}c24_reviews WHERE status = 'approved' ORDER BY id DESC LIMIT %d OFFSET %d",
				$paging['per_page'],
				$paging['offset']
			),
			ARRAY_A
		);
		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$items[] = array(
					'rating'       => (int) $r['rating'],
					'body'         => null === $r['body'] || '' === $r['body'] ? null : (string) $r['body'],
					'display_name' => null === $r['display_name'] || '' === $r['display_name'] ? null : (string) $r['display_name'],
					'created_at'   => DateTime::mysql_utc_to_api( (string) $r['created_at'] ),
				);
			}
		}
		return array( 'items' => $items, 'total' => $total );
	}

	/**
	 * Admin list.
	 *
	 * @param array<string, mixed> $params Params.
	 * @return array{items:list<array<string,mixed>>,total:int}|\WP_Error
	 */
	public static function list_admin( array $params ) {
		$paging = Pagination::parse( $params['page'] ?? null, $params['per_page'] ?? null );
		if ( is_wp_error( $paging ) ) {
			return $paging;
		}
		global $wpdb;
		$where = 'WHERE 1=1';
		$values = array();
		if ( ! empty( $params['status'] ) ) {
			$st = Validation::enum( (string) $params['status'], array( 'pending', 'approved', 'rejected' ), 'status' );
			if ( is_wp_error( $st ) ) {
				return $st;
			}
			$where .= ' AND status = %s';
			$values[] = $st;
		}
		if ( ! empty( $params['table_id'] ) ) {
			$id = Validation::positive_int_id( $params['table_id'] );
			if ( is_wp_error( $id ) ) { return $id; }
			$where .= ' AND table_id = %d'; $values[] = $id;
		}
		foreach ( array( 'from' => '>=', 'to' => '<' ) as $key => $operator ) {
			if ( ! empty( $params[$key] ) ) {
				$date = DateTime::parse_iso8601( $params[$key] );
				if ( is_wp_error( $date ) ) { return $date; }
				$where .= " AND created_at {$operator} %s"; $values[] = $date->format( 'Y-m-d H:i:s' );
			}
		}
		$count_sql = "SELECT COUNT(*) FROM {$wpdb->prefix}c24_reviews {$where}";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) ( empty( $values ) ? $wpdb->get_var( $count_sql ) : $wpdb->get_var( $wpdb->prepare( $count_sql, $values ) ) );
		$list_sql = "SELECT * FROM {$wpdb->prefix}c24_reviews {$where} ORDER BY id DESC LIMIT %d OFFSET %d";
		$values[] = $paging['per_page'];
		$values[] = $paging['offset'];
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $values ), ARRAY_A );
		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$items[] = self::dto_admin( $r );
			}
		}
		return array( 'items' => $items, 'total' => $total );
	}

	/**
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function moderate( int $id, string $status ) {
		$st = Validation::enum( $status, array( 'pending', 'approved', 'rejected' ), 'status' );
		if ( is_wp_error( $st ) ) {
			return $st;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'c24_reviews WHERE id = %d', $id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return Http::error( 'not_found', __( 'Review not found.', 'cafe24' ), 404 );
		}
		$wpdb->update(
			$wpdb->prefix . 'c24_reviews',
			array(
				'status'       => $st,
				'moderated_at' => DateTime::utc_now_mysql(),
				'moderated_by' => Staff_Auth::actor_id(),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%d' ),
			array( '%d' )
		);
		return self::get_admin( $id );
	}

	/**
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function get_admin( int $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'c24_reviews WHERE id = %d', $id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return Http::error( 'not_found', __( 'Review not found.', 'cafe24' ), 404 );
		}
		return self::dto_admin( $row );
	}

	/**
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private static function dto_admin( array $row ): array {
		global $wpdb;
		$table_label = null;
		$tid         = (int) $row['table_id'];
		if ( $tid > 0 ) {
			$label = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT label FROM ' . $wpdb->prefix . 'c24_tables WHERE id = %d',
					$tid
				)
			);
			if ( is_string( $label ) && '' !== $label ) {
				$table_label = $label;
			}
		}
		return array(
			'id'           => (int) $row['id'],
			'session_id'   => (int) $row['session_id'],
			'table_id'     => $tid,
			'table_label'  => $table_label,
			'rating'       => (int) $row['rating'],
			'body'         => null === $row['body'] || '' === $row['body'] ? null : (string) $row['body'],
			'display_name' => null === $row['display_name'] || '' === $row['display_name'] ? null : (string) $row['display_name'],
			'status'       => (string) $row['status'],
			'created_at'   => DateTime::mysql_utc_to_api( (string) $row['created_at'] ),
		);
	}
}
