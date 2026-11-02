#!/usr/bin/env sh
# Build frontend and create installable cafe24-theme.zip + cafe24-core.zip
set -eu
ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

echo "==> frontend build"
npm --prefix frontend run build

STAGING="$ROOT/dist/package-staging"
OUT="$ROOT/dist"
rm -rf "$STAGING"
mkdir -p "$STAGING/cafe24-theme" "$STAGING/cafe24-core" "$OUT"

echo "==> stage theme"
# Theme: PHP + assets/dist + sw.js; exclude node tooling and maps optional
rsync -a --delete \
  --exclude '.DS_Store' \
  --exclude '**/*.map' \
  wordpress/cafe24-theme/ "$STAGING/cafe24-theme/"

echo "==> stage plugin"
rsync -a --delete \
  --exclude '.DS_Store' \
  --exclude '**/*.map' \
  wordpress/cafe24-core/ "$STAGING/cafe24-core/"

# Ensure no secrets / env
find "$STAGING" -name '.env' -delete
find "$STAGING" -name '*.pem' -delete

echo "==> zip"
rm -f "$OUT/cafe24-theme.zip" "$OUT/cafe24-core.zip"
(
  cd "$STAGING"
  zip -qr "$OUT/cafe24-theme.zip" cafe24-theme
  zip -qr "$OUT/cafe24-core.zip" cafe24-core
)

echo "==> checksums"
(
  cd "$OUT"
  shasum -a 256 cafe24-theme.zip cafe24-core.zip | tee checksums-sha256.txt
)

# Sanity: no node_modules / .env inside zips
if unzip -l "$OUT/cafe24-theme.zip" | grep -E 'node_modules|\.env' >/dev/null 2>&1; then
  echo "ERROR: theme zip contains forbidden paths" >&2
  exit 1
fi
if unzip -l "$OUT/cafe24-core.zip" | grep -E 'node_modules|\.env' >/dev/null 2>&1; then
  echo "ERROR: plugin zip contains forbidden paths" >&2
  exit 1
fi

# Require manifest in theme and web-push vendor in plugin
unzip -l "$OUT/cafe24-theme.zip" | grep -q 'assets/dist/manifest.json'
unzip -l "$OUT/cafe24-core.zip" | grep -q 'assets/dist/manifest.json'
unzip -l "$OUT/cafe24-core.zip" | grep -q 'vendor/minishlink/web-push'
unzip -l "$OUT/cafe24-core.zip" | grep -q 'vendor/autoload.php'

echo "OK: $OUT/cafe24-theme.zip"
echo "OK: $OUT/cafe24-core.zip"
