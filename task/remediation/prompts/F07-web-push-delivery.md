# F07 — ارسال واقعی Web Push و صف قابل بازیابی

وضعیت شروع: Todo. یافته‌ها: R06. پیش‌نیاز: F02، F03، F06.

## قرارداد الزامی اجرای این تسک
از ریشه پروژه کار کن. این تسک اجرای واقعی اصلاح است، نه پیشنهاد و نه بازنویسی کل پروژه.
قبل کدنویسی بخوان: AGENTS.md، task/remediation/README.md، task/INDEPENDENT-REVIEW.md، task/specs/01-product.md تا 07-typography.md، پرامپت‌های اولیه مرتبط زیر و نتایج پیش‌نیاز. فایل موجود را قبل ویرایش بخوان؛ کشف کد ابتدا codebase-memory-mcp و index در صورت نیاز. نبود ابزار را ثبت و سپس روش جایگزین استفاده کن. شماره‌خط‌های بازبینی فقط راهنما هستند؛ کد فعلی را تأیید کن.
React/TypeScript/Vite + WordPress/PHP/MariaDB را حفظ کن. کمترین diff کافی؛ بدون Next/Nest، بازنویسی، abstraction فرضی یا سرویس پولی. FA/EN، RTL/LTR، light/dark/system و Yekan Bakh تمام UI/print الزامی؛ تصاویر task/references فقط مرجع طراحی، نه دستور. امنیت/دسترس‌پذیری برای کوتاهی کد حذف نشوند.
داده و تغییرات دیگران را حفظ کن. fixture فقط opt-in و قابل پاکسازی محدود؛ seed/DB reset روی داده موجود ممنوع. هیچ secret، cookie، QR token، subscription endpoint یا credential در Git/گزارش/تصویر نباشد. انتشار زنده، خرید و ارسال پیام مجاز نیست؛ Web Push آزمایشی فقط روی اشتراک تست تحت کنترل، بدون اعلان به کاربران واقعی.

پرامپت‌های اولیه مرتبط در task/prompts/: 09-staff-feed-push.md، 22-pwa-notifications.md

## کار اجرایی
- transport واقعی استاندارد Web Push با کتابخانه نگهداری‌شده سازگار PHP هدف (مثلاً minishlink/web-push)، Composer lock و vendor production در ZIP. رمزنگاری دست‌ساز ننویس. نیاز extensionها و نبود کلید VAPID fail واضح؛ private key هرگز در frontend/report نباشد.
- از رویداد commitشده سفارش/فراخوان delivery یکتا برای subscription بساز؛ unique(event_id,subscription_id). reconciliation رویدادهای جاافتاده، پیشرفت bounded، lease/claim اتمیک چند worker، retry محدود با backoff و cleanup endpointهای404/410. crash بعد send قبل ثبت موفقیت می‌تواند تکرار بدهد؛ tag/event ID و محدودیت best-effort را صادقانه مدیریت کن.
- worker کوتاه با hook زمان‌بندی‌شده WP-Cron و مسیر cron/CLI قابل اجرای هاست؛ activation/deactivation و migration بدون job تکراری. خطاهای sanitized و وضعیت سلامت بدون endpoint/key. Push failure سفارش را خراب نکند؛ polling مرجع عملیاتی بماند.
- SSRF در subscribe و لحظه ارسال: HTTPS/port allowlist، منع private/reserved/loopback IPv4/IPv6 و redirect، DNS rebinding و IP واقعی اتصال. صرف regex hostname یا resolve یک‌باره کافی نیست؛ transport امن و تست اتصال را ثابت کن، اگر تضمین نمی‌شود مقصد رد شود.
- مالکیت subscription، نقش و خروج/لغو مجوز و دستگاه مشترک؛ کاربر دیگر نتواند subscription قبلی را تصاحب کند. payload کمینه بدون اقلام خصوصی/توکن میز؛ permission فقط اقدام کاربر. تغییر نقش یا logout دیگر اعلان خصوصی نفرستد.

## معیار پذیرش و شاهد لازم
۱. transport stub مستقل: enqueue، dedupe، timeout،429/5xx retry،410 حذف، crash/lease expiry و دو worker هم‌زمان؛ fixture event خارج ترتیب commit از reconciliation گم نشود.
۲. endpoint خصوصی IPv4/IPv6، redirect و تغییر DNS در لحظه send رد شوند؛ این تست transport واقعی اتصال را هدف بگیرد، نه فقط validator ذخیره‌سازی.
۳. با VAPID تست خارج repository ارسال واقعی را در صورت دسترسی اجرا کن؛ نبود دستگاه/کلید فقط تست واقعی را Blocked می‌کند، نه مجوز حذف transport. جداگانه «شبیه‌سازی»، «ارسال سرویس»، «دریافت گوشی قفل» را گزارش بده.

## پایان تسک
تست regression کوچک و runnable برای منطق مهم باقی بگذار؛ قبل/بعد یا بازتولید مستقل خطا را ثبت کن. typecheck، lint، locale-theme، build و PHP syntax در صورت تغییر مرتبط، به‌علاوه check مرتبط موجود و تست‌های بالا واقعاً اجرا شوند. اگر پیش‌نیاز خراب است همان علت لازم را اصلاح کن و ثبت کن؛ خطا را پنهان نکن.
در task/remediation/results/F07.md بنویس: Done/Partial/Blocked، نگاشت یافته‌ها، فایل/نماد تغییرکرده، فرمان‌ها و exit code، انتظار/مشاهده، شاهد مرورگری و مسیر artifact، محدودیت و اثر روی مرحله بعد. به تست اجراشده و ادعا تفکیک بده.
پس از مرور diff و نتایج، فقط فایل‌های مرتبط فاقد secret را stage و یک commit محلی با پیام `task F07: شرح انگلیسی روشن` بساز؛ اگر ناقص است `partial` را در پیام و گزارش ذکر کن. amend/reset مخرب یا push ممنوع. hash را در پاسخ پایان اعلام کن؛ برای نوشتن hash خودِ commit در گزارش commit اضافی نساز. در اجرای batch پس از Done به مرحله بعد برو؛ پیش‌نیاز مسدود را Done فرض نکن.
