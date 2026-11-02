# Cafe24 1.0.0 release

Runtime: WordPress/PHP 8.2+, MySQL 8 or MariaDB 10.6+, InnoDB.
Build only: Node 20+, npm, Python 3.9+, rsync, zip, Docker Compose for checks.
No Node process is needed on hosting.

## Rebuild

```sh
npm --prefix frontend ci
mkdir -p dist/vendor
curl --fail --location https://wordpress.org/wordpress-7.1.4.zip -o dist/vendor/wordpress-7.1.4.zip
curl --fail --location 'https://api.wordpress.org/core/checksums/1.0/?version=7.1.4&locale=en_US' -o dist/vendor/wordpress-7.1.4-checksums.json
sh scripts/check-release.sh
python3 scripts/package-site.py
```

The build verifies every official WordPress file against the official checksum map.
It includes no development DB, wp-config, uploads, local credentials, or site secrets.
The native WordPress installation wizard requests the hosting DB/admin details.
The generated installer verifies SHA-256, requires a local installation key, rejects
an existing site, creates unique QR/VAPID keys, and locks after extraction.
`INSTALLATION-KEY.txt` stays local. Back up `cafe24-secrets.php` privately after installation.

## Disposable installation checks

```sh
python3 scripts/check-installer.py
# Or a new, empty subdirectory of the disposable fixture:
python3 scripts/check-installer.py final
```

Fixture runs on localhost:8081 with its own Compose project/volumes. Tests never
reset the development site. A used directory is rejected; select a fresh test path.
Do not run the fixture on public networking; its DB credentials are test-only.

For the upgrade/restore drill, preserve the previous release component ZIPs in
`/tmp/cafe24-baseline/` before rebuilding, then run once:

```sh
python3 scripts/check-upgrade-restore.py
```

It creates a separate `/upgrade` installation with `oldqa_` prefix, installs the
prior schema, snapshots a real catalog/order/QR/upload, upgrades from the new ZIP,
restores the actual DB/files/key backup, compares the snapshot, then re-upgrades.
It intentionally refuses to overwrite an existing `/upgrade` directory.
Generated test credentials and DB dumps remain ignored under `dist/`.

## Acceptance limits

Targets: mobile menu LCP <=2.5s, INP <=200ms, CLS <=0.1 at p75; initial menu JS
<=100 KiB gzip; Lighthouse accessibility >=95, performance >=90. Bundle size is
measured locally. Field CWV and Lighthouse scores are not claimed without runs.
WCAG AA is the design target; automated component checks and keyboard/visual checks
are evidence, not certification. See `task/RELEASE-AUDIT.md` for executed checks.

Locked-phone Push requires final HTTPS hosting, outgoing network access, real
minute cron, browser permission, and device acceptance. No web app can guarantee
OS notification delivery. Live panel polling remains operational independently.
Real cafe text, translations, photos and prices must be entered by the owner.
The supplied Yekan Bakh font license must cover the deployed domain.
