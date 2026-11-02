#!/usr/bin/env sh
set -eu
ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

if ! docker compose ps --status running --services 2>/dev/null | grep -qx wordpress; then
  echo "WordPress container is not running. Start with: docker compose up -d" >&2
  exit 1
fi

docker compose exec -T wordpress php /scripts/check-schema-auth.php
