# یادولیا | نسخه‌بندی، انتشار، به‌روزرسانی و Changelog
نسخه پیشنهادی 0.1

## ۱. نسخه و سازگاری
هر انتشار محصول دارای Semantic Version (MAJOR.MINOR.PATCH)، build_id یکتا (Git SHA یا release identifier)، released_at UTC، نسخه و build مستقل هر Frontend، backend_version و API contract version است. فایل‌های هر build immutable و نام hash شده؛ نسخه روی UI در قسمت «درباره یادولیا» و در footer پنل‌های مدیریتی قابل مشاهده است.
- مخزن واحد با پوشه‌های Backend/Frontend مستقل؛ CI/CD برای یک product release یک commit SHA و build/نسخه هر Frontend (admin,manager,teacher,student,parent,public) را pin می‌کند. نسخه از tag/release معتبر (مثلا v1.2.0) به build metadata inject شود، نه صرفاً عدد hardcode قدیمی.
- release manifest کنترل‌شده شامل latestVersion، latestBuildId، minimumSupportedVersion، API compatibility، updatePolicy (optional/required)، releaseNotesId، releasedAt و target audience/environment و app role است. نسخه‌های قبل metadata immutable دارند. تنظیم وضعیت current/rollout با مجوز Super Admin یا pipeline؛ امکان توقف انتشار/rollback کنترل‌شده.
- مقایسه SemVer عددی و prerelease نه string؛ اگر buildId متفاوت ولی SemVer برابر، release یکتا تشخیص داده و policy مطابق release بررسی شود. minimumSupportedVersion برای جلوگیری از درخواست نسخه ناسازگار، مستقل از latest. نسخه ادمین/مدیر/معلم/دانش‌آموز/والد ممکن است همزمان روی یک device متفاوت باشد.
- نسخه انتخابی Backend باید با نسخه Frontend منتشرشده و نسخه‌های پشتیبانی‌شده سازگار بماند؛ migrations backward compatible، API /v1 و version headers. نسخه کلاینت برای security authorization قابل اعتماد نیست.

## ۲. روند تشخیص و تایید به‌روزرسانی
مدیر، ادمین کل و معلم (نسخه وب و PWA):
1. در startup، پس از login، resume/visibility change، بازیابی شبکه و بازه زمانی سبک configurable، GET /api/v1/releases/current?app=... با no-store و نسخه کلاینت بررسی شود. چند fetch همزمان تجمیع، و offline/error باعث blocking کاذب نشود.
2. در صورت وجود نسخه جدید، modal/banner واضح «نسخه جدید یادولیا آماده است»، نسخه فعلی و جدید، Changelog مناسب نقش، «به‌روزرسانی» و «بعداً». برای هر release فقط یک پیشنهاد در هر دوره تعیین‌شده؛ dismiss برای همان release، نه همه نسخه‌های آینده.
3. انتخاب «بعداً» نسخه فعلی را تا وقتی سازگار است نگه دارد. انتخاب «به‌روزرسانی» ابتدا عملیات در حال ذخیره/ارسال، فرم تغییرکرده و session فعال را بررسی کند؛ کاربر با ذخیره/پایان کار یا تایید آگاهانه خروج ادامه دهد. هیچ refresh ناگهانی با از دست رفتن داده مجاز نیست.
4. اگر SW جدید waiting است، پس از تایید و رسیدن به safe point پیام SKIP_WAITING به همان worker ارسال شود؛ یک بار controllerchange یا handshake نسخه جدید، reload کنترل‌شده؛ برای multi-tab هماهنگی BroadcastChannel/معادل و جلوگیری از reload loop. در صورت عدم وجود worker، دانلود shell جدید از URL قابل اعتبارسنجی و reload تحت کنترل. نصب worker خاموش و فعال‌سازی محصول دو اتفاق متفاوت‌اند.
5. پس از reload، کلاینت build_id واقعی را با target مقایسه کند؛ موفقیت فقط در صورت تایید نسخه جدید. در خطا/آفلاین نسخه فعلی سازگار بماند و مسیر retry؛ حذف cache قبلی بعد از فعال‌سازی معتبر و خروج clientهای وابسته، نه قبل از update. اگر update policy required و نسخه زیر minimum است، پیام روشن الزامی و محدودیت عملیات ناسازگار تا تایید و update؛ بدون نصب/refresh ناگهانی یا قطع عملیات در حال ذخیره. عملیات امن مثل logout و مشاهده راهنمای update در دسترس باشند.
6. نسخه دانش‌آموز: کاربر الزام prompt برای آن اعلام نکرده؛ پیشنهاد طراحی اولیه، بروز شدن در safe point بین جلسات، بدون وقفه در سوال/آزمون فعال، با پیام ساده در صورت نیاز. هیچ ارزیابی ناقص به دلیل update نهایی نشود. تصمیم نمایش Changelog دانش‌آموز قابل تنظیم و پیش‌فرض ساده.

## ۳. Changelog از Commitهای Git
فرمت پیشنهادی Conventional Commits:
- feat: قابلیت جدید → امکانات جدید
- fix: رفع خطا → اصلاحات
- perf: بهبود عملکرد → بهبودها
- refactor/docs/test/ci/chore: پیش‌فرض فقط یادداشت داخلی، مگر توضیح کاربرمحور
- BREAKING CHANGE: تغییر ناسازگار و الزامات مهاجرت/Update
- security: تغییر امنیتی با متن عمومی مناسب، بدون افشای جزئیات حساس

CI release job کامیت‌های مخزن واحد را از tag قبلی تا commit/tag نسخه جدید جمع‌آوری، squash/merge تکراری را dedupe و گروه‌بندی می‌کند. ورودی PR/commit دارای audience (admin, manager, teacher, student, all) و خلاصه فارسی قابل فهم در صورت نیاز؛ انتشار عمومی نیازمند بازبینی. Changelog خام با پیام‌های فنی، secret، شناسه دانش‌آموز، URL خصوصی و اطلاعات مدرسه وارد پیام کاربران نشود. متن اصلی از کامیت‌ها تولید و برای نقش‌ها پالایش شود. نسخه Markdown برای Git و JSON versioned برای API. release note نسخه قدیمی نیز نگهداری شود تا کاربر چند نسخه عقب، مجموع تغییرات نسخه‌های دیده‌نشده را ببیند.

نمونه قرارداد (نمایشی، نه انتشار واقعی):
```json
{
  "productVersion": "1.2.0",
  "buildId": "example-release-sha",
  "appRole": "teacher",
  "frontendVersion": "1.2.0",
  "appBuildId": "example-teacher-build",
  "backendVersion": "1.2.0",
  "minimumSupportedVersion": "1.0.0",
  "apiVersion": "v1",
  "updatePolicy": "optional",
  "releasedAt": "2026-12-10T09:00:00Z",
  "releaseNotes": [
    {"type":"feature","audience":["teacher","manager"],"title":"گزارش نقاط ضعف","description":"نمایش وضعیت زیرمهارت‌ها"}
  ]
}
```

## ۴. CI/CD و کش
- build → tests → تولید metadata و changelog از tag/commits → انتشار artifacts hash → deploy Backend compatible → deploy appهای مستقل و PWA shells/SW مربوط → smoke test → فعال کردن release metadata برای اعلام update. اگر smoke ناموفق، latest pointer جابه‌جا نشود. Rollback به نسخه تست‌شده و سازگار با DB؛ نسخه rollback با build ID مشخص؛ rollback به SemVer پایین‌تر با دستور صریح target release و policy اعلام شود، نه به عنوان نسخه جدید عادی.
- HTML shell و SW script/header مناسب revalidation، endpoint current/no-store؛ hashed static assets cache immutable؛ نگهداری assetهای نسخه قبلی تا پایان پنجره پشتیبانی؛ هر نقش cache namespace مستقل. نسخه اعلام‌شده تنها پس از آماده بودن asset و backend.
- امکان انتشار یک app بدون build/deploy اجباری بقیه؛ compatibility API مشترک و release channel per role.
- ثبت deployment و release activation، نتیجه update client در صورت نیاز بصورت telemetry حداقلی و بدون داده آموزشی؛ تاریخچه در پنل Super Admin. کنترل وضعیت انتشار و minimumSupportedVersion فقط با مجوز و audit.

## ۵. پذیرش و تست
- سه نقش مدیریتی/معلم روی web/PWA نسخه 1.0 و 1.1 را تشخیص دهند؛ changelog فارسی از commits نقش مربوط و نسخه قبلی تا جدید نمایش داده شود.
- «بعداً» نسخه سازگار را بدون reload نگه دارد؛ «به‌روزرسانی» پس از safe point به build جدید برسد؛ بررسی build ID و عدم reload loop.
- کاربر دارای فرم ذخیره‌نشده، چند tab، جلسه بازی فعال یا پاسخ pending داده از دست ندهد. تغییر نسخه دانش‌آموز حین آزمون رخ ندهد.
- انتشار نصفه، آفلاین، cache stale، SW waiting و rollback؛ پیام موفق قبل از تایید build جدید داده نشود.
- مقایسه 1.10.0 و 1.9.0 صحیح؛ نسخه حداقل ناسازگار به کنترل update هدایت شود؛ هیچ عملیات قدیمی خارج از API compatibility پذیرفته نشود.
- release note بدون اطلاعات شخصی/secret؛ تغییرات مشترک و نقش خاص درست؛ version در UI و Release API یکسان باشد.

## استقلال artifact از دامنه
CI/CD همان artifact را روی هر محیط با config runtime و تنظیمات Nginx/TLS/CORS متناظر deploy کند. تغییر دامنه نیازمند config validation، smoke، برنامه rollback و اطلاع‌رسانی PWA/session/لینک است، نه تغییر سورس یا rebuild. [راهنمای تغییر دامنه](YADOLIA-Domain-Configuration-and-Migration-v0.1.md).

## استقرار خودکار در محیط اولیه
برای دامنه اولیه `javid-tajrishi.ir` (config محیطی) و توسعه بعدی، [deploy/deploy.sh و راهنمای استقرار](../../deploy/README.md) هر ۳۰ ثانیه با دو ورودی cron شاخه main مخزن واحد را بررسی می‌کند. اگر SHA تغییر کند، همه appها و Backend از همان SHA pin شده Build/Deploy شوند؛ تنظیم عملیاتی DEPLOY_PUBLIC=false فقط سایت عمومی غیرفعال یا مستقل را مستثنا می‌کند؛ این سیاست rollout خودکار فعلی است و قابلیت build مستقل app در معماری حفظ می‌شود. هیچ build در پوشه live اجرا نشود؛ flock، release generation، rollback و smoke اجباری. فقط پس از موفقیت همه برنامه‌ها release metadata فعال شود. اجرای دستی با --force ممکن است. هوک‌های host و برنامه‌های واقعی هنوز به هنگام پیاده‌سازی تکمیل و تست شوند.

## پیاده‌سازی تولید Changelog فارسی
ابزار [release/generate-changelog.py](../../release/README.md) از backend/VERSION و بازه SHA آخرین release موفق تا نسخه جدید مخزن واحد، JSON تفکیک نقش و Markdown فارسی تولید می‌کند. release candidate قبل از Build آماده می‌شود؛ commitهای کاربرمحور بدون trailer فارسی بازبینی‌شده یا internal صریح رد می‌شوند. فقط PUBLISH_HOOK پس از smoke حق فعال‌کردن metadata و ذخیره تاریخچه را دارد. API و UI نمایش نسخه و تاریخچه هنوز در تسک‌های 045/047 تکمیل می‌شوند.
