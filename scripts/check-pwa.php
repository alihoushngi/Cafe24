<?php
/**
 * PWA route checks (remediation F08).
 */

if ( ! defined( 'ABSPATH' ) ) {
	require '/var/www/html/wp-load.php';
}

use Cafe24\Rest_Pwa;

$failures = 0;
function c24_assert( string $label, bool $ok, string $detail = '' ): void {
	global $failures;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label . ( $detail ? " — {$detail}" : '' ) . PHP_EOL;
	if ( ! $ok ) {
		++$failures;
	}
}

echo "Cafe24 PWA checks\n";

$sw = Rest_Pwa::service_worker( new WP_REST_Request( 'GET' ) );
c24_assert( 'sw status 200', 200 === $sw->get_status() );
$headers = $sw->get_headers();
$ctype   = $headers['Content-Type'] ?? '';
if ( is_array( $ctype ) ) {
	$ctype = (string) ( $ctype[0] ?? '' );
}
c24_assert( 'sw content-type', false !== strpos( (string) $ctype, 'javascript' ) );
c24_assert( 'sw allowed header', isset( $headers['Service-Worker-Allowed'] ) );
$body = $sw->get_data();
c24_assert( 'sw has CACHE_PREFIX', is_string( $body ) && false !== strpos( $body, "CACHE_PREFIX = 'cafe24-'" ) );
c24_assert( 'sw staff url', is_string( $body ) && ( false !== strpos( $body, '/staff/' ) || false !== strpos( $body, '\/staff\/' ) ) );
c24_assert( 'sw no broad cache wipe', is_string( $body ) && false !== strpos( $body, 'startsWith(CACHE_PREFIX)' ) );

$mf = Rest_Pwa::manifest( new WP_REST_Request( 'GET' ) );
c24_assert( 'manifest 200', 200 === $mf->get_status() );
$data = $mf->get_data();
c24_assert( 'manifest start_url absolute-ish', is_array( $data ) && ! empty( $data['start_url'] ) && './' !== $data['start_url'] );
c24_assert( 'manifest scope set', is_array( $data ) && ! empty( $data['scope'] ) );

$scope = Rest_Pwa::scope_path();
c24_assert( 'scope path', is_string( $scope ) && str_ends_with( $scope, '/' ) );

echo $failures === 0 ? "ALL CHECKS PASSED\n" : "FAILURES={$failures}\n";
exit( $failures === 0 ? 0 : 1 );
