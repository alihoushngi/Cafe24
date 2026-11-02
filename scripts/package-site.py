#!/usr/bin/env python3
"""Build an empty-install WordPress bundle. Never copy a local DB/config/uploads."""
from pathlib import Path
import base64, hashlib, json, secrets, subprocess, zipfile
ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'dist'
VERSION = '7.1.4'
source = OUT / 'vendor' / f'wordpress-{VERSION}.zip'
checks = OUT / 'vendor' / f'wordpress-{VERSION}-checksums.json'
if not source.is_file() or not checks.is_file():
    raise SystemExit(f'Download official WordPress {VERSION} and its api.wordpress.org checksums to dist/vendor first. See docs/RELEASE.md.')
subprocess.run(['sh', str(ROOT/'scripts/package-zips.sh')], cwd=ROOT, check=True)
with zipfile.ZipFile(source) as wp:
    expected = json.loads(checks.read_text())['checksums']
    for name, digest in expected.items():
        actual = hashlib.md5(wp.read('wordpress/' + name)).hexdigest()
        if actual != digest:
            raise SystemExit('Official WordPress checksum mismatch: ' + name)
    with zipfile.ZipFile(OUT/'cafe24-site.zip', 'w', zipfile.ZIP_DEFLATED, compresslevel=6) as site:
        for info in wp.infolist():
            name = info.filename.removeprefix('wordpress/')
            if not name or info.is_dir(): continue
            if name.startswith(('wp-content/plugins/', 'wp-content/themes/')): continue
            site.writestr(name, wp.read(info))
        for filename, prefix in [('cafe24-theme.zip', 'wp-content/themes/'), ('cafe24-core.zip', 'wp-content/plugins/')]:
            with zipfile.ZipFile(OUT/filename) as component:
                for info in component.infolist():
                    if not info.is_dir(): site.writestr(prefix + info.filename, component.read(info))
        site.write(ROOT/'scripts/installer/cafe24-setup.php', 'wp-content/mu-plugins/cafe24-setup.php')
key_file = OUT/'INSTALLATION-KEY.txt'
key = key_file.read_text().strip() if key_file.is_file() else secrets.token_urlsafe(32)
key_file.write_text(key + '\n'); key_file.chmod(0o600)
sha = hashlib.sha256((OUT/'cafe24-site.zip').read_bytes()).hexdigest()
template = (ROOT/'scripts/installer/installer.php').read_text()
(OUT/'installer.php').write_text(template.replace('@@FONT_BASE64@@', base64.b64encode((ROOT/'frontend/src/fonts/YekanBakh-Regular.woff2').read_bytes()).decode()).replace('@@ARCHIVE_SHA256@@', sha).replace('@@ACCESS_HASH@@', hashlib.sha256(key.encode()).hexdigest()))
# This guide intentionally stays local: do not upload the installation key.
(OUT/'INSTALL-FA.md').write_text((ROOT/'docs/INSTALL-FA.md').read_text())
files = ['installer.php','cafe24-site.zip','cafe24-theme.zip','cafe24-core.zip']
(OUT/'checksums-sha256.txt').write_text(''.join(hashlib.sha256((OUT/f).read_bytes()).hexdigest()+'  '+f+'\n' for f in files))
print(f'Verified WordPress {VERSION}; built installer.php + cafe24-site.zip + component ZIPs.')
print('Installation key: dist/INSTALLATION-KEY.txt (local only; never upload)')
