# Cafe24 1.0.0 — delivery audit

> Hosting compatibility update (task 27): mandatory sodium replaced by OpenSSL AES-256-GCM. Packages rebuilt and fresh HTTP install + QR/session checks passed with sodium absent. Current checksums and limitations: `task/results/27.md`. The original checksums below describe the prior build, not current dist output.

نسخهٔ قابل نصب روی هاست لینوکس آماده است. این گزارش جایگزین ادعای تست روی هاست/گوشی واقعی نیست. نصب و جریان تجاری روی محیط مستقل Docker از فایل‌های تحویل‌شده آزمایش شده‌اند.

## خروجی‌ها

- `dist/installer.php` + `dist/cafe24-site.zip`: نصب تازه؛ وردپرس رسمی 7.1.4، قالب، افزونه، کتابخانه Push و راه‌انداز احرازشده.
- `dist/cafe24-theme.zip` + `dist/cafe24-core.zip`: نصب/ارتقا از پنل وردپرس موجود؛ قالب به افزونه نیاز دارد.
- `dist/INSTALL-FA.md`: نصب، SSL، Cron، کاربران گارسون، QR، پشتیبان‌گیری و بازیابی.
- `dist/INSTALLATION-KEY.txt`: کلید محلی نصب؛ آپلود نشود. مقدار عمداً در گزارش نیست.
- `dist/checksums-sha256.txt`: هش کامل چهار فایل قابل نصب.

فضای پیشنهادی هاست: ۵ گیگابایت؛ شروع عملی ۲ گیگابایت با حداقل ۵۰۰ مگابایت فضای آزاد هنگام بازکردن ZIP. PHP 8.2/8.3، InnoDB، SSL، Cron و افزونه‌های PHP طبق راهنما. Node روی هاست لازم نیست.

## امکانات موجود

| بخش | تحویل |
|---|---|
| منو | فارسی/انگلیسی، RTL/LTR، روشن/تیره/سیستم، فونت Yekan Bakh، جست‌وجوی تأخیردار، صفحه‌بندی |
| کاتالوگ | دسته و زیردسته، نام/شرح دوزبانه، قیمت تومان، موجودی، تصویر اصلی/گالری، مرتب‌سازی، پیش‌نویس/انتشار/بایگانی، Media Library |
| نمایش محصول | باتم‌شیت، گالری، تعداد، یادداشت؛ URL قابل بازگشت و بازخوانی |
| میز | ایجاد/ویرایش/غیرفعال‌سازی، QR اختصاصی PNG و چاپ A4، چرخش توکن، نشست‌ها و ابطال |
| سبد و سفارش | ذخیره محلی، تأیید میز/مبلغ، قیمت سرور، کنترل تغییر قیمت/موجودی، idempotency، بازیابی نتیجه نامعلوم، پیگیری و سابقه نشست |
| فراخوان | ثبت و جلوگیری از فراخوان فعال تکراری، دریافت/بستن از پنل گارسون |
| گارسون | ورود وردپرس و نقش محدود، پنل زنده ۵ثانیه‌ای با backoff، جزئیات/یادداشت/زمان‌خط، وضعیت و لغو، تاریخچه با فیلتر تاریخ/میز، خروج، Push/PWA |
| مدیر | کاتالوگ/میز/سفارش/نظر/تنظیمات، تغییر وضعیت/لغو سفارش، تسویه حضوری نقد/کارت‌خوان/سایر |
| گزارش | فروش تسویه‌شده جدا از مبلغ سفارش، شمار سفارش/اقلام، محبوب/کم‌سفارش با صفرها، ساعت شلوغ به وقت تهران، بازه/میز و CSV |
| نظرات | امتیاز و متن، میز/تاریخ/ساعت، فیلتر و تأیید/رد مدیر |
| اعلان | VAPID خودکار در نصب تازه، outbox اتمیک، retry محدود، lease recovery و fencing، حذف اشتراک منقضی، محدودسازی endpoint و DNS pinning |
| نصب | بررسی SHA-256، کلید نصب، قفل، جلوگیری از overwrite/traversal، ساخت secrets یکتا، نصب استاندارد DB/admin، راه‌اندازی یک‌کلیکی |

پرداخت آنلاین مطابق دامنهٔ درخواست فعلی پیاده نشده؛ تسویه حضوری موجود است. دادهٔ نمونه، قیمت فرضی و عکس ساختگی به بستهٔ نصب تازه وارد نمی‌شود. اطلاعات و تصاویر واقعی کافه را مدیر وارد می‌کند.

## طراحی

دو تصویر ارسالی فقط مرجع بصری بوده‌اند: سطح روشن، خطوط ظریف، دکمه بنفش، کارت تصویر و قیمت، ناوبری پایین، سبد خط‌چین، باتم‌شیت و مراحل پیگیری. نسخه تیره و دسکتاپ بر همین زبان ساخته شده‌اند. تصویر/محتوای واقعی محصولات از مالک دریافت نشده؛ برای محصول بدون عکس، placeholder مشخص نمایش داده می‌شود. ادعای تطابق پیکسلی همه صفحات با دو تصویر مطرح نیست.

## آزمون‌های اجراشده

| آزمون | نتیجه / مدرک |
|---|---|
| `sh scripts/check-release.sh` | PASS؛ typecheck، lint، locale/theme، build، PHP syntax و همه domain/security checks؛ `artifacts/check-release.log` و `artifacts/check-remediation.log` |
| `node scripts/check-client.mjs` | PASS؛ cart، intent واقعی TS، اتصال intent به نشست/میز، legacy، تاریخ تهران/DST/rollover، REST ساده و زیرپوشه |
| `node frontend/src/ui/check-a11y.mjs` | PASS؛ شناسه یکتا، describedby، کنترل تعداد غیرفعال |
| `node scripts/check-service-worker.mjs` | PASS؛ JavaScript واقعی HTTP، جداسازی کش، عدم کش REST/QR/private، offline 503، محدودیت مقصد اعلان |
| `scripts/check-concurrency.php` | PASS؛ پردازش‌های مستقل PHP/MySQL، event با ID کوچک و commit دیرهنگام گم نمی‌شود؛ ۳۲ rate request دقیقاً ۲۰ مجاز/۱۲ محدود؛ ۸ ارسال یک سفارش؛ بازیابی همان سفارش؛ ۸ تسویه یک پرداخت ۴۸۰۰۰ |
| `scripts/check-push.php` | PASS؛ outbox/rollback، retry/backoff، crash/lease/fencing، سقف ۸ تلاش، آدرس خصوصی/رزروشده، TLS و DNS pinning و منع redirect/proxy؛ transport تزریقی، نه رسید گوشی |
| `scripts/check-reports.php` | PASS؛ مبلغ/تعداد/ساعت/CSV؛ محصول فروخته‌شدهٔ ۱۰۱ام در کم‌سفروش‌ها صفر فرض نمی‌شود |
| نصب مستقل non-`wp_` | PASS؛ استخراج HTTP، نصب DB/admin واقعی، setup احرازشده، منو/health، SW خام، PNG و قفل installer؛ `artifacts/check-install-final.log` |
| ارتقای ZIP و بازیابی واقعی | PASS؛ schema1 به2 با `oldqa_`، حفظ محصول/دسته/سفارش/قیمت/QR/uploads، restore واقعی DB+فایل+کلید و re-upgrade؛ `artifacts/check-upgrade-restore-final.log` |
| همه PHP domain checks روی `cafeqa_` | PASS؛ از ZIP مستقل، بدون mount کد؛ `artifacts/check-prefix-release.log` |
| بررسی ZIP | PASS integrity؛ فاقد DB/config/credentials/site secrets/maps/node_modules؛ `artifacts/release-ui/bundle-audit.json` |

## آزمون مرورگر

- منو: fa/en × light/dark × عرض 320/360/390/768/1440؛ ۲۰ تصویر و `matrix.json`.
- مدیر و گارسون با ورود واقعی: هرکدام fa/en × light/dark × عرض 320/390/768/1440؛ ۳۲ تصویر و `panels-matrix.json`.
- همه تب‌های مدیر در 320 بررسی شدند؛ محتوای خود پنل overflow ندارد. WordPress core در فارسی یک overflow یک‌پیکسلی مربوط به ناحیه مخفی a11y دارد؛ CSS جهانی آن دستکاری نشده است.
- فونت computed هر سه سطح Yekan Bakh بود. Escape و بازگشت فوکوس dialog در بررسی اجزا کنترل شد.
- جریان مرورگر روی QA مستقل: QR میز، سبد یک لاتهٔ دمو، یادداشت، تأیید، ثبت سفارش، refresh بدون گم‌شدن سفارش، فراخوان، دریافت گارسون، accepted/preparing/served، بستن فراخوان، نظر، تسویه و گزارش دقیق ۱۸۰۰۰۰ تومان.
- تصاویر کلیدی: `customer-order-created.png`، `customer-review.png`، `admin-sales-after-order.png` و `final-menu-fa-390.png`.
- دادهٔ آزمایشی فقط در محیط QA/توسعه بوده؛ داخل بسته نیست. محیط QA دورریختنی برای آزمون نصب نهایی از نو ساخته شد.

## اندازه و محدودیت‌های پذیرش

JS اولیه gzip اندازه‌گیری‌شده: منو 65280 بایت، گارسون 56900 بایت، مدیر 74541 بایت. فایل اندازه‌گیری نام chunkهای دقیق را دارد. هدف منو کمتر از100KiB است. این اندازه، ادعای LCP/INP یا ظرفیت هم‌زمان نیست.

موارد نیازمند محیط واقعی، بدون ادعای PASS:

1. دریافت Push روی گوشی قفل و iOS Home Screen؛ VAPID و زیرساخت تحویل پیاده و کلیدها خودکار تولید می‌شوند، دستگاه واقعی در دسترس نبود.
2. SSL، دسترسی خروجی Push، rewrite، Cron هر دقیقه، محدودیت‌های هاست و کش/CDN دامنهٔ نهایی.
3. بزرگ‌نمایی واقعی200٪: کلید بزرگ‌نمایی ابزار مرورگر viewport را تغییر نداد؛ این آزمون PASS اعلام نمی‌شود.
4. Lighthouse و Core Web Vitals میدانی/p75، تست reader واقعی و گواهی WCAG اجرا نشده‌اند؛ اهداف در `docs/RELEASE.md` آمده‌اند.
5. عکس/قیمت/ترجمه واقعی و مجوز فونت روی دامنه را مالک تکمیل می‌کند.

## Git و بازتولید

تغییرات محلی commit می‌شوند؛ مطابق تصمیم کاربر push انجام نمی‌شود. `docs/RELEASE.md` فرمان‌های ساخت، منابع رسمی WordPress و آزمون مستقل را دارد. ZIPها و اسرار/دادهٔ QA در Git نیستند؛ سورس و مدارک بصری در تاریخچه‌اند. گزارش‌های قدیمی برای تاریخچه حفظ شده‌اند؛ وضعیت جاری همین گزارش است.

## بررسی نهایی بسته

مالکیت فایل secret در fixture بازیابی برای اجرای Apache اصلاح شد؛ health زیرپوشه از HTTP نیز 200 است. تست restore اکنون مالکیت و health HTTP را هم کنترل می‌کند، تا موفقیت CLI به‌تنهایی کافی نباشد.

SHA-256 خروجی نهایی:

```text
3209813ceb90676e5180065895940c059e3a9e0b3efbd9264d0af46fe808f9a5  installer.php
7f8dad8f044b50e6562a37b2f27cf5f345b3519f30c279929eaac729e337c785  cafe24-site.zip
9df92d99152c33f3176824892015c428940c8c07dda5e8e2e8dee396ee37fc10  cafe24-theme.zip
e14b442c9551b74bcd75839729916dc56780c247151b2dad6c3213c941e6228f  cafe24-core.zip
```
