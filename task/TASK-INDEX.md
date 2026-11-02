# فهرست و ترتیب تسک‌ها

این جدول ترتیب تاریخی۲۶ تسک اولیه است؛ نتایج اجرا در results/NN.md هستند و بازبینی مستقل چند Done را رد کرده است. مسیر جاری: [فهرست۱۰ تسک اصلاحی](remediation/TASK-INDEX.md) و [پرامپت batch](remediation/START-HERE.md). وضعیت پذیرش از [بازبینی مستقل](INDEPENDENT-REVIEW.md) و شواهد اصلاحات تعیین شود.

| شماره | تسک / پرامپت | پیش‌نیاز |
|---|---|---|
| 01 | [زیرساخت واقعی قالب، افزونه و محیط توسعه](prompts/01-foundation.md) | ندارد |
| 02 | [سیستم طراحی، زبان‌ها، تم‌ها و اجزای پایه](prompts/02-design-system.md) | 01 |
| 03 | [مدل داده، مهاجرت، نقش‌ها و نشست امنیتی](prompts/03-schema-auth.md) | 01، 02 |
| 04 | [کاتالوگ دو‌زبانه و API مدیریت محصول و دسته](prompts/04-catalog-api.md) | 03 |
| 05 | [میزها، QR امن و نشست مشتری](prompts/05-tables-sessions.md) | 03، 04 |
| 06 | [ثبت اتمیک سفارش، وضعیت‌ها و تسویه حضوری](prompts/06-orders-api.md) | 04، 05 |
| 07 | [فراخوان گارسون و نظر کافه سمت سرور](prompts/07-calls-reviews-api.md) | 05، 06 |
| 08 | [گزارش فروش، سفارش و محصولات با محاسبه درست](prompts/08-reports-api.md) | 06، 07 |
| 09 | [همگام‌سازی گارسون و Web Push قابل بازیابی](prompts/09-staff-feed-push.md) | 06، 07 |
| 10 | [منوی اصلی، دسته‌های تو‌در‌تو و جست‌وجو](prompts/10-menu-ui.md) | 02، 04، 05 |
| 11 | [باتم‌شیت محصول، گالری و سبد پایدار](prompts/11-product-sheet-cart-store.md) | 10 |
| 12 | [سبد، بازبینی و ارسال ایمن سفارش](prompts/12-cart-submit.md) | 06، 11 |
| 13 | [پیگیری سفارش و سفارش‌های همان نشست](prompts/13-order-tracking.md) | 12 |
| 14 | [فراخوان گارسون و فرم نظر مشتری](prompts/14-call-review-ui.md) | 07، 10، 13 |
| 15 | [پنل زنده گارسون، سفارش‌ها و فراخوان‌ها](prompts/15-waiter-live-panel.md) | 09، 13، 14 |
| 16 | [تاریخچه سفارش‌های گارسون بر اساس میز و زمان](prompts/16-waiter-history.md) | 15 |
| 17 | [پوسته مدیریت و ویرایش محصول و دسته‌ها](prompts/17-admin-catalog-ui.md) | 04، 02، 16 |
| 18 | [مدیریت میزها، QR چاپی و ابطال نشست](prompts/18-admin-tables-qr-ui.md) | 05، 17 |
| 19 | [مدیریت سفارش‌ها و ثبت تسویه حضوری](prompts/19-admin-orders-settlement-ui.md) | 06، 17 |
| 20 | [داشبورد آمار فروش، ساعت‌ها و محصولات](prompts/20-admin-analytics-ui.md) | 08، 19 |
| 21 | [مدیریت نظرات، تنظیمات و سلامت سامانه](prompts/21-admin-reviews-settings.md) | 07، 09، 17، 20 |
| 22 | [PWA، اعلان واقعی و رفتار آفلاین](prompts/22-pwa-notifications.md) | 09، 15، 21 |
| 23 | [آزمون یکپارچه، امنیت و هم‌زمانی](prompts/23-integration-security.md) | 01 تا 22 |
| 24 | [بازبینی بصری، واکنش‌گرایی و دسترس‌پذیری](prompts/24-visual-accessibility-qa.md) | 23 |
| 25 | [بسته قابل نصب وردپرس و راهنمای استقرار](prompts/25-packaging-staging.md) | 23، 24 |
| 26 | [تحویل نهایی، راهنمای کارکنان و چک شروع کار](prompts/26-launch-handoff.md) | 25 |
