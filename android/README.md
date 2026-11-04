# Cafe24 Android

Small online WebView client, package `ir.menucafe24.app`, label «کافه ۲۴», Android 6/API23 minimum; target API35. Starts at `https://menucafe24.ir/staff/`; header switches to customer menu. System WebView must support the website's current browser APIs. No embedded credentials, local API, JavaScript bridge, cleartext or SSL bypass. First-party cookies persist; third-party cookies disabled. Camera permission requested only for same-origin video capture; image selection uses Android's document picker. HTTPS downloads/external links open a browser.

Background Web Push requires the Chrome-installed PWA; this WebView shell does not supply background notifications. No claim of physical-device installation, camera, upload or background-delivery certification.

Build with official JDK17, Android platform35 `android.jar`, build-tools35. Set `JAVA_HOME`, `ANDROID_JAR`, `ANDROID_BUILD_TOOLS`, `CAFE24_KEYSTORE`, `CAFE24_STORE_PASSWORD_FILE`, then run `sh scripts/build-android.sh`. It compiles, aligns, signs and verifies `dist/cafe24-1.4.0.apk`, copies it to the plugin's generated `assets/android/cafe24.apk`. Run before `sh scripts/package-zips.sh` for a release containing the APK. Neither generated APK nor private material belongs in Git.

The initial release signing material lives outside this repository in `/Users/ali/.local/share/cafe24-android/`, with private directory/file modes. Preserve it privately for compatible future updates; never replace it or commit it. Keystore alias `cafe24`; password read from the private file, never supplied in source or shell arguments. Signing certificate is public; the private key/password are not.

No Gradle or Android runtime dependency. `javac` uses Android's supplied lambda stubs, `d8` desugars to API23. `apksigner verify` is part of the build. SDK/JDK download locations used for this release are temporary and not project requirements.
