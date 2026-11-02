<?php
/** Plugin Name: Cafe24 First Install Setup
 * Only shipped in the fresh-site archive. Uses native administrator authentication.
 */
if (!defined('ABSPATH')) exit;
add_action('admin_notices', static function (): void {
    if (get_option('cafe24_setup_complete') || !current_user_can('manage_options')) return;
    echo '<div class="notice notice-info"><h2>کافه ۲۴ / Cafe24</h2><p>قالب، افزونه و صفحه‌های منو و گارسون با یک کلیک آماده می‌شوند. اطلاعات نمونه اضافه نمی‌شود.</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="cafe24_first_install">';
    wp_nonce_field('cafe24_first_install');
    submit_button('راه‌اندازی کافه ۲۴ / Set up Cafe24', 'primary', 'submit', false);
    echo '</form><p>پس از نصب، installer.php و cafe24-site.zip را از هاست حذف کنید.</p></div>';
});
add_action('admin_post_cafe24_first_install', static function (): void {
    if (!current_user_can('manage_options')) wp_die('Forbidden', '', ['response' => 403]);
    check_admin_referer('cafe24_first_install');
    if (get_option('cafe24_setup_complete')) { wp_safe_redirect(admin_url('admin.php?page=cafe24')); exit; }
    if (!defined('CAFE24_TABLE_TOKEN_KEY')) wp_die('Missing cafe24-secrets.php. Restore the include in wp-config.php.');
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $result = activate_plugin('cafe24-core/cafe24-core.php');
    if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()));
    $migration = \Cafe24\Migrator::maybe_migrate();
    if (is_wp_error($migration)) wp_die(esc_html($migration->get_error_message()));
    switch_theme('cafe24-theme');
    $ids = [];
    foreach (['menu' => 'منوی کافه ۲۴', 'staff' => 'پنل گارسون'] as $slug => $title) {
        $page = get_page_by_path($slug);
        $id = $page ? $page->ID : wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $title], true);
        if (is_wp_error($id)) wp_die(esc_html($id->get_error_message()));
        update_post_meta($id, '_wp_page_template', "templates/{$slug}.php"); $ids[$slug] = $id;
    }
    update_option('show_on_front', 'page'); update_option('page_on_front', $ids['menu']);
    update_option('timezone_string', 'Asia/Tehran'); update_option('WPLANG', 'fa_IR');
    update_option('blog_public', '1'); update_option('default_comment_status', 'closed');
    global $wp_rewrite;
    $wp_rewrite->set_permalink_structure('/%postname%/'); flush_rewrite_rules(true);
    if (!got_mod_rewrite() || !is_writable(ABSPATH . '.htaccess')) { $wp_rewrite->set_permalink_structure(''); flush_rewrite_rules(false); }
    update_option('cafe24_setup_complete', true, false);
    wp_safe_redirect(admin_url('admin.php?page=cafe24')); exit;
});
