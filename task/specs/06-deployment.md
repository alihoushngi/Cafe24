# ساخت و استقرار

## محیط هدف
WordPress نسخه پشتیبانی‌شده هنگام اجرا، PHP 8.2 یا جدیدتر پشتیبانی‌شده، MySQL 8+/MariaDB 10.6+ با InnoDB، HTTPS؛ نسخه‌های دقیق روی محیط واقعی ثبت شوند. PHP extensionهای لازم مخصوصاً OpenSSL AES-256-GCM برای QR (بدون نیاز به sodium در نصب تازه) و نیازهای کتابخانه Push بررسی شوند. منابع پیشنهادی هاست شروع ۵GB دیسک، حدود ۲GB RAM در صورت تخصیص واقعی و بکاپ خارجی؛ ظرفیت نهایی با load test. Node فقط توسعه/ساخت، نه زمان اجرای سایت.

## ساختار خروجی پیشنهادی
- frontend/: سورس مشترک React/TypeScript، ورودی public و staff و admin مجزا، CSS tokens و locale.
- wordpress/cafe24-theme/: فایل‌های واقعی قالب شامل style.css با header، index.php، functions.php، template صفحه menu/staff و fallback قابل فهم در نبود افزونه.
- wordpress/cafe24-core/: فایل اصلی افزونه با header، PHP سرویس‌ها، REST، migrations، capabilities و vendor موردنیاز.
- dist/cafe24-theme.zip و dist/cafe24-core.zip: خروجی build قابل نصب؛ dist تولیدی و قابل بازسازی.
- build manifest واقعی Vite توسط PHP خوانده و entryهای لازم enqueue شوند؛ asset path/hash hardcode نشود. admin bundle فقط صفحات افزونه، staff فقط صفحه staff.
- tests/، scripts/ و docs/ برای checkهای حداقلی و نصب؛ ساختار موجود در صورت کفایت حفظ شود.

## توسعه
محیط واقعی وردپرس محلی با wp-env یا Docker Compose ساده؛ یک روش مستند کافی است. Vite dev server می‌تواند assetها را بدهد ولی API و cookie هم‌مبدأ از وردپرس باشند؛ CORS wildcard برای راحتی توسعه مجاز نیست. preview صرف React اختیاری و برچسب demo؛ پذیرش end-to-end روی WordPress واقعی.
داده نمونه opt-in: نام و توضیح دو زبان، حداقل ۴ دسته ریشه، ۲ زیردسته، ۱۲ محصول با موجود/ناموجود و عکس مجاز یا placeholder مشخص، ۴ میز. seed idempotent؛ کاربر مدیر/گارسون آزمایشی با رمز environment، بدون credential ثابت در repository.

## نصب
۱. backup و staging؛ بررسی PHP/DB/extensions/HTTPS و permalink.
۲. تولید CAFE24_TABLE_TOKEN_KEY با روش امن مستند در wp-config/env؛ backup امن جداگانه. فقدان کلید fail واضح؛ تغییر بدون migration QRها را ناخوانا می‌کند.
۳. نصب و فعال‌سازی افزونه، اجرای migration، ایجاد role/cap؛ بدون seed خودکار.
۴. نصب قالب و تعیین صفحات منو/گارسون و صفحه اصلی با اقدام آگاهانه؛ صفحه اصلی سایت موجود را بی‌اجازه عوض نکن.
۵. ایجاد حساب‌های واقعی با حداقل مجوز، واردکردن اطلاعات واقعی و تنظیم open/closed.
۶. تعریف VAPID keys خارج repository؛ تولید/ارسال Push صرفاً با کتابخانه استاندارد. private key در build frontend نباشد.
۷. تنظیم cron واقعی هاست برای پردازش کوتاه صف از طریق WP-CLI یا ابزار مجاز هاست هر دقیقه در صورت پشتیبانی. WP-Cron تنها، وابسته به ترافیک است؛ این محدودیت واضح. پردازش bounded و lockدار، retry محدود با backoff و max attempts؛ Push best effort و polling مرجع عملیاتی است.
۸. exclude صفحات staff، پنل، session، orders، calls، reviews mutation، QR payload و bootstrap خصوصی از cache؛ public catalog جدا.
۹. تنظیم سرویس‌ورکر با scope دقیق و بدون تصاحب wp-admin یا سایت‌های زیرپوشه همسایه. نیاز به فایل root را با rewrite وردپرس یا endpoint JavaScript معتبر و scope مجاز حل کن؛ فایل در root هاست بی‌اجازه ننویس.
۱۰. تست QR چاپی واقعی، سفارش، notification، بکاپ و restore پیش از شروع.

## PWA و اعلان
manifest نام/آیکن/رنگ و start_url بدون توکن میز، display standalone. scope محدود به صفحات کافه؛ staff و public رفتار روشن داشته باشند. SW فقط assets versioned و offline shell عمومی؛ API حساس و HTML sessionدار network-only و no-store. WP login و admin cache نشوند. offline سفارش ثبت نکند؛ سبد محلی حفظ و پیام اتصال نشان دهد.
iOS برای Web Push محیط/نسخه سازگار و معمولاً نصب Home Screen لازم دارد؛ Android هم permission و محدودیت باتری دارد. اجازه در پاسخ به اقدام کاربر، نه لود اولیه. هر delivery یک event ID و notification tag برای جلوگیری از تکرار؛ notificationclick به پنل مجاز بدون token/private payload. دستگاه قفل باید واقعاً آزمایش شود.

## تحویل و بازگشت
ZIP بدون node_modules، .env، task references، رمز، فایل تست یا سورس حجیم غیرضروری؛ vendor تولیدی Push و licenseهای لازم داخل افزونه. مهاجرت غیرمخرب؛ rollback فایل‌ها سازگاری schema را در نظر بگیرد و حذف داده نکند. غیرفعال‌سازی افزونه داده حفظ؛ افزونه غایب سایت خطای fatal ندهد.
بکاپ روزانه DB + uploads، نسخه‌های هفتگی خارج هاست، secret backup جدا؛ retention نهایی با صاحب کافه. restore روی staging آزمایش شود. secrets در فایل عمومی یا zip تحویل قرار نگیرند. مسیر پرداخت آینده فقط راهنمای واحد تومان/ریال، idempotency تراکنش و تأیید سمت درگاه؛ درگاه نمایشی یا پرداخت زنده در نسخه اول نساز.

## بسته‌بندی فونت پروژه
فونت اصلی Yekan Bakh از `assets/fonts/yekan-bakh/`؛ شرح در `task/specs/07-typography.md`. فایل‌های WOFF2 مورد استفاده و FontLicense.txt باید همراه assets خروجی نصب‌شدنی قرار گیرند و با URL تولیدی manifest/base وردپرس بارگذاری شوند؛ مسیر سورس یا Downloads در CSS خروجی نماند. آرشیو اصلی، PDF مجوز و وزن‌های استفاده‌نشده لازم نیست در bundle عمومی قرار گیرند. فونت به‌عنوان فونت آزاد معرفی نشود و مقدار لایسنس ساختگی نوشته نشود.
