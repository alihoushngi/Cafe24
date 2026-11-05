#!/bin/sh
# Requires official Android SDK build-tools 35, platform 35, JDK 17. No Gradle or runtime dependencies.
# Builds customer (ir.menucafe24.app) and management (ir.menucafe24.manage) APKs.
set -eu
ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
: "${ANDROID_BUILD_TOOLS:?Set Android build-tools directory}"
: "${ANDROID_JAR:?Set Android platform android.jar path}"
: "${JAVA_HOME:?Set JDK 17 directory}"
: "${CAFE24_KEYSTORE:?Set private release keystore path outside repository}"
: "${CAFE24_STORE_PASSWORD_FILE:?Set private password file path}"
export PATH="$JAVA_HOME/bin:$PATH"

VERSION_NAME="${CAFE24_ANDROID_VERSION:-1.4.3}"
OUT_ROOT="$ROOT/dist/android"
mkdir -p "$ROOT/wordpress/cafe24-core/assets/android"

build_one() {
  role="$1"
  package_path="$2"
  apk_name="$3"
  plugin_name="$4"
  src="$ROOT/android/$role"
  out="$OUT_ROOT/$role"
  mkdir -p "$out/classes" "$out/dex"
  rm -f "$out/resources.zip" "$out/base.apk" "$out/unsigned.apk" "$out/aligned.apk"
  "$ANDROID_BUILD_TOOLS/aapt2" compile --dir "$src/res" -o "$out/resources.zip"
  mkdir -p "$out/java"
  "$ANDROID_BUILD_TOOLS/aapt2" link -o "$out/base.apk" -I "$ANDROID_JAR" --manifest "$src/AndroidManifest.xml" --java "$out/java" "$out/resources.zip"
  javac -encoding UTF-8 -source 8 -target 8 -bootclasspath "$ANDROID_JAR:$ANDROID_BUILD_TOOLS/core-lambda-stubs.jar" -d "$out/classes" \
    "$out/java/$package_path"/R.java "$src/src/$package_path"/*.java
  "$ANDROID_BUILD_TOOLS/d8" --min-api 23 --lib "$ANDROID_JAR" --output "$out/dex" "$out/classes/$package_path"/*.class
  cp "$out/base.apk" "$out/unsigned.apk"
  (cd "$out/dex" && zip -q "$out/unsigned.apk" classes.dex)
  "$ANDROID_BUILD_TOOLS/zipalign" -f -p 4 "$out/unsigned.apk" "$out/aligned.apk"
  "$ANDROID_BUILD_TOOLS/apksigner" sign --ks "$CAFE24_KEYSTORE" --ks-key-alias cafe24 --ks-pass "file:$CAFE24_STORE_PASSWORD_FILE" --out "$ROOT/dist/$apk_name" "$out/aligned.apk"
  "$ANDROID_BUILD_TOOLS/apksigner" verify --verbose "$ROOT/dist/$apk_name"
  cp "$ROOT/dist/$apk_name" "$ROOT/wordpress/cafe24-core/assets/android/$plugin_name"
  echo "Built $ROOT/dist/$apk_name -> assets/android/$plugin_name"
}

build_manage() {
  : "${CAFE24_GOOGLE_SERVICES:?Set private Firebase google-services.json path}"
  : "${GRADLE_BIN:?Set Gradle 8.9 executable}"
  "$GRADLE_BIN" -p "$ROOT/android" --no-daemon :manage:assembleRelease
  cp "$ROOT/android/manage/build/outputs/apk/release/manage-release.apk" "$ROOT/dist/cafe24-manage-${VERSION_NAME}.apk"
  "$ANDROID_BUILD_TOOLS/apksigner" verify --verbose "$ROOT/dist/cafe24-manage-${VERSION_NAME}.apk"
  cp "$ROOT/dist/cafe24-manage-${VERSION_NAME}.apk" "$ROOT/wordpress/cafe24-core/assets/android/cafe24-manage.apk"
}

TARGET="${1:-all}"
case "$TARGET" in
  customer)
    build_one customer ir/menucafe24/app "cafe24-${VERSION_NAME}.apk" cafe24.apk
    ;;
  manage|management)
    build_manage
    ;;
  all)
    build_one customer ir/menucafe24/app "cafe24-${VERSION_NAME}.apk" cafe24.apk
    build_manage
    ;;
  *)
    echo "Usage: $0 [all|customer|manage]" >&2
    exit 2
    ;;
esac
