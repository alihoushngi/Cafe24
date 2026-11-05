<?php
/**
 * Capability constants and role sync.
 *
 * @package Cafe24
 */

namespace Cafe24;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Versioned, idempotent role/capability installer.
 */
final class Capabilities {
	public const VERSION = 2;

	public const MANAGE_CATALOG     = 'c24_manage_catalog';
	public const MANAGE_TABLES      = 'c24_manage_tables';
	public const VIEW_ORDERS        = 'c24_view_orders';
	public const UPDATE_ORDERS      = 'c24_update_orders';
	public const HANDLE_CALLS       = 'c24_handle_calls';
	public const SETTLE_ORDERS      = 'c24_settle_orders';
	public const VIEW_REPORTS       = 'c24_view_reports';
	public const MODERATE_REVIEWS   = 'c24_moderate_reviews';
	public const MANAGE_SETTINGS    = 'c24_manage_settings';

	/**
	 * All Cafe24 capabilities.
	 *
	 * @return list<string>
	 */
	public static function all(): array {
		return array(
			self::MANAGE_CATALOG,
			self::MANAGE_TABLES,
			self::VIEW_ORDERS,
			self::UPDATE_ORDERS,
			self::HANDLE_CALLS,
			self::SETTLE_ORDERS,
			self::VIEW_REPORTS,
			self::MODERATE_REVIEWS,
			self::MANAGE_SETTINGS,
		);
	}

	/**
	 * Default Cafe24 capabilities for waiters; per-user denials override these.
	 *
	 * @return list<string>
	 */
	public static function waiter(): array {
		return self::all();
	}

	/** Current user's Cafe24 access; WordPress administration remains separate. */
	public static function current(): array {
		return array_values( array_filter( self::all(), 'current_user_can' ) );
	}

	public static function can_enter(): bool {
		return ! empty( self::current() ) || current_user_can( 'manage_options' ) || in_array( 'waiter', wp_get_current_user()->roles, true );
	}

	/**
	 * Catalog permission unlocks WordPress Media Library upload/select for product images.
	 * Does not grant manage_options or other admin capabilities.
	 *
	 * @param array<string,bool> $allcaps All caps.
	 * @param array<int,string>  $caps    Required caps.
	 * @param array<int,mixed>   $args    Capability check args.
	 * @param \WP_User           $user    User under check.
	 * @return array<string,bool>
	 */
	public static function media_access( array $allcaps, array $caps, array $args, $user ): array {
		unset( $caps, $args, $user );
		if ( ! empty( $allcaps[ self::MANAGE_CATALOG ] ) ) {
			$allcaps['upload_files'] = true;
		}
		return $allcaps;
	}

	/**
	 * Let catalog staff browse existing image attachments (not only their own uploads).
	 *
	 * @param array<string,mixed> $query Attachment query args.
	 * @return array<string,mixed>
	 */
	public static function media_library_query( array $query ): array {
		if ( current_user_can( self::MANAGE_CATALOG ) ) {
			unset( $query['author'] );
		}
		return $query;
	}

	/**
	 * Ensure roles match the current capability version.
	 */
	public static function maybe_install(): void {
		$installed = (int) get_option( 'cafe24_roles_version', 0 );
		if ( $installed >= self::VERSION ) {
			return;
		}
		self::install();
	}

	/**
	 * Install/update roles. Idempotent and non-destructive to unrelated caps.
	 */
	public static function install(): void {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all() as $cap ) {
				$admin->add_cap( $cap );
			}
		}

		$waiter = get_role( 'waiter' );
		if ( ! $waiter ) {
			add_role(
				'waiter',
				__( 'Waiter', 'cafe24' ),
				array(
					'read' => true,
				)
			);
			$waiter = get_role( 'waiter' );
		}

		if ( $waiter ) {
			if ( ! $waiter->has_cap( 'read' ) ) {
				$waiter->add_cap( 'read' );
			}
			foreach ( self::waiter() as $cap ) {
				$waiter->add_cap( $cap );
			}
		}

		update_option( 'cafe24_roles_version', self::VERSION, true );
	}
}
