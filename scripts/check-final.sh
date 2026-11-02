#!/usr/bin/env sh
# Final gate suite for local review (task 26).
set -eu
ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
LOG="$ROOT/artifacts/check-final.log"
mkdir -p "$ROOT/artifacts"
: > "$LOG"

run() {
  echo "" | tee -a "$LOG"
  echo "\$ $*" | tee -a "$LOG"
  # shellcheck disable=SC2086
  if "$@" >>"$LOG" 2>&1; then
    echo "OK ($?)" | tee -a "$LOG"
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

echo "All final checks passed. Log: $LOG"
