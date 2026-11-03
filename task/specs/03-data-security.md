# داده، امنیت و قراردادهای مشترک

## اصل ذخیره‌سازی
وردپرس مالک کاربران، session ورود و Media Library است. کاتالوگ با CPT `c24_product` و taxonomy سلسله‌مراتبی `c24_category`؛ دو زبان در meta/term meta بدون افزونه ترجمه اجباری. post title نام فارسی، meta نام/شرح انگلیسی و شرح فارسی، price_toman، availability، sort_order، primary_category_id و gallery_attachment_ids. پشتیبانی فارسی title و description و انگلیسی مستقل. موجودیت‌های عملیاتی با جدول اختصاصی InnoDB و `$wpdb->prefix`؛ dbDelta برای ایجاد و migration نسخه‌دار برای تغییرات. SQL همه ورودی‌ها prepared و enumها allowlist.

نام جدول‌های زیر بدون پیشوند پویا آمده است. زمان‌ها UTC در DB؛ تبدیل با timezone معتبر Asia/Tehran برای UI و bucket گزارش. پول integer تومان؛ float و decimal محاسباتی ممنوع. پاسخ API زمان ISO8601 با Z.

## جدول‌ها و شاخص‌ها
- c24_tables: id، label، token_hash unique، token_ciphertext برای چاپ مجدد QR، token_key_version، active، created_at، updated_at. token تصادفی حداقل ۳۲ بایت، digest یکطرفه برای lookup. برای بازچاپ، ciphertext با OpenSSL AES-256-GCM و کلید اختصاصی CAFE24_TABLE_TOKEN_KEY خارج DB؛ plaintext در log/پاسخ فهرست عمومی ذخیره نشود. نبود کلید عملیات QR را با خطای تنظیمات متوقف کند؛ کلید تصادفی موقت نساز. مدیر مجاز URL را از endpoint اختصاصی بگیرد؛ header no-store و audit. backup کلید جدا از دیتابیس و امن.
- c24_sessions: id، table_id، secret_hash unique، expires_at، revoked_at، created_at. جدول میز حذف واقعی نشود. session cookie تصادفی با Secure در HTTPS، HttpOnly، SameSite=Lax، path نصب درست؛ نسخه localhost HTTP فقط توسعه مستند. session secret فقط hash در DB. table token و session secret متفاوت.
- c24_orders: id، public_code unique تصادفی/غیرقابل‌حدس، session_id، table_id، table_label_snapshot، status، payment_status، total_toman، note، idempotency_key، request_hash، version، created_at، updated_at. unique(session_id,idempotency_key) و index(table_id,created_at)، index(status,created_at)، index(payment_status,created_at).
- c24_order_items: id، order_id index، product_id nullable، name_fa_snapshot، name_en_snapshot، unit_price_toman، quantity، line_total_toman، note. حذف محصول تاریخچه را تغییر ندهد.
- c24_events: id، order_id nullable، call_id nullable، actor_user_id nullable، type، from_state، to_state، metadata محدود، created_at. index(order_id,id)، index(call_id,id). تاریخچه append-only از مسیر برنامه؛ شناسه/راز حساس در metadata نگذار.
- c24_settlements: id، order_id unique، amount_toman، method، actor_user_id، settled_at index. تنها پرداخت حضوری. یک سفارش دوبار تسویه نشود.
- c24_calls: id، table_id، opened_by_session_id، status، acknowledged_by nullable، created_at، acknowledged_at، resolved_at. برای یکتایی فراخوان باز از lock ردیف میز در transaction استفاده کن؛ هیچ check-then-insert بدون lock. cooldown زیر همان lock. index(table_id,status) و index(created_at).
- c24_reviews: id، session_id unique، table_id، rating، body، display_name، status، created_at، moderated_at، moderated_by. index(status,created_at). verified از وجود served در همان نشست محاسبه یا با زمان مشخص snapshot مستند شود؛ جعل توسط مشتری ممنوع.
- c24_push_subscriptions: id، user_id، endpoint_hash unique، endpoint، p256dh، auth، created_at، last_success_at. endpoint و کلیدها خصوصی؛ نمایش و logging ممنوع. فقط origin مقصد HTTPS معتبر، منع localhost/private/reserved IP و redirect، پورت‌های غیرمجاز و DNS rebinding در ارسال؛ با HTTP client امن و اعتبارسنجی مقصد واقعی. در صورت ناتوانی در تضمین، subscription رد شود.
- c24_notification_deliveries: id، event_id، subscription_id، status، attempts، next_attempt_at، locked_until، last_error_code، created_at؛ unique(event_id,subscription_id)، index(status,next_attempt_at). delivery موفق Push به معنی دیده‌شدن نیست.
- c24_rate_limits: bucket_hash primary، window_start، count، expires_at. افزایش اتمیک برای limit؛ cleanup محدود و زمان‌بندی‌شده. ذخیره IP خام لازم نیست؛ HMAC کوتاه‌عمر با secret و سیاست retention.

نام/نوع دقیق ستون‌ها با migration واقعی در تسک 03 نهایی و اسناد هماهنگ شود؛ روابط و قیود معنایی حذف نشوند. اگر dbDelta قید FK را خوب مدیریت نمی‌کند، صحت روابط و تراکنش‌ها در برنامه و تست تضمین شود.

## سفارش و هم‌زمانی
transaction ایجاد سفارش: بررسی نشست/میز/بازبودن، رزرو کلید idempotency با unique، خواندن قیمت/موجودی authoritative، مقایسه قیمت مورد انتظار، محاسبه جمع با overflow bounds، ثبت order/items/event، commit؛ failure rollback کامل. درخواست تکراری با payload یکسان همان سفارش؛ کلید یکسان payload متفاوت 409. حداقل ۲۴ ساعت امکان بازیابی نتیجه idempotency محفوظ؛ تا وجود سفارش نگهداری پیش‌فرض.
تغییر status با version شرطی؛ دو گارسون هم‌زمان یکی موفق و دیگری 409 با داده جدید. ایجاد تسویه و update payment_status و event در یک transaction. notification enqueue پس از commit با قابلیت بازیابی از eventهای ثبت‌شده؛ شکست Push سفارش را rollback یا تکرار نکند.
قیمت snapshot مبنای گزارش است؛ قیمت زنده محصول نباید فاکتور قدیمی را عوض کند. product_id و مقدار از مشتری پذیرفته می‌شود؛ قیمت اعلامی فقط expected_unit_price_toman برای conflict است، نه منبع پول. سقف ۵۰ ردیف، quantity 1..99، note قلم 300، note سفارش 1000، مجموع حداکثر ۱۰۰٬۰۰۰٬۰۰۰ تومان با اعتبارسنجی سرور. نوع عدد رشته‌ای/اعشاری بی‌قاعده پذیرفته نشود.

## مجوز و نشست
قابلیت‌ها: c24_manage_catalog، c24_manage_tables، c24_view_orders، c24_update_orders، c24_handle_calls، c24_settle_orders، c24_view_reports، c24_moderate_reviews، c24_manage_settings. administrator همه؛ waiter فقط view_orders/update_orders/handle_calls. nonce وردپرس به‌تنهایی مجوز نیست؛ current_user_can برای هر endpoint و شیء.
کارمند: WP auth cookie + X-WP-Nonce و HTTPS؛ session منقضی 401 و redirect امن. مهمان: cookie نشست اختصاصی + CSRF token وابسته به نشست، بررسی Origin/Referer هم‌مبدأ برای mutation، محتوای JSON؛ لاگین ناشناس nonce وردپرس به‌تنهایی حفاظت نشست مهمان نیست. بدون CORS wildcard. API عمومی فقط داده منتشرشده؛ شناسه سفارش بدون نشست مالک دسترسی ندهد.

## محدودسازی و حریم خصوصی
پیش‌فرض قابل تنظیم: ایجاد نشست ۳۰ درخواست/۱۰ دقیقه برای bucket شبکه با درنظرگرفتن NAT مشترک کافه؛ سفارش ۱۰/۱۰ دقیقه هر نشست + ۱۲۰/۱۰ دقیقه شبکه؛ فراخوان یک pending برای میز + cooldown ۶۰ ثانیه؛ نظر یک بار هر نشست. متن هرگز HTML اجرایی نباشد. نرخ‌ها با 429 و Retry-After؛ مقادیر اولیه باید در load test برای Wi-Fi مشترک بازبینی شوند. CAPTCHA پیش‌فرض لازم نیست.
تمام پاسخ‌های نشست/سبد/سفارش/پنل/nonce/QR private,no-store و از page cache/CDN مستثنی. کاتالوگ عمومی cache کوتاه با revision و invalidation پس از تغییر. bootstrap شامل اطلاعات شخصی در صفحه cacheشده نباشد؛ نشست از endpoint بدون cache دریافت شود. URL میز با Referrer-Policy: no-referrer و بدون analytics شخص ثالث؛ token پس از exchange از address bar حذف شود. پاسخ catalog فاقد draft/meta خصوصی.

## نگهداری
حذف افزونه به‌صورت پیش‌فرض داده را پاک نکند. حذف دائمی با اقدام مستقل و تأیید دقیق فقط خارج جریان نصب عادی. retention پیشنهادی: نشست منقضی و rate bucket پس از ۳۰ روز پاک/ناشناس‌سازی بدون شکستن سفارش، log فنی ۱۴ روز، سفارش/تسویه طبق سیاست صاحب کافه؛ پاک‌سازی خودکار مالی تا تعیین سیاست انجام نشود. ابزار export خصوصی با capability و no-store؛ CSV injection برای =,+,-,@ و tab/CR خنثی شود.
