# کافه ۲۴ / Cafe 24

منوی آنلاین وردپرسی با رابط React. منطق سفارش، میز، نقش و گزارش در افزونه `cafe24-core` است تا با تعویض قالب از بین نرود.

## معماری

- `frontend/` — React + TypeScript + Vite (ورودی‌های `menu` / `staff` / `admin`)
- `wordpress/cafe24-theme/` — قالب وردپرس
- `wordpress/cafe24-core/` — افزونه PHP + REST
- دیتابیس: MySQL/MariaDB خود وردپرس
- Node فقط برای توسعه و build؛ روی هاست نهایی لازم نیست

## پیش‌نیازها

- Node.js 20+ (توسعه با Node 24 تأیید شد)
- Docker Desktop + Docker Compose
- PHP 8.2+ روی میزبان اختیاری است؛ syntax check می‌تواند داخل کانتینر WordPress اجرا شود

## راه‌اندازی محلی

```bash
cp .env.example .env
# WORDPRESS_ADMIN_PASSWORD را در .env مقداردهی کنید

npm --prefix frontend install
npm --prefix frontend run build

# یک‌بار: باینری WP-CLI (در git نیست)
curl -fsSL -o scripts/wp-cli.phar https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar

docker compose up -d
docker compose exec -e CAFE24_SITE_URL -e WORDPRESS_ADMIN_USER -e WORDPRESS_ADMIN_PASSWORD -e WORDPRESS_ADMIN_EMAIL wordpress sh /scripts/wp-setup.sh
```


URLها پس از setup:

| سطح | آدرس |
|---|---|
| منو | http://localhost:8080/ |
| گارسون | http://localhost:8080/staff/ |
| آزمایشگاه UI (فقط WP_DEBUG) | http://localhost:8080/ui-lab/ |
| مدیریت | http://localhost:8080/wp-admin/admin.php?page=cafe24 |
| سلامت API | http://localhost:8080/wp-json/cafe24/v1/health |

توقف:

```bash
docker compose down
```

حذف حجم‌های داده محلی:

```bash
docker compose down -v
```

## اسکریپت‌های frontend

از ریشه پروژه:

```bash
npm --prefix frontend run build      # typecheck + vite + sync به قالب/افزونه
npm --prefix frontend run typecheck
npm --prefix frontend run lint
npm --prefix frontend run dev        # فقط UI؛ API باید از origin وردپرس باشد
```

بررسی PHP، schema/auth و catalog:

```bash
sh scripts/check-php.sh
sh scripts/check-schema-auth.sh
sh scripts/check-catalog.sh
sh scripts/seed-catalog.sh
```

کلید QR: `docs/secrets-and-keys.md` — schema: `docs/database-schema.md` — catalog: `docs/catalog-api.md`

## فونت

فقط Yekan Bakh از `assets/fonts/yekan-bakh/` (وزن‌های 400/600/700/800). جزئیات در `task/specs/07-typography.md`.

## وضعیت اجرا

نتایج تسک‌ها در `task/results/`. تسک 01 فقط زیرساخت است؛ منو و سفارش هنوز پیاده نشده‌اند.
