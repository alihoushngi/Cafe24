# Task 39 — Release 1.4.1

Status: **Published; physical-device validation pending**. Release date: 2026-11-05.

## Independent acceptance review

Reviewed remediation commit `e579006c50f74df265b3ca8b3a571dd5aedd8ab9` after the two independent review rounds. Menu empty-feed/price reconciliation and guest settlement stripping regressions passed. Earlier UI acceptance checks passed at 320/390px. Disposable local waiter profile fallback passed; temporary account removed.

Passed: frontend lint/typecheck/build; check-menu-feed-hook (React StrictMode), check-task38 JS/PHP, check-orders PHP, check-menu-feed, check-locale-theme, check-service-worker, check-php; both UI reproduce scripts and local waiter-profile check. Device checks are not represented as passed.

## Release artifacts

Theme and core plugin: 1.4.1. Both Android apps: versionName 1.4.1, versionCode 10401, min API23, target API35. Both signed with the existing private release key; v1/v2/v3 signatures verified. Generated artifacts and signing material excluded from Git.

| Artifact | SHA-256 |
| --- | --- |
| Customer APK, ir.menucafe24.app, launch / | cd055150e63c651919c9b7c8d25425840b9de347535dd8b02961be2553b33495 |
| Management APK, ir.menucafe24.manage, launch /staff/ | 3e45d7170dcb926c6c0b5c33cd47005b4ee5a99e472afc5901c88ba288a249db |
| cafe24-theme.zip | ec2552f8fbb99e6f243349b553019f06c164d57bae935542cb89551eddd59584 |
| cafe24-core.zip | 72ad40b52fae32e6dca59c86a9c9324816d9387fcb35d8c0a4461b3b2e9b4f09 |

ZIP integrity, exclusion of secrets and exact inclusion of both APKs checked.

## Deployment and live verification

Full cPanel account backup completed before changes (66.11MB, outside public_html, permissions 0600). Native WordPress ZIP upload hung before replacement confirmation; no replacement confirmation submitted. Used authenticated cPanel File Manager to upload ZIPs outside public_html, then overlay-extract the core and theme into their existing directories. Activation retained; no uninstall or business-data mutation. Old hashed assets retained. Original pending WordPress upload tab left untouched.

Live checks:
- WordPress lists active Cafe24 Core 1.4.1.
- Public theme stylesheet and menu bundle match local release bytes.
- Both public APK downloads return HTTP200 and match the complete SHA-256 values above.
- /staff/ displays the compact shell and the four existing table7 orders; sections sheet exposes management install, account and full-width section actions.
- Existing order details open a bottom sheet containing product, quantities, total, status, payment state and Persian timestamp/timeline.
- Customer menu loads products, compact brand/install header and dock; existing cart opens with QR action and quantity controls. Existing cart retained without submission.

## Limits

Physical Android coexistence/upgrade/install, camera QR, background notifications and iPhone PWA remain untested. Android WebView clients do not implement native background Push; browser/PWA notification support does not prove native background delivery. Live smoke checks are read-only and do not exercise destructive order actions. Earlier local regression tests cover those UI flows.

No Git push. Local release commit hash reported in final response.
