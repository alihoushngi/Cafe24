# Cafe24 database schema (task 03)

Schema version option: `cafe24_schema_version` (current target: **1**).  
All tables use `$wpdb->prefix` (never hardcode `wp_`). Engine/charset follow WordPress (`InnoDB` + `$wpdb->get_charset_collate()`).

Timestamps are **UTC** `DATETIME`. Money columns are **unsigned integer toman**.

## Catalog (WordPress)

| Storage | Name | Notes |
|---|---|---|
| CPT | `c24_product` | Caps → `c24_manage_catalog`; REST under `cafe24/v1` (task 04) |
| Taxonomy | `c24_category` | Hierarchical; same capability |

### Product meta

| Key | Purpose |
|---|---|
| post_title | `name_fa` |
| `_c24_name_en` | optional English name |
| `_c24_description_fa` / `_c24_description_en` | plain text |
| `_c24_price_toman` | integer toman; **0 allowed**; absent when unset (draft) |
| `_c24_available` | `1`/`0` |
| `_c24_sort_order` | int |
| `_c24_primary_category_id` | must be one of assigned terms |
| `_c24_gallery_ids` | JSON array of attachment ids (max 8) |
| `_c24_search_norm` | normalized search blob |
| featured image | primary image attachment |

### Category term meta

| Key | Purpose |
|---|---|
| term name | `name_fa` |
| `_c24_name_en`, `_c24_description_fa`, `_c24_description_en` | bilingual |
| `_c24_active` | `1`/`0` (inactive parent hides whole path publicly) |
| `_c24_sort_order` | int |

See `docs/catalog-api.md` for REST DTO and primary-category public behavior.

## Operational tables

### `{prefix}c24_tables`
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED AI PK | |
| label | VARCHAR(191) | Display label |
| token_hash | CHAR(64) UNIQUE | SHA-256 of opaque token |
| token_ciphertext | TEXT | OpenSSL AES-256-GCM (`gcm:` + base64 nonce\|tag\|cipher); legacy unprefixed secretbox readable with sodium |
| token_key_version | SMALLINT UNSIGNED | Default 1 |
| active | TINYINT(1) | Default 1 |
| created_at / updated_at | DATETIME | UTC |

### `{prefix}c24_sessions`
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED AI PK | |
| table_id | BIGINT UNSIGNED INDEX | Soft reference to table |
| secret_hash | CHAR(64) UNIQUE | SHA-256 of session secret |
| expires_at | DATETIME INDEX | |
| revoked_at | DATETIME NULL | |
| created_at | DATETIME | |

### `{prefix}c24_orders`
Unique `(session_id, idempotency_key)`, unique `public_code`.  
Indexes: `(table_id, created_at)`, `(status, created_at)`, `(payment_status, created_at)`.  
`total_toman` INT UNSIGNED; `version` INT UNSIGNED.

### `{prefix}c24_order_items`
`product_id` nullable; snapshot names/prices; `quantity` SMALLINT UNSIGNED; `note` VARCHAR(300).

### `{prefix}c24_events`
Append-only timeline; indexes `(order_id, id)`, `(call_id, id)`.

### `{prefix}c24_settlements`
Unique `order_id`; `settled_at` indexed; method allowlisted in app layer.

### `{prefix}c24_calls`
Indexes `(table_id, status)`, `created_at`. Open-call uniqueness enforced later via row lock.

### `{prefix}c24_reviews`
Unique `session_id`; index `(status, created_at)`.

### `{prefix}c24_push_subscriptions`
Unique `endpoint_hash`; secrets never logged.

### `{prefix}c24_notification_deliveries`
Unique `(event_id, subscription_id)`; index `(status, next_attempt_at)`.

### `{prefix}c24_rate_limits`
PK `bucket_hash`; atomic upsert increments; `expires_at` for cleanup.

## Migration rules

- Version bump only after successful table verification.
- `GET_LOCK('cafe24_schema_migrate_lock')` prevents concurrent runs.
- Re-running migration is idempotent via `dbDelta` + version gate.
- Deactivation/uninstall do **not** drop tables or purge data.
- DDL is not transactional on MySQL/MariaDB; failures leave version unchanged.

## Related options

| Option | Purpose |
|---|---|
| `cafe24_schema_version` | DB schema |
| `cafe24_roles_version` | Role/capability sync |
| `cafe24_settings` | Brand/open/timezone/currency defaults |
