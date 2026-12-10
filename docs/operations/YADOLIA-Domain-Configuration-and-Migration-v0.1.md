# یادولیا | تنظیم دامنه و مهاجرت بین دامنه‌ها
نسخه 0.1 — الزام تاییدشده محصول

## ۱. اصل معماری
نام دامنه نهایی شرط آغاز توسعه یا استقرار نیست. هر محیط (local، staging، production) دامنه/URL مستقل دارد. شروع با دامنه موقت و تغییر دامنه بعدی بدون تغییر سورس، migration داده آموزشی یا ساخت مجدد bundleهای برنامه ضروری است. نام برند و تنظیمات دامنه مستقل هستند. مثال‌های `*.example` در مستندات صرفاً placeholder هستند؛ هیچ دامنه واقعی یا موقت در کد، build، JS/CSS، migration، seed، URL تولیدشده ثابت، manifest، SW، template PDF یا اسکریپت deploy هاردکد نشود. نام پروژه در repo با این تصمیم تغییر نمی‌کند.

## ۲. قرارداد تنظیمات استقرار
یک فایل پیکربندی محیطی خارج از سورس برای deployment source of truth است. ابزار استقرار از آن تنظیمات Laravel، runtime config عمومی هر Frontend، Nginx، DNS/TLS و Origin allowlist را تولید یا اعتبارسنجی می‌کند. نام متغیرها نمونه قرارداد هستند:
```dotenv
BASE_DOMAIN=temporary.example
PUBLIC_URL=https://temporary.example
API_URL=https://api.temporary.example
ADMIN_URL=https://admin.temporary.example
MANAGER_URL=https://manager.temporary.example
TEACHER_URL=https://teacher.temporary.example
STUDENT_URL=https://student.temporary.example
PARENT_URL=https://parent.temporary.example
```
BASE_DOMAIN پیش‌فرض قابل استفاده برای تولید URLهاست؛ URLهای صریح به‌عنوان override مجاز، واحدهای استقرار با پورت/مسیر محیط dev نیز قابل تعریف. کلید Laravel APP_URL از API_URL تولید شود. URLها باید مطلق و معتبر، originها یکتا به ازای هر نقش/محیط و در production HTTPS باشند. از header Host/Forwarded بدون trusted proxy/host validation برای تولید لینک یا تعیین مجوز استفاده نشود. Startup/deploy با تنظیم ناقص، host غیرمجاز، origin مبهم یا URL نامعتبر fail closed. secret جدا و خارج از git؛ نمونه env تنها placeholder.

## ۳. Backend
تنظیمات URL، route links، CORS، CSRF trusted origins، mapping origin→role، trusted hosts و cookie settings از config مرکزی بارگذاری شوند. در Laravel env فقط در config files خوانده شود؛ پس از تغییر محیط cache config و workerها refresh و health/smoke test اجرا شود. لینک دانش‌آموز، دعوت/reset، QR/PDF، callback، asset URL و لینک public توسط URL builder با canonical origin مجاز و route relative ساخته شوند، نه string concatenation پراکنده. در DB شناسه/مسیر مرجع و token hash (نه URL کامل ثابت یا token خام) ذخیره شود؛ لینک‌های غیرحساس در زمان رندر و لینک‌های حامل token فقط در زمان صدور امن تولید شوند؛ token خام از hash قابل بازیابی نیست و صدور مجدد طبق سیاست ابطال/rotation انجام می‌شود. URLهای بیرونی واقعیِ محتوای کاربر از تنظیم دامنه پلتفرم مستقل‌اند.

## ۴. Frontend و PWA
هر app قبل از bootstrap با config عمومی versioned در مسیر هم‌origin مانند /runtime-config.json بارگذاری شود؛ حاوی URLهای عمومی و API base URL، role و schema version، بدون secret. runtime config از SW و persistent cache خارج، fetch با no-store و اعتبارسنجی schema/role/origin؛ اگر ناقص است پیام خطای قابل فهم و توقف امن، بدون fallback به دامنه production. API client و navigation/cross-app links فقط این config را مصرف کنند. URLهای internal، تصاویر محلی، manifest id/scope/start_url و SW registration به‌صورت relative یا مسیر هم‌origin؛ نسخه PWA قابل update در origin جاری، نه بین دو دامنه متفاوت. Manifest/public assets و release metadata نباید دامنه ثابت در bundle داشته باشند. همان artifact immutable باید روی دامنه آزمایشی دوم کار کند.

## ۵. برنامه تغییر دامنه در محیط عملیاتی
1. دامنه جدید، DNS، TLS و server blocks همه نقش‌ها و API را آماده و smoke test انجام دهید؛ دامنه قبلی تحت مالکیت و HTTPS معتبر باقی بماند.
2. config جدید را روی همان release artifacts و همان backend/DB اعمال کنید. CORS/CSRF/origin-role، cookieها، trusted host، URLهای لینک/PDF، cache config و workers را هماهنگ کنید؛ هیچ wildcard یا bypass احراز هویت برای انتقال مجاز نیست.
3. برای دوره انتقال در صورت نیاز استقرار قبلی کنترل‌شده حفظ شود یا صفحه اطلاع‌رسانی با لینک امن به origin جدید ارائه شود. برای URLهای عمومی غیرحساس redirect مناسب به origin جدید مجاز است. لینک‌های حامل token، QR ورود، دعوت/reset یا session نباید با redirect عمومی/لاگ یا referrer نشت کنند. لینک‌های قدیمی فقط در صورت حفظ دامنه قدیمی و طراحی/آزمون سازگاری امن قابل استفاده‌اند؛ در غیر این صورت دوباره صادر شوند. برگه‌های PDF چاپ‌شده و QR قبلی را در صورت عدم امکان سازگاری باید مجدداً توزیع کرد.
4. روی دامنه جدید ورود مجدد لازم است؛ session/cookieهای origin قبلی خودکار منتقل نشوند. PWA نصب‌شده به origin قبلی وابسته است؛ اطلاع‌رسانی و مسیر نصب نسخه جدید برای student/teacher/manager فراهم شود (ممکن است لازم باشد اپ قبلی حذف و اپ جدید نصب شود). داده آموزشی در DB مرکزی حفظ می‌شود. هیچ token یا اطلاعات خصوصی در URL انتقال داده نشود.
5. rollback با config/routeهای قبلی تا زمانی که مالکیت دامنه قبلی برقرار است؛ پس از تایید و اطلاع‌رسانی، حذف originهای قبلی از allowlist و ابطال session/لینک‌های قدیمی مطابق سیاست. DNS/TLS زمان جداگانه دارند.

## ۶. پذیرش و تست
- یک commit و همان artifacts frontend و backend ابتدا با دامنه A و بعد B، فقط با config/deploy، روی DB یکسان اجرا شوند؛ تست‌های end-to-end نقش‌ها، درخواست مدرسه، ورود رمز/لینک، QR، PWA install/update، گزارش، media و release metadata موفق.
- بررسی خودکار کد و artifact برای عدم وجود دامنه واقعی/موقت خارج فایل config محیطی؛ مثال‌های docs/tests و URL بیرونی عمدی با allowlist قابل قبول.
- در production عدم تنظیم URL یا origin اشتباه → fail closed؛ درخواست Host یا Origin غیرمجاز رد، بدون cross-role/cross-tenant leakage.
- داده‌ها و شناسه‌های تاریخی یکسان باقی بمانند؛ تغییر origin به کاربر پیام ورود/نصب مجدد صحیح دهد؛ rollback تست شود. اعتبار لینک چاپ‌شده قدیمی وابسته به دامنه و سیاست انتقال است، تضمین بی‌قید نیست.

منابع فنی: [MDN Manifest id](https://developer.mozilla.org/en-US/docs/Web/Progressive_web_apps/Manifest/Reference/id)، [MDN Same-origin policy](https://developer.mozilla.org/en-US/docs/Web/Security/Defenses/Same-origin_policy).

## دامنه آغازین تاییدشده
برای شروع، `javid-tajrishi.ir` آماده است. در config خارج repo روی سرور `BASE_DOMAIN=javid-tajrishi.ir` قرار گیرد؛ با همان generator همه URLها مشتق می‌شوند. هنگام تغییر دامنه، فقط configuration و تنظیمات محیطی طبق برنامه مهاجرت تغییر کنند. [راهنمای deploy](../../deploy/README.md).
