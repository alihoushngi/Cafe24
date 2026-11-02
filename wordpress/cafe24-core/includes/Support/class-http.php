<?php
/**
 * HTTP / REST response helpers.
 *
 * @package Cafe24
 */

namespace Cafe24\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Safe WP_Error and private response helpers.
 */
final class Http {
	/**
	 * Build a WP_Error with status and optional fields.
	 *
	 * @param string               $code    Error code.
	 * @param string               $message Safe message.
	 * @param int                  $status  HTTP status.
	 * @param array<string, mixed> $extra   Extra data (fields, retry_after, ...).
	 */
	public static function error( string $code, string $message, int $status, array $extra = array() ): \WP_Error {
		$data = array_merge( array( 'status' => $status ), $extra );
		return new \WP_Error( $code, $message, $data );
	}

	/**
	 * Mark response private/no-store.
	 *
	 * @param \WP_REST_Response $response Response.
	 */
	public static function private_no_store( \WP_REST_Response $response ): \WP_REST_Response {
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Successful envelope.
	 *
	 * @param mixed                     $data Data payload.
	 * @param int                       $status Status.
	 * @param array<string, mixed>|null $meta Optional meta.
	 */
	public static function success( $data, int $status = 200, ?array $meta = null ): \WP_REST_Response {
		$body = array( 'data' => $data );
		if ( null !== $meta ) {
			$body['meta'] = $meta;
		}
		$response = new \WP_REST_Response( $body, $status );
		return self::private_no_store( $response );
	}
}
