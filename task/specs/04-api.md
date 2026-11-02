# قرارداد REST نسخه اول

Base از rest_url('cafe24/v1/') ساخته شود؛ /wp-json hardcode نشود تا plain permalink و subdirectory کار کند. تمام شناسه‌های عددی positive integer؛ token/code opaque؛ pagination پیش‌فرض ۲۰، حداکثر ۱۰۰، فیلتر sort allowlist. پاسخ موفق `{data: ..., meta?: {page,per_page,total,total_pages}}`. خطا مطابق WP_Error: `{code,message,data:{status,fields?,retry_after?,current?,changes?}}`. UI بر اساس code تصمیم بگیرد، متن انگلیسی سرور را مستقیم به کاربر فارسی ندهد.

## public و guest
- GET /config: brand_name_fa/en، open، currency='TOMAN'، timezone، supported_locales، catalog_revision، قابلیت‌های عمومی. بدون secret/کلید/nonce کارمند.
- GET /categories: id، parent_id (null ریشه)، name_fa، name_en/description_* برابر null وقتی خالی (بدون ترجمه جعلی)، sort_order؛ فقط مسیرهای فعال. cache کوتاه + revision.
- GET /products?category_id=&search=&page=&per_page=&sort=: id، name_fa، name_en|null، description_fa|en|null، price_toman (integer؛ صفر مجاز)، available، categories (فقط idهای با مسیر فعال)، primary_category_id (مقدار ذخیره‌شده حتی اگر مسیرش غیرفعال باشد — بازنویسی پنهان ممنوع)، image {url,alt,width,height}|null، gallery[]، sort_order. descendant فعال؛ جست‌وجوی FA/EN با normalize ی/ي و ک/ك و ارقام فقط برای match. sort allowlist=`sort_order`. ترتیب پایدار sort_order سپس id.
- GET /products/{id}: همان shape، unpublished/خارج از نمایش عمومی برابر 404.
- POST /sessions/exchange: `{table_token}`؛ بعد اعتبارسنجی cookie صادر کند، پاسخ `{table:{id,label},expires_at,csrf_token}`. ایجاد نشست داده حساس است؛ origin/rate limit و no-store. در نشست معتبر همان میز reuse و در میز متفاوت exchange بدون تأیید کلاینت نکن؛ کد table_change_requires_confirmation و درخواست مجدد با confirm_table_change=true. سرور هم نشست قبلی را revoke کند.
- GET /session: نشست فعلی یا data:null در حالت بدون نشست، csrf token فقط برای نشست معتبر. نشست منقضی به‌وضوح expired؛ بدون ساخت خودکار نشست.
- POST /orders با header Idempotency-Key UUID و X-Cafe24-CSRF: `{items:[{product_id,quantity,expected_unit_price_toman,note?}],note?}`. ۲۰۱ برای جدید و ۲۰۰ برای replay. خروجی order DTO با اقلام snapshot، وضعیت، مبلغ، زمان، code، table label؛ بدون secret. قیمت conflict با 409 و changes؛ هیچ سفارش ناقص.
- GET /orders: فقط نشست فعلی با pagination؛ GET /orders/{public_code}: فقط مالک همان نشست، در غیر این صورت 404.
- GET /orders/by-key/{key}: بازیابی نتیجه ارسال نامطمئن همان نشست؛ 404 فقط اگر واقعاً وجود ندارد. key پرایوت و no-store.
- GET /calls/current: وضعیت فراخوان باز/آخرین مربوط به میز نشست، بدون اطلاعات خصوصی دیگران.
- POST /calls: body خالی، نشست و csrf معتبر؛ ۲۰۱ برای جدید، ۲۰۰ با already_open برای فراخوان موجود، 429 برای cooldown بعد از بسته‌شدن؛ کاربر به‌وضوح وضعیت موجود را ببیند.
- POST /reviews: `{rating,body?,display_name?}`؛ ۲۰۱، status pending. unique نشست؛ تکرار 409 review_already_exists.
- GET /reviews/summary: count، average nullable، distribution فقط approved؛ GET /reviews/public: متن و نام تأییدشده و تاریخ، بدون table/session. هیچ نظر آزمایشی در production.

## staff — cookie وردپرس، nonce و capability
- GET /staff/feed?after_event_id=: تغییرات سفارش/فراخوان، cursor آخرین event، server_time؛ در اولین fetch snapshot فعال + cursor سازگار، پس از آن events بدون گم‌شدن بین snapshot و cursor. cursor خیلی قدیمی پاسخ requires_full_refresh. event payload کمینه، pagination یا has_more مشخص. زمان و id توأم مرتب شوند؛ فقط timestamp کافی نیست.
- GET /staff/orders?from=&to=&table_id=&status=&page=: تاریخچه با بازه معتبر و محدودیت حداکثر ۹۳ روز در هر درخواست. GET /staff/orders/{id}: جزئیات و timeline.
- PATCH /staff/orders/{id}/status: `{status,version}`؛ مجوز update_orders، transition مجاز، 409 در رقابت.
- PATCH /staff/calls/{id}: `{status}`، acknowledged یا resolved، عملیات اتمیک و transition معتبر؛ نتیجه conflict روشن.
- POST /staff/push-subscriptions: `{endpoint,keys:{p256dh,auth}}`؛ user از session، نه body؛ limit مثلاً ۵ دستگاه فعال هر کاربر. GET وضعیت فقط همین دستگاه با fingerprint غیرحساس؛ DELETE /staff/push-subscriptions/{id} فقط مالک یا مدیر مجاز. subscription متعلق به حساب قبلی روی دستگاه مشترک هنگام خروج/تغییر حساب پاک شود.
- GET /staff/push-config: فقط public VAPID key و enabled؛ private key هرگز.

## admin — همان احراز هویت با capability متناظر
- GET/POST /admin/products؛ GET/PATCH/DELETE /admin/products/{id}. فیلتر: status=draft|publish|trash|any، category_id، available، search، page، per_page. DELETE=trash (تکرار امن). media فقط attachment تصویری؛ حذف از گالری فایل Media را پاک نمی‌کند. no-store.
- GET/POST /admin/categories؛ GET/PATCH/DELETE /admin/categories/{id}. فیلتر active/search/pagination. منع چرخه/parent خودی؛ حذف دارای فرزند یا محصول (حتی draft/trash) با 409 code=`conflict`؛ cascade پنهانی ممنوع. غیرفعال‌کردن ≠ حذف.
- GET/POST /admin/tables؛ PATCH /admin/tables/{id} برای label/active؛ POST /admin/tables/{id}/rotate-token و /revoke-sessions؛ GET /admin/tables/{id}/qr-payload برای URL چاپ مجدد با no-store و audit. DELETE میز تاریخی archive؛ شناسه دوباره استفاده نشود.
- GET /admin/tables/{id}/sessions: نشست‌های فعال با زمان، بدون secret؛ POST /admin/sessions/{id}/revoke.
- GET /admin/orders و /admin/orders/{id}: filters از/to/table/status/payment_status؛ pagination. status تغییر از همان سرویس staff با capability.
- POST /admin/orders/{id}/settle: `{method,version}`؛ capability settle_orders، فقط served/unpaid، قید unique؛ replay همان تسویه نتیجه فعلی بدون ثبت مجدد، ناسازگاری 409. مبلغ را سرور از snapshot می‌گیرد.
- GET /admin/reports/summary?from=&to=&table_id=: order_count غیرلغوشده، item_count served، ordered_total_toman غیرلغوشده، settled_sales_toman بر اساس settled_at، settled_count و scope دقیق.
- GET /admin/reports/products: محبوب/کم‌سفارش و count صفر فعال، از/to و table؛ GET /admin/reports/hourly: bucket محلی با day/hour/count، بر اساس created_at غیرلغوشده. GET /admin/reports/export: CSV همان scope با capability و محافظت injection. حداکثر ۹۳ روز برای query تعاملی؛ بازه بزرگ‌تر با صفحه‌بندی/خروجی محدود مستند، نه بارگذاری همه DB.
- GET /admin/reviews: status/rating/table/from/to؛ PATCH /admin/reviews/{id}: `{status}`. متن خام کاربر بی‌صدا تغییر نکند؛ تعدیل فقط وضعیت.
- GET/PATCH /admin/settings: نام، پیام تعطیلی fa/en، open، timezone ثابت معتبر، اطلاعات تماس اختیاری، cooldown/limits در bounds. VAPID private و کلید رمز QR از محیط سرور، نه فرم GET عمومی. GET /admin/health: HTTPS، cron، DB version، push enabled، صف عقب‌مانده، بدون افشای راز.

## کد خطاهای مشترک
validation_error=400؛ auth_required=401؛ forbidden=403؛ csrf_invalid=403؛ not_found=404؛ session_expired=401؛ table_inactive=403؛ cafe_closed=409؛ table_change_requires_confirmation=409؛ price_changed=409؛ product_unavailable=409؛ invalid_transition=409؛ version_conflict=409؛ idempotency_conflict=409؛ review_already_exists=409؛ rate_limited=429؛ configuration_error=503؛ temporarily_unavailable=503.

تاریخ فیلتر به صورت ISO8601 با offset معتبر یا UTC؛ from شامل، to غیرشامل. UI بازه روز محلی را به مرز UTC درست تبدیل کند. timestamp بدون timezone رد شود. پاسخ خطا SQL، stack، مسیر فایل یا cookie را افشا نکند. قرارداد تغییریافته باید در همین سند و TypeScript DTO هماهنگ شود؛ type cast برای مخفی‌کردن ناسازگاری ممنوع.
