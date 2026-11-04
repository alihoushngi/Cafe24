<?php
/**
 * Order create / read / status / settle.
 *
 * @package Cafe24
 */

namespace Cafe24\Orders;

use Cafe24\Catalog\Meta;
use Cafe24\Post_Types;
use Cafe24\Security\Guest_Session;
use Cafe24\Security\Staff_Auth;
use Cafe24\Settings;
use Cafe24\Support\DateTime;
use Cafe24\Support\Http;
use Cafe24\Support\Money;
use Cafe24\Support\Pagination;
use Cafe24\Support\Validation;
use Cafe24\Tables\Tables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Atomic guest order placement and staff/admin lifecycle.
 */
final class Orders {
	/**
	 * Create order from guest session.
	 *
	 * @param array<string, mixed> $body Body.
	 * @param string               $idempotency_key Idempotency key.
	 * @return array{order:array<string,mixed>,created:bool}|\WP_Error
	 */
	public static function create_from_guest( array $body, string $idempotency_key ) {
		$session = Guest_Session::authorize_mutation();
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		return self::create_for_table( $body, $idempotency_key, (int) $session['id'], (int) $session['table_id'], null );
	}

	/** Staff orders have no guest owner; session_id=0 is reserved (no FK). */
	public static function create_from_staff( array $body, string $idempotency_key ) {
		foreach ( array( \Cafe24\Capabilities::VIEW_ORDERS, \Cafe24\Capabilities::UPDATE_ORDERS ) as $cap ) {
			$auth = Staff_Auth::authorize( $cap );
			if ( is_wp_error( $auth ) ) { return $auth; }
		}
		$table_id = Validation::positive_int_id( $body['table_id'] ?? null );
		if ( is_wp_error( $table_id ) ) { return $table_id; }
		return self::create_for_table( $body, $idempotency_key, 0, $table_id, Staff_Auth::actor_id() );
	}

	/** One pricing/transaction path for both customer and waiter orders. */
	private static function create_for_table( array $body, string $idempotency_key, int $session_id, int $table_id, ?int $actor_id ) {

		$settings = Settings::all();
		if ( empty( $settings['open'] ) ) {
			return Http::error( 'cafe_closed', __( 'Cafe is closed for new orders.', 'cafe24' ), 409 );
		}

		$key = trim( $idempotency_key );
		if ( ! preg_match( '/^[A-Za-z0-9\-]{8,64}$/', $key ) ) {
			return Http::error( 'validation_error', __( 'Invalid Idempotency-Key.', 'cafe24' ), 400, array( 'fields' => array( 'Idempotency-Key' ) ) );
		}
		if ( null !== $actor_id ) { $key = hash( 'sha256', 'staff:' . $actor_id . ':' . $key ); }

		$canonical = self::canonicalize_request( $body );
		if ( is_wp_error( $canonical ) ) {
			return $canonical;
		}
		if ( null !== $actor_id ) { $canonical['table_id'] = $table_id; }
		$request_hash = hash( 'sha256', (string) wp_json_encode( $canonical ) );

		global $wpdb;
		$existing   = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, request_hash FROM ' . $wpdb->prefix . 'c24_orders WHERE session_id = %d AND idempotency_key = %s',
				$session_id,
				$key
			),
			ARRAY_A
		);
		if ( is_array( $existing ) ) {
			if ( ! hash_equals( (string) $existing['request_hash'], $request_hash ) ) {
				return Http::error( 'idempotency_conflict', __( 'Idempotency key reused with different payload.', 'cafe24' ), 409 );
			}
			$dto = self::guest_safe_dto( self::get_dto( (int) $existing['id'] ), $actor_id );
			if ( is_wp_error( $dto ) ) {
				return $dto;
			}
			return array( 'order' => $dto, 'created' => false );
		}

		$table = Tables::fetch_row( $table_id );
		if ( is_wp_error( $table ) || empty( $table['active'] ) ) {
			return Http::error( 'table_inactive', __( 'Table is inactive.', 'cafe24' ), 403 );
		}

		$priced = self::authorize_items( $canonical['items'], null === $actor_id );
		if ( is_wp_error( $priced ) ) {
			return $priced;
		}

		$wpdb->query( 'START TRANSACTION' );
		try {
			// Re-check idempotency under lock.
			$existing2 = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT id, request_hash FROM ' . $wpdb->prefix . 'c24_orders WHERE session_id = %d AND idempotency_key = %s FOR UPDATE',
					$session_id,
					$key
				),
				ARRAY_A
			);
			if ( is_array( $existing2 ) ) {
				$wpdb->query( 'COMMIT' );
				if ( ! hash_equals( (string) $existing2['request_hash'], $request_hash ) ) {
					return Http::error( 'idempotency_conflict', __( 'Idempotency key reused with different payload.', 'cafe24' ), 409 );
				}
				$dto = self::guest_safe_dto( self::get_dto( (int) $existing2['id'] ), $actor_id );
				return is_wp_error( $dto ) ? $dto : array( 'order' => $dto, 'created' => false );
			}

			$now         = DateTime::utc_now_mysql();
			$public_code = self::generate_public_code();
			$ok          = $wpdb->insert(
				$wpdb->prefix . 'c24_orders',
				array(
					'public_code'          => $public_code,
					'session_id'           => $session_id,
					'table_id'             => $table_id,
					'table_label_snapshot' => (string) $table['label'],
					'status'               => Order_Status::SUBMITTED,
					'payment_status'       => 'unpaid',
					'total_toman'          => (int) $priced['total'],
					'note'                 => $canonical['note'],
					'idempotency_key'      => $key,
					'request_hash'         => $request_hash,
					'version'              => 1,
					'created_at'           => $now,
					'updated_at'           => $now,
				),
				array( '%s', '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
			);
			if ( false === $ok ) {
				throw new \RuntimeException( 'order_insert' );
			}
			$order_id = (int) $wpdb->insert_id;
			foreach ( $priced['lines'] as $line ) {
				$ins = $wpdb->insert(
					$wpdb->prefix . 'c24_order_items',
					array(
						'order_id'          => $order_id,
						'product_id'        => $line['product_id'],
						'name_fa_snapshot'  => $line['name_fa'],
						'name_en_snapshot'  => $line['name_en'],
						'unit_price_toman'  => $line['unit_price_toman'],
						'quantity'          => $line['quantity'],
						'line_total_toman'  => $line['line_total_toman'],
						'note'              => $line['note'],
					),
					array( '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%s' )
				);
				if ( false === $ins ) {
					throw new \RuntimeException( 'item_insert' );
				}
			}
			$event_id = Events::append_or_throw( $order_id, null, $actor_id, 'order_created', null, Order_Status::SUBMITTED, array( 'total_toman' => $priced['total'], 'source' => null === $actor_id ? 'guest' : 'staff' ) );
			$wpdb->query( 'COMMIT' );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'temporarily_unavailable', __( 'Could not create order.', 'cafe24' ), 503 );
		}

		if ( isset( $event_id ) && $event_id > 0 ) {
			\Cafe24\Ops\Push_Delivery::enqueue_for_event( (int) $event_id );
		}

		$dto = self::guest_safe_dto( self::get_dto( $order_id ), $actor_id );
		return is_wp_error( $dto ) ? $dto : array( 'order' => $dto, 'created' => true );
	}

	/**
	 * Strip settlement from guest-facing order payloads; staff/admin keep full DTO.
	 *
	 * @param array<string, mixed>|\WP_Error $dto Order DTO or error.
	 * @param int|null                       $actor_id Staff actor id, or null for guest.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function guest_safe_dto( $dto, ?int $actor_id ) {
		if ( is_wp_error( $dto ) || null !== $actor_id ) {
			return $dto;
		}
		unset( $dto['settlement'] );
		return $dto;
	}

	/**
	 * @param array<string, mixed> $body Body.
	 * @return array{items:list<array<string,mixed>>,note:?string}|\WP_Error
	 */
	public static function canonicalize_request( array $body ) {
		if ( empty( $body['items'] ) || ! is_array( $body['items'] ) ) {
			return Http::error( 'validation_error', __( 'items required.', 'cafe24' ), 400, array( 'fields' => array( 'items' ) ) );
		}
		if ( count( $body['items'] ) > Money::MAX_LINES ) {
			return Http::error( 'validation_error', __( 'Too many lines.', 'cafe24' ), 400, array( 'fields' => array( 'items' ) ) );
		}
		$note = null;
		if ( array_key_exists( 'note', $body ) && null !== $body['note'] && '' !== $body['note'] ) {
			$n = wp_strip_all_tags( (string) $body['note'] );
			$n = trim( $n );
			if ( mb_strlen( $n ) > 1000 ) {
				return Http::error( 'validation_error', __( 'Order note too long.', 'cafe24' ), 400, array( 'fields' => array( 'note' ) ) );
			}
			$note = '' === $n ? null : $n;
		}

		$items = array();
		foreach ( $body['items'] as $raw ) {
			if ( ! is_array( $raw ) ) {
				return Http::error( 'validation_error', __( 'Invalid item.', 'cafe24' ), 400, array( 'fields' => array( 'items' ) ) );
			}
			$pid = Validation::positive_int_id( $raw['product_id'] ?? null );
			if ( is_wp_error( $pid ) ) {
				return Http::error( 'validation_error', __( 'Invalid product_id.', 'cafe24' ), 400, array( 'fields' => array( 'product_id' ) ) );
			}
			$qty = Money::parse_quantity( $raw['quantity'] ?? null );
			if ( is_wp_error( $qty ) ) {
				return $qty;
			}
			$expected = Money::parse_toman( $raw['expected_unit_price_toman'] ?? null );
			if ( is_wp_error( $expected ) ) {
				return Http::error( 'validation_error', __( 'Invalid expected price.', 'cafe24' ), 400, array( 'fields' => array( 'expected_unit_price_toman' ) ) );
			}
			$item_note = null;
			if ( isset( $raw['note'] ) && '' !== $raw['note'] && null !== $raw['note'] ) {
				$in = trim( wp_strip_all_tags( (string) $raw['note'] ) );
				if ( mb_strlen( $in ) > 300 ) {
					return Http::error( 'validation_error', __( 'Item note too long.', 'cafe24' ), 400, array( 'fields' => array( 'note' ) ) );
				}
				$item_note = '' === $in ? null : $in;
			}
			$items[] = array(
				'product_id'                 => $pid,
				'quantity'                   => $qty,
				'expected_unit_price_toman'  => $expected,
				'note'                       => $item_note,
			);
		}

		// Identical product+note lines are NOT merged (documented); sort for stable hash.
		usort(
			$items,
			static function ( array $a, array $b ): int {
				if ( $a['product_id'] !== $b['product_id'] ) {
					return $a['product_id'] <=> $b['product_id'];
				}
				$na = (string) ( $a['note'] ?? '' );
				$nb = (string) ( $b['note'] ?? '' );
				if ( $na !== $nb ) {
					return $na <=> $nb;
				}
				return $a['quantity'] <=> $b['quantity'];
			}
		);

		return array(
			'items' => $items,
			'note'  => $note,
		);
	}

	/**
	 * Price/availability from server; conflict details when expected mismatches.
	 *
	 * @param list<array<string, mixed>> $items Items.
	 * @return array{lines:list<array<string,mixed>>,total:int}|\WP_Error
	 */
	public static function authorize_items( array $items, bool $customer_limits = false ) {
		$lines   = array();
		$total   = 0;
		$changes = array();
		$quantities = array();
		foreach ( $items as $item ) {
			$post = get_post( (int) $item['product_id'] );
			if ( ! $post || Post_Types::PRODUCT !== $post->post_type || 'publish' !== $post->post_status ) {
				return Http::error( 'product_unavailable', __( 'Product unavailable.', 'cafe24' ), 409, array( 'changes' => array( array( 'product_id' => $item['product_id'], 'reason' => 'missing' ) ) ) );
			}
			$pid = (int) $post->ID;
			$quantities[$pid] = ( $quantities[$pid] ?? 0 ) + (int) $item['quantity'];
			if ( $customer_limits && $quantities[$pid] > \Cafe24\Catalog\Dto::quantity_limit( $pid ) ) { return Http::error( 'quantity_limit', 'تعداد این محصول از سقف مجاز بیشتر است.', 409, array( 'product_id' => $pid, 'limit' => \Cafe24\Catalog\Dto::quantity_limit( $pid ) ) ); }
			$available = (string) get_post_meta( $post->ID, Meta::AVAILABLE, true ) !== '0';
			if ( ! $available ) {
				return Http::error( 'product_unavailable', __( 'Product unavailable.', 'cafe24' ), 409, array( 'changes' => array( array( 'product_id' => (int) $post->ID, 'reason' => 'unavailable' ) ) ) );
			}
			$price_raw = get_post_meta( $post->ID, Meta::PRICE_TOMAN, true );
			if ( '' === $price_raw || false === $price_raw ) {
				return Http::error( 'product_unavailable', __( 'Product price missing.', 'cafe24' ), 409 );
			}
			$price = (int) $price_raw;
			if ( $price !== (int) $item['expected_unit_price_toman'] ) {
				$changes[] = array(
					'product_id'     => (int) $post->ID,
					'expected'       => (int) $item['expected_unit_price_toman'],
					'current_price'  => $price,
					'name_fa'        => (string) $post->post_title,
				);
				continue;
			}
			$line_total = Money::line_total( $price, (int) $item['quantity'] );
			if ( is_wp_error( $line_total ) ) {
				return $line_total;
			}
			$name_en = (string) get_post_meta( $post->ID, Meta::NAME_EN, true );
			$lines[] = array(
				'product_id'       => (int) $post->ID,
				'name_fa'          => (string) $post->post_title,
				'name_en'          => $name_en,
				'unit_price_toman' => $price,
				'quantity'         => (int) $item['quantity'],
				'line_total_toman' => $line_total,
				'note'             => $item['note'],
			);
			$total += $line_total;
			if ( $total > Money::MAX_ORDER_TOTAL ) {
				return Http::error( 'validation_error', __( 'Order total overflow.', 'cafe24' ), 400 );
			}
		}
		if ( ! empty( $changes ) ) {
			return Http::error( 'price_changed', __( 'Product prices changed.', 'cafe24' ), 409, array( 'changes' => $changes ) );
		}
		return array( 'lines' => $lines, 'total' => $total );
	}

	/**
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function get_dto( int $order_id ) {
		global $wpdb;
		$order = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'c24_orders WHERE id = %d', $order_id ),
			ARRAY_A
		);
		if ( ! is_array( $order ) ) {
			return Http::error( 'not_found', __( 'Order not found.', 'cafe24' ), 404 );
		}
		$items = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'c24_order_items WHERE order_id = %d ORDER BY id ASC', $order_id ),
			ARRAY_A
		);
		$events = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, type, from_state, to_state, actor_user_id, created_at FROM ' . $wpdb->prefix . 'c24_events WHERE order_id = %d ORDER BY id ASC', $order_id ),
			ARRAY_A
		);
		$out_items = array();
		if ( is_array( $items ) ) {
			foreach ( $items as $it ) {
				$out_items[] = array(
					'id'               => (int) $it['id'],
					'product_id'       => null !== $it['product_id'] ? (int) $it['product_id'] : null,
					'image_url'        => wp_get_attachment_image_url( get_post_thumbnail_id( (int) $it['product_id'] ), 'medium' ) ?: null,
					'name_fa'          => (string) $it['name_fa_snapshot'],
					'name_en'          => '' === (string) $it['name_en_snapshot'] ? null : (string) $it['name_en_snapshot'],
					'unit_price_toman' => (int) $it['unit_price_toman'],
					'quantity'         => (int) $it['quantity'],
					'line_total_toman' => (int) $it['line_total_toman'],
					'note'             => null === $it['note'] || '' === $it['note'] ? null : (string) $it['note'],
				);
			}
		}
		$out_events = array();
		if ( is_array( $events ) ) {
			foreach ( $events as $ev ) {
				$out_events[] = array(
					'id'            => (int) $ev['id'],
					'type'          => (string) $ev['type'],
					'from_state'    => $ev['from_state'],
					'to_state'      => $ev['to_state'],
					'actor_user_id' => null !== $ev['actor_user_id'] ? (int) $ev['actor_user_id'] : null,
					'created_at'    => DateTime::mysql_utc_to_api( (string) $ev['created_at'] ),
				);
			}
		}
		$settlement_row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT method, amount_toman, settled_at FROM ' . $wpdb->prefix . 'c24_settlements WHERE order_id = %d LIMIT 1', $order_id ),
			ARRAY_A
		);
		$settlement = null;
		if ( is_array( $settlement_row ) ) {
			$settlement = array(
				'method'       => (string) $settlement_row['method'],
				'amount_toman' => (int) $settlement_row['amount_toman'],
				'settled_at'   => DateTime::mysql_utc_to_api( (string) $settlement_row['settled_at'] ),
			);
		}
		return array(
			'id'                   => (int) $order['id'],
			'public_code'          => (string) $order['public_code'],
			'session_id'           => (int) $order['session_id'],
			'table_id'             => (int) $order['table_id'],
			'table_label'          => (string) $order['table_label_snapshot'],
			'status'               => (string) $order['status'],
			'payment_status'       => (string) $order['payment_status'],
			'total_toman'          => (int) $order['total_toman'],
			'note'                 => null === $order['note'] || '' === $order['note'] ? null : (string) $order['note'],
			'version'              => (int) $order['version'],
			'created_at'           => DateTime::mysql_utc_to_api( (string) $order['created_at'] ),
			'updated_at'           => DateTime::mysql_utc_to_api( (string) $order['updated_at'] ),
			'items'                => $out_items,
			'events'               => $out_events,
			'settlement'           => $settlement,
		);
	}

	/**
	 * Guest: list own session orders.
	 *
	 * @return array{items:list<array<string,mixed>>,total:int}|\WP_Error
	 */
	public static function list_for_guest_session( array $paging ) {
		$session = Guest_Session::require_current();
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		global $wpdb;
		$sid = (int) $session['id'];
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'c24_orders WHERE session_id = %d', $sid ) );
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM ' . $wpdb->prefix . 'c24_orders WHERE session_id = %d ORDER BY id DESC LIMIT %d OFFSET %d',
				$sid,
				$paging['per_page'],
				$paging['offset']
			)
		);
		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $oid ) {
				$dto = self::guest_safe_dto( self::get_dto( (int) $oid ), null );
				if ( ! is_wp_error( $dto ) ) {
					unset( $dto['events'] );
					$items[] = $dto;
				}
			}
		}
		return array( 'items' => $items, 'total' => $total );
	}

	/**
	 * Guest get by public code (owner only → else 404).
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function get_for_guest_by_code( string $code ) {
		$session = Guest_Session::require_current();
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT id, session_id FROM ' . $wpdb->prefix . 'c24_orders WHERE public_code = %s', $code ),
			ARRAY_A
		);
		if ( ! is_array( $row ) || (int) $row['session_id'] !== (int) $session['id'] ) {
			return Http::error( 'not_found', __( 'Order not found.', 'cafe24' ), 404 );
		}
		return self::guest_safe_dto( self::get_dto( (int) $row['id'] ), null );
	}

	/**
	 * Guest get by idempotency key.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function get_for_guest_by_key( string $key ) {
		$session = Guest_Session::require_current();
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id FROM ' . $wpdb->prefix . 'c24_orders WHERE session_id = %d AND idempotency_key = %s',
				(int) $session['id'],
				$key
			),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return Http::error( 'not_found', __( 'Order not found.', 'cafe24' ), 404 );
		}
		return self::guest_safe_dto( self::get_dto( (int) $row['id'] ), null );
	}

	/**
	 * Staff/admin list.
	 *
	 * @param array<string, mixed> $params Params.
	 * @return array{items:list<array<string,mixed>>,total:int}|\WP_Error
	 */
	public static function list_staff( array $params ) {
		global $wpdb;
		$paging = Pagination::parse( $params['page'] ?? null, $params['per_page'] ?? null );
		if ( is_wp_error( $paging ) ) {
			return $paging;
		}
		$where  = 'WHERE 1=1';
		$values = array();
		if ( ! empty( $params['status'] ) ) {
			$st = Validation::enum( (string) $params['status'], Order_Status::all(), 'status' );
			if ( is_wp_error( $st ) ) {
				return $st;
			}
			$where   .= ' AND status = %s';
			$values[] = $st;
		}
		if ( ! empty( $params['table_id'] ) ) {
			$tid = Validation::positive_int_id( $params['table_id'] );
			if ( is_wp_error( $tid ) ) {
				return $tid;
			}
			$where   .= ' AND table_id = %d';
			$values[] = $tid;
		}
		if ( ! empty( $params['from'] ) ) {
			$from = DateTime::parse_iso8601( $params['from'] );
			if ( is_wp_error( $from ) ) {
				return $from;
			}
			$where   .= ' AND created_at >= %s';
			$values[] = $from->format( 'Y-m-d H:i:s' );
		}
		if ( ! empty( $params['to'] ) ) {
			$to = DateTime::parse_iso8601( $params['to'] );
			if ( is_wp_error( $to ) ) {
				return $to;
			}
			$where   .= ' AND created_at < %s';
			$values[] = $to->format( 'Y-m-d H:i:s' );
		}

		$count_sql = 'SELECT COUNT(*) FROM ' . $wpdb->prefix . "c24_orders {$where}";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) ( empty( $values ) ? $wpdb->get_var( $count_sql ) : $wpdb->get_var( $wpdb->prepare( $count_sql, $values ) ) );
		$list_sql = 'SELECT id FROM ' . $wpdb->prefix . "c24_orders {$where} ORDER BY id DESC LIMIT %d OFFSET %d";
		$values[] = $paging['per_page'];
		$values[] = $paging['offset'];
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( $list_sql, $values ) );
		$items = array();
		if ( is_array( $ids ) ) {
			foreach ( $ids as $oid ) {
				$dto = self::get_dto( (int) $oid );
				if ( ! is_wp_error( $dto ) ) {
					$items[] = $dto;
				}
			}
		}
		return array( 'items' => $items, 'total' => $total );
	}

	/**
	 * Conditional status update.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function update_status( int $order_id, string $status, int $version ) {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'c24_orders WHERE id = %d FOR UPDATE', $order_id ),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'not_found', __( 'Order not found.', 'cafe24' ), 404 );
		}
		if ( (int) $row['version'] !== $version ) {
			$wpdb->query( 'ROLLBACK' );
			$current = self::get_dto( $order_id );
			return Http::error( 'version_conflict', __( 'Order version conflict.', 'cafe24' ), 409, array( 'current' => is_wp_error( $current ) ? null : $current ) );
		}
		if ( 'paid' === $row['payment_status'] && Order_Status::CANCELLED === $status ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'invalid_transition', __( 'Settled order cannot be cancelled.', 'cafe24' ), 409 );
		}
		$ok_t = Order_Status::assert_transition( (string) $row['status'], $status );
		if ( is_wp_error( $ok_t ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $ok_t;
		}
		$now = DateTime::utc_now_mysql();
		$upd = $wpdb->update(
			$wpdb->prefix . 'c24_orders',
			array(
				'status'     => $status,
				'version'    => (int) $row['version'] + 1,
				'updated_at' => $now,
			),
			array(
				'id'      => $order_id,
				'version' => $version,
			),
			array( '%s', '%d', '%s' ),
			array( '%d', '%d' )
		);
		if ( ! $upd ) {
			$wpdb->query( 'ROLLBACK' );
			$current = self::get_dto( $order_id );
			return Http::error( 'version_conflict', __( 'Order version conflict.', 'cafe24' ), 409, array( 'current' => is_wp_error( $current ) ? null : $current ) );
		}
		$ev = Events::append( $order_id, null, Staff_Auth::actor_id(), 'status_changed', (string) $row['status'], $status, null );
		if ( is_wp_error( $ev ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $ev;
		}
		$wpdb->query( 'COMMIT' );
		return self::get_dto( $order_id );
	}

	/**
	 * Settle served unpaid order.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function settle( int $order_id, string $method, int $version ) {
		$method_ok = Validation::enum( $method, array( 'cash', 'card_terminal', 'other' ), 'method' );
		if ( is_wp_error( $method_ok ) ) {
			return $method_ok;
		}
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'c24_orders WHERE id = %d FOR UPDATE', $order_id ),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'not_found', __( 'Order not found.', 'cafe24' ), 404 );
		}
		$existing = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'c24_settlements WHERE order_id = %d', $order_id ),
			ARRAY_A
		);
		if ( is_array( $existing ) ) {
			$wpdb->query( 'COMMIT' );
			$dto = self::get_dto( $order_id );
			return is_wp_error( $dto ) ? $dto : array( 'order' => $dto, 'settlement_replay' => true );
		}
		if ( (int) $row['version'] !== $version ) {
			$wpdb->query( 'ROLLBACK' );
			$current = self::get_dto( $order_id );
			return Http::error( 'version_conflict', __( 'Order version conflict.', 'cafe24' ), 409, array( 'current' => is_wp_error( $current ) ? null : $current ) );
		}
		if ( Order_Status::CANCELLED === $row['status'] || 'unpaid' !== $row['payment_status'] ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'invalid_transition', __( 'Order cannot be settled in current state.', 'cafe24' ), 409 );
		}
		$now = DateTime::utc_now_mysql();
		$ins = $wpdb->insert(
			$wpdb->prefix . 'c24_settlements',
			array(
				'order_id'      => $order_id,
				'amount_toman'  => (int) $row['total_toman'],
				'method'        => $method_ok,
				'actor_user_id' => Staff_Auth::actor_id(),
				'settled_at'    => $now,
			),
			array( '%d', '%d', '%s', '%d', '%s' )
		);
		if ( false === $ins ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'temporarily_unavailable', __( 'Could not settle.', 'cafe24' ), 503 );
		}
		$upd = $wpdb->update(
			$wpdb->prefix . 'c24_orders',
			array(
				'payment_status' => 'paid',
				'version'        => (int) $row['version'] + 1,
				'updated_at'     => $now,
			),
			array(
				'id'      => $order_id,
				'version' => $version,
			),
			array( '%s', '%d', '%s' ),
			array( '%d', '%d' )
		);
		if ( ! $upd ) {
			$wpdb->query( 'ROLLBACK' );
			return Http::error( 'version_conflict', __( 'Order version conflict.', 'cafe24' ), 409 );
		}
		$ev = Events::append( $order_id, null, Staff_Auth::actor_id(), 'settled', 'unpaid', 'paid', array( 'method' => $method_ok, 'amount_toman' => (int) $row['total_toman'] ) );
		if ( is_wp_error( $ev ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $ev;
		}
		$wpdb->query( 'COMMIT' );
		$dto = self::get_dto( $order_id );
		return is_wp_error( $dto ) ? $dto : array( 'order' => $dto, 'settlement_replay' => false );
	}

	/** Explicit account allowlist in addition to the normal staff permission. */
	public static function can_delete(): bool {
		return current_user_can( \Cafe24\Capabilities::VIEW_ORDERS ) && in_array( wp_get_current_user()->user_login, array( 'mohammadnikkar', 'blumy' ), true );
	}

	/** Remove business rows atomically; append-only audit survives deletion. */
	public static function delete_order( int $id, int $version ) {
		$auth = Staff_Auth::authorize( \Cafe24\Capabilities::VIEW_ORDERS );
		if ( is_wp_error( $auth ) ) { return $auth; }
		if ( ! self::can_delete() ) { return Http::error( 'forbidden', 'اجازه حذف سفارش ندارید.', 403 ); }
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		try {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}c24_orders WHERE id=%d FOR UPDATE", $id ), ARRAY_A );
			if ( ! $row ) { $wpdb->query( 'ROLLBACK' ); return Http::error( 'not_found', 'سفارش پیدا نشد.', 404 ); }
			if ( (int) $row['version'] !== $version ) { $wpdb->query( 'ROLLBACK' ); return Http::error( 'version_conflict', 'سفارش تغییر کرده؛ دوباره بررسی کنید.', 409 ); }
			Events::append_or_throw( $id, null, Staff_Auth::actor_id(), 'order_deleted', $row['status'], null, array( 'public_code' => $row['public_code'], 'total_toman' => (int) $row['total_toman'], 'payment_status' => $row['payment_status'] ) );
			foreach ( array( 'c24_settlements', 'c24_order_items' ) as $table ) {
				if ( false === $wpdb->delete( $wpdb->prefix . $table, array( 'order_id' => $id ), array( '%d' ) ) ) { throw new \RuntimeException( 'delete_items' ); }
			}
			if ( 1 !== $wpdb->delete( $wpdb->prefix . 'c24_orders', array( 'id' => $id ), array( '%d' ) ) ) { throw new \RuntimeException( 'delete_order' ); }
			$wpdb->query( 'COMMIT' );
			return array( 'deleted' => true );
		} catch ( \Throwable $e ) { $wpdb->query( 'ROLLBACK' ); return Http::error( 'temporarily_unavailable', 'حذف انجام نشد؛ دوباره تلاش کنید.', 503 ); }
	}

	/** Owner-only replacement; row lock serializes edits against preparation/settlement. */
	public static function edit_from_guest( string $code, array $body ) {
		$session = Guest_Session::authorize_mutation();
		if ( is_wp_error( $session ) ) { return $session; }
		$canonical = self::canonicalize_request( $body );
		if ( is_wp_error( $canonical ) ) { return $canonical; }
		$version = Validation::positive_int_id( $body['version'] ?? null );
		if ( is_wp_error( $version ) ) { return $version; }
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		try {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}c24_orders WHERE public_code=%s AND session_id=%d FOR UPDATE", $code, (int) $session['id'] ), ARRAY_A );
			if ( ! $row ) { $wpdb->query( 'ROLLBACK' ); return Http::error( 'not_found', 'سفارش پیدا نشد.', 404 ); }
			if ( ! in_array( $row['status'], array( 'submitted', 'accepted' ), true ) || 'unpaid' !== $row['payment_status'] ) { $wpdb->query( 'ROLLBACK' ); return Http::error( 'invalid_transition', 'آماده‌سازی شروع شده؛ ویرایش ممکن نیست.', 409 ); }
			if ( (int) $row['version'] !== $version ) { $wpdb->query( 'ROLLBACK' ); return Http::error( 'version_conflict', 'سفارش تغییر کرده؛ دوباره دریافت کنید.', 409 ); }
			$priced = self::authorize_items( $canonical['items'], true );
			if ( is_wp_error( $priced ) ) { $wpdb->query( 'ROLLBACK' ); return $priced; }
			$id = (int) $row['id'];
			if ( false === $wpdb->delete( $wpdb->prefix . 'c24_order_items', array( 'order_id' => $id ), array( '%d' ) ) ) { throw new \RuntimeException( 'replace_items' ); }
			foreach ( $priced['lines'] as $line ) {
				if ( false === $wpdb->insert( $wpdb->prefix . 'c24_order_items', array( 'order_id' => $id, 'product_id' => $line['product_id'], 'name_fa_snapshot' => $line['name_fa'], 'name_en_snapshot' => $line['name_en'], 'unit_price_toman' => $line['unit_price_toman'], 'quantity' => $line['quantity'], 'line_total_toman' => $line['line_total_toman'], 'note' => $line['note'] ) ) ) { throw new \RuntimeException( 'replace_item' ); }
			}
			if ( false === $wpdb->update( $wpdb->prefix . 'c24_orders', array( 'total_toman' => $priced['total'], 'note' => $canonical['note'], 'version' => $version + 1, 'updated_at' => DateTime::utc_now_mysql() ), array( 'id' => $id, 'version' => $version ) ) ) { throw new \RuntimeException( 'edit_order' ); }
			Events::append_or_throw( $id, null, null, 'order_edited', $row['status'], $row['status'], array( 'previous_total_toman' => (int) $row['total_toman'], 'total_toman' => $priced['total'] ) );
			$wpdb->query( 'COMMIT' );
			return self::guest_safe_dto( self::get_dto( $id ), null );
		} catch ( \Throwable $e ) { $wpdb->query( 'ROLLBACK' ); return Http::error( 'temporarily_unavailable', 'ویرایش ذخیره نشد؛ دوباره سفارش را دریافت کنید.', 503 ); }
	}

	/** Opaque public code. */
	public static function generate_public_code(): string {
		return strtoupper( bin2hex( random_bytes( 5 ) ) );
	}
}
