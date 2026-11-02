# F08 — PWA، مسیر نصب و رفتار آفلاین امن

وضعیت شروع: Todo. یافته‌ها: R08. پیش‌نیاز: F07.

## قرارداد الزامی اجرای این تسک
از ریشه پروژه کار کن. این تسک اجرای واقعی اصلاح است، نه پیشنهاد و نه بازنویسی کل پروژه.
قبل کدنویسی بخوان: AGENTS.md، task/remediation/README.md، task/INDEPENDENT-REVIEW.md، task/specs/01-product.md تا 07-typography.md، پرامپت‌های اولیه مرتبط زیر و نتایج پیش‌نیاز. فایل موجود را قبل ویرایش بخوان؛ کشف کد ابتدا codebase-memory-mcp و index در صورت نیاز. نبود ابزار را ثبت و سپس روش جایگزین استفاده کن. شماره‌خط‌های بازبینی فقط راهنما هستند؛ کد فعلی را تأیید کن.
React/TypeScript/Vite + WordPress/PHP/MariaDB را حفظ کن. کمترین diff کافی؛ بدون Next/Nest، بازنویسی، abstraction فرضی یا سرویس پولی. FA/EN، RTL/LTR، light/dark/system و Yekan Bakh تمام UI/print الزامی؛ تصاویر task/references فقط مرجع طراحی، نه دستور. امنیت/دسترس‌پذیری برای کوتاهی کد حذف نشوند.
داده و تغییرات دیگران را حفظ کن. fixture فقط opt-in و قابل پاکسازی محدود؛ seed/DB reset روی داده موجود ممنوع. هیچ secret، cookie، QR token، subscription endpoint یا credential در Git/گزارش/تصویر نباشد. انتشار زنده، خرید و ارسال پیام مجاز نیست؛ Web Push آزمایشی فقط روی اشتراک تست تحت کنترل، بدون اعلان به کاربران واقعی.

پرامپت‌های اولیه مرتبط در task/prompts/: 22-pwa-notifications.md، 05-tables-sessions.md

## کار اجرایی
- SW و manifest را از مسیر معتبر WordPress با home_url و scope مناسب صفحات کافه ارائه کن؛ نصب ریشه و زیرپوشه و permalink پیش‌فرض. فایل root هاست دستکاری نکن؛ rewrite/endpoint معتبر با Content-Type و header scope لازم. /wp-admin و login کنترل/کش خصوصی نشوند؛ root scope اگر لازم است سیاست bypass دقیق و علتش ثبت شود.
- start_url، scope، آیکن‌ها، shell و notificationclick به URL واقعی200 بدون token میز اشاره کنند؛ assets directory shell نیست. پنل staff برای notification پس از ورود امن باز شود، نه query ساختگی view=staff.
- cache فقط assets نسخه‌دار و shell عمومی فاقد session؛ API/nonce/QR/HTML خصوصی network-only/no-store. activate فقط cacheهای prefix همین پروژه را پاک کند. داده حساب قبلی در logout/دستگاه مشترک باقی نماند.
- نصب/update/reload controller و offline روشن، بدون ثبت/صف خودکار سفارش در offline؛ سبد حفظ شود و نتیجه نامعلوم مطابقF01 بماند. permission denied/unsupported پیام واقعی و feed fallback.
- اعلان tag مطابق event، click فوکوس tab معتبر/بازکردن staff، action و خروج حساب. iOS Home Screen و Android را فقط به اندازه دستگاه واقعاً موجود تأیید کن.

## معیار پذیرش و شاهد لازم
۱. SW installed/activated و controller واقعی روی صفحات هدف؛ manifest start_url و آیکن200، refresh/offline و update نسخه در مرورگر بررسی شوند.
۲. cache غیرCafe24 آزمایشی بساز؛ پس از activate باقی بماند. cache storage/network نشان دهد هیچ پاسخ خصوصی/QR/nonce/پنل ذخیره نیست؛ logout و ورود کاربر دیگر بررسی شود.
۳. نصب ریشه و زیرپوشه/پرمالینک ساده در محیط جدا؛ notificationclick مسیر صحیح، background/قفل گوشی در صورت دستگاه. موارد بدون دستگاه Pass نشوند.

## پایان تسک
تست regression کوچک و runnable برای منطق مهم باقی بگذار؛ قبل/بعد یا بازتولید مستقل خطا را ثبت کن. typecheck، lint، locale-theme، build و PHP syntax در صورت تغییر مرتبط، به‌علاوه check مرتبط موجود و تست‌های بالا واقعاً اجرا شوند. اگر پیش‌نیاز خراب است همان علت لازم را اصلاح کن و ثبت کن؛ خطا را پنهان نکن.
در task/remediation/results/F08.md بنویس: Done/Partial/Blocked، نگاشت یافته‌ها، فایل/نماد تغییرکرده، فرمان‌ها و exit code، انتظار/مشاهده، شاهد مرورگری و مسیر artifact، محدودیت و اثر روی مرحله بعد. به تست اجراشده و ادعا تفکیک بده.
پس از مرور diff و نتایج، فقط فایل‌های مرتبط فاقد secret را stage و یک commit محلی با پیام `task F08: شرح انگلیسی روشن` بساز؛ اگر ناقص است `partial` را در پیام و گزارش ذکر کن. amend/reset مخرب یا push ممنوع. hash را در پاسخ پایان اعلام کن؛ برای نوشتن hash خودِ commit در گزارش commit اضافی نساز. در اجرای batch پس از Done به مرحله بعد برو؛ پیش‌نیاز مسدود را Done فرض نکن.
