<?php
/**
 * Uninstall intentionally does not delete Cafe24 operational data.
 * Permanent purge requires a separate, confirmed admin action (future).
 *
 * @package Cafe24
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// No-op by design: preserving orders, settlements, tables, and settings.
