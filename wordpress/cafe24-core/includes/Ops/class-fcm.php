<?php
/** Native FCM HTTP v1 transport; private credentials never enter public config. @package Cafe24 */
namespace Cafe24\Ops;
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class FCM {
	public static function ready(): bool {
		return defined( 'CAFE24_FCM_CREDENTIALS' ) && is_string( CAFE24_FCM_CREDENTIALS ) && is_readable( CAFE24_FCM_CREDENTIALS ) && function_exists( 'openssl_sign' );
	}
	public static function valid_token( $token ): bool {
		return is_string( $token ) && 1 === preg_match( '/^[A-Za-z0-9_:.-]{32,4096}$/D', $token );
	}
	public static function message( string $token, array $payload ): array {
		return array( 'message' => array(
			'token' => $token,
			'notification' => array( 'title' => $payload['title'], 'body' => $payload['body'] ),
			'data' => array( 'tag' => $payload['tag'], 'url' => $payload['url'] ),
			'android' => array( 'priority' => 'HIGH', 'ttl' => '120s', 'notification' => array(
				'channel_id' => 'cafe24_orders_v2', 'sound' => 'default', 'tag' => $payload['tag'],
				'icon' => 'notification', 'visibility' => 'PRIVATE',
			) ),
		) );
	}
	public static function send( string $token, array $payload ): array {
		if ( ! self::ready() || ! self::valid_token( $token ) ) { return array( 'ok' => false, 'error' => 'fcm_not_configured' ); }
		try {
			$key = json_decode( file_get_contents( CAFE24_FCM_CREDENTIALS ), true, 512, JSON_THROW_ON_ERROR );
			if ( ! preg_match( '/^[a-z][a-z0-9-]{4,62}$/D', $key['project_id'] ?? '' ) || empty( $key['private_key'] ) || empty( $key['client_email'] ) ) { throw new \RuntimeException(); }
			$cache = 'c24_fcm_oauth_' . substr( hash( 'sha256', $key['private_key'] ), 0, 16 );
			$access = get_transient( $cache );
			if ( ! is_string( $access ) || '' === $access ) {
				$b64 = static fn( $s ) => rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' );
				$now = time();
				$jwt = $b64( '{"alg":"RS256","typ":"JWT"}' ) . '.' . $b64( wp_json_encode( array(
					'iss' => $key['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
					'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
				) ) );
				if ( ! openssl_sign( $jwt, $sig, $key['private_key'], OPENSSL_ALGO_SHA256 ) ) { throw new \RuntimeException(); }
				$response = wp_remote_post( 'https://oauth2.googleapis.com/token', array( 'timeout' => 10, 'redirection' => 0, 'body' => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt . '.' . $b64( $sig ),
				) ) );
				if ( is_wp_error( $response ) ) { return array( 'ok' => false, 'retry' => true, 'error' => 'fcm_oauth_network' ); }
				$oauth = json_decode( wp_remote_retrieve_body( $response ), true );
				$access = $oauth['access_token'] ?? '';
				if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! is_string( $access ) || '' === $access ) {
					return array( 'ok' => false, 'retry' => true, 'error' => 'fcm_oauth_failed' );
				}
				set_transient( $cache, $access, max( 60, min( 3300, (int) ( $oauth['expires_in'] ?? 3600 ) - 60 ) ) );
			}
			$response = wp_remote_post( 'https://fcm.googleapis.com/v1/projects/' . $key['project_id'] . '/messages:send', array(
				'timeout' => 10, 'redirection' => 0,
				'headers' => array( 'Authorization' => 'Bearer ' . $access, 'Content-Type' => 'application/json' ),
				'body' => wp_json_encode( self::message( $token, $payload ) ),
			) );
			if ( is_wp_error( $response ) ) { return array( 'ok' => false, 'retry' => true, 'error' => 'fcm_network' ); }
			$status = wp_remote_retrieve_response_code( $response );
			if ( 401 === $status ) { delete_transient( $cache ); }
			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			$codes = array_column( $body['error']['details'] ?? array(), 'errorCode' );
			return array( 'ok' => 200 === $status, 'gone' => in_array( 'UNREGISTERED', $codes, true ),
				'retry' => $status >= 500 || in_array( $status, array( 401, 429 ), true ), 'error' => 'fcm_http_' . $status );
		} catch ( \Throwable $e ) {
			return array( 'ok' => false, 'error' => 'fcm_credentials_invalid' );
		}
	}
}
