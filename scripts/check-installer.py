#!/usr/bin/env python3
"""HTTP installation test against the explicitly disposable cafe24-release-qa fixture."""
from pathlib import Path
import http.cookiejar, json, re, secrets, subprocess, urllib.parse, urllib.request, sys
ROOT = Path(__file__).resolve().parent.parent
DC = ['docker','compose','-p','cafe24-release-qa','-f',str(ROOT/'scripts/installer/qa-compose.yml')]
def command(*args): return subprocess.run(DC + list(args), cwd=ROOT, check=True, capture_output=True, text=True).stdout
command('up','-d')
subdir = sys.argv[1] if len(sys.argv) > 1 else ''
assert re.fullmatch(r'[a-z0-9-]{0,20}', subdir), 'Safe disposable subdirectory'
target = '/var/www/html/' + (subdir + '/' if subdir else '')
command('exec','-T','web','mkdir','-p',target)
command('exec','-T','web','test','!','-f',target+'wp-load.php')
command('exec','-T','web','chown','www-data:www-data',target)
for file in ['installer.php','cafe24-site.zip']: command('cp',str(ROOT/'dist'/file),'web:'+target+file)
command('exec','-T','web','chown','www-data:www-data',target+'installer.php',target+'cafe24-site.zip')
jar = http.cookiejar.CookieJar(); client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
base='http://localhost:8081/' + (subdir+'/' if subdir else '')
def get(path):
    with client.open(base+path, timeout=60) as r: return r.read().decode(), r.geturl()
def post(path, data):
    req=urllib.request.Request(base+path, data=urllib.parse.urlencode(data).encode())
    with client.open(req, timeout=90) as r: return r.read().decode(), r.geturl()
html,_=get('installer.php'); csrf=re.search(r'name="csrf" value="([^"]+)"',html).group(1)
html,url=post('installer.php', {'csrf':csrf,'key':(ROOT/'dist/INSTALLATION-KEY.txt').read_text().strip()})
assert 'setup-config.php' in url and 'Fatal error' not in html, 'Archive extraction/native wizard redirect'
html,url=post('wp-admin/setup-config.php?step=2', {'dbname':'cafeqa','uname':'cafeqa','pwd':'local-qa-only','dbhost':'db:3306','prefix':(subdir.replace('-','_')+'qa_' if subdir else 'cafeqa_'),'submit':'Submit'})
assert 'install.php' in html, 'Native DB configuration must succeed'
password=secrets.token_urlsafe(24)
html,url=post('wp-admin/install.php?step=2', {'weblog_title':'Cafe24 QA','user_name':'c24qa','admin_password':password,'admin_password2':password,'pw_weak':'1','admin_email':'qa@example.test','blog_public':'0','Submit':'Install WordPress'})
assert 'success' in html.lower() or 'installed' in html.lower(), 'Native installation must succeed'
get('wp-login.php')
html,url=post('wp-login.php',{'log':'c24qa','pwd':password,'wp-submit':'Log In','redirect_to':base+'wp-admin/','testcookie':'1'})
assert 'cafe24_first_install' in html, 'Authenticated setup notice'
nonce=re.search(r'name="_wpnonce" value="([^"]+)"',html).group(1)
html,url=post('wp-admin/admin-post.php',{'action':'cafe24_first_install','_wpnonce':nonce})
assert 'page=cafe24' in url and 'cafe24-admin-root' in html, 'Cafe24 setup/activation must succeed'
html,_=get('');assert 'cafe24-root' in html, 'Front page'
health,_=get('wp-json/cafe24/v1/health'); assert json.loads(health)['data']['status']=='ok', health
sw,_=get('wp-json/cafe24/v1/pwa/sw.js');assert sw.startswith('/* Cafe24'), 'Actual SW must be JavaScript, not a JSON string'
manifest,_=get('wp-json/cafe24/v1/pwa/manifest.webmanifest')
for icon in json.loads(manifest)['icons']:
    with client.open(icon['src']) as response: assert response.read().startswith(b'\x89PNG'), 'PNG icon'
try: get('installer.php'); raise AssertionError('Installer must lock after extraction')
except urllib.error.HTTPError as e: assert e.code==409
# Private local credentials for visual QA; never tracked, never printed.
(ROOT/'dist/qa-credentials.json').write_text(json.dumps({'url':base,'username':'c24qa','password':password}))
(ROOT/'dist/qa-credentials.json').chmod(0o600)
print('PASS official bundle HTTP extract, native DB/admin install, authenticated setup, non-wp_ prefix, menu, health, raw SW, PNG icons, installer lock')
