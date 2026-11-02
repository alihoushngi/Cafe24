#!/usr/bin/env sh
# Static + existing runnable security-oriented checks (task 23).
set -eu
ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
FAIL=0

echo "==> PHP syntax"
sh scripts/check-php.sh || FAIL=1

echo "==> schema/auth"
sh scripts/check-schema-auth.sh || FAIL=1

echo "==> catalog"
sh scripts/check-catalog.sh || FAIL=1

echo "==> tables/sessions"
sh scripts/check-tables.sh || FAIL=1

echo "==> orders"
sh scripts/check-orders.sh || FAIL=1

echo "==> ops"
sh scripts/check-ops.sh || FAIL=1

echo "==> events"
sh scripts/check-events.sh || FAIL=1

echo "==> reports"
sh scripts/check-reports.sh || FAIL=1

echo "==> push"
sh scripts/check-push.sh || FAIL=1

echo "==> pwa"
sh scripts/check-pwa.sh || FAIL=1

echo "==> secret patterns in tracked source (heuristic)"
# Fail if obvious private key material is committed under wordpress/
# Exclude third-party vendor; scan first-party sources only.
if git grep -nE 'BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY' -- wordpress frontend scripts docs \
  ':(exclude)wordpress/cafe24-core/vendor/**' 2>/dev/null \
  | grep -v 'example\|placeholder\|docs/secrets' ; then
  echo "FAIL: private key material found" >&2
  FAIL=1
else
  echo "OK: no private key blocks in scanned paths"
fi

if git grep -nE 'CAFE24_TABLE_TOKEN_KEY\s*=\s*['\''\"][^'\''\"]{8,}' -- wordpress \
  ':(exclude)wordpress/cafe24-core/vendor/**' 2>/dev/null \
  | grep -v 'example\|placeholder\|\.md' ; then
  echo "FAIL: hard-coded table token key assignment" >&2
  FAIL=1
else
  echo "OK: no hard-coded table token key in plugin/theme"
fi

echo "==> cache-control helpers present"
grep -R "private_no_store\|no-store" wordpress/cafe24-core/includes >/dev/null
echo "OK: no-store helpers referenced"

if [ "$FAIL" -ne 0 ]; then
  echo "check-security: FAILED" >&2
  exit 1
fi
echo "check-security: PASSED"
