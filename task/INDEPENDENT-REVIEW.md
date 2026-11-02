# بازبینی مستقل کافه۲۴

تاریخ: ۲۰۲۶-۱۱-۰۳، منطقه زمانی تهران.
نسخه بررسی‌شده: `c3ee09d` روی main؛ پیش از بررسی، working tree پاک بود.

## نتیجه
**Partial — مناسب نمایش و بررسی توسعه؛ نیازهای محصول کامل نشده‌اند.**
`Ready for local review` به معنی تکمیل تسک‌های05–26 یا آمادگی بهره‌برداری نیست. چند قابلیت اصلی واقعاً ناقص یا خراب است؛ مسئله فقط تست گوشی و محتوای کافه نیست. این بازبینی کد تجاری را تغییر نداده است.

## روش و شواهد مستقل
- گزارش FINAL-AUDIT، گزارش‌های مرحله‌ای، کد مشتری/گارسون/مدیریت، قراردادهای PHP و بسته‌بندی بررسی شدند.
- گراف قدیمی بود؛ با index_repository(mode=fast,persistence=false) تازه شد. کشف نمادها ابتدا با گراف و خواندن دقیق کد انجام شد.
- `sh scripts/check-final.sh` دوباره **exit 0** داد؛ شامل typecheck، lint، locale/theme، build و check-security و اسکریپت‌های PHP موجود. لاگ محلی: artifacts/check-final.log.
- از REST server واقعی وردپرس در PHP کانتینر، با current user مدیر و nonce معتبر، همان درخواست/بدنه دو عملیات UI بازاجرا شد. این in-process REST dispatch است؛ جای تست مرورگر لاگین‌شده را نمی‌گیرد.
- منو در مرورگر باز و دو بار Add محصول Latte، سپس Cart اجرا شد: تعداد **۱** و مبلغ **۱۸۰٬۰۰۰** ماند. سفارش واقعی ارسال نشد. شاهد: artifacts/independent-review/cart-after-two-adds.jpg.
- hash هر دو ZIP با گزارش اولیه برابر است؛ manifest موجود است. نصب تمیز/restore از ZIP در این بازبینی اجرا نشد.
- بازبینی کامل امنیت، تست تمام ترکیب‌های بصری و تست رقابت واقعی چندپروسه انجام نشده؛ ادعای پوشش جامع یا نبود باگ دیگر نمی‌شود.

## یافته‌های مسدودکننده قابلیت‌های اصلی

### R01 — P1: retry مشتری می‌تواند سفارش تکراری بسازد
فایل: frontend/src/menu/MenuApp.tsx:229–266، به‌ویژه239.
هر submitOrder یک crypto.randomUUID تازه می‌سازد. intent/payload/key پایدار ذخیره نمی‌شود و مسیر by-key برای recovery استفاده نشده. اگر سرور سفارش را ثبت کند و پاسخ قطع شود، مشتری دوباره می‌زند؛ درخواست بعدی کلید تازه دارد و سرور مجاز به ساخت سفارش دوم است. پاس‌شدن replay یک key در تست PHP این خطای UI را پوشش نمی‌دهد.
اصلاح: intent شامل payload/key و هویت غیرحساس نشست را پایدار نگه دار؛ timeout را نامعلوم تلقی کن؛ recovery با همان key. تنها بعد نتیجه قطعی یا تغییر تأییدشده intent کلید عوض شود. refresh حین ارسال و قطع پاسخ پس از commit باید یک سفارش بسازد.

### R02 — P1: گارسون اقلام و یادداشت سفارش را نمی‌بیند
فایل‌ها: wordpress/cafe24-core/includes/Ops/class-staff-feed.php:45–50؛ frontend/src/staff/StaffApp.tsx:17–25 و کارت سفارش در همان فایل.
feed فقط metadata سفارش می‌دهد. StaffApp فقط کد، میز، status، مبلغ و دکمه تغییر وضعیت نشان می‌دهد؛ هیچ detail request برای خواندن items و note ندارد. گارسون نمی‌فهمد چه غذا/نوشیدنی و چند عدد خواسته شده؛ نیاز اصلی پروژه محقق نیست.
اصلاح: detail قابل دسترس یا DTO مناسب همراه اقلام/یادداشت و زمان؛ تست سفارش با دو قلم و یادداشت از مرورگر مشتری تا پنل گارسون.

### R03 — P1: دکمه ساخت محصول مدیر همیشه برای انتشار رد می‌شود
فایل: frontend/src/admin/AdminApp.tsx:109–118.
فرم فقط نام/قیمت دارد؛ body با status=publish فاقد categories است.
بازاجرای همان payload در REST وردپرس: **400 validation_error**، پیام `At least one category is required to publish.`، fields=[categories]. هیچ محصولی با این probe ساخته نشد.
اصلاح: فرم دسته/دسته اصلی و سایر الزامات واقعی؛ validation انتشار را برای عبور UI حذف نکن. ایجاد محصول از خود UI باید موفق و در منوی عمومی دیده شود.

### R04 — P1: بخش بزرگی از مدیریت در UI وجود ندارد
فایل: frontend/src/admin/AdminApp.tsx، تمام تب Catalog.
محصول فقط ایجاد ناقص و toggle موجودی دارد. ویرایش نام/قیمت/توضیحات، دسته اصلی، Media Library/گالری و بایگانی UI ندارد. دسته‌ها فقط list هستند؛ افزودن/ویرایش/حذف/parent وجود ندارد. گزارش17 از «UI غنی‌تر آینده» حرف می‌زند، اما این‌ها نیاز صریح نسخه اول‌اند.
اصلاح: تسک17 را طبق معیار اصلی تکمیل کن؛ endpoint داشتن جای رابط قابل استفاده مدیر نیست.

### R05 — P1: داشبورد مدیر از ابتدا خطا می‌گیرد
فایل‌ها: frontend/src/admin/AdminApp.tsx:74–76 و نمایش JSON حدود280؛ wordpress/cafe24-core/includes/Ops/class-reports.php:27–30.
UI بدون from/to درخواست summary می‌دهد، در حالی که backend هر دو را لازم می‌داند.
بازاجرای همان درخواست در REST وردپرس: **400 validation_error**، `from and to required.`
علاوه بر خطا، فیلتر تاریخ/میز، شاخص‌های خوانا و نمودارها پیاده نشده‌اند؛ JSON خام داشبورد محصول نیست.
اصلاح: بازه پیش‌فرض امروز تهران با مرز UTC صحیح، کنترل تاریخ/میز، کارت و جدول/نمودار واقعی. تسک20 Partial است.

### R06 — P1: ارسال واقعی Push اصلاً ساخته نشده
فایل: wordpress/cafe24-core/includes/Ops/class-push.php:21–124 و Orders/Events.
کلاس Push فقط config/ذخیره/حذف subscription دارد؛ تولید و ارسال Web Push، delivery worker، enqueue/reconciliation، retry و پاک‌سازی410 وجود ندارد. جست‌وجوی کد نیز مسیر ارسال را نشان نداد. در WordPress فعلی hook زمان‌بندی‌شده Cafe24 ثبت نشده و ZIP افزونه vendor ارسال Push ندارد.
پس مسئله «فقط بدون VAPID/دستگاه تست نشده» نیست؛ حتی با کلید واقعی مسیر ارسال موجود نیست.
اصلاح: تسک09 را کامل کن؛ کتابخانه استاندارد، outbox، پردازش محدود، مقصد امن، retry و fallback feed. سپس تست واقعی دستگاه جدا انجام شود. نبود vendor به‌تنهایی ملاک نیست؛ ملاک اصلی نبود هرگونه کد transport/worker است.

### R07 — P1: feed در رقابت snapshot/cursor می‌تواند رویداد را جا بیندازد
فایل: wordpress/cafe24-core/includes/Ops/class-staff-feed.php:45–56.
ابتدا سفارش‌ها و فراخوان‌ها، بعد MAX(event.id) خوانده می‌شود؛ هیچ snapshot سازگار تراکنشی وجود ندارد. سفارش ثبت‌شده بین SELECT سفارش و SELECT cursor در snapshot نیست، اما cursor از event آن عبور می‌کند. StaffApp بعد آن cursor را poll می‌کند و تا رویداد بعدی یا refresh ممکن است سفارش را نبیند.
این یافته از ترتیب کد و interleaving حاصل شده؛ آزمایش رقابت واقعی این دور اجرا نشده است.
اصلاح: مرز snapshot/cursor سازگار و درنظرگرفتن ترتیب commit رویدادها؛ تست race واقعی، نه صرف گرفتن یک cursor. سقف100 سفارش/50 فراخوان نیز مسیر دریافت ادامه ندارد و باید محدودیت صریح/بازیابی داشته باشد.

## یافته‌های مهم دیگر

### R08 — P2: PWA روی مسیر assetها تنظیم شده، نه صفحات برنامه
فایل‌ها: frontend/src/pwa/register.ts:20–27، wordpress/cafe24-theme/assets/sw.js، frontend/public/manifest.webmanifest.
SW از theme/assets/sw.js با scope='./' ثبت می‌شود، در نتیجه scope مسیر assets است و / و /staff/ را کنترل نمی‌کند. install با cache.addAll(['./']) همان پوشه assets را می‌گیرد؛ این مسیر روی محیط فعلی **HTTP403** دارد و install شکست می‌خورد.
manifest ساخته‌شده در assets/dist با start_url='./' نیز به پوشه فایل‌ها می‌رود؛ درخواست آن پوشه در محیط فعلی403 است. notificationclick هم './?view=staff' است و به صفحه staff واقعی اشاره نمی‌کند.
اصلاح: URL و scope معتبر و محدود صفحات کافه، shell عمومی واقعی، start_url/staff URL صحیح، رفتار زیرپوشه. پاک‌سازی cache فقط cacheهای نام‌گذاری‌شده خود Cafe24؛ کد فعلی هر cache با نام متفاوت را حذف می‌کند.

### R09 — P2: دو بار افزودن محصول تعداد را افزایش نمی‌دهد
فایل: frontend/src/menu/cartStore.ts:40–59.
upsertLine مقدار quantity جدید را جایگزین قبلی می‌کند؛ Add کارت هر بار1 می‌دهد. بازتولید مرورگری: Latte، Add، Add، Cart؛ مقدار1 به‌جای2. شاهد تصویری همراه است.
اصلاح: افزودن با تغییر مقدار مطلق تفکیک شود؛ ردیف یکسان جمع شود، سقف99 رعایت؛ note متفاوت جدا. loadCart هم فعلاً array را بدون اعتبارسنجی ردیف cast می‌کند و setItem/removeItem خطای storage را مدیریت نمی‌کنند.

### R10 — P2: اختلاف قیمت راه اصلاح سبد ندارد
فایل: frontend/src/menu/MenuApp.tsx:255–264.
price_changed فقط toast می‌دهد؛ changes خوانده نمی‌شود، قیمت ردیف stale باقی می‌ماند و ارسال مجدد همان conflict را می‌گیرد. حذف/افزودن مجدد ممکن است راه دورزدن دستی باشد، اما جریان خواسته‌شده بازبینی قیمت/تأیید مجدد پیاده نیست.
اصلاح: تغییر قیمت و ناموجودی کنار قلم، جمع جدید، تأیید صریح، حفظ سبد و کلید جدید پس از پایان قطعی intent قبلی.

### R11 — P2: چاپ QR با window handle نامعتبر نوشته شده
فایل: frontend/src/admin/AdminApp.tsx:172–202.
window.open با noopener/noreferrer پنجره‌ای جدا می‌کند که handle قابل استفاده برنمی‌گرداند؛ کد null را popup blocked می‌نامد و document.write اجرا نمی‌شود. بازکردن هم پس از await شبکه/تولید QR است و می‌تواند popup blocker را فعال کند. این دور چاپ از UI لاگین‌شده آزمایش نشده؛ ایراد از API و ترتیب کد مشخص است.
همچنین quiet zone مقدار1 به‌جای حداقل4 است، چاپ فونت system-ui دارد و rotate بدون تأیید اثر روی برچسب‌های چاپی اجرا می‌شود.
اصلاح: view چاپ same-origin یا dialog/iframe امن، بدون اتکا به handle پنجره noopener؛ برچسب‌های escaped، Yekan Bakh و quiet zone معتبر؛ اسکن QR خروجی.

### R12 — P2: گزارش اقلام با تعریف مصوب فرق دارد؛ کم‌سفارش واقعی وجود ندارد
فایل: wordpress/cafe24-core/includes/Ops/class-reports.php:109–145؛ Rest_Ops routes:114–117.
محبوبیت تمام سفارش‌های غیرلغوشده را می‌شمارد، نه فقط served. group بر product_id و نام snapshot باعث چند ردیف برای محصول تغییرنام‌یافته می‌شود. محصولات صفرسفارش از query حذف‌اند؛ کم‌سفارش‌ترین فعال با احتساب صفر ساخته نشده. export route در route registry واقعی هم **وجود ندارد**.
hourly همه timestampها را در PHP جمع می‌کند، برخلاف درخواست aggregation محدود؛ حجم بالا بررسی نشده.
اصلاح: metریک و group صحیح، صفرهای فعال، export امن و fixture محاسبه‌پذیر شامل نیمه‌شب تهران و تسویه روز بعد.

### R13 — P2: تاریخچه و جزئیات مشتری/گارسون/مدیر ناقص‌اند
فایل‌ها: frontend/src/staff/StaffApp.tsx:118–133 و view تاریخچه؛ frontend/src/admin/AdminApp.tsx:87–92؛ frontend/src/menu/MenuApp.tsx state order/view.
گارسون فقط50 سفارش اول را بدون انتخاب میز/تاریخ و pagination می‌گیرد. مدیر50 سفارش اول را بدون فیلتر و detail/timeline می‌بیند؛ DTO از table_label استفاده می‌کند ولی UI مدیر table_label_snapshot می‌خواهد و ممکن است میز را «—» نشان دهد. نظرات مدیریت هم میز و زمان موردنیاز را نشان نمی‌دهند.
مشتری order را فقط در React state دارد؛ refresh پیگیری را از دست می‌دهد و فهرست سفارش‌های نشست در UI نیست. product history با pushState نوشته شده اما popstate handler وجود ندارد؛ Back با UI همگام نیست. منو هم حداکثر100 محصول می‌گیرد و pagination ندارد.
اصلاح: تسک‌های13،16،19،21 را با مسیرها، فیلترها، pagination و DTO واقعی تکمیل و از مرورگر تست کن.

### R14 — P2: تسویه و عملیات حساس UI ناقص‌اند
فایل: frontend/src/admin/AdminApp.tsx:209–215 و دکمه تسویه.
تسویه فقط cash و بدون dialog مبلغ/روش/تأیید است. مدیر نمی‌تواند کارت‌خوان/سایر انتخاب کند. rotate نیز بدون تأیید؛ مدیریت ابطال نشست و archive/edit میز در UI وجود ندارد.
اصلاح: کنترل‌های مطابق تسک18/19، تأیید اثر روشن و اقدام فقط پس از پاسخ قطعی.

### R15 — P2: شکست ثبت event، سفارش یا تغییر وضعیت را rollback نمی‌کند
فایل‌ها: wordpress/cafe24-core/includes/Orders/class-events.php:23–43؛ class-orders.php:155–156 و563–564 و640–641.
Events::append نتیجه insert را بررسی نمی‌کند؛ caller هم سپس COMMIT می‌کند. failure جدول رویداد می‌تواند سفارش/وضعیت/تسویه موفق ولی بدون audit/feed بسازد. تست rollback میانی موجود این خرابی event را تزریق نمی‌کند.
اصلاح: failure قابل انتشار به transaction و rollback کامل؛ fault-injection check برای event insert و شمارش order/items/settlement/event.

## اعتبار گزارش اولیه و ZIP
- typecheck/build/lint و suite موجود واقعاً پاس شدند؛ این موفقیت تأیید می‌شود.
- check-ops.php فقط وجود shape summary/feed/config و چند عملیات را بررسی می‌کند؛ نه صحت عدد گزارش، نه transport Push، نه race snapshot و نه UI لاگین‌شده.
- ادعای Done برای09،12،13،15–21 با کد کامل مطابقت ندارد. FINAL-AUDIT در بخش10–21 Done نوشته ولی همان سند20 را Partial دانسته؛ گزارش17 نیز الزامات اصلی را «آینده» نامیده است.
- docs/packaging.md فقط دستور نصب دارد؛ task/results/25.md صریح می‌گوید نصب تمیز از ZIP جداگانه اجرا نشده. ساخت archive جای clean install/upgrade/restore نیست.
- ZIP theme SHA256: 181b0321f3836d929ecf7e8234edd22b9ec137980c0e49dad82256f5eaf769ae
- ZIP core SHA256: 30abe5b479233aa215bea46e5cf59fa6e80c47443c95dc35b73647954c61e9b4
- این ZIPها نسخه موجود با همین نقص‌ها هستند؛ تطابق checksum به معنی کامل‌بودن محصول نیست.

## ترتیب اصلاح پیشنهادی
1. R01/R02/R03/R05: جریان سفارش و پنل قابل استفاده؛ سپس R07/R15 و تست failure/race.
2. تکمیل CRUD و تاریخچه/فیلترها و گزارش طبق R04/R12/R13/R14.
3. R06/R08/R11: Push واقعی، PWA و QR قابل چاپ.
4. R09/R10 و تکمیل مسیرهای مشتری؛ سپس QA چهار ترکیب زبان/تم، فونت و دسترس‌پذیری تمام صفحات لاگین‌شده.
5. بازتولید تست‌های شکست‌خورده، clean ZIP install/upgrade/restore، گزارش نهایی تازه با وضعیت صادقانه.

توسعه در این بازبینی اصلاح نشده است؛ فقط گزارش مستقل و شاهد مرورگری اضافه شده. commit بازبینی مستقل از commitهای محصول است؛ push مجاز نیست.
