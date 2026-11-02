# Secrets and keys (local / staging)

## CAFE24_TABLE_TOKEN_KEY

Used by libsodium `secretbox` to encrypt table QR tokens for reprint.

- Length: **32 raw bytes**, stored as **base64**
- Generate (do not commit the value):

```bash
openssl rand -base64 32
```

- Define in `wp-config.php` or container env:

```php
define( 'CAFE24_TABLE_TOKEN_KEY', 'paste-base64-here' );
```

- Backup this key separately from the database. Rotating without a migration plan makes stored ciphertexts unreadable.
- Missing/invalid key must **not** invent a temporary key. QR encrypt/decrypt fails with `configuration_error`; public site and `/health` keep working.

## Local Docker

`.env` may set `CAFE24_TABLE_TOKEN_KEY`. Compose maps it into WordPress via `WORDPRESS_CONFIG_EXTRA` only when non-empty.

HTTP cookies without `Secure` are allowed **only** for documented localhost hosts (`localhost`, `127.0.0.1`, `::1`). Production must use HTTPS.

## VAPID (future Push — not implemented in task 03)

- Generate a VAPID key pair with a standard Web Push library when task 09/22 starts.
- Store **private** key only in server env / wp-config — never in frontend build, git, or GET settings forms.
- Public key may be exposed via a dedicated staff endpoint later.
- Until then, push is disabled; polling remains the operational path.
