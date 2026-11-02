<?php
/**
 * Dining tables + QR token management.
 *
 * @package Cafe24
 */

namespace Cafe24\Tables;

use Cafe24\Security\Table_Token_Crypto;
use Cafe24\Support\DateTime;
use Cafe24\Support\Http;
use Cafe24\Support\Pagination;
use Cafe24\Support\Validation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Operational tables in c24_tables. Soft-archive only (active=0), never hard-delete.
 */
final class Tables {
	/**
	 * Admin list (never includes raw token).
	 *
	 * @param array<string, mixed> $params Params.
	 * @return array{items:list<array<string,mixed>>,total:int}|\WP_Error
	 */
	public static function list_admin( array $params ) {
		global $wpdb;
		$table = $wpdb->prefix . 'c24_tables';

		$paging = Pagination::parse( $params['page'] ?? null, $params['per_page'] ?? null );
		if ( is_wp_error( $paging ) ) {
			return $paging;
		}

		$where  = 'WHERE 1=1';
		$values = array();
		if ( array_key_exists( 'active', $params ) && null !== $params['active'] && '' !== $params['active'] ) {
			$want = filter_var( $params['active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			if ( null === $want ) {
				return Http::error( 'validation_error', __( 'Invalid active filter.', 'cafe24' ), 400, array( 'fields' => array( 'active' ) ) );
			}
			$where   .= ' AND active = %d';
			$values[] = $want ? 1 : 0;
		}
		$search = isset( $params['search'] ) ? trim( (string) $params['search'] ) : '';
		if ( '' !== $search ) {
			$where   .= ' AND label LIKE %s';
			$values[] = '%' . $wpdb->esc_like( $search ) . '%';
		}

		$count_sql = "SELECT COUNT(*) FROM {$table} {$where}";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) ( empty( $values ) ? $wpdb->get_var( $count_sql ) : $wpdb->get_var( $wpdb->prepare( $count_sql, $values ) ) );

		$list_sql = "SELECT id, label, active, token_key_version, created_at, updated_at FROM {$table} {$where} ORDER BY id ASC LIMIT %d OFFSET %d";
		$values[] = $paging['per_page'];
		$values[] = $paging['offset'];
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $values ), ARRAY_A );
		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$items[] = self::dto_admin( $row );
			}
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function get_admin( int $id ) {
		$row = self::fetch_row( $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		return self::dto_admin( $row );
	}

	/**
	 * Create table with fresh token.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function create( array $input ) {
		global $wpdb;
		$label = self::parse_label( $input['label'] ?? null );
		if ( is_wp_error( $label ) ) {
			return $label;
		}
		$active = array_key_exists( 'active', $input ) ? (bool) $input['active'] : true;

		$token = Table_Token_Crypto::generate_token();
		$enc   = Table_Token_Crypto::encrypt( $token );
		if ( is_wp_error( $enc ) ) {
			return $enc;
		}

		$now = DateTime::utc_now_mysql();
		$ok  = $wpdb->insert(
			$wpdb->prefix . 'c24_tables',
			array(
				'label'             => $label,
				'token_hash'        => Table_Token_Crypto::hash_token( $token ),
				'token_ciphertext'  => $enc['ciphertext'],
				'token_key_version' => (int) $enc['key_version'],
				'active'            => $active ? 1 : 0,
				'created_at'        => $now,
				'updated_at'        => $now,
			),
			array( '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);
		if ( false === $ok ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not create table.', 'cafe24' ), 503 );
		}
		return self::get_admin( (int) $wpdb->insert_id );
	}

	/**
	 * Patch label/active only.
	 *
	 * @param int                  $id Id.
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function update( int $id, array $input ) {
		global $wpdb;
		$row = self::fetch_row( $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$fields = array();
		$formats = array();
		if ( array_key_exists( 'label', $input ) ) {
			$label = self::parse_label( $input['label'] );
			if ( is_wp_error( $label ) ) {
				return $label;
			}
			$fields['label'] = $label;
			$formats[]       = '%s';
		}
		if ( array_key_exists( 'active', $input ) ) {
			$fields['active'] = (bool) $input['active'] ? 1 : 0;
			$formats[]        = '%d';
		}
		if ( empty( $fields ) ) {
			return self::dto_admin( $row );
		}
		$fields['updated_at'] = DateTime::utc_now_mysql();
		$formats[]            = '%s';
		$ok = $wpdb->update( $wpdb->prefix . 'c24_tables', $fields, array( 'id' => $id ), $formats, array( '%d' ) );
		if ( false === $ok ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not update table.', 'cafe24' ), 503 );
		}
		return self::get_admin( $id );
	}

	/**
	 * Soft-archive (active=0). Historical id retained.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function archive( int $id ) {
		return self::update( $id, array( 'active' => false ) );
	}

	/**
	 * Rotate token, revoke sessions, invalidate old QR.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function rotate_token( int $id ) {
		global $wpdb;
		$row = self::fetch_row( $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$token = Table_Token_Crypto::generate_token();
		$enc   = Table_Token_Crypto::encrypt( $token );
		if ( is_wp_error( $enc ) ) {
			return $enc;
		}
		$ok = $wpdb->update(
			$wpdb->prefix . 'c24_tables',
			array(
				'token_hash'        => Table_Token_Crypto::hash_token( $token ),
				'token_ciphertext'  => $enc['ciphertext'],
				'token_key_version' => (int) $enc['key_version'],
				'updated_at'        => DateTime::utc_now_mysql(),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%d', '%s' ),
			array( '%d' )
		);
		if ( false === $ok ) {
			return Http::error( 'temporarily_unavailable', __( 'Could not rotate token.', 'cafe24' ), 503 );
		}
		Sessions::revoke_all_for_table( $id );
		self::audit( 'table_token_rotated', $id, array() );
		return self::get_admin( $id );
	}

	/**
	 * Decrypt token and build menu QR URL (admin only).
	 *
	 * @return array{url:string,label:string,table_id:int}|\WP_Error
	 */
	public static function qr_payload( int $id ) {
		$row = self::fetch_row( $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$plain = Table_Token_Crypto::decrypt( (string) $row['token_ciphertext'], (int) $row['token_key_version'] );
		if ( is_wp_error( $plain ) ) {
			return $plain;
		}
		$url = self::menu_qr_url( (string) $plain );
		self::audit( 'table_qr_payload', $id, array() );
		return array(
			'url'      => $url,
			'label'    => (string) $row['label'],
			'table_id' => (int) $row['id'],
		);
	}

	/**
	 * Resolve table by opaque token plaintext.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function find_by_token( string $token ) {
		global $wpdb;
		$token = trim( $token );
		if ( strlen( $token ) < 32 ) {
			return Http::error( 'validation_error', __( 'Invalid table token.', 'cafe24' ), 400, array( 'fields' => array( 'table_token' ) ) );
		}
		$hash = Table_Token_Crypto::hash_token( $token );
		$row  = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, label, active, token_hash, token_ciphertext, token_key_version, created_at, updated_at FROM ' . $wpdb->prefix . 'c24_tables WHERE token_hash = %s LIMIT 1',
				$hash
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return Http::error( 'not_found', __( 'Table token not found.', 'cafe24' ), 404 );
		}
		return $row;
	}

	/**
	 * Menu URL carrying opaque token query (stripped by client after exchange).
	 */
	public static function menu_qr_url( string $token ): string {
		$home = home_url( '/' );
		return add_query_arg( 't', rawurlencode( $token ), $home );
	}

	/**
	 * @param mixed $label Label.
	 * @return string|\WP_Error
	 */
	public static function parse_label( $label ) {
		if ( ! is_string( $label ) && ! is_numeric( $label ) ) {
			return Http::error( 'validation_error', __( 'Invalid label.', 'cafe24' ), 400, array( 'fields' => array( 'label' ) ) );
		}
		$text = trim( wp_strip_all_tags( (string) $label ) );
		if ( '' === $text || mb_strlen( $text ) > 191 ) {
			return Http::error( 'validation_error', __( 'Invalid label.', 'cafe24' ), 400, array( 'fields' => array( 'label' ) ) );
		}
		return $text;
	}

	/**
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function fetch_row( int $id ) {
		global $wpdb;
		if ( $id < 1 ) {
			return Http::error( 'not_found', __( 'Table not found.', 'cafe24' ), 404 );
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, label, active, token_hash, token_ciphertext, token_key_version, created_at, updated_at FROM ' . $wpdb->prefix . 'c24_tables WHERE id = %d',
				$id
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return Http::error( 'not_found', __( 'Table not found.', 'cafe24' ), 404 );
		}
		return $row;
	}

	/**
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	public static function dto_admin( array $row ): array {
		return array(
			'id'                => (int) $row['id'],
			'label'             => (string) $row['label'],
			'active'            => ! empty( $row['active'] ),
			'token_key_version' => (int) $row['token_key_version'],
			'created_at'        => DateTime::mysql_utc_to_api( (string) $row['created_at'] ),
			'updated_at'        => DateTime::mysql_utc_to_api( (string) $row['updated_at'] ),
		);
	}

	/**
	 * Minimal audit trail via options log (no secrets).
	 *
	 * @param array<string, mixed> $meta Meta.
	 */
	private static function audit( string $action, int $table_id, array $meta ): void {
		$user = get_current_user_id();
		$entry = array(
			'at'       => gmdate( 'c' ),
			'action'   => $action,
			'table_id' => $table_id,
			'actor'    => (int) $user,
			'meta'     => $meta,
		);
		$log = get_option( 'cafe24_table_audit', array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift( $log, $entry );
		$log = array_slice( $log, 0, 200 );
		update_option( 'cafe24_table_audit', $log, false );
	}
}
