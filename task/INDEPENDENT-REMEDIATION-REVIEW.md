# بازبینی مستقل موج اصلاحات کافه۲۴

تاریخ: ۲۰۲۶-۱۱-۰۳، تهران. مبنای بررسی: `d542b25`؛ working tree ابتدا پاک بود.

## نتیجه
**Partial؛ چند اصلاح اصلی هنوز ناقص یا معیوب‌اند، نه صرفاً تست‌نشده روی گوشی.**
وجود transport واقعی Push، فرم‌های بیشتر و تغییرات سبد پیشرفت قابل مشاهده‌اند؛ پذیرش کامل F01/F02/F03 با کد و شواهد فعلی سازگار نیست. این بازبینی کد محصول را اصلاح نکرده و تأیید جامع تمام قابلیت‌ها نیست.

## بررسی‌های اجراشده
- گراف از سورس فعلی با index_repository(mode=fast,persistence=false) تازه شد؛ کشف نمادها با گراف و خواندن کد انجام شد. vendor ارسال Push از نمایه مستثنی بود؛ تنظیمات literal مربوط به client/redirect در فایل‌های مشخص vendor خوانده شد.
- `sh scripts/check-remediation.sh`: **exit 1**. typecheck، lint، locale-theme و build موفق؛ check-security شکست خورد. چهار assertion در check-tables: `table change needs confirm`، `confirmed table change ok`، `inactive table rejected`، `new token works`. سایر چک‌های دامنه در همین اجرا موفق شدند. علت این چهار شکست هنوز تعیین نشده؛ محدودسازی تجمعی یا آلودگی fixture هم ممکن است، پس به‌عنوان regression قطعی محصول معرفی نمی‌شوند. لاگ محلی: artifacts/check-remediation.log؛ اجرای بعدی آن را بازنویسی می‌کند.
- پاسخ HTTP واقعی SW با curl دریافت و بدون decode در Node vm اجرا شد؛ هیچ listener ثبت نشد. همان بدنه پس از JSON.parse صرفاً برای مقایسه، پنج listener ثبت کرد. HTTP200 یا node --check این خطا را نمی‌گیرند؛ رشته JSON از نظر syntax جاوااسکریپت معتبر است.
- race رویداد با دو پردازش PHP، دو اتصال DB و barrier فایل موقت اجرا شد؛ نه sleep تصادفی. دو event آزمایشی پس از پایان با ID دقیق حذف شدند. نتیجه: lower_event_visible=true، snapshot_cursor_passed_lower=true، lower_seen_in_poll=false، poll_events=0.
- در transaction آزمایشی با ROLLBACK، claim_batch برای processing با lease گذشته و failed با attempts=8 بررسی شد؛ اولی claim نشد، دومی claim شد. هیچ ارسال Push واقعی انجام نشد. `is_public_ip('::')` نیز true برگشت.
- SHA256 ZIPها مستقل محاسبه شد و با task/remediation/checksums-sha256.txt برابر بود: theme `551181d6a229d74502fc58fb45670ee00ccc2f5cb530ee0d97bbf691357fd485`؛ core `71360d48650f26ade6dbf08b352dda33334a5d0f0f4dab67a7a025444b5722e7`.
- مرورگر لاگین‌شده، نصب ZIP جدا، restore و دستگاه Push در این بازبینی اجرا نشدند. VM جای تست lifecycle واقعی مرورگر را نمی‌گیرد؛ فقط ثابت می‌کند پاسخ فعلی هیچ handler ندارد.

## یافته‌ها

### C01 — P1: سرویس‌ورکر HTTP200 می‌دهد ولی کد اجرایی تحویل نمی‌دهد
مرجع: wordpress/cafe24-core/includes/class-rest-pwa.php:57–67؛ scripts/check-pwa.php.
`WP_REST_Response($js)` در پاسخ REST عادی JSON-encode می‌شود. تغییر Content-Type این serialization را متوقف نمی‌کند. بدنه دریافتی با `"\\/* Cafe24...` شروع می‌شود؛ یک string expression است، نه دستورهای self.addEventListener. اجرای بدنه واقعی: `[]`؛ اجرای JSON.parse بدنه برای مقایسه: `[install,activate,fetch,push,notificationclick]`.
اثر: منطق push، notificationclick، fetch و cache اصلاً نصب نمی‌شود؛ افزودن کلید VAPID این نقص را حل نمی‌کند. اصلاح: پاسخ raw JS در مسیر مجاز با serving hook/endpoint مناسب و تست HTTP واقعی + worker handlers در مرورگر؛ تست callback/get_data کافی نیست.

### C02 — P1: cursor-first هنوز رویداد commit خارج ترتیب را گم می‌کند
مرجع: wordpress/cafe24-core/includes/Ops/class-staff-feed.php:49–52 و100–132؛ frontend/src/staff/StaffApp.tsx:120–153.
بازتولید واقعی:
1. اتصال A: START TRANSACTION، insert event با ID پایین، توقف قبل COMMIT.
2. اتصال B: insert و commit رویداد با ID بالاتر؛ سپس Staff_Feed::feed(0) و دریافت cursor بالاتر.
3. A: COMMIT؛ B: feed(cursor).
رویداد پایین اکنون در DB هست ولی polling صفر event می‌دهد. snapshot سازگار در repeatable-read هم تراکنش هنوز commitنشده را نمی‌بیند. StaffApp وقتی event نیست full snapshot دوره‌ای ندارد؛ سفارش/فراخوان متناظر می‌تواند تا رویداد بعدی یا refresh پنهان بماند.
اصلاح: پروتکل سازگار با ترتیب commit یا resync تضمین‌شده با تأخیر محدود؛ تست barrier را دائمی کن. علاوه‌براین truncated فقط flag/هشدار است، ادامه‌دریافت فراخوان‌های بیش از۵۰ وجود ندارد؛ اعلان محدودیت جای دسترسی به همه موارد فعال نیست.

### C03 — P1: intent نامعلوم هنوز قابل حذف است؛ بازیابی ممکن است به میز/نشست تازه سفارش بفرستد
مرجع: frontend/src/menu/MenuApp.tsx:234–292 و395–406؛ frontend/src/menu/orderIntent.ts:10–18.
اگر submit روی سرور commit شود ولی پاسخ قطع شود، پس از تغییر تعداد/قلم، fingerprint متفاوت است؛ submitOrder intent قبلی unknown را clear و کلید تازه می‌سازد. سفارش اول هنوز تعیین تکلیف نشده اما سفارش دوم مجاز می‌شود. submittingLock فقط مدت درخواست را قفل می‌کند، نه دوره unknown.
از طرف دیگر recoverIntent هویت نشست و حتی stored.tableId را بررسی نمی‌کند؛ by-key با نشست فعلی404 بدهد، payload قبلی خودکار با CSRF نشست فعلی ارسال می‌شود. پس از انقضای نشست یا ورود تازه QR میز دیگر، سفارش قدیمی ممکن است دوباره یا برای میز اشتباه ساخته شود. tableId ذخیره‌شده عملاً gate نیست؛ به‌تنهایی هم هویت نشست را مشخص نمی‌کند.
این مورد با خواندن مسیرهای کد تشخیص داده شد؛ تست مرورگری قطع پاسخ این دور اجرا نشد. اصلاح: intent نامعلوم را تا نتیجه قطعی حفظ کن، سبد بعدی مستقل؛ به شناسه غیرحساس همان نشست bind و mismatch را بدون mutation متوقف کن. E2E قطع پاسخ پس از commit، ویرایش سبد، refresh و تغییر نشست/میز لازم است.

### C04 — P1: محافظ SSRF فقط preflight DNS است؛ اتصال واقعی محافظت نشده
مرجع: wordpress/cafe24-core/includes/Ops/class-push-endpoint-guard.php:24–101؛ class-push-delivery.php:412–424.
guard آدرس‌های DNS را resolve و بررسی می‌کند، ولی فقط true برمی‌گرداند؛ IP تأییدشده به اتصال transport pin نمی‌شود. WebPush با client پیش‌فرض ساخته می‌شود و دوباره resolve می‌کند؛ DNS rebinding بین بررسی و اتصال ممکن است. در vendor فعلی WebPush.php:64–79 clientOptions مستقیماً به Guzzle می‌رود و Client.php:342 allow_redirects پیش‌فرض فعال دارد؛ transport آن را غیرفعال نکرده. redirect به مقصد داخلی نیز gate اتصال بعدی ندارد.
تست فعلی فقط URLهای آشکار private را رد می‌کند، نه DNS/redirect هنگام اتصال. همچنین is_public_ip('::') در اجرا true بود؛ validator IPv6 همه reservedها را پوشش نمی‌دهد. exploit شبکه‌ای ارسال نشد.
اصلاح: منع redirect و کنترل IP واقعی اتصال با TLS hostname معتبر/مقصد محدود امن؛ تمام IPv4/IPv6 reservedها؛ تست transport واقعی با DNS/redirect کنترل‌شده. فعلاً ادعای «SSRF guards کامل» پذیرفته نیست.

### C05 — P1: worker بعد crash delivery را برای همیشه processing نگه می‌دارد
مرجع: wordpress/cafe24-core/includes/Ops/class-push-delivery.php:185–232.
claim_batch فقط pending/failed را انتخاب و update می‌کند؛ processing با locked_until گذشته هیچ‌وقت reclaim نمی‌شود. crash بین claim و ثبت نتیجه، ارسال را برای همیشه متوقف می‌کند. آزمایش rollbackدار: processing expired lease claimed=no.
همه۲۰ job ابتدای batch lease۶۰ثانیه می‌گیرند، ولی هر send timeout پیش‌فرض۳۰ثانیه دارد؛ اصلاح reclaim باید تمدید/claim هنگام پردازش و fencing مالکیت نتیجه را هم در نظر بگیرد، وگرنه worker دوم می‌تواند job هنوز در صف worker اول را دوباره بگیرد.
اصلاح: lease recovery واقعی با ownership/claim امن و تست kill worker + دو worker؛ dedupe سمت notification هم لازم، exactly-once شبکه ادعا نشود.

### C06 — P2: سقف retry و خطای نهایی عملاً نهایی نیستند
مرجع: class-push-delivery.php:194–203 و330–344.
پس از MAX_ATTEMPTS یا retry=false، status=failed و next_attempt_at=NULL ثبت می‌شود. selector همان failedها و NULL را آماده می‌داند و attempts را محدود نمی‌کند. آزمایش rollbackدار: failed attempts=8 claimed=yes. بنابراین خطای دائمی/کمبود transport و شکست پس از سقف، هر دقیقه دوباره پردازش می‌شوند.
اصلاح: وضعیت terminal یا selector صریح غیرقابل claim، max attempts و تست 4xx دائمی/موقت، مرز سقف و اجرای دوباره cron؛ stub موجود این موارد را assert نمی‌کند.

### C07 — P2: refresh پیگیری مشتری هنوز صفحه وضعیت را خالی می‌کند
مرجع: frontend/src/menu/MenuApp.tsx:137–153،294–330 و بخش view=status حدود869.
syncViewFromUrl با track فقط view=status می‌کند؛ order اولیه null است. fetchMyOrders فقط myOrders را پر می‌کند، از track سفارش انتخاب/دریافت نمی‌کند. effect پیگیری هم بدون order.public_code return می‌کند. پس پس از ارسال موفق و clearIntent، refresh URL پیگیری، سفارش را بازیابی نمی‌کند؛ بدنه status که به order وابسته است خالی می‌ماند. Back میان دو track نیز order جاری را با URL هماهنگ نمی‌کند.
اصلاح: track محرک fetch جزئیات با نشست مالک، loading/error/expired و جلوگیری از پاسخ کهنه باشد؛ refresh/deep link و Back بین دو سفارش از مرورگر بررسی شوند. فهرست سفارش نشست نیز فقط۲۰ نتیجه اول دارد و pagination ندارد.

### C08 — P2: تاریخچه گارسون هنوز فیلتر تاریخ ندارد
مرجع: frontend/src/staff/StaffApp.tsx:155–174 و کنترل‌های history.
loadHistory فقط page،status و table_id می‌فرستد. state/کنترل from/to برای بازه روز/ساعت وجود ندارد. نیاز اصلی «سفارش‌های هر تاریخ برای هر میز» و معیار F03 محقق نشده؛ این نقص پیاده‌سازی است، نه فقط ماتریس بصری تست‌نشده. timestampهای خام و نبود backoff مصوب polling هم برای پذیرش نهایی بررسی شوند.
اصلاح: بازه تهران با مرز UTC، UI تاریخ/ساعت و pagination هماهنگ، تست دو روز/دو میز و بیش از یک صفحه.

### C09 — P2: reconciliation صف فقط۲۰۰ رویداد آخر را دوباره می‌گردد
مرجع: class-push-delivery.php:117–152 و cron_tick.
reconcile_recent_events با ORDER BY id DESC LIMIT200 در cron، بدون continuation، eligible eventهای قدیمی‌تر از پنجره را هرگز بازیابی نمی‌کند؛ crash enqueue و بیش از۲۰۰ event بعدی یعنی delivery مفقود می‌ماند. از طرف دیگر تمام subscriptionهای فعلی برای eventهای قدیمی هم enqueue می‌شوند؛ ثبت اشتراک تازه ممکن است اعلان سفارش‌های قدیمی تولید کند.
اصلاح: eligibility زمانی subscription/event، پیشرفت bounded و قابل ادامه بدون فرض commit-order ID، جبران failure enqueue و جلوگیری از replay قدیمی برای subscriber تازه؛ تست backlog بیش از۲۰۰ و اشتراک جدید لازم است.

## اعتبار گزارش فعلی و کار باقی‌مانده
- F01 و F02 را Done نپذیر: C02/C03/C07؛ F03 نیز C08 را دارد. «race not re-proven» اکنون دقیق‌تر است که «race بازتولید شد و حل نشده» نوشته شود.
- F07 transport واقعی دارد؛ اما C04/C05/C06/C09 مانع پذیرش کدند. نبود VAPID/گوشی فقط بخش دیگری از تست را باز می‌گذارد.
- F08 صرفاً browser matrix ناقص نیست؛ C01 پاسخ اجرایی را خراب کرده است. تست callback و HTTP200 معیار کافی نیست.
- چهار شکست check-tables باید با علت دقیق بررسی شوند؛ هنوز نمی‌توان نتیجه فعلی gate را Pass معرفی کرد. check-remediation نیز check-cart.mjs را اجرا نمی‌کند؛ اتصال regressionهای جدید به gate بازبینی شود.
- F05 خودش نبود UI ویرایش label میز را ثبت کرده؛ دامنه مصوب edit/revoke میز و خروجی‌های QR را با UI واقعی تطبیق بده، نه صرف موجودبودن PATCH. سایر Doneها در این دور به‌طور کامل تأیید نشده‌اند.
- نصب تمیز ZIP روی WP با prefix غیرwp_، upgrade، restore، لاگین واقعی پنل‌ها و ماتریس بصری، license فونت، HTTPS/secrets/cron و Push دستگاه همچنان باز هستند. کار محلیِ بدون کلید/دستگاه نباید با این بهانه عقب بماند.
- تاریخچه گزارش‌ها حفظ شود؛ اصلاح کد، شواهد واقعی، نتایج taskها و audit تازه لازم است. تطابق ZIP checksum فقط تطابق فایل است، نه صحت محصول.

این بازبینی فقط سند تازه اضافه می‌کند. هیچ push، اصلاح محصول یا ارسال Push واقعی انجام نشده است.
