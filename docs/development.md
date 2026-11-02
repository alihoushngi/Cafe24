# توسعه محلی کافه ۲۴

## چرخه کار

1. وابستگی‌های frontend را نصب و build کنید.
2. یک‌بار `scripts/wp-cli.phar` را دانلود کنید (در git نیست).
3. استک Docker را بالا بیاورید (`db` + `wordpress`).
4. `scripts/wp-setup.sh` را داخل کانتینر wordpress اجرا کنید.
5. صفحه منو باید نام کافه و وضعیت واقعی اتصال `/cafe24/v1/health` را نشان دهد.

## همسانی origin

Vite dev server فقط برای UI است. درخواست‌های REST باید به همان origin وردپرس بروند (`http://localhost:8080`). CORS wildcard عمداً فعال نیست.

برای توسعه با asset داغ می‌توان بعداً proxy هم‌مبدأ اضافه کرد؛ در تسک 01 build همگام‌شده کافی است.

## فونت

فایل‌های WOFF2 از `assets/fonts/yekan-bakh/` هنگام build به خروجی قالب و افزونه کپی می‌شوند. مسیر Downloads یا سورس خام در CSS production نماند.

## Schema / auth (task 03)

پس از بالا آمدن استک:

```bash
sh scripts/check-php.sh
sh scripts/check-schema-auth.sh
```

Migration در activation و `plugins_loaded` (versioned) اجرا می‌شود. جداول با `$wpdb->prefix` ساخته می‌شوند؛ deactivation/uninstall داده را حذف نمی‌کنند.

کلید QR: `docs/secrets-and-keys.md` — schema: `docs/database-schema.md`.

## Catalog (task 04)

```bash
sh scripts/check-catalog.sh
sh scripts/seed-catalog.sh          # opt-in demo data
sh scripts/seed-catalog.sh --cleanup
```

قرارداد: `docs/catalog-api.md`.

## Tables / sessions (task 05)

```bash
sh scripts/check-tables.sh
sh scripts/seed-tables.sh
```

نیازمند `CAFE24_TABLE_TOKEN_KEY` معتبر.

## داده نمونه

در این مرحله seed خودکار وجود ندارد. seed فقط در تسک‌های بعدی و به‌صورت opt-in اضافه می‌شود.
