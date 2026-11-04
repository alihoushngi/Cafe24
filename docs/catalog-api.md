# Catalog API (task 04)

Base URL: `rest_url( 'cafe24/v1/' )` — never hardcode `/wp-json` or host.

Envelope success: `{ data, meta? }`. Errors: WP_Error JSON `{ code, message, data: { status, fields? } }`.

## Limits (server-enforced)

| Field | Limit |
|---|---|
| name_fa / name_en | max 120, plain text |
| description_fa / en | max 2000, tags stripped |
| gallery | max 8 image attachment ids |
| sort_order | 0..1_000_000 |
| price_toman | integer 0..100_000_000; **0 allowed** (free); missing/null ≠ 0 |
| pagination | default 20, max 100 |

English empty → API `null` (no invented translation). Missing image → `null`. Empty gallery → `[]`.

## Meta keys

Product (`c24_product`): title=`name_fa`; `_c24_name_en`, `_c24_description_fa`, `_c24_description_en`, `_c24_price_toman`, `_c24_available`, `_c24_sort_order`, `_c24_primary_category_id`, `_c24_gallery_ids` (JSON), `_c24_search_norm`.

Category (`c24_category`): term name=`name_fa`; `_c24_name_en`, `_c24_description_fa`, `_c24_description_en`, `_c24_active`, `_c24_sort_order`.

## Public

### `GET /categories`

Only categories whose **entire ancestor path** is `active`.  
DTO: `id`, `parent_id` (null if root), `name_fa`, `name_en|null`, `description_fa|null`, `description_en|null`, `sort_order`.  
Cache: `public, max-age=60` + header `X-Cafe24-Catalog-Revision`.

### `GET /products?category_id=&search=&page=&per_page=&sort=`

- Publish only, with ≥1 active-path category; unavailable products included with `available=false`.
- `category_id`: include active descendants; inactive/valid empty list (no private leak).
- `search`: FA/EN via `_c24_search_norm` (ي/ی، ك/ک، digits normalized for match only).
- `sort`: allowlist `sort_order` only (default).
- Stable order: `sort_order ASC`, `id ASC`. Distinct ids.
- DTO: `id`, `name_fa`, `name_en|null`, `description_fa|null`, `description_en|null`, `price_toman`, `available`, `categories` (active-path ids only), `primary_category_id`, `image|{url,alt,width,height}|null`, `gallery[]`, `sort_order`.

**Primary when path inactive:** management `primary_category_id` is **not** rewritten. Public `categories` omits inactive-path ids; `primary_category_id` may therefore be absent from `categories`. UI falls back.

### `GET /products/{id}`

Same DTO; draft/trash/no active path → **404**.

## Admin (`c24_manage_catalog` + WP cookie + `X-WP-Nonce`)

All responses `Cache-Control: private, no-store`.

| Method | Path | Notes |
|---|---|---|
| GET/POST | `/admin/products` | filters: `status` (draft\|publish\|trash\|any), `category_id`, `available`, `search`, pagination |
| GET/PATCH/DELETE | `/admin/products/{id}` | DELETE = trash (idempotent) |
| GET/POST | `/admin/categories` | filters: `active`, `search`, pagination |
| GET/PATCH/DELETE | `/admin/categories/{id}` | DELETE 409 if children or any linked products (incl. draft/trash) |

Admin product DTO adds `status`, `image_id`, `gallery_ids`; `categories` = all assigned ids.

Media: attachment image ids only (no upload endpoint here). Removing gallery ids does not delete Media Library files.

Publish requires: non-empty `name_fa`, valid `price_toman` (incl. 0), ≥1 category with active path, `primary_category_id` ∈ categories (default first).

## Revision / cache

`catalog_revision` in settings / `GET /config` increments on effective product/category changes. Public transient keys include revision + filters. Hooks invalidate outside REST writes.

## Seed (opt-in)

```bash
sh scripts/seed-catalog.sh
sh scripts/seed-catalog.sh --cleanup
```

Marks `_c24_demo_seed`. No tables/QR. Idempotent; cleanup only demo-marked rows without non-seed dependents.

## Task 32: category images

Public category DTO adds nullable `image` with the existing media DTO shape. Admin DTO also adds nullable `image_id`. Category POST/PATCH accepts `image_id`: an existing image attachment ID, or null to clear. Omission in PATCH preserves it. External URLs/non-image/missing IDs are rejected; existing catalog capability and nonce gates apply. Stored in termmeta `_c24_category_image_id`; no custom-table migration. Effective writes invalidate catalog revision/cache.

The UI uses uploaded images first, then nine bundled real-photo defaults for the supplied Cafe24 categories. New unmatched categories use the generic coffee photograph until a manager chooses an appropriate image.

Runnable check: `docker compose exec -T wordpress php /scripts/check-category-images.php` (requires at least one existing local image attachment; all newly created test fixtures are cleaned).
