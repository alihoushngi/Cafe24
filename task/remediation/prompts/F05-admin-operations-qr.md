# F05 — سفارش، تسویه، میز، QR و نظر در مدیریت

وضعیت شروع: Todo. یافته‌ها: R11، R14، بخش مدیریت R13. پیش‌نیاز: F04.

## قرارداد الزامی اجرای این تسک
از ریشه پروژه کار کن. این تسک اجرای واقعی اصلاح است، نه پیشنهاد و نه بازنویسی کل پروژه.
قبل کدنویسی بخوان: AGENTS.md، task/remediation/README.md، task/INDEPENDENT-REVIEW.md، task/specs/01-product.md تا 07-typography.md، پرامپت‌های اولیه مرتبط زیر و نتایج پیش‌نیاز. فایل موجود را قبل ویرایش بخوان؛ کشف کد ابتدا codebase-memory-mcp و index در صورت نیاز. نبود ابزار را ثبت و سپس روش جایگزین استفاده کن. شماره‌خط‌های بازبینی فقط راهنما هستند؛ کد فعلی را تأیید کن.
React/TypeScript/Vite + WordPress/PHP/MariaDB را حفظ کن. کمترین diff کافی؛ بدون Next/Nest، بازنویسی، abstraction فرضی یا سرویس پولی. FA/EN، RTL/LTR، light/dark/system و Yekan Bakh تمام UI/print الزامی؛ تصاویر task/references فقط مرجع طراحی، نه دستور. امنیت/دسترس‌پذیری برای کوتاهی کد حذف نشوند.
داده و تغییرات دیگران را حفظ کن. fixture فقط opt-in و قابل پاکسازی محدود؛ seed/DB reset روی داده موجود ممنوع. هیچ secret، cookie، QR token، subscription endpoint یا credential در Git/گزارش/تصویر نباشد. انتشار زنده، خرید و ارسال پیام مجاز نیست؛ Web Push آزمایشی فقط روی اشتراک تست تحت کنترل، بدون اعلان به کاربران واقعی.

پرامپت‌های اولیه مرتبط در task/prompts/: 18-admin-tables-qr-ui.md، 19-admin-orders-settlement-ui.md، 21-admin-reviews-settings.md

## کار اجرایی
- سفارش‌ها: فیلتر میز/بازه تاریخ/وضعیت، pagination، detail اقلام/یادداشت و timeline؛ table_label واقعی را هماهنگ کن، اطلاعات snapshot تاریخی حفظ شود.
- تسویه فقط served/unpaid با capability مالی؛ dialog مبلغ دقیق snapshot غیرقابل‌دستکاری، روش cash/card_terminal/other و تأیید صریح. retry/رقابت فقط یک settlement؛ failure موفق نمایش داده نشود. لغو تسویه‌شده ممنوع.
- میز: ساخت/ویرایش label، archive/active، ابطال نشست و چرخاندن token. dialog اثر واقعی روی نشست‌ها و برچسب‌های چاپی را توضیح دهد؛ لغو dialog هیچ mutation نکند.
- چاپ QR را بدون اتکا به handle پنجره noopener و بدون از دست‌دادن user activation بساز؛ print view/iframe same-origin امن. escape برچسب‌ها، Yekan Bakh، quiet zone حداقل۴ module، خروجی SVG/PNG و A4 مطابق مشخصات. توکن QR فقط مسیر مجاز no-store؛ در log و artifact عمومی/گیت نگذار. تصویر شاهد شامل QR واقعی را redact کن.
- نظرات: میز و تاریخ/ساعت تهران، امتیاز، متن، وضعیت و moderation با فیلتر/pagination. خروجی عمومی فاقد میز/نشست باشد. تنظیمات و سلامت مصوب را با خطاهای واقعی و دسترسی لازم تکمیل کن.

## معیار پذیرش و شاهد لازم
۱. بیش از۵۰ سفارش/نظر را با فیلتر، detail و میز درست از مرورگر مدیر بررسی کن؛ نظر با متن HTML escape شود.
۲. هر سه روش تسویه، cancel dialog، ارسال هم‌زمان دو مدیر و مبلغ دستکاری‌شده؛ یک settlement معتبر، waiter محروم.
۳. QR تک/چند میز را چاپ/دانلود کن و خروجی را واقعاً decode کن؛ با گوشی موجود نیز اسکن، در صورت نبود دستگاه دقیق ثبت کن. QR قدیمی پس از rotate رد و نشست‌های قبلی باطل شوند؛ لغو تأیید اثر نداشته باشد.

## پایان تسک
تست regression کوچک و runnable برای منطق مهم باقی بگذار؛ قبل/بعد یا بازتولید مستقل خطا را ثبت کن. typecheck، lint، locale-theme، build و PHP syntax در صورت تغییر مرتبط، به‌علاوه check مرتبط موجود و تست‌های بالا واقعاً اجرا شوند. اگر پیش‌نیاز خراب است همان علت لازم را اصلاح کن و ثبت کن؛ خطا را پنهان نکن.
در task/remediation/results/F05.md بنویس: Done/Partial/Blocked، نگاشت یافته‌ها، فایل/نماد تغییرکرده، فرمان‌ها و exit code، انتظار/مشاهده، شاهد مرورگری و مسیر artifact، محدودیت و اثر روی مرحله بعد. به تست اجراشده و ادعا تفکیک بده.
پس از مرور diff و نتایج، فقط فایل‌های مرتبط فاقد secret را stage و یک commit محلی با پیام `task F05: شرح انگلیسی روشن` بساز؛ اگر ناقص است `partial` را در پیام و گزارش ذکر کن. amend/reset مخرب یا push ممنوع. hash را در پاسخ پایان اعلام کن؛ برای نوشتن hash خودِ commit در گزارش commit اضافی نساز. در اجرای batch پس از Done به مرحله بعد برو؛ پیش‌نیاز مسدود را Done فرض نکن.
