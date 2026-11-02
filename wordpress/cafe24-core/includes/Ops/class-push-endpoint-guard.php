<?php
/**
 * SSRF guards for Web Push endpoints.
 *
 * @package Cafe24
 */

namespace Cafe24\Ops;

use Cafe24\Support\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate push endpoints at subscribe and send time.
 */
final class Push_Endpoint_Guard {
	/**
	 * @return true|\WP_Error
	 */
	public static function assert_safe_url( string $endpoint ) {
		$endpoint = trim( $endpoint );
		if ( '' === $endpoint || 0 !== stripos( $endpoint, 'https://' ) ) {
			return Http::error( 'validation_error', __( 'Push endpoint must be HTTPS.', 'cafe24' ), 400, array( 'fields' => array( 'endpoint' ) ) );
		}
		$parts = wp_parse_url( $endpoint );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! is_string( $parts['host'] ) ) {
			return Http::error( 'validation_error', __( 'Invalid push endpoint.', 'cafe24' ), 400, array( 'fields' => array( 'endpoint' ) ) );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return Http::error( 'validation_error', __( 'Endpoint credentials not allowed.', 'cafe24' ), 400 );
		}
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : 443;
		if ( 443 !== $port ) {
			return Http::error( 'validation_error', __( 'Only HTTPS port 443 is allowed for push endpoints.', 'cafe24' ), 400 );
		}
		$host = strtolower( $parts['host'] );
		if ( self::is_blocked_hostname( $host ) ) {
			return Http::error( 'validation_error', __( 'Endpoint host not allowed.', 'cafe24' ), 400 );
		}
		$resolved = self::resolve_public_ips( $host );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		return true;
	}

	/**
	 * Resolve host and reject private/reserved destinations.
	 *
	 * @return list<string>|\WP_Error
	 */
	public static function resolve_public_ips( string $host ) {
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			if ( self::is_public_ip( $host ) ) {
				return array( $host );
			}
			return Http::error( 'validation_error', __( 'Endpoint IP not allowed.', 'cafe24' ), 400 );
		}
		$records = array();
		$a       = @dns_get_record( $host, DNS_A ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$aaaa    = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_array( $a ) ) {
			foreach ( $a as $row ) {
				if ( ! empty( $row['ip'] ) ) {
					$records[] = (string) $row['ip'];
				}
			}
		}
		if ( is_array( $aaaa ) ) {
			foreach ( $aaaa as $row ) {
				if ( ! empty( $row['ipv6'] ) ) {
					$records[] = (string) $row['ipv6'];
				}
			}
		}
		if ( empty( $records ) ) {
			$fallback = gethostbynamel( $host );
			if ( is_array( $fallback ) ) {
				$records = array_map( 'strval', $fallback );
			}
		}
		if ( empty( $records ) ) {
			return Http::error( 'validation_error', __( 'Could not resolve push endpoint host.', 'cafe24' ), 400 );
		}
		foreach ( $records as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return Http::error( 'validation_error', __( 'Endpoint resolves to a private or reserved address.', 'cafe24' ), 400 );
			}
		}
		return array_values( array_unique( $records ) );
	}

	/**
	 * @param string $host Hostname.
	 */
	public static function is_blocked_hostname( string $host ): bool {
		$host = strtolower( rtrim( $host, '.' ) );
		if ( in_array( $host, array( 'localhost', 'localhost.localdomain' ), true ) ) {
			return true;
		}
		if ( str_ends_with( $host, '.local' ) || str_ends_with( $host, '.internal' ) || str_ends_with( $host, '.localhost' ) ) {
			return true;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) && ! self::is_public_ip( $host ) ) {
			return true;
		}
		return false;
	}

	/**
	 * @param string $ip IP address.
	 */
	public static function is_public_ip( string $ip ): bool {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) { return false; }
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$parts = array_map( 'intval', explode( '.', $ip ) );
			return ! ( 0 === $parts[0] || $parts[0] >= 224 || ( 100 === $parts[0] && $parts[1] >= 64 && $parts[1] <= 127 ) || ( 192 === $parts[0] && 0 === $parts[1] ) || ( 198 === $parts[0] && in_array( $parts[1], array( 18, 19 ), true ) ) );
		}
		$packed = inet_pton( $ip );
		// Global unicast only (2000::/3); exclude documentation and transition ranges.
		return false !== $packed && ( ord( $packed[0] ) & 0xe0 ) === 0x20
			&& ! str_starts_with( bin2hex( $packed ), '20010db8' )
			&& ! str_starts_with( bin2hex( $packed ), '20010000' )
			&& ! str_starts_with( bin2hex( $packed ), '2002' );
	}

	/** Validated connection options; DNS cannot change between validation and connect. */
	public static function connection_options( string $endpoint ) {
		$safe = self::assert_safe_url( $endpoint );
		if ( is_wp_error( $safe ) ) { return $safe; }
		if ( ! extension_loaded( 'curl' ) ) { return Http::error( 'configuration_error', 'Push requires PHP cURL.', 503 ); }
		$host = wp_parse_url( $endpoint, PHP_URL_HOST );
		$ips = self::resolve_public_ips( $host );
		if ( is_wp_error( $ips ) ) { return $ips; }
		$ip = $ips[0];
		if ( str_contains( $ip, ':' ) ) { $ip = '[' . $ip . ']'; }
		return array(
			'handler' => \GuzzleHttp\HandlerStack::create( new \GuzzleHttp\Handler\CurlHandler() ),
			'allow_redirects' => false, 'proxy' => '', 'verify' => true,
			'timeout' => 10, 'connect_timeout' => 5,
			'curl' => array( CURLOPT_RESOLVE => array( $host . ':443:' . $ip ), CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS ),
		);
	}
}
