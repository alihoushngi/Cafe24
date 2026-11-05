<?php
/**
 * Local preference ownership checks.
 * Usage: docker compose exec -T wordpress php /scripts/check-task42-prefs.php
 */

require '/var/www/html/wp-load.php';

if ( wp_parse_url( home_url(), PHP_URL_HOST ) !== 'localhost' ) {
	fwrite( STDERR, "Refusing non-local host\n" );
	exit( 1 );
}

function pass( string $msg ): void {
	echo "PASS $msg\n";
}

$a = wp_insert_user(
	array(
		'user_login' => 't42a_' . wp_generate_password( 6, false ),
		'user_pass'  => wp_generate_password( 24, true ),
		'role'       => 'waiter',
	)
);
$b = wp_insert_user(
	array(
		'user_login' => 't42b_' . wp_generate_password( 6, false ),
		'user_pass'  => wp_generate_password( 24, true ),
		'role'       => 'waiter',
	)
);
if ( is_wp_error( $a ) || is_wp_error( $b ) ) {
	fwrite( STDERR, "user create failed\n" );
	exit( 1 );
}

try {
	$default = \Cafe24\User_Preferences::get_theme( $a );
	if ( 'light' !== $default ) {
		throw new RuntimeException( 'default must be light' );
	}
	pass( 'default light' );

	$ok = \Cafe24\User_Preferences::set_theme( $a, 'dark' );
	if ( true !== $ok ) {
		throw new RuntimeException( 'set dark failed' );
	}
	if ( 'dark' !== \Cafe24\User_Preferences::get_theme( $a ) ) {
		throw new RuntimeException( 'a not dark' );
	}
	if ( 'light' !== \Cafe24\User_Preferences::get_theme( $b ) ) {
		throw new RuntimeException( 'b leaked theme' );
	}
	pass( 'per-account isolation' );

	$bad = \Cafe24\User_Preferences::set_theme( $a, 'neon' );
	if ( ! is_wp_error( $bad ) ) {
		throw new RuntimeException( 'invalid theme accepted' );
	}
	if ( 'dark' !== \Cafe24\User_Preferences::get_theme( $a ) ) {
		throw new RuntimeException( 'invalid overwrite' );
	}
	pass( 'invalid rejected' );

	$anon = \Cafe24\User_Preferences::set_theme( 0, 'dark' );
	if ( ! is_wp_error( $anon ) ) {
		throw new RuntimeException( 'anon allowed' );
	}
	pass( 'auth required for set' );

	echo "PASS task42 preferences\n";
} finally {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $a );
	wp_delete_user( $b );
}
