# Secrets and keys (local / staging)

## CAFE24_TABLE_TOKEN_KEY

Used by OpenSSL AES-256-GCM to encrypt table QR tokens for reprint. Sodium is not required for new installs.

New ciphertext uses `gcm:` + base64(12-byte nonce | 16-byte tag | ciphertext). Key version stays 1; keys, token hashes and printed QR URLs are unchanged. Existing unprefixed secretbox records remain readable when sodium is available. Before removing sodium from an existing site, re-encrypt those records using the same key and plaintext tokens; never regenerate tokens or keys to migrate.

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

## VAPID (implemented Web Push)

The fresh installer generates a unique key pair in `cafe24-secrets.php` automatically.
For an existing WordPress site, run this once with PHP 8.2+ in the activated plugin directory:

```bash
php -r 'require "vendor/autoload.php"; echo json_encode(\Minishlink\WebPush\VAPID::createVapidKeys(), JSON_PRETTY_PRINT), PHP_EOL;'
```

Store the returned values privately in `wp-config.php` (never commit actual values):

```php
define('CAFE24_VAPID_PUBLIC_KEY', 'publicKey-from-generator');
define('CAFE24_VAPID_PRIVATE_KEY', 'privateKey-from-generator');
define('CAFE24_VAPID_SUBJECT', 'https://YOUR-DOMAIN');
```

Back up these keys with the database and QR key. Never regenerate on upgrade.
HTTPS, outgoing HTTPS/cURL and a real minute cron are required. Subscribe from
an authenticated staff device. iOS 16.4+ requires launching the installed Home Screen app.
Polling remains the live panel source of truth. Locked-device delivery must be
accepted on actual devices; OS/browser restrictions prevent guaranteed delivery.
