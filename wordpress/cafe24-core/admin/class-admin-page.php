<?php
/**
 * Cafe 24 admin page scaffold.
 *
 * @package Cafe24
 */

namespace Cafe24;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers a single top-level admin page for the React admin shell.
 */
final class Admin_Page {
	/**
	 * Hook registration.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'register_menu' ) );
	}

	/**
	 * Add menu item.
	 */
	public static function register_menu(): void {
		add_menu_page(
			__( 'Cafe 24', 'cafe24' ),
			__( 'Cafe 24', 'cafe24' ),
			Capabilities::MANAGE_SETTINGS,
			'cafe24',
			array( self::class, 'render' ),
			'dashicons-coffee',
			58
		);
	}

	/**
	 * Render admin root. CSS/JS are scoped via Assets::enqueue_admin.
	 */
	public static function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'Forbidden', 'cafe24' ) );
		}

		$assets = Assets::admin_assets();
		if ( null === $assets || null === $assets['js'] ) {
			echo '<div class="wrap" id="cafe24-admin-wrap">';
			echo '<h1>' . esc_html__( 'Cafe 24', 'cafe24' ) . '</h1>';
			echo '<p>' . esc_html__( 'Admin assets are missing. From the project root run: npm --prefix frontend run build', 'cafe24' ) . '</p>';
			echo '</div>';
			return;
		}

		echo '<div class="wrap" id="cafe24-admin-wrap">';
		echo '<script>(function(){try{var p=localStorage.getItem("cafe24.theme");if(p!=="light"&&p!=="dark"&&p!=="system"){p="system";}var r=p==="system"?(window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light"):p;document.documentElement.dataset.theme=r;}catch(e){document.documentElement.dataset.theme="light";}})();</script>';
		echo '<div id="cafe24-admin-root"></div>';
		echo '</div>';
	}
}
