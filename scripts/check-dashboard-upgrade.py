#!/usr/bin/env python3
"""Upgrade existing disposable OpenSSL QA fixture with actual update ZIPs, retain business data."""
from pathlib import Path
import json, subprocess
ROOT = Path(__file__).resolve().parent.parent
DC = ['docker', 'compose', '-p', 'cafe24-release-qa', '-f', str(ROOT / 'scripts/installer/qa-compose.yml')]
def run(*args):
    return subprocess.run(DC + list(args), check=True, capture_output=True, text=True).stdout.strip()
def php(code):
    return run('exec', '-T', 'web', 'php', '-r', code)
bootstrap = 'require "/var/www/html/openssl-27/wp-load.php";'
assert php(bootstrap + 'echo CAFE24_CORE_VERSION;') == '1.0.0', 'Requires prior 1.0.0 disposable openssl-27 install'
# Create existing waiter before upgrade, with one intentional denial.
waiter = int(php(bootstrap + '$id=wp_insert_user(["user_login"=>"upgrade29_".wp_generate_password(8,false),"user_pass"=>wp_generate_password(32),"role"=>"waiter"]);if(is_wp_error($id))exit(1);(new WP_User($id))->add_cap("c24_view_reports",false);echo $id;'))
snapshot = bootstrap + '''
global $wpdb;
$r=[];
foreach(["tables","sessions","orders","order_items","calls","reviews","settlements"] as $name){
 $table=$wpdb->prefix."c24_".$name;
 $r[$name]=hash("sha256",wp_json_encode($wpdb->get_results("SELECT * FROM {$table} ORDER BY id",ARRAY_A)));
}
$r["posts"]=hash("sha256",wp_json_encode($wpdb->get_results("SELECT * FROM {$wpdb->posts} ORDER BY ID",ARRAY_A)));
$r["users"]=hash("sha256",wp_json_encode($wpdb->get_results("SELECT ID,user_login,user_pass,user_email FROM {$wpdb->users} ORDER BY ID",ARRAY_A)));
$r["settings"]=hash("sha256",wp_json_encode(\\Cafe24\\Settings::all()));
$r["config"]=hash_file("sha256",ABSPATH."wp-config.php");
$r["secrets"]=is_file(ABSPATH."cafe24-secrets.php")?hash_file("sha256",ABSPATH."cafe24-secrets.php"):"none";
echo wp_json_encode($r);
'''
before = json.loads(php(snapshot))
for kind, directory in [('core', 'plugins'), ('theme', 'themes')]:
    filename = 'cafe24-' + kind + '.zip'
    run('cp', str(ROOT / 'dist' / filename), 'web:/tmp/update29-' + filename)
    php('$z=new ZipArchive();if($z->open("/tmp/update29-' + filename + '")!==true)exit(1);if(!$z->extractTo("/var/www/html/openssl-27/wp-content/' + directory + '"))exit(1);$z->close();')
assert php(bootstrap + 'echo CAFE24_CORE_VERSION;') == '1.1.0'
assert json.loads(php(snapshot)) == before, 'Business data, users, settings, QR ciphertext and configuration must survive'
assert php(bootstrap + '$u=new WP_User(' + str(waiter) + ');echo (user_can($u,"c24_manage_catalog")&&!user_can($u,"c24_view_reports")&&!user_can($u,"manage_options"))?"yes":"no";') == 'yes'
print('PASS actual ZIP update 1.0.0 to 1.1.0: existing waiter upgraded; explicit denial retained; no WordPress administrator access')
print('PASS exact business-table, post, account, settings, configuration and secret-file snapshot retained')
