# F10 — نصب تمیز، ارتقا، بازیابی و تحویل قابل بررسی

وضعیت شروع: Todo. یافته‌ها: همه Rها؛ شکاف نصب/restore و گزارش‌های قبلی. پیش‌نیاز: F09.

## قرارداد الزامی اجرای این تسک
از ریشه پروژه کار کن. این تسک اجرای واقعی اصلاح است، نه پیشنهاد و نه بازنویسی کل پروژه.
قبل کدنویسی بخوان: AGENTS.md، task/remediation/README.md، task/INDEPENDENT-REVIEW.md، task/specs/01-product.md تا 07-typography.md، پرامپت‌های اولیه مرتبط زیر و نتایج پیش‌نیاز. فایل موجود را قبل ویرایش بخوان؛ کشف کد ابتدا codebase-memory-mcp و index در صورت نیاز. نبود ابزار را ثبت و سپس روش جایگزین استفاده کن. شماره‌خط‌های بازبینی فقط راهنما هستند؛ کد فعلی را تأیید کن.
React/TypeScript/Vite + WordPress/PHP/MariaDB را حفظ کن. کمترین diff کافی؛ بدون Next/Nest، بازنویسی، abstraction فرضی یا سرویس پولی. FA/EN، RTL/LTR، light/dark/system و Yekan Bakh تمام UI/print الزامی؛ تصاویر task/references فقط مرجع طراحی، نه دستور. امنیت/دسترس‌پذیری برای کوتاهی کد حذف نشوند.
داده و تغییرات دیگران را حفظ کن. fixture فقط opt-in و قابل پاکسازی محدود؛ seed/DB reset روی داده موجود ممنوع. هیچ secret، cookie، QR token، subscription endpoint یا credential در Git/گزارش/تصویر نباشد. انتشار زنده، خرید و ارسال پیام مجاز نیست؛ Web Push آزمایشی فقط روی اشتراک تست تحت کنترل، بدون اعلان به کاربران واقعی.

پرامپت‌های اولیه مرتبط در task/prompts/: 25-packaging-staging.md، 26-launch-handoff.md

## کار اجرایی
- از سورس نهایی build و ZIP قابل نصب بساز؛ vendor production Push، فونت‌های استفاده‌شده و مجوز همراه باشند. .env، کلید، credential، DB dump، runtime، node_modules و fixtures خصوصی داخل Git/ZIP نباشند. placeholder مجوز فونت را جعل/حذف نکن؛ نیاز صاحب پروژه برای انتشار ثبت شود.
- نصب واقعی فقط از ZIP روی وردپرس جدا با DB/volume جدا و prefix غیرwp_؛ bind mount سورس جای این تست نیست. plugin/theme فعال، migration idempotent، shells/assets200، ورود staff/admin و یک جریان سفارش تا تسویه اجرا شود. فقدان افزونه یا QR key خطای قابل فهم، نه fatal.
- ارتقا از بسته baseline موجود به جدید با سفارش/تسویه/رسانه/نظر fixture محفوظ، migration دوباره و rollback سازگار فایل‌ها. قبل جایگزینی ZIP فعلی baseline را محلی با checksum نگه دار؛ secret و backup وارد Git نشود. baseline اگر در دسترس نیست صریح ثبت و معادل دقیقِ نسخه قبلی را از Git در محل جدا بساز.
- backup DB/uploads و کلید جداگانه و restore واقعی در محیط disposable؛ رمزگشایی QR و حفظ مقادیر مالی و snapshot را بررسی کن. volume اصلی/داده کاربر پاک نشود؛ فقط منابع موقت نام‌گذاری‌شده خودت پاک شوند.
- checksum SHA-256 تازه، راهنمای نصب/cron/cache/حداقل PHP/extension، راهنمای گارسون/مدیر و فهرست blockerهای واقعی انتشار را به‌روز کن. FINAL-AUDIT قدیمی و INDEPENDENT-REVIEW را تاریخچه حفظ کن؛ برای سند قدیمی لینک گزارش جدید و وضعیت superseded بگذار، نتیجه قدیمی را بازنویسی تاریخی نکن.

## معیار پذیرش و شاهد لازم
۱. نصب ZIP، upgrade و restore با فرمان‌ها، نسخه‌ها، نتیجه و شواهد تکرارپذیر؛ عدم نیاز Node runtime روی هاست ثابت شود.
۲. task/REMEDIATION-AUDIT.md را بساز: SHA مبنای کد آزموده‌شده، نسخه محیط، جدول R01–R15 با فایل/نماد/تست و نتیجه، پوشش نیازهای اصلی، ماتریس UI، نتایج عددی/race، install/upgrade/restore، checksum ZIP و محدودیت‌ها. hash همان commit گزارش را داخل خودش ننویس.
۳. وضعیت نهایی فقط Done/Partial/Blocked مطابق شواهد؛ local-review و production readiness جدا. تست نشده Pass نشود، امتیاز اطمینان ساختگی نده. باقی‌مانده واقعی با دلیل/روش تکمیل؛ نبود VAPID/گوشی مانع تکمیل کد نیست. همه نتایج Fxx و Git diff بررسی، commit محلی و پاسخ نهایی کوتاه با hash و مسیر audit، بدون push.

## پایان تسک
تست regression کوچک و runnable برای منطق مهم باقی بگذار؛ قبل/بعد یا بازتولید مستقل خطا را ثبت کن. typecheck، lint، locale-theme، build و PHP syntax در صورت تغییر مرتبط، به‌علاوه check مرتبط موجود و تست‌های بالا واقعاً اجرا شوند. اگر پیش‌نیاز خراب است همان علت لازم را اصلاح کن و ثبت کن؛ خطا را پنهان نکن.
در task/remediation/results/F10.md بنویس: Done/Partial/Blocked، نگاشت یافته‌ها، فایل/نماد تغییرکرده، فرمان‌ها و exit code، انتظار/مشاهده، شاهد مرورگری و مسیر artifact، محدودیت و اثر روی مرحله بعد. به تست اجراشده و ادعا تفکیک بده.
پس از مرور diff و نتایج، فقط فایل‌های مرتبط فاقد secret را stage و یک commit محلی با پیام `task F10: شرح انگلیسی روشن` بساز؛ اگر ناقص است `partial` را در پیام و گزارش ذکر کن. amend/reset مخرب یا push ممنوع. hash را در پاسخ پایان اعلام کن؛ برای نوشتن hash خودِ commit در گزارش commit اضافی نساز. در اجرای batch پس از Done به مرحله بعد برو؛ پیش‌نیاز مسدود را Done فرض نکن.
