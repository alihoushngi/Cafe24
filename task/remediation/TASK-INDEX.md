# فهرست اصلاحات کافه۲۴

وضعیت‌ها با اجرای واقعی به‌روز شوند؛ این فایل ادعای انجام کار نیست.

| تسک | پرامپت | پوشش بازبینی | پیش‌نیاز | وضعیت |
|---|---|---|---|---|
| F01 | [سبد، ارسال بدون تکرار و مسیرهای مشتری](prompts/F01-customer-order-recovery.md) | R01، R09، R10، بخش مشتری R13 | ندارد | Done |
| F02 | [تراکنش رویداد و feed بدون گم‌شدن](prompts/F02-atomic-events-feed.md) | R07، R15 | F01 | Done |
| F03 | [پنل عملیاتی و تاریخچه کامل گارسون](prompts/F03-staff-workflows.md) | R02، بخش گارسون R13 | F02 | Done |
| F04 | [مدیریت واقعی محصول، تصویر و دسته](prompts/F04-catalog-admin.md) | R03، R04 | F03 | Done |
| F05 | [سفارش، تسویه، میز، QR و نظر در مدیریت](prompts/F05-admin-operations-qr.md) | R11، R14، بخش مدیریت R13 | F04 | Partial |
| F06 | [گزارش معتبر و داشبورد قابل استفاده](prompts/F06-reports-dashboard.md) | R05، R12 | F05 | Done |
| F07 | [ارسال واقعی Web Push و صف قابل بازیابی](prompts/F07-web-push-delivery.md) | R06 | F02، F03، F06 | Partial |
| F08 | [PWA، مسیر نصب و رفتار آفلاین امن](prompts/F08-pwa-paths.md) | R08 | F07 | Partial |
| F09 | [آزمون کامل محصول، امنیت و طراحی](prompts/F09-regression-visual-security.md) | همه R01 تا R15؛ شکاف‌های QA قبلی | F01 تا F08 | Partial |
| F10 | [نصب تمیز، ارتقا، بازیابی و تحویل قابل بررسی](prompts/F10-packaging-final-audit.md) | همه Rها؛ شکاف نصب/restore و گزارش‌های قبلی | F09 | Partial |

برای پوشش R13 سه مرحله F01/F03/F05 همگی لازم‌اند. F09 تمام نیازهای نسخه اول را نیز تطبیق می‌دهد؛ رفع۱۵ یافته به‌تنهایی اثبات تکمیل کل محصول نیست.
