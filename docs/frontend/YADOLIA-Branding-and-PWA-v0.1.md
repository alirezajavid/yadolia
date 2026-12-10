# یادولیا | هویت بصری مدارس و برنامه‌های PWA
نسخه پیشنهادی 0.1

## ۱. هویت مستقل مدارس
هر مدرسه یک پروفایل برند (School Branding) مستقل و نسخه‌دار دارد. بعد از ورود مدیر و انتخاب مدرسه مجاز، رابط با نام، لوگو، رنگ اصلی/فرعی، رنگ پس‌زمینه، تصویر/آیکن اختیاری نمایش داده شود. فونت اصلی مشترک همه مدارس و appها طبق استاندارد Frontend (وزیرمتن تاییدشده) ثابت است و با تم مدرسه تغییر نمی‌کند. همین برند در پنل معلم و دانش‌آموز همان مدرسه نیز اعمال می‌شود تا تجربه یکپارچه باشد؛ رابط Super Admin دارای برند عمومی یادولیا است.
- مدیر مدرسه فقط برند مدرسه خود را در محدوده مجاز مدیریت و پیش‌نمایش کند؛ Super Admin می‌تواند برند پیش‌فرض یادولیا و تنظیمات مجاز را مدیریت کند.
- [استاندارد رابط و فونت](../engineering/YADOLIA-Frontend-Standards-v0.1.md) مرجع مشترک است.
- برند از Theme Engine بازی جداست: School Branding برای پوسته کلی مدیریت/ورود به محیط مدرسه؛ Game Theme برای ظاهر خود بازی و مناسب سن و موتور. برند مدرسه نباید پاسخ، قواعد بازی یا امتیازدهی را تغییر دهد.
- Backend فقط برند tenant احراز‌شده را برگرداند. لوگو و تصاویر معتبر، سقف اندازه و MIME، sanitization SVG در صورت پشتیبانی، عدم اجرای CSS/HTML/JS دلخواه؛ رنگ‌ها به design token محدود و از نظر کنتراست معتبر باشند.
- هنگام ورود، تغییر مدرسه یا خروج، theme در وضعیت کلاینت و CSS variables reset و سپس برند مجاز بارگذاری شود؛ نمایش موقت برند مدرسه دیگر یا flash نامناسب ممنوع. در صورت نبود برند، پیش‌فرض یادولیا استفاده شود.
- قبل از احراز هویت پوسته عمومی و بدون افشای برند خصوصی؛ در آینده لینک اختصاصی مدارس فقط با توافق منتشر شود.
- تغییر برند بدون Deploy، با نسخه و audit؛ پیش‌نمایش و reset به default.

## ۲. سه اپ نصب‌شدنی مستقل
سه Frontend مستقل Vue/Quasar در workspace مشترک با build/deploy، origin، manifest و service worker مستقل؛ در معماری کلی پنج Frontend نقش و وب‌سایت عمومی داریم. تجربه، آیکن، نام، مسیر آغاز و layout مناسب هر نقش؛ نصب یک نقش جایگزین نصب نقش دیگر نمی‌شود.

| نقش | نام نصب | زیردامنه نمونه؛ Manifest id / scope / start URL |
|---|---|---|
| Student | یادولیا دانش‌آموز | student.yadolia.example ; / ; / ; / |
| Teacher | یادولیا معلم | teacher.yadolia.example ; / ; / ; / |
| School Manager | یادولیا مدیر | manager.yadolia.example ; / ; / ; / |

مسیرهای نمونه؛ id پایدار و مستقل از نسخه/حساب/مدرسه؛ role-specific manifest و registration path در origin خود (مثلا /sw.js). display=standalone، icons 192/512 و maskable، lang=fa، dir=rtl، theme/background color. برند مدرسه پس از ورود در shell اعمال می‌شود؛ پیش‌فرض نام و آیکن نصب بر اساس نقش است تا نصب‌ها دائم تغییر نکنند. برای کاربر چندمدرسه‌ای، همان PWA نقش، با انتخاب مدرسه و اعتبارسنجی tenant. نصب مجزا برای هر مدرسه یا PWA ادمین کل در این نسخه الزام نیست؛ Super Admin و Parent Frontend وب مستقل روی زیردامنه خود دارند؛ PWA آن دو فعلاً الزام ندارد.
- هر role route و قابلیت Backend با مجوز مستقل؛ مسیر نصب و manifest مدرک هویت یا مجوز نیست.
- HTTPS، route fallback Nginx، origin جدا و SW scope مستقل، app shell assets از مسیرهای نقش و shared static assets با hash.
- cache عمومی asset/static shell به تفکیک role + build؛ محتوای شخصی، پاسخ سوال، session، گزارش و داده دانش‌آموز cache عمومی یا offline persistent نشود. عدم شبکه: نمایش وضعیت offline؛ ارسال پاسخ جدید فقط با backend معتبر در MVP. logout/change tenant پاک‌سازی داده موقت و context.

## ۳. پیشنهاد نصب هنگام اولین ورود
1. کاربر در Frontend نقش خود احراز هویت می‌شود؛ معلم/مدیر با username/password و دانش‌آموز با رمز یا لینک مستقیم امن بر اساس تنظیمات مدرسه؛ برند مدرسه و app shell معتبر آماده می‌شود.
2. اگر در حالت نصب‌شده/standalone است، پیشنهاد نصب نمایش داده نشود.
3. در اولین ورود موفق روی مرورگر/دستگاه، modal سبک «یادولیا را نصب کنید» با نام و مزیت نقش، دکمه نصب و «فعلاً نه» نمایش داده شود؛ پیشنهاد مزاحم بازی فعال یا عملیات جاری نباشد.
4. روی مرورگرهایی که install event و prompt بومی را پشتیبانی می‌کنند، دکمه نصب تنها در صورت آماده بودن prompt آن را با gesture کاربر فعال کند. دریافت event پیش از login مجاز ولی prompt فقط بعد از ورود و با انتخاب کاربر باشد.
5. روی مرورگرهای بدون prompt بومی، راهنمای نصب دستی نمایش داده شود (برای iOS با مسیر Add to Home Screen در منوی مرورگر سازگار)؛ پیام موفقیت فقط با نشانه واقعی نصب یا standalone، نه صرف کلیک.
6. رد کردن prompt نباید مانع استفاده وب شود. وضعیت «نصب پیشنهاد شد/رد شد» در سطح origin/device + role و preference؛ نصب شده بودن با feature detection بررسی شود، نه اعتماد به local flag دائمی. مسیر «نصب برنامه» در تنظیمات همواره قابل دسترسی در صورت سازگاری.
7. ورود اول نصب خودکار و اجباری نیست؛ امکان مرورگر/OS محدود است.

## ۴. جلوگیری از زوم ناخواسته در نسخه نصب‌شده
- viewport استاندارد width=device-width, initial-scale=1, viewport-fit=cover؛ تنظیم responsive برای عرض واقعی دستگاه، safe-area، orientation؛ بدون fixed width، overflow افقی و جابجایی layout.
- اندازه فونت ورودی‌ها حداقل 16px، input مناسب اعداد/متن، action targets بزرگ و جلوگیری از double-tap zoom ناخواسته با touch-action: manipulation در کنترل‌ها. روی سطح بازی لمسی که gesture اختصاصی دارد رفتار touch/zoom به همان سطح محدود شود و scroll سایر بخش‌ها حفظ شود.
- نتیجه مورد انتظار: هنگام باز شدن کیبورد، لمس دکمه، وارد کردن مقدار و استفاده روزمره از نسخه نصب‌شده، صفحه خودکار بزرگ‌نمایی نشود و هیچ بخش نیاز به zoom نداشته باشد.
- قفل اجباری zoom در کل برنامه (user-scalable=no یا maximum-scale=1) توصیه نمی‌شود؛ قابلیت بزرگ‌نمایی عمدی برای دسترس‌پذیری حفظ شود و محدودیت مرورگر/سیستم‌عامل محترم باشد. کنترل gesture بازی با تست واقعی دستگاه.
- تست iOS Safari/Home Screen، Android Chrome، تبلت، دسکتاپ؛ portrait/landscape و keyboard open/close؛ عدم overflow و عدم input zoom، contrast، reduced motion و keyboard navigation.

## ۵. معیار پذیرش
- دو مدرسه با لوگو/رنگ متفاوت در حساب مدیر، معلم و دانش‌آموز؛ تغییر tenant و logout هیچ برند یا داده خصوصی دیگری را باقی نگذارد. تغییر برند بدون deploy.
- نصب دانش‌آموز، معلم و مدیر به‌صورت سه اپ مستقل با نام/آیکن و start URL مناسب؛ ورود نقش اشتباه از مسیر نصب، دسترسی غیرمجاز ندهد.
- پس از اولین login موفق هر نقش PWA (دانش‌آموز با هر روش مجاز) در دستگاه سازگار prompt مناسب؛ در انقضای session یا تغییر policy مسیر ورود فعلی مدرسه ارائه شود؛ رد/نصب قبلی، prompt تکراری مزاحم ندهد؛ fallback نصب دستی روی مرورگر بدون install prompt.
- نصب‌شده و وب بدون زوم ناخواسته هنگام ورود، کیبورد، لمس و انیمیشن؛ امکان بزرگ‌نمایی عمدی برای دسترس‌پذیری.
- SW و cache یک نقش فایل private/نسخه ناهماهنگ نقش دیگر را استفاده نکند؛ update مطابق [مدیریت نسخه](../operations/YADOLIA-Release-and-Update-v0.1.md).
- نبود شبکه، صفحه امن و پیام واضح نمایش دهد؛ private API responses در cache کشف نشوند.

## منابع فنی
- [MDN — Making PWAs installable](https://developer.mozilla.org/en-US/docs/Web/Progressive_web_apps/Guides/Making_PWAs_installable)
- [MDN — start_url](https://developer.mozilla.org/en-US/docs/Web/Progressive_web_apps/Manifest/Reference/start_url)
- [web.dev — Service workers](https://web.dev/learn/pwa/service-workers)

## استقلال از دامنه و مهاجرت PWA
Manifest id/scope/start_url، SW و assetهای داخلی relative و هم-origin؛ URLهای API و سایر appها از runtime config عمومی و معتبر. دامنه موقت نباید در bundle ثبت شود. تغییر origin نصب قبلی را خودکار به origin جدید منتقل نمی‌کند؛ مسیر اطلاع‌رسانی، ورود مجدد و نصب در دامنه جدید طبق [سند مهاجرت دامنه](../operations/YADOLIA-Domain-Configuration-and-Migration-v0.1.md).
