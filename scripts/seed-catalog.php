<?php
/**
 * Opt-in demo catalog seed.
 *
 * Usage:
 *   docker compose exec -T wordpress php /scripts/seed-catalog.php
 *   docker compose exec -T wordpress php /scripts/seed-catalog.php --cleanup
 */

if ( ! defined( 'ABSPATH' ) ) {
	require '/var/www/html/wp-load.php';
}

use Cafe24\Catalog\Seed;

$cleanup = in_array( '--cleanup', $argv ?? array(), true );

if ( $cleanup ) {
	$result = Seed::cleanup();
	echo 'CLEANUP deleted_products=' . (int) $result['deleted_products'] . ' deleted_categories=' . (int) $result['deleted_categories'] . PHP_EOL;
	exit( 0 );
}

$result = Seed::run();
echo 'SEED skipped=' . ( $result['skipped'] ? 'yes' : 'no' )
	. ' created_categories=' . (int) $result['created_categories']
	. ' created_products=' . (int) $result['created_products'] . PHP_EOL;
exit( 0 );
