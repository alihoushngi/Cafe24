#!/usr/bin/env sh
set -eu
ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
sh scripts/check-remediation.sh
docker compose exec -T wordpress php /scripts/check-token-crypto.php
docker compose exec -T wordpress php -n /scripts/check-token-crypto.php
node scripts/check-client.mjs
node frontend/src/ui/check-a11y.mjs
node scripts/check-service-worker.mjs
docker compose exec -T wordpress php /scripts/check-concurrency.php
# Install/upgrade tests intentionally run separately on the disposable QA project:
# python3 scripts/check-installer.py
# python3 scripts/check-upgrade-restore.py
