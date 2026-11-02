# F09 — آزمون کامل محصول، امنیت و طراحی

وضعیت شروع: Todo. یافته‌ها: همه R01 تا R15؛ شکاف‌های QA قبلی. پیش‌نیاز: F01 تا F08.

## قرارداد الزامی اجرای این تسک
از ریشه پروژه کار کن. این تسک اجرای واقعی اصلاح است، نه پیشنهاد و نه بازنویسی کل پروژه.
قبل کدنویسی بخوان: AGENTS.md، task/remediation/README.md، task/INDEPENDENT-REVIEW.md، task/specs/01-product.md تا 07-typography.md، پرامپت‌های اولیه مرتبط زیر و نتایج پیش‌نیاز. فایل موجود را قبل ویرایش بخوان؛ کشف کد ابتدا codebase-memory-mcp و index در صورت نیاز. نبود ابزار را ثبت و سپس روش جایگزین استفاده کن. شماره‌خط‌های بازبینی فقط راهنما هستند؛ کد فعلی را تأیید کن.
React/TypeScript/Vite + WordPress/PHP/MariaDB را حفظ کن. کمترین diff کافی؛ بدون Next/Nest، بازنویسی، abstraction فرضی یا سرویس پولی. FA/EN، RTL/LTR، light/dark/system و Yekan Bakh تمام UI/print الزامی؛ تصاویر task/references فقط مرجع طراحی، نه دستور. امنیت/دسترس‌پذیری برای کوتاهی کد حذف نشوند.
داده و تغییرات دیگران را حفظ کن. fixture فقط opt-in و قابل پاکسازی محدود؛ seed/DB reset روی داده موجود ممنوع. هیچ secret، cookie، QR token، subscription endpoint یا credential در Git/گزارش/تصویر نباشد. انتشار زنده، خرید و ارسال پیام مجاز نیست؛ Web Push آزمایشی فقط روی اشتراک تست تحت کنترل، بدون اعلان به کاربران واقعی.

پرامپت‌های اولیه مرتبط در task/prompts/: 23-integration-security.md، 24-visual-accessibility-qa.md

## کار اجرایی
- تمام نیازهای specs و ۲۶ تسک اولیه را با کد و UI تطبیق بده؛ فقط۱۵ یافته سقف دامنه نیستند. نقص در نیاز صریح نسخه اول را واقعاً اصلاح و تست کن؛ چیز تازه خارج دامنه اضافه نکن. گزارش‌های قبلی را مدرک اجرا تلقی نکن.
- check-final/check-security و بررسی‌های مرتبط را واقعی اجرا کن؛ تست‌های بحرانی F01–F08 به یک دستور تکرارپذیر متصل باشند، نه صرف وجود فایل/شکل JSON. خروجی شکست نباید با || true یا assertion ضعیف مخفی شود.
- مرورگر واقعی مشتری و staff/admin لاگین‌شده با fixture opt-in جدا و credential environment؛ ورود واقعی را تست کن. نبود screenshot لاگین‌شده را با ادعای endpoint جایگزین نکن. demo موفقیت مخفی، console error و درخواست400 ناخواسته رفع شوند.
- چهار ترکیب fa/en × light/dark در360/390/768/1440، همچنین320 و zoom200٪. عکس‌های مرجع را باز کن؛ spacing، sheet، CTA، hierarchy، long text، error/empty/loading/offline و کاهش حرکت. computed Yekan Bakh، وزن/فایل و فونت chart/print/portal؛ CSS مدیریت محدود بماند.
- keyboard، Escape/focus restore، dialog نام‌گذاری، خطای فرم، contrast متن حداقل4.5 (استثنای متن بزرگ طبق WCAG)، لمس44px، RTL/LTR واقعی. ترجمه‌ها و تغییر تم بدون پاک‌شدن فرم/سبد.
- prefix غیرwp_، rate-limit چندپروسه و NAT، رقابت سفارش/فراخوان/status/settlement، scope مالکیت نشست، CSRF/origin، cap/nonce، XSS/SQL injection، SSRF Push، no-store را واقعی بررسی کن. load سبک۳۰ مشتری/۳گارسون با حدود نرخ مصوب و اندازه‌گیری محیط؛ داده واقعی را تغییر نده.

## معیار پذیرش و شاهد لازم
۱. ماتریس قابلیت/سناریو/شاهد شامل همهRها و نیازهای اصلی؛ هر fail اصلاح و دوباره بررسی شود. هر محدودیت دقیق و قابل بازتولید؛ Done بدون شاهد ممنوع.
۲. screenshots صفحات اصلی مشتری، staff و admin در چهار ترکیب، screenshot اضافی320/zoom200 و print. اطلاعات شخصی/QR/credential redact؛ مسیر فایل و viewport ثبت شود.
۳. یک دستور regression runnable، exit code و نسخه ابزار، انتظار/مشاهده تست race و fault injection. محدودیت دستگاه از شکست کد تفکیک شود؛ suite سبز به‌تنهایی پایان نیست.

## پایان تسک
تست regression کوچک و runnable برای منطق مهم باقی بگذار؛ قبل/بعد یا بازتولید مستقل خطا را ثبت کن. typecheck، lint، locale-theme، build و PHP syntax در صورت تغییر مرتبط، به‌علاوه check مرتبط موجود و تست‌های بالا واقعاً اجرا شوند. اگر پیش‌نیاز خراب است همان علت لازم را اصلاح کن و ثبت کن؛ خطا را پنهان نکن.
در task/remediation/results/F09.md بنویس: Done/Partial/Blocked، نگاشت یافته‌ها، فایل/نماد تغییرکرده، فرمان‌ها و exit code، انتظار/مشاهده، شاهد مرورگری و مسیر artifact، محدودیت و اثر روی مرحله بعد. به تست اجراشده و ادعا تفکیک بده.
پس از مرور diff و نتایج، فقط فایل‌های مرتبط فاقد secret را stage و یک commit محلی با پیام `task F09: شرح انگلیسی روشن` بساز؛ اگر ناقص است `partial` را در پیام و گزارش ذکر کن. amend/reset مخرب یا push ممنوع. hash را در پاسخ پایان اعلام کن؛ برای نوشتن hash خودِ commit در گزارش commit اضافی نساز. در اجرای batch پس از Done به مرحله بعد برو؛ پیش‌نیاز مسدود را Done فرض نکن.
