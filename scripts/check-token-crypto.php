<?php
/** Standalone: php scripts/check-token-crypto.php (also run with sodium functions disabled). */
define( 'ABSPATH', __DIR__ );
class WP_Error {
	public function __construct( public string $code, public string $message, public array $data ) {}
}
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function __( string $message, string $domain ): string { return $message; }
$plugin = is_dir( __DIR__ . '/../wordpress' ) ? __DIR__ . '/../wordpress/cafe24-core' : '/var/www/html/wp-content/plugins/cafe24-core';
require $plugin . '/includes/Support/class-http.php';
require $plugin . '/includes/Security/class-table-token-crypto.php';
use Cafe24\Security\Table_Token_Crypto as Crypto;
function check( bool $ok, string $label ): void {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
}
putenv( 'CAFE24_TABLE_TOKEN_KEY' );
check( ! Crypto::is_ready(), 'missing key fails closed' );
putenv( 'CAFE24_TABLE_TOKEN_KEY=invalid' );
check( is_wp_error( Crypto::encrypt( 'test' ) ), 'invalid key rejected' );
$key = random_bytes( 32 );
putenv( 'CAFE24_TABLE_TOKEN_KEY=' . base64_encode( $key ) );
check( Crypto::is_ready(), 'OpenSSL readiness without sodium dependency' );
$token = Crypto::generate_token();
$enc = Crypto::encrypt( $token );
check( is_array( $enc ) && str_starts_with( $enc['ciphertext'], 'gcm:' ), 'new format' );
check( Crypto::decrypt( $enc['ciphertext'], $enc['key_version'] ) === $token, 'round trip' );
check( Crypto::encrypt( $token )['ciphertext'] !== $enc['ciphertext'], 'unique nonce' );
$raw = base64_decode( substr( $enc['ciphertext'], 4 ), true );
foreach ( [ 0, 12, 28 ] as $position ) {
	$bad = $raw;
	$bad[$position] = chr( ord( $bad[$position] ) ^ 1 );
	check( is_wp_error( Crypto::decrypt( 'gcm:' . base64_encode( $bad ) ) ), 'nonce/tag/cipher tamper rejected' );
}
foreach ( [ 'gcm:!', 'gcm:' . base64_encode( substr( $raw, 0, 27 ) ), 'gcm:' . base64_encode( substr( $raw, 0, 28 ) ) ] as $bad ) {
	check( is_wp_error( Crypto::decrypt( $bad ) ), 'truncated/invalid payload rejected' );
}
check( is_wp_error( Crypto::decrypt( $enc['ciphertext'], 99 ) ), 'unsupported key version' );
putenv( 'CAFE24_TABLE_TOKEN_KEY=' . base64_encode( random_bytes( 32 ) ) );
check( is_wp_error( Crypto::decrypt( $enc['ciphertext'] ) ), 'wrong key rejected' );
putenv( 'CAFE24_TABLE_TOKEN_KEY=' . base64_encode( $key ) );
if ( function_exists( 'sodium_crypto_secretbox' ) ) {
	$nonce = random_bytes( 24 );
	$legacy = base64_encode( $nonce . sodium_crypto_secretbox( $token, $nonce, $key ) );
	check( Crypto::decrypt( $legacy, 1 ) === $token, 'legacy QR preserved' );
} else {
	$legacy = Crypto::decrypt( base64_encode( str_repeat( 'x', 80 ) ), 1 );
	check( is_wp_error( $legacy ) && 'configuration_error' === $legacy->code, 'legacy missing sodium gives actionable error' );
}
echo "PASS: token crypto, tamper, invalid keys, legacy handling; sodium=" . ( function_exists( 'sodium_crypto_secretbox' ) ? 'available' : 'unavailable' ) . "\n";
