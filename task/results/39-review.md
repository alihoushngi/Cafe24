# Task 39 — Independent pre-release review

Date: 2026-11-05
Reviewed implementation: `98c1293e5b37ba143ffcf613886eb372d1a5468f`.

**Decision: NOT READY FOR RELEASE.** Local compilation and Android builds succeed, but requested behavior is incomplete. No version bump, production upload, push, or product-code edits were performed during this review. The pre-existing unstaged change in `task/results/39.md` was preserved.

## Confirmed acceptance gaps

1. **Management installation can select the shared customer PWA instead of the management APK.** `frontend/src/pwa/InstallButton.tsx:40` always invokes a captured `beforeinstallprompt`, regardless of role. A locally dispatched install-event fixture confirmed that clicking “نصب برنامه مدیریت کافه ۲۴” invokes the PWA prompt and does not display the management APK link. This tests routing, not actual device installation. The role only selects the fallback APK URL. Also, standalone display mode returns null, hiding access to the other Android app. Fix the Android management installation action so the correct APK remains discoverable even when the shared PWA is installed; preserve existing iPhone behavior.

2. **Account editing is missing from the management app's `/staff/` shell.** The public bootstrap in `wordpress/cafe24-theme/inc/templates.php:41` does not include `usersUrl`, while `frontend/src/admin/AdminApp.tsx:478` requires it to render the account row. Local authenticated `/staff/` confirmed the row is absent. Supply the correct permission-aware profile/account destination; do not expose user-management permissions to unauthorized users.

3. **Not every “بخش‌ها” action is a full-width icon row.** The portaled staff toolbar still contains narrow, iconless buttons for table ordering, live view, history, retry, and notification activation. At 390px their measured widths were approximately 44–144px, while full rows measured 310px. The management installation row also lacks its icon. Unify the relevant sheet actions without losing permissions or destinations.

4. **Active-order actions violate the requested narrow-screen arrangement.** At 320px, accept and settle wrap onto separate full-width rows (224px each; y=799.16 and 855.16). At 390px they share a row. Their icons appear to the LEFT of their labels at both widths. `frontend/src/styles/panels.css:102` uses wrapping with a 140px flex basis; rendered text precedes icons in RTL. Keep both compact actions beside each other at 320px, with icons on the right and accessible touch targets.

5. **Skeleton coverage and refresh retention are incomplete.** `frontend/src/staff/TableOrder.tsx:107` still uses text-only loading and hides loaded products during refresh. `frontend/src/admin/ReportsPanel.tsx:185` hides loaded report content whenever loading becomes true. `frontend/src/menu/useMenuFeed.ts:22` clears groups on every refresh dependency change. Customer session resolution remains text-only; order-edit retrieval does not open a loading skeleton sheet. A8/B5 cannot be marked fully passed. Add skeletons where data is absent; preserve usable data on refresh and append; retain explicit error/empty states.

6. **“Complete” order details omit settlement metadata.** Both detail interfaces show payment status, but not the existing settlement record's method/time/amount. `Orders::get_dto` (`wordpress/cafe24-core/includes/Orders/class-orders.php:327`) returns order/items/events without settlement data, despite existing `c24_settlements` rows. Add authorized staff/admin settlement metadata and display it in the details sheet; keep guest data exposure appropriately restricted.

## Independent verification

Passed again:

- `npm run lint` in `frontend/`.
- `npm run typecheck` in `frontend/`.
- `npm run build` in `frontend/` (including asset sync).
- `node scripts/check-task38.mjs`.
- `node scripts/check-menu-feed.mjs`.
- `node scripts/check-locale-theme.mjs`.
- `node scripts/check-service-worker.mjs`.
- `sh scripts/check-php.sh` (Docker-backed PHP syntax check).
- `docker compose exec -T wordpress php /scripts/check-task38.php` (disposable local fixtures cleaned by the existing script).
- `sh scripts/build-android.sh all` with the existing private signing material and local SDK/JDK paths.
- Both APK signatures verified by the build script (v1/v2/v3).
- `aapt dump badging` confirms distinct packages, min API23, target API35, unchanged 1.4.0 / 10400 versions.
- Filled-cart layout with a long Persian product name and a missing-image placeholder at 320px/390px: quantity controls below the name, no page horizontal overflow.

Android build invocation used:

```sh
JAVA_HOME=/tmp/cafe24-android-tools/zulu17.62.17-ca-jdk17.0.17-macosx_aarch64 \
ANDROID_JAR=/tmp/cafe24-android-tools/platform/android-35/android.jar \
ANDROID_BUILD_TOOLS=/tmp/cafe24-android-tools/build-tools/android-15 \
CAFE24_KEYSTORE=/Users/ali/.local/share/cafe24-android/release.jks \
CAFE24_STORE_PASSWORD_FILE=/Users/ali/.local/share/cafe24-android/store-password \
sh scripts/build-android.sh all
```

Rebuilt artifacts (not release packages; no version bump):

| APK | Package | SHA-256 |
| --- | --- | --- |
| `dist/cafe24-1.4.0.apk` | `ir.menucafe24.app` | `2ff2512e76ba3075ae59872f9c328cf42c42d4c2e74904b5ba69f4b960bdc876` |
| `dist/cafe24-manage-1.4.0.apk` | `ir.menucafe24.manage` | `e8d858ee56daba36d04cd90e0d153516988a527c9896608dc9317ed546e76f14` |

Rebuilding replaces local generated APKs and synced assets only. Hashes therefore supersede the earlier report's build hashes, not production files.

## Acceptance coverage

| Requirement | Review result |
| --- | --- |
| A1 Large staff header removed | Confirmed in rendered `/staff/` and source |
| A2 Account/install moved correctly | Fail: missing account and wrong install branch |
| A3 Compact order controls | Partial: sheets implemented; 320px arrangement/icon placement fail |
| A4 Complete details sheet | Partial: sheet/items/status/timeline present; settlement metadata absent |
| A5 Image catalog import UI removed | Confirmed in diff |
| A6 Orders table code removed/details first | Confirmed in source; no exhaustive filter interaction retest |
| A7 Full-width icon section rows | Fail for portaled toolbar and install icon |
| A8 Staff skeletons/refresh retention | Incomplete |
| B1 Compact customer header | Confirmed in source/rendered customer page |
| B2 Cart QR heading row | Confirmed visually; real camera untested |
| B3 Name above quantity controls | Confirmed with populated cart at 320/390 |
| B4 Animated active navigation | Source implementation present; not a physical-device animation acceptance test |
| B5 Customer skeletons/refresh retention | Incomplete |
| C1/C4 Distinct Android apps/builds | Confirmed package metadata and signed builds |
| C2 Existing package/signing path retained | Source/build confirmed; actual upgrade installation untested |
| C3 Android security | Source retains HTTPS/certificate checks and existing authentication; no exhaustive penetration/device test |
| C5 Correct installation destinations | Fail in management PWA-prompt branch |
| D Cross-platform parity | Partial; physical Android and iPhone PWA untested |
| E Task 38 regressions | Existing JS/PHP suite passed; not comprehensive live acceptance |

## Evidence and reproduction

Local browser verification used a separate headless Chrome context, blocked service workers, and a short-lived cookie generated by local WordPress CLI for an existing local administrator. No production browser state or credentials were accessed. An order was mocked in browser interception; no real order mutations were issued. The customer cart used local browser storage only.

Untracked local evidence:

- `artifacts/task-39-review/metrics.json`
- `artifacts/task-39-review/staff-320.png`
- `artifacts/task-39-review/staff-390.png`
- `artifacts/task-39-review/cart-320.png`
- `artifacts/task-39-review/cart-390.png`
- `artifacts/task-39-review/reproduce.cjs`

Reproduce browser measurements with:

```sh
node artifacts/task-39-review/reproduce.cjs
```

Requires local WordPress on port 8080, Docker, installed Chrome, and the documented bundled Playwright path in the script. The script does not install apps or mutate production. Original Task 39 screenshots were also inspected; cart screenshots were empty and therefore could not substantiate populated-cart acceptance.

## Release conditions

Resolve the six gaps above and rerun targeted behavior checks. Then bump versions, rebuild both APKs, package ZIPs, deploy, and verify live routes/downloads. Keep physical installation, QR camera, background notification, and iPhone PWA limitations explicit until actually tested. Android WebView shells still do not implement native background Push.
