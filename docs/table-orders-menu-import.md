# Waiter orders and menu import

## Waiter flow

Open `/staff/`, or the Cafe24 dashboard's live section, then **ثبت سفارش میز / New table order**. Select an active table, search/add products, change quantities, add notes, submit. Existing `c24_view_orders` and `c24_update_orders` permissions are required. Managers can revoke them through the existing waiter permission UI.

`GET /cafe24/v1/staff/order-tables` returns active table IDs/labels only. `POST /cafe24/v1/staff/orders` requires cookie authentication, REST nonce and an `Idempotency-Key` (8–64 alphanumeric/hyphen characters). Body contains `table_id`, `items` and optional `note`; item contract matches guest orders. Prices, availability and open status are checked server-side. Creator identity comes from the authenticated session. Staff orders reserve `session_id=0`; real guest sessions cannot own them. Keys are namespaced per actor and include the table in the request hash.

The browser saves a submitted intent before transmission. An uncertain result keeps its key/body locked for retry, including after reload. Storage is scoped to the authenticated user. Ordinary unsent drafts are in memory. Do not clear browser storage while resolving an uncertain order.

## Menu source and import

Reviewed source: `assets/menu/2026-11-04/catalog.json`; supplied images converted to transparent WebP in its `images/` folder. Prices are integer toman, source multiplier 1000. Cake of the day has null price, draft status, unavailable flag. Its image is retained; it is absent from the public menu until a real price is entered and published. Unreadable small ingredients for Classic Mezze 24 were omitted rather than guessed.

Build upload file with `python3 scripts/build-menu-import.py`. In Cafe24 → Catalog → Import menu with images, select `dist/cafe24-menu-2026-11-04.json`. Rows upload sequentially. The endpoint requires manage-catalog, cookie/nonce and upload-files permissions, validates image bytes/dimensions/size and uses normal WordPress media storage. Imported keys skip previously imported products, including archived products; existing catalog entries are not overwritten. Images are deduplicated by content hash. A failure can be retried with the same file. There is no cross-filesystem/database transaction; an abrupt process crash can leave an unused attachment, and a crash between product creation and import-key metadata is not proven atomic.

## App icon

Favicon 32px, Apple icon 180px, manifest icons 192/512px use the existing cafe logo with versioned URLs. Name/short name: `cafe24`. Staff/dashboard manifest starts at `/staff/`; public menu installation starts at `/`. Existing home-screen shortcuts may retain cached names/icons: remove the old shortcut, reopen `/staff/`, add it again. Real iOS/Android installation must be verified on the device; manifest correctness alone is not a device test.

## Runnable check

`docker compose exec -T -u www-data wordpress php /scripts/check-table-orders.php`

Local fixture check covers waiter creation, totals, notes, actor audit, retry/table conflict, inactive table, manipulated price, revoked capabilities, nonce/guest denial, image import/retry/rejection and menu/staff manifest identity. Run as the web user to avoid creating root-owned upload directories. No production test fixtures.
