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
		add_filter( 'login_redirect', array( self::class, 'login_redirect' ), 10, 3 );
		add_action( 'admin_init', array( self::class, 'dashboard_redirect' ) );
		add_action( 'edit_user_profile', array( self::class, 'access_fields' ) );
		add_action( 'edit_user_profile_update', array( self::class, 'save_access' ) );
	}

	public static function login_redirect( $redirect, $requested, $user ): string {
		if ( $user instanceof \WP_User && ( in_array( 'waiter', $user->roles, true ) || user_can( $user, 'manage_options' ) ) ) {
			return admin_url( 'admin.php?page=cafe24' );
		}
		return (string) $redirect;
	}

	public static function dashboard_redirect(): void {
		global $pagenow;
		if ( 'index.php' === $pagenow && Capabilities::can_enter() && ! wp_doing_ajax() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=cafe24' ) );
			exit;
		}
	}

	/** Only WordPress administrators can delegate Cafe24 permissions. */
	public static function access_fields( $user ): void {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_users' ) || ! in_array( 'waiter', $user->roles, true ) ) { return; }
		$labels = array(
			'c24_manage_catalog' => 'محصولات و دسته‌بندی‌ها / Catalog',
			'c24_manage_tables' => 'میزها و QR / Tables',
			'c24_view_orders' => 'مشاهده سفارش‌ها / View orders',
			'c24_update_orders' => 'تغییر وضعیت سفارش / Update orders',
			'c24_handle_calls' => 'فراخوان گارسون / Calls',
			'c24_settle_orders' => 'تسویه / Settlement',
			'c24_view_reports' => 'آمار و گزارش‌ها / Reports',
			'c24_moderate_reviews' => 'نظرات / Reviews',
			'c24_manage_settings' => 'تنظیمات کافه / Cafe settings',
		);
		echo '<h2>دسترسی‌های کافه ۲۴ / Cafe24 permissions</h2><p>دسترسی‌های هر گارسون را انتخاب کنید. / Choose this waiter’s permissions.</p>';
		wp_nonce_field( 'cafe24_access_' . $user->ID, 'cafe24_access_nonce' );
		foreach ( $labels as $cap => $label ) {
			echo '<p><label><input type="checkbox" name="cafe24_caps[]" value="' . esc_attr( $cap ) . '" ' . checked( user_can( $user, $cap ), true, false ) . '> ' . esc_html( $label ) . '</label></p>';
		}
	}

	public static function save_access( int $user_id ): void {
		$user = get_userdata( $user_id );
		if ( ! $user || ! in_array( 'waiter', $user->roles, true ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_users' ) || ! current_user_can( 'edit_user', $user_id ) ) { return; }
		$nonce = isset( $_POST['cafe24_access_nonce'] ) && is_string( $_POST['cafe24_access_nonce'] ) ? wp_unslash( $_POST['cafe24_access_nonce'] ) : '';
		if ( ! wp_verify_nonce( $nonce, 'cafe24_access_' . $user_id ) ) { return; }
		$selected = isset( $_POST['cafe24_caps'] ) && is_array( $_POST['cafe24_caps'] ) ? wp_unslash( $_POST['cafe24_caps'] ) : array();
		foreach ( Capabilities::all() as $cap ) {
			$user->add_cap( $cap, in_array( $cap, $selected, true ) );
		}
	}

	/**
	 * Add menu item.
	 */
	public static function register_menu(): void {
		if ( ! Capabilities::can_enter() ) { return; }
		add_menu_page(
			__( 'Cafe 24', 'cafe24' ),
			__( 'Cafe 24', 'cafe24' ),
			'read',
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
		if ( ! Capabilities::can_enter() ) {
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

		$user_id = get_current_user_id();
		$theme   = class_exists( '\\Cafe24\\User_Preferences' ) ? \Cafe24\User_Preferences::get_theme( $user_id ) : 'light';
		$key     = 'cafe24.panelTheme.' . (int) $user_id;
		echo '<div class="wrap" id="cafe24-admin-wrap">';
		echo '<script>(function(){try{var server=' . wp_json_encode( $theme ) . ';var key=' . wp_json_encode( $key ) . ';var p=localStorage.getItem(key);if(p!=="light"&&p!=="dark"){p=server;}document.documentElement.dataset.theme=p||"light";}catch(e){document.documentElement.dataset.theme="light";}})();</script>';
		echo '<div id="cafe24-admin-root"></div>';
		echo '</div>';
	}
}
