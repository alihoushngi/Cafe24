#!/usr/bin/env python3
"""Disposable, real ZIP upgrade + DB/uploads/key restore; never touches development volumes."""
from pathlib import Path
import hashlib, json, subprocess, urllib.request
ROOT=Path(__file__).resolve().parent.parent
DC=['docker','compose','-p','cafe24-release-qa','-f',str(ROOT/'scripts/installer/qa-compose.yml')]
def run(*args):
    res=subprocess.run(DC+list(args),check=True,capture_output=True,text=True)
    return res.stdout.strip()
def php(code): return run('exec','-T','web','php','-r',code)
def wp(*args): return run('exec','-T','web','php','/tmp/wp-cli.phar','--allow-root','--path=/var/www/html/upgrade',*args)
run('cp',str(ROOT/'scripts/wp-cli.phar'),'web:/tmp/wp-cli.phar')
run('cp',str(ROOT/'dist/vendor/wordpress-7.1.4.zip'),'web:/tmp/wordpress-official.zip')
run('exec','-T','web','sh','-c','test ! -e /var/www/html/upgrade && mkdir /var/www/html/upgrade')
php('$z=new ZipArchive();if($z->open("/tmp/wordpress-official.zip")!==true || !$z->extractTo("/tmp/c24-upgrade-core"))throw new Exception("Core extraction failed");$z->close();')
run('exec','-T','web','sh','-c','cp -a /tmp/c24-upgrade-core/wordpress/. /var/www/html/upgrade/ && cp /var/www/html/cafe24-secrets.php /var/www/html/upgrade/cafe24-secrets.php')
for file in ['cafe24-core.zip','cafe24-theme.zip']:
    baseline=Path('/tmp/cafe24-baseline')/file
    if not baseline.is_file(): raise SystemExit('Baseline ZIP missing; preserve prior release in /tmp/cafe24-baseline first.')
    run('cp',str(baseline),'web:/tmp/baseline-'+file)
php('foreach(["core"=>"plugins","theme"=>"themes"] as $kind=>$dir){$z=new ZipArchive();$z->open("/tmp/baseline-cafe24-".$kind.".zip");$z->extractTo("/var/www/html/upgrade/wp-content/".$dir);$z->close();}')
wp('config','create','--dbname=cafeqa','--dbuser=cafeqa','--dbpass=local-qa-only','--dbhost=db:3306','--dbprefix=oldqa_')
include = json.dumps("<?php\nrequire_once __DIR__ . '/cafe24-secrets.php';")
php('$p="/var/www/html/upgrade/wp-config.php";$s=file_get_contents($p);file_put_contents($p,str_replace("<?php",'+include+',$s));')
creds=json.loads((ROOT/'dist/qa-credentials.json').read_text())
wp('core','install','--url=http://localhost:8081/upgrade','--title=Upgrade QA','--admin_user=upgradeqa','--admin_password='+creds['password'],'--admin_email=upgrade@example.test','--skip-email')
wp('plugin','activate','cafe24-core');wp('theme','activate','cafe24-theme')
fixture=r'''
require '/var/www/html/upgrade/wp-load.php';
use Cafe24\Catalog\Categories;use Cafe24\Catalog\Products;use Cafe24\Tables\Tables;use Cafe24\Security\Guest_Session;use Cafe24\Security\Origin;use Cafe24\Orders\Orders;
wp_set_current_user(1);$_SERVER['HTTP_ORIGIN']=Origin::site_origin();$_SERVER['REMOTE_ADDR']='192.0.2.211';
$t=Tables::create(['label'=>'Upgrade retained table','active'=>true]);$c=Categories::create(['name_fa'=>'Upgrade retained category','active'=>true]);
$p=Products::create(['name_fa'=>'Upgrade retained product','name_en'=>'Upgrade retained product','price_toman'=>24000,'available'=>true,'categories'=>[$c['id']],'primary_category_id'=>$c['id'],'status'=>'publish']);
$s=Guest_Session::create_for_table($t['id']);Guest_Session::set_cookie($s['secret'],time()+3600);$_SERVER['HTTP_X_CAFE24_CSRF']=$s['csrf_token'];
$o=Orders::create_from_guest(['items'=>[['product_id'=>$p['id'],'quantity'=>2,'expected_unit_price_toman'=>24000]]],'upgrade-fixture-'.wp_generate_uuid4());
if(is_wp_error($o))throw new Exception($o->get_error_code());
file_put_contents('/tmp/c24-upgrade-ids.json',json_encode(['table'=>$t['id'],'product'=>$p['id'],'category'=>$c['id'],'order'=>$o['order']['id']]));
file_put_contents(ABSPATH.'wp-content/uploads/c24-restore-fixture.txt','uploads-survive-restore');
'''
php(fixture)
snapshot=r'''
require '/var/www/html/upgrade/wp-load.php';$ids=json_decode(file_get_contents('/tmp/c24-upgrade-ids.json'),true);
$o=\Cafe24\Orders\Orders::get_dto($ids['order']);$p=\Cafe24\Catalog\Products::get_admin($ids['product']);$t=\Cafe24\Tables\Tables::qr_payload($ids['table']);
if(is_wp_error($o)||is_wp_error($p)||is_wp_error($t))throw new Exception('Fixture missing');
echo json_encode(['order'=>$o,'product'=>$p,'qr_hash'=>hash('sha256',$t['url']),'upload'=>file_get_contents(ABSPATH.'wp-content/uploads/c24-restore-fixture.txt')]);
'''
before=json.loads(php(snapshot)); assert before['order']['total_toman']==48000
assert wp('option','get','cafe24_schema_version')=='1', 'Baseline schema should be v1'
# Database backup includes only this disposable project's database.
backup=ROOT/'dist/qa-database-backup.sql'
with backup.open('wb') as out:
    subprocess.run(DC+['exec','-T','db','mariadb-dump','--single-transaction','-uroot','-plocal-qa-root','cafeqa'],check=True,stdout=out,stderr=subprocess.PIPE)
backup.chmod(0o600)
run('exec','-T','web','sh','-c','cp -a /var/www/html/upgrade/wp-content/uploads /tmp/c24-uploads-backup && cp /var/www/html/upgrade/cafe24-secrets.php /tmp/c24-key-backup.php')
def assert_http():
    # Restore ownership too: a root-owned 0600 secret passes CLI but breaks Apache.
    run('exec','-T','web','chown','-R','www-data:www-data','/var/www/html/upgrade')
    with urllib.request.urlopen('http://localhost:8081/upgrade/?rest_route=/cafe24/v1/health',timeout=30) as response:
        assert response.status==200 and json.load(response)['data']['status']=='ok'
def upgrade():
    for kind,directory in [('core','plugins'),('theme','themes')]:
        file='cafe24-'+kind+'.zip';run('cp',str(ROOT/'dist'/file),'web:/tmp/release-'+file)
        php('$z=new ZipArchive();$z->open("/tmp/release-'+file+'");$z->extractTo("/var/www/html/upgrade/wp-content/'+directory+'");$z->close();')
    # wp-load performs pending non-destructive migration.
    assert wp('option','get','cafe24_schema_version')=='2'
upgrade();assert_http();after=json.loads(php(snapshot));assert after==before,'Product/order/QR/uploads must survive ZIP upgrade'
print('PASS ZIP upgrade: schema 1 to 2, non-wp_ prefix, order/items/price/category/QR/upload retained')
php('require "/var/www/html/upgrade/wp-load.php";$i=json_decode(file_get_contents("/tmp/c24-upgrade-ids.json"),true);global $wpdb;$wpdb->update($wpdb->prefix."c24_orders",["total_toman"=>1],["id"=>$i["order"]]);file_put_contents(ABSPATH."wp-content/uploads/c24-restore-fixture.txt","changed");')
assert json.loads(php(snapshot))!=before
# Restore matching old plugin/theme + database + uploads + original key.
for kind,directory in [('core','plugins'),('theme','themes')]:
    php('$z=new ZipArchive();$z->open("/tmp/baseline-cafe24-'+kind+'.zip");$z->extractTo("/var/www/html/upgrade/wp-content/'+directory+'");$z->close();')
with backup.open('rb') as source:
    subprocess.run(DC+['exec','-T','db','mariadb','-uroot','-plocal-qa-root','cafeqa'],check=True,stdin=source,stdout=subprocess.PIPE,stderr=subprocess.PIPE)
run('exec','-T','web','sh','-c','cp -a /tmp/c24-uploads-backup/. /var/www/html/upgrade/wp-content/uploads/ && cp /tmp/c24-key-backup.php /var/www/html/upgrade/cafe24-secrets.php')
assert_http();restored=json.loads(php(snapshot));assert restored==before,'Restore must recover complete fixture'
assert wp('option','get','cafe24_schema_version')=='1'
print('PASS actual restore: database, uploaded file and QR key recover exact original snapshot')
upgrade();assert_http();assert json.loads(php(snapshot))==before
print('PASS re-upgrade after restore; no development-site volumes touched')
