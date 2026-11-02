<?php
/**
 * Opt-in demo tables seed.
 *
 * Usage:
 *   docker compose exec -T wordpress php /scripts/seed-tables.php
 *   docker compose exec -T wordpress php /scripts/seed-tables.php --cleanup
 */

if ( ! defined( 'ABSPATH' ) ) {
	require '/var/www/html/wp-load.php';
}

use Cafe24\Tables\Seed_Tables;

$cleanup = in_array( '--cleanup', $argv ?? array(), true );
if ( $cleanup ) {
	$r = Seed_Tables::cleanup();
	echo 'CLEANUP archived=' . (int) $r['archived'] . PHP_EOL;
	exit( 0 );
}

$r = Seed_Tables::run();
if ( ! empty( $r['error'] ) ) {
	echo 'SEED error=' . $r['error'] . ' created=' . (int) $r['created'] . PHP_EOL;
	exit( 1 );
}
echo 'SEED skipped=' . ( ! empty( $r['skipped'] ) ? 'yes' : 'no' ) . ' created=' . (int) $r['created'] . PHP_EOL;
exit( 0 );
