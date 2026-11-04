# Cafe24 Android

Two online WebView clients, Android 6/API23 minimum, target API35. System WebView must support the website's current browser APIs. No embedded credentials, local API, JavaScript bridge, cleartext or SSL bypass. First-party cookies persist; third-party cookies disabled. Camera permission requested only for same-origin video capture; image selection uses Android's document picker. HTTPS downloads/external links open a browser.

| Role | Display name | Package | Launch URL | Source | APK artifact |
| --- | --- | --- | --- | --- | --- |
| Customer | کافه ۲۴ | `ir.menucafe24.app` | `https://menucafe24.ir/` | `android/customer/` | `dist/cafe24-1.4.1.apk` → plugin `assets/android/cafe24.apk` |
| Management | مدیریت کافه ۲۴ | `ir.menucafe24.manage` | `https://menucafe24.ir/staff/` | `android/manage/` | `dist/cafe24-manage-1.4.1.apk` → plugin `assets/android/cafe24-manage.apk` |

## Upgrade compatibility

The previously published application used package `ir.menucafe24.app` and label «کافه ۲۴». That package and signing key are retained for the **customer** app so existing installs can upgrade. Launch destination is the customer menu (`/`). Management is a **new** package (`ir.menucafe24.manage`) so both apps can coexist.

Do not regenerate or replace the release keystore. Signing material lives outside this repository in `/Users/ali/.local/share/cafe24-android/` (private modes). Alias `cafe24`; password from the private file only.

## Security notes

- Management WebView uses `LOAD_NO_CACHE` so staff/admin responses are not kept in the HTTP disk cache.
- Role-switch chrome was removed; each APK opens only its launch path (plus in-site HTTPS navigation). Refresh remains available.
- Background Web Push still requires the Chrome-installed PWA; these shells do not supply background notifications.

## Build

Requires official JDK17, Android platform35 `android.jar`, build-tools35.

```sh
export JAVA_HOME=…
export ANDROID_JAR=…
export ANDROID_BUILD_TOOLS=…
export CAFE24_KEYSTORE=/Users/ali/.local/share/cafe24-android/release.jks
export CAFE24_STORE_PASSWORD_FILE=/Users/ali/.local/share/cafe24-android/store-password
sh scripts/build-android.sh            # both
sh scripts/build-android.sh customer   # customer only
sh scripts/build-android.sh manage     # management only
```

Optional `CAFE24_ANDROID_VERSION` overrides the output filename version segment (default `1.4.1`). Do not bump `versionCode`/`versionName` in manifests during Task 39; the releasing agent owns version bumps.

Generated APKs, SDK downloads, and private keys must stay out of Git. Run before `sh scripts/package-zips.sh` when a release should include both APKs.
