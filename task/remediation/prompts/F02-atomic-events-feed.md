# F02 — تراکنش رویداد و feed بدون گم‌شدن

وضعیت شروع: Todo. یافته‌ها: R07، R15. پیش‌نیاز: F01.

## قرارداد الزامی اجرای این تسک
از ریشه پروژه کار کن. این تسک اجرای واقعی اصلاح است، نه پیشنهاد و نه بازنویسی کل پروژه.
قبل کدنویسی بخوان: AGENTS.md، task/remediation/README.md، task/INDEPENDENT-REVIEW.md، task/specs/01-product.md تا 07-typography.md، پرامپت‌های اولیه مرتبط زیر و نتایج پیش‌نیاز. فایل موجود را قبل ویرایش بخوان؛ کشف کد ابتدا codebase-memory-mcp و index در صورت نیاز. نبود ابزار را ثبت و سپس روش جایگزین استفاده کن. شماره‌خط‌های بازبینی فقط راهنما هستند؛ کد فعلی را تأیید کن.
React/TypeScript/Vite + WordPress/PHP/MariaDB را حفظ کن. کمترین diff کافی؛ بدون Next/Nest، بازنویسی، abstraction فرضی یا سرویس پولی. FA/EN، RTL/LTR، light/dark/system و Yekan Bakh تمام UI/print الزامی؛ تصاویر task/references فقط مرجع طراحی، نه دستور. امنیت/دسترس‌پذیری برای کوتاهی کد حذف نشوند.
داده و تغییرات دیگران را حفظ کن. fixture فقط opt-in و قابل پاکسازی محدود؛ seed/DB reset روی داده موجود ممنوع. هیچ secret، cookie، QR token، subscription endpoint یا credential در Git/گزارش/تصویر نباشد. انتشار زنده، خرید و ارسال پیام مجاز نیست؛ Web Push آزمایشی فقط روی اشتراک تست تحت کنترل، بدون اعلان به کاربران واقعی.

پرامپت‌های اولیه مرتبط در task/prompts/: 06-orders-api.md، 07-calls-reviews-api.md، 09-staff-feed-push.md، 23-integration-security.md

## کار اجرایی
- تمام call siteهای Events::append را با گراف پیدا کن. شکست insert نباید insert_id کهنه یا موفقیت ظاهری بدهد. شکست قابل انتشار و rollback کامل order/items/status/version/settlement/call/event را در مرز transaction تضمین کن؛ خطای قابل فهم، بدون SQL یا secret در پاسخ.
- قرارداد feed snapshot/cursor را طوری اصلاح کن که تغییر commitشده بین خواندن snapshot و cursor گم نشود. auto_increment ترتیب commit نیست؛ cursor-first به‌تنهایی اثبات صحت نیست. یک پروتکل ساده با قفل/مرز تراکنشی یا resync تضمین‌شده انتخاب و دلیل صحت و هزینه آن را ثبت کن. شبکه کند و polling بعدی نیز نتوانند تغییر را برای همیشه حذف کنند.
- برای بیش از۱۰۰ سفارش فعال و۵۰ فراخوان، ادامه‌دریافت/صفحه‌بندی یا snapshot کامل bounded با قرارداد resync واقعی فراهم کن. cursor منقضی/شکاف retention، قطع و reconnect، بازگشت tab و پاسخ خارج ترتیب مدیریت شوند.
- enqueue اعلان را وابسته به موفقیت شبکه Push داخل transaction نکن. رویداد پایدار باید مبنای reconciliation مرحلهF07 باشد؛ side effect قبل commit نفرست.

## معیار پذیرش و شاهد لازم
۱. fault injection واقعی شکست event insert در ایجاد سفارش، تغییر وضعیت، تسویه و فراخوان؛ مقدار تمام ردیف‌ها و version پس از شکست همان قبل باشد. hook تست production را ناامن نکند.
۲. دو پردازش/اتصال DB با barrier قابل کنترل: commit دقیقاً میان SELECTهای snapshot/cursor؛ همچنین ID رزروشده زودتر و commit دیرتر. تغییر در snapshot یا sync بعدی حتماً قابل مشاهده باشد؛ arbitrary sleep تنها کافی نیست.
۳. بیش از سقف فعلی سفارش/فراخوان، polling مجدد، cursor نامعتبر و reconnect؛ هیچ مورد فعال غیرقابل دسترس نباشد. تست runnable و timeout محدود باقی بگذار.

## پایان تسک
تست regression کوچک و runnable برای منطق مهم باقی بگذار؛ قبل/بعد یا بازتولید مستقل خطا را ثبت کن. typecheck، lint، locale-theme، build و PHP syntax در صورت تغییر مرتبط، به‌علاوه check مرتبط موجود و تست‌های بالا واقعاً اجرا شوند. اگر پیش‌نیاز خراب است همان علت لازم را اصلاح کن و ثبت کن؛ خطا را پنهان نکن.
در task/remediation/results/F02.md بنویس: Done/Partial/Blocked، نگاشت یافته‌ها، فایل/نماد تغییرکرده، فرمان‌ها و exit code، انتظار/مشاهده، شاهد مرورگری و مسیر artifact، محدودیت و اثر روی مرحله بعد. به تست اجراشده و ادعا تفکیک بده.
پس از مرور diff و نتایج، فقط فایل‌های مرتبط فاقد secret را stage و یک commit محلی با پیام `task F02: شرح انگلیسی روشن` بساز؛ اگر ناقص است `partial` را در پیام و گزارش ذکر کن. amend/reset مخرب یا push ممنوع. hash را در پاسخ پایان اعلام کن؛ برای نوشتن hash خودِ commit در گزارش commit اضافی نساز. در اجرای batch پس از Done به مرحله بعد برو؛ پیش‌نیاز مسدود را Done فرض نکن.
