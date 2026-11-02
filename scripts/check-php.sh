#!/usr/bin/env sh
set -eu

ROOT="$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)"

map_container_path() {
  case "$1" in
    wordpress/cafe24-theme/*)
      echo "/var/www/html/wp-content/themes/${1#wordpress/}"
      ;;
    wordpress/cafe24-core/*)
      echo "/var/www/html/wp-content/plugins/${1#wordpress/}"
      ;;
    *)
      echo "Unsupported path for container PHP lint: $1" >&2
      return 1
      ;;
  esac
}

FILES="$(
  cd "$ROOT" && find wordpress/cafe24-core wordpress/cafe24-theme -type f -name '*.php' \
    ! -path 'wordpress/cafe24-core/vendor/*' | sort
)"

echo "PHP syntax check…"

if command -v php >/dev/null 2>&1; then
  for rel in $FILES; do
    php -l "$ROOT/$rel"
  done
elif docker compose -f "$ROOT/docker-compose.yml" ps --status running --services 2>/dev/null | grep -qx wordpress; then
  for rel in $FILES; do
    container_path="$(map_container_path "$rel")"
    docker compose -f "$ROOT/docker-compose.yml" exec -T wordpress php -l "$container_path"
  done
elif docker image inspect wordpress:6.7-php8.2-apache >/dev/null 2>&1; then
  for rel in $FILES; do
    docker run --rm -v "$ROOT/wordpress:/wordpress:ro" wordpress:6.7-php8.2-apache \
      php -l "/wordpress/${rel#wordpress/}"
  done
else
  echo "PHP CLI not found locally and WordPress container/image is unavailable." >&2
  echo "Start Docker stack first: docker compose up -d" >&2
  exit 1
fi

echo "PHP syntax OK"
