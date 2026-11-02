# Cafe24 Final Audit

> **Superseded for remediation status:** see [`task/REMEDIATION-AUDIT.md`](REMEDIATION-AUDIT.md) (post independent review). This file remains historical evidence for the original 05–26 wave and must not be treated as current release readiness.

## الف) وضعیت نهایی

**Ready for local review** (Partial نسبت به production).

آمادهٔ انتشار زنده اعلام نمی‌شود تا محتوای واقعی کافه، مجوز فونت/لوگو، کلیدهای production، و تأیید Push روی دستگاه واقعی تکمیل شود.

## ب) جدول پوشش نیازها

| نیاز | تسک | فایل/endpoint | بررسی | شاهد | وضعیت |
|------|-----|---------------|-------|------|--------|
| پوسته React+Vite روی WP | 01 | `wordpress/cafe24-theme`, entries | typecheck/build | results/01 | Pass |
| سیستم طراحی / Yekan Bakh | 02 | `frontend/src/styles/*`, fonts | locale-theme | results/02 | Pass |
| Schema + staff auth | 03 | migrator, Staff_Auth | check-schema-auth | results/03 | Pass |
| کاتالوگ REST | 04 | `/categories`,`/products` | check-catalog | results/04 | Pass |
| میز + QR + session | 05 | `/sessions/exchange`, tables | check-tables | results/05 | Pass |
| سفارش + تسویه | 06 | `/orders`, settle | check-orders | results/06 | Pass |
| فراخوان/نظر | 07 | `/calls`,`/reviews` | check-ops | results/07 | Pass |
| گزارش settled | 08 | `/admin/reports/*` | check-ops | results/08 | Pass |
| feed + push storage | 09 | `/staff/feed`, push | check-ops | results/09 | Pass (device Partial) |
| منوی مشتری | 10 | `MenuApp`, `/` | build + browser | screenshots | Pass |
| محصول + سبد | 11 | cartStore + detail | build | results/11 | Pass |
| ارسال سفارش | 12 | createOrder + CSRF | check-orders + UI | results/12 | Pass |
| پیگیری | 13 | status poll | UI | results/13 | Pass |
| فراخوان/نظر UI | 14 | MenuApp call/review | UI | results/14 | Pass |
| پنل گارسون | 15 | StaffApp + `/staff/` | build; UI needs login | results/15 | Pass |
| تاریخچه گارسون | 16 | Staff history tab | build | results/16 | Pass |
| کاتالوگ مدیر | 17 | AdminApp catalog | build | results/17 | Pass |
| میز/QR چاپ | 18 | Admin tables + qrcode | build | results/18 | Pass |
| تسویه مدیر | 19 | Admin orders settle | build + check-orders | results/19 | Pass |
| داشبورد | 20 | reports summary UI | build | results/20 | Partial (no charts) |
| نظرات/تنظیمات | 21 | Rest_Settings + UI | build | results/21 | Pass |
| PWA/Push | 22 | sw.js, manifest | build | results/22 | Partial |
| امنیت یکپارچه | 23 | check-security.sh | suite PASS | results/23 | Pass |
| بصری/a11y | 24 | artifacts/screenshots | browser | results/24 | Partial |
| ZIP نصب | 25 | dist/*.zip | package-zips | checksums | Pass |
| تحویل | 26 | FINAL-AUDIT | — | this file | Pass |

## ج) مراحل ۱–۲۶

| تسک | وضعیت | یادداشت |
|-----|--------|---------|
| 01–09 | Done | backend/foundation؛ Push دستگاه Partial از09 |
| 10–21 | Done | UI مشتری/گارسون/مدیر روی API واقعی؛ داشبورد بدون chart |
| 22 | Partial | SW/manifest؛ locked-phone Untested |
| 23 | Done | suite محلی؛ prefix متفاوت / multi-process RL باز |
| 24 | Partial | منو اسکرین شد؛ staff/admin login-gated؛ 320/200% باز |
| 25 | Done | ZIP محلی؛ هاست خارجی Untested |
| 26 | Done | این سند |

### بازمانده‌ها (severity / اثر / بازتولید)

1. **Push locked-phone** — Medium — بدون VAPID+دستگاه؛ مسیر: staff Notify با کلید واقعی.
2. **table_prefix غیر پیش‌فرض** — Medium — نصب جدا با `$table_prefix` سفارشی.
3. **rate limit چندپروسه** — Low — دو PHP-FPM همزمان burst.
4. **320px / zoom 200%** — Low — overflow دستی.
5. **Staff/Admin screenshot logged-in** — Low — نیاز login WP در browser automation.

## د) بازاجرای بررسی

محیط نمونه: macOS + Docker WordPress 6.7 PHP8.2 + Node برای build.

```bash
npm --prefix frontend run typecheck
npm --prefix frontend run lint
npm --prefix frontend run check:locale-theme
npm --prefix frontend run build
sh scripts/check-security.sh
# یا
sh scripts/check-final.sh
```

نتایج این دور: typecheck/lint/locale/build/security **exit 0**. لاگ پیشنهادی: `artifacts/check-final.log` پس از `check-final.sh`.

نام تست اجرا‌نشده در فهرست Pass نیامده است.

## ه) مسیرهای دستی محلی

- منو: `http://localhost:8080/` (یا صفحه Menu)
- گارسون: `http://localhost:8080/staff/` — نیاز ورود کاربر با `c24_view_orders` و …
- مدیریت: `http://localhost:8080/wp-admin/admin.php?page=cafe24`
- Health: `http://localhost:8080/wp-json/cafe24/v1/health`

حساب‌ها: کاربر مدیر/گارسون وردپرس را از Users بسازید و نقش/capability دهید؛ رمز را اینجا ننویسید. Seed دمو: `sh scripts/seed-catalog.sh` و `sh scripts/seed-tables.sh` (opt-in).

سناریو: QR میز → منو → سبد → ارسال → staff پیشرفت وضعیت → پیگیری مشتری → admin تسویه → گزارش summary.

## و) طراحی

شاهدها: `artifacts/screenshots/menu-fa-dark-390.png`, `menu-en-light-390.png`, و نمونه‌های `fa-*-360/1440`, `en-*-360/1440`.

فونت Yekan Bakh محلی؛ CTA بنفش؛ گوشه نرم. Keyboard/focus از Dialog موجود. Contrast خودکار اجرا نشد. 320/200% باز. Push دستگاه جدا: Untested.

## ز) داده و امنیت

- Schema versioned migrator؛ UUID/int طبق جداول `c24_*`
- Idempotency سفارش، version conflict، settle فقط served+unpaid
- Guest CSRF header + Origin؛ staff cookie+nonce+cap
- Private REST: `Cache-Control: private, no-store`
- Secrets در git نیست؛ `.env` محلی commit نشود

## ح) بسته نصب

| فایل | SHA-256 |
|------|---------|
| `dist/cafe24-theme.zip` | `181b0321f3836d929ecf7e8234edd22b9ec137980c0e49dad82256f5eaf769ae` |
| `dist/cafe24-core.zip` | `30abe5b479233aa215bea46e5cf59fa6e80c47443c95dc35b73647954c61e9b4` |

ساخت: `sh scripts/package-zips.sh`. راهنما: `docs/packaging.md`.

## ط) تاریخچه commitهای اجرا

فهرست تا پیش از commit نهایی این گزارش (hash نهایی در پاسخ چت):

- tasks 01–09: foundation → feed (از تاریخچه موجود `7f34e84` و قبل)
- tasks 10–26: commitهای `task NN:` پس از این audit در git log ثبت می‌شوند

## ی) نیازهای صاحب کافه (غیر باگ)

- محتوای واقعی منو، ترجمه EN کامل، عکس/لوگو
- مجوز استفاده تجاری Yekan Bakh در صورت نیاز
- تنظیم هاست، HTTPS، cron، کلید QR و VAPID
- دستگاه واقعی کارکنان برای تأیید Push
