# بسته‌بندی و نصب کافه ۲۴

## ساخت ZIP

از ریشه پروژه:

```bash
sh scripts/package-zips.sh
```

خروجی:

- `dist/cafe24-theme.zip`
- `dist/cafe24-core.zip`
- `dist/checksums-sha256.txt`

Node و Composer روی هاست نهایی لازم نیستند؛ assetهای Vite داخل ZIP هستند.

## نصب محلی / staging

1. وردپرس با PHP 8.1+ و HTTPS ترجیحی
2. نصب/فعال‌سازی افزونه `cafe24-core` سپس تم `cafe24-theme`
3. تعریف `CAFE24_TABLE_TOKEN_KEY` در `wp-config.php` (۳۲ بایت خام به‌صورت base64) — فقط placeholder در `.env.example`
4. اختیاری: `CAFE24_VAPID_PUBLIC_KEY` / private برای Push
5. ساخت صفحات Menu / Staff با قالب‌های تم (یا اجرای `scripts/wp-setup.sh` در Docker)
6. نقش‌های کارکنان با capabilityهای `c24_*`؛ حساب مدیر وردپرس برای پنل admin

## بررسی‌ها

```bash
sh scripts/check-final.sh
```

جزئیات API و schema در `docs/catalog-api.md` و `docs/database-schema.md`.
