#!/usr/bin/env sh
# Remediation regression gate (F09): frontend + all PHP domain checks.
set -eu
ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
LOG="$ROOT/artifacts/check-remediation.log"
mkdir -p "$ROOT/artifacts"
: > "$LOG"

run() {
  echo "" | tee -a "$LOG"
  echo "\$ $*" | tee -a "$LOG"
  if "$@" >>"$LOG" 2>&1; then
    echo "OK" | tee -a "$LOG"
  else
    ec=$?
    echo "FAIL exit=$ec" | tee -a "$LOG"
    exit "$ec"
  fi
}

run npm --prefix frontend run typecheck
run npm --prefix frontend run lint
run npm --prefix frontend run check:locale-theme
run npm --prefix frontend run build
run sh scripts/check-security.sh

echo "Remediation checks passed. Log: $LOG"
