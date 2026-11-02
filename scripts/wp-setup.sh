#!/usr/bin/env sh
set -eu

SITE_URL="${CAFE24_SITE_URL:-http://localhost:8080}"
ADMIN_USER="${WORDPRESS_ADMIN_USER:-admin}"
ADMIN_PASS="${WORDPRESS_ADMIN_PASSWORD:-}"
ADMIN_EMAIL="${WORDPRESS_ADMIN_EMAIL:-admin@example.local}"
WP="php /scripts/wp-cli.phar --allow-root --path=/var/www/html"

if [ -z "$ADMIN_PASS" ]; then
  echo "WORDPRESS_ADMIN_PASSWORD is required in .env" >&2
  exit 1
fi

if [ ! -f /scripts/wp-cli.phar ]; then
  echo "Missing /scripts/wp-cli.phar. Download it on the host first." >&2
  exit 1
fi

cd /var/www/html

i=0
while [ "$i" -lt 60 ]; do
  if $WP core is-installed >/dev/null 2>&1; then
    break
  fi
  if [ -f wp-config.php ] && $WP db check >/dev/null 2>&1; then
    break
  fi
  i=$((i + 1))
  sleep 2
done

if ! $WP core is-installed >/dev/null 2>&1; then
  $WP core install \
    --url="$SITE_URL" \
    --title="Cafe 24" \
    --admin_user="$ADMIN_USER" \
    --admin_password="$ADMIN_PASS" \
    --admin_email="$ADMIN_EMAIL" \
    --skip-email
fi

$WP plugin activate cafe24-core
$WP theme activate cafe24-theme
$WP rewrite structure '/%postname%/'
$WP rewrite flush

MENU_ID="$($WP post list --post_type=page --name=menu --field=ID 2>/dev/null || true)"
if [ -z "$MENU_ID" ]; then
  MENU_ID="$($WP post create --post_type=page --post_title='Menu' --post_name=menu --post_status=publish --porcelain)"
fi
$WP post meta update "$MENU_ID" _wp_page_template templates/menu.php
$WP option update show_on_front page
$WP option update page_on_front "$MENU_ID"

STAFF_ID="$($WP post list --post_type=page --name=staff --field=ID 2>/dev/null || true)"
if [ -z "$STAFF_ID" ]; then
  STAFF_ID="$($WP post create --post_type=page --post_title='Staff' --post_name=staff --post_status=publish --porcelain)"
fi
$WP post meta update "$STAFF_ID" _wp_page_template templates/staff.php

LAB_ID="$($WP post list --post_type=page --name=ui-lab --field=ID 2>/dev/null || true)"
if [ -z "$LAB_ID" ]; then
  LAB_ID="$($WP post create --post_type=page --post_title='UI Lab' --post_name=ui-lab --post_status=publish --porcelain)"
fi
$WP post meta update "$LAB_ID" _wp_page_template templates/ui-lab.php

echo "Setup complete."
echo "Menu:  $SITE_URL/"
echo "Staff: $SITE_URL/staff/"
echo "UI Lab (WP_DEBUG only): $SITE_URL/ui-lab/"
echo "Admin: $SITE_URL/wp-admin/admin.php?page=cafe24"
echo "Health: $SITE_URL/wp-json/cafe24/v1/health"
