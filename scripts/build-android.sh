#!/bin/sh
# Requires official Android SDK build-tools 35, platform 35, JDK 17. No Gradle or runtime dependencies.
set -eu
ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
: "${ANDROID_BUILD_TOOLS:?Set Android build-tools directory}"
: "${ANDROID_JAR:?Set Android platform android.jar path}"
: "${JAVA_HOME:?Set JDK 17 directory}"
: "${CAFE24_KEYSTORE:?Set private release keystore path outside repository}"
: "${CAFE24_STORE_PASSWORD_FILE:?Set private password file path}"
export PATH="$JAVA_HOME/bin:$PATH"
OUT="$ROOT/dist/android"
mkdir -p "$OUT/classes" "$OUT/dex"
"$ANDROID_BUILD_TOOLS/aapt2" compile --dir "$ROOT/android/res" -o "$OUT/resources.zip"
"$ANDROID_BUILD_TOOLS/aapt2" link -o "$OUT/base.apk" -I "$ANDROID_JAR" --manifest "$ROOT/android/AndroidManifest.xml" "$OUT/resources.zip"
javac -encoding UTF-8 -source 8 -target 8 -bootclasspath "$ANDROID_JAR:$ANDROID_BUILD_TOOLS/core-lambda-stubs.jar" -d "$OUT/classes" "$ROOT/android/src/ir/menucafe24/app/MainActivity.java"
"$ANDROID_BUILD_TOOLS/d8" --min-api 23 --lib "$ANDROID_JAR" --output "$OUT/dex" "$OUT/classes/ir/menucafe24/app/"*.class
cp "$OUT/base.apk" "$OUT/unsigned.apk"
(cd "$OUT/dex" && zip -q "$OUT/unsigned.apk" classes.dex)
"$ANDROID_BUILD_TOOLS/zipalign" -f -p 4 "$OUT/unsigned.apk" "$OUT/aligned.apk"
"$ANDROID_BUILD_TOOLS/apksigner" sign --ks "$CAFE24_KEYSTORE" --ks-key-alias cafe24 --ks-pass "file:$CAFE24_STORE_PASSWORD_FILE" --out "$ROOT/dist/cafe24-1.4.0.apk" "$OUT/aligned.apk"
"$ANDROID_BUILD_TOOLS/apksigner" verify --verbose "$ROOT/dist/cafe24-1.4.0.apk"
mkdir -p "$ROOT/wordpress/cafe24-core/assets/android"
cp "$ROOT/dist/cafe24-1.4.0.apk" "$ROOT/wordpress/cafe24-core/assets/android/cafe24.apk"
