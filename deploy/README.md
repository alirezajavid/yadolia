# استقرار خودکار یادولیا (Ubuntu / Nginx)

## وضعیت
اسکریپت هماهنگ‌کننده و build adapter واقعی آماده و با Git محلی/هوک‌های آزمایشی تست شده‌اند. اسکلت Quasar و Backend Laravel 13 نسخه 0.11.0 با composer.lock و endpoint /api/v1/health در مخزن موجودند؛ آزمون CI نسخه 0.10.0 با SQLite و MySQL موفق شده است و آزمون نسخه جدید باید تایید شود، اما تنظیمات عملیاتی PHP-FPM، runtime configuration سرور، سرویس worker، endpoint metadata انتشار و هوک‌های host تکمیل نشده‌اند؛ در نتیجه این اسکریپت هنوز برای فعال‌سازی روی سرور production آماده نیست. پس از ساخت برنامه‌ها و تکمیل هوک‌های اجباری، تست staging و تایید عملیاتی لازم است.

دامنه اولیه تاییدشده: `javid-tajrishi.ir`. در فایل محیطی روی سرور مقدار `BASE_DOMAIN=javid-tajrishi.ir` تنظیم شود، نه در سورس/manifest. سپس public روی دامنه اصلی و API، admin، manager، teacher، student و parent روی زیردامنه‌های همنام قرار می‌گیرند. تغییر بعدی دامنه از طریق config/هوک آماده‌سازی/DNS/TLS و طبق سند مهاجرت انجام می‌شود.

## فایل‌ها
- `deploy.sh`: polling مخزن واحد، fetch شاخه main، مقایسه SHA پروژه با آخرین انتشار موفق، ساخت generation تازه، تولید Changelog فارسی از VERSION و کامیت‌های pin شده مخزن واحد، اجرای هوک‌ها، فعال‌سازی یکپارچه با symlink، rollback و journal.
- `build-release.sh`: نصب dependencyهای قفل‌شده Composer/pnpm، build مستقل شش app (PWA برای manager/teacher/student، SPA برای admin/parent/public) در candidate، نه پوشه live.
- `deploy.conf.example`: نمونه config قابل تنظیم خارج repo.
- `cron.example`: دو زمان‌بندی در دقیقه (در ثانیه ۰ و ۳۰؛ اگر اجرای قبلی فعال باشد skip).
- `tests/test-deploy.sh`: تست محلی بدون دسترسی به سرور واقعی.

## نصب بعد از تکمیل زیرساخت
1. کاربر اختصاصی deploy، کلید GitHub read-only و known_hosts معتبر، PATH شامل git/python3/php/composer/node/pnpm، فایل‌های runtime و دسترسی گروهی مناسب PHP-FPM/Nginx ایجاد شوند. اسکریپت و config/هوک‌ها تحت مالکیت و کنترل اپراتور؛ نه root یا www-data. فقط دسترسی محدود به reload سرویس‌های مجاز؛ secret خارج repo و log.
2. پوشه deploy را در `/opt/yadolia/deploy` و پوشه release را در `/opt/yadolia/release` نصب کنید، `/opt/yadolia/log` بسازید، config نمونه را به `/etc/yadolia/deploy.conf` منتقل و PROJECT_REPO (مخزن واحد)، BASE_DOMAIN و هوک‌ها را تعیین کنید. Branch پیش‌فرض main، قابل تنظیم.
3. Nginx و PHP-FPM از /opt/yadolia/current/backend/public و /opt/yadolia/current/frontend/apps/ROLE/dist/MODE سرو کنند. انتقال config، storage مشترک Laravel، PHP-FPM opcache و worker restart، access modes، TLS، trusted origins و runtime config در هوک‌ها هماهنگ شوند؛ نگهداری و سرو assetهای hash شده نسل قبلی تا پایان پنجره پشتیبانی الزامی است. release generation و symlink باید در یک filesystem باشند.
4. هوک‌های زیر را تکمیل و با محیط staging و DB مجزا تست کنید؛ قبل از فعال کردن cron، protected main و CI موفق برای پذیرش الزامی است. deploy به commitهای تاییدشده محدود شود؛ اعتبارسنجی/جلوگیری از انتشار commit بدون CI در هوک build یا prepare اعمال شود.
5. یک بار دستی اجرا و سلامت همه مسیرها/roles بررسی شود. سپس دو خط cron را در crontab کاربر deploy قرار دهید. log rotation و مانیتورینگ خطای deployment و مصرف دیسک تنظیم شود؛ پاک‌سازی generationهای قدیمی فقط با سیاست نگهداری و پس از اطمینان از عدم وابستگی clientها.

## قرارداد هوک‌های اجباری
همه executable و مسیر مطلق در فایل config (trusted shell config)؛ exit 0 فقط در موفقیت. fail closed؛ timeout متناسب برای عملیات طولانی در خود هوک، secret چاپ نشود. متغیرهای محیطی RELEASE_DIR، RELEASE_ID، PROJECT_SHA، PROJECT_GIT_DIR، PREVIOUS_RELEASE، DEPLOY_ROOT، BRANCH، BASE_DOMAIN و URLهای نقش‌ها قابل استفاده‌اند.

| هوک | وظیفه |
|---|---|
| BUILD_HOOK (پیش‌فرض آماده) | ساخت از SHA واحد pin شده و بررسی خروجی؛ اجرای quality gates مورد تایید در CI/staging؛ composer scripts موردنیاز بعد از آماده بودن runtime در prepare، بدون دسترسی build به DB عملیاتی |
| PREPARE_HOOK | اعتبارسنجی config، ایجاد runtime config هر app، تنظیم .env/shared storage Laravel، package discovery/cache، backup/بررسی و اجرای migration سازگار عقب‌رو؛ بدون جابه‌جایی current یا انتشار metadata |
| RELOAD_HOOK | بعد از جابه‌جایی current، reload PHP-FPM/queue و سرویس‌های مرتبط؛ بدون انتشار نسخه |
| SMOKE_HOOK | سلامت API، صفحه هر شش app، build ID و config/manifest صحیح، دسترسی TLS و عدم leakage؛ خروج غیرصفر در هر خطا |
| PUBLISH_HOOK | بعد از smoke، فعال‌سازی اتمیک و idempotent metadata نسخه و changelog فارسی تولیدشده در RELEASE_DIR/release-notes، با حفظ تاریخچه buildهای موفق؛ نسخه SemVer/compatibility طبق قرارداد انتشار |
| ROLLBACK_HOOK | دو آرگومان previous release (ممکن است خالی باشد) و candidate؛ بعد از برگشت symlink، بازگرداندن metadata و reload serviceها و بررسی سلامت قبلی؛ در نخستین deploy ناموفق، عدم ارائه برنامه ناقص. rollback خودکار DB ممنوع |

هوک‌های محیطی هنوز باید با ساخت برنامه‌ها پیاده شوند. اسکریپت اجازه اجرای انتشار بدون آنها نمی‌دهد. اگر crash در مرحله activation (journal pending) رخ دهد، اجراهای بعد متوقف می‌شوند تا اپراتور وضعیت symlink، سرویس، schema و release metadata را reconcile کند. فقط پس از تایید رفع مغایرت journal پاک شود. در خطا قبل از activation، نسل قبلی باقی می‌ماند؛ در خطا بعد از switch، rollback به نسل قبلی تلاش می‌شود. migration باید عقب‌سازگار باشد، نه down خودکار.

## Cron و اجرای دستی
```cron
* * * * * /opt/yadolia/deploy/deploy.sh >> /opt/yadolia/log/deploy.log 2>&1
* * * * * sleep 30 && /opt/yadolia/deploy/deploy.sh >> /opt/yadolia/log/deploy.log 2>&1
```
```bash
/opt/yadolia/deploy/deploy.sh
/opt/yadolia/deploy/deploy.sh --force   # حتی با SHA یکسان؛ همان lock و گیت‌ها
```
هر poll مخزن واحد را fetch می‌کند؛ اگر SHA همان نسخه موفق باشد، بدون build خارج می‌شود. تغییر SHA موجب build و به‌روزرسانی یکپارچه کل مجموعه می‌شود. خطای شبکه نسخه فعال را تغییر نمی‌دهد. اجرای concurrent با flock رد می‌شود. تکرار شکست در log قابل مشاهده است؛ برای شکست مداوم cron را متوقف/رفع عیب کنید. پیشنهاد update کاربر پس از انتشار موفق و طبق safe point PWA است.

## تست
```bash
bash -n deploy/deploy.sh
bash -n deploy/build-release.sh
bash deploy/tests/test-deploy.sh
```
تست پوشش initial deploy، no-op، تغییر SHA، build/smoke/publish failure، rollback، retry، اجرای دستی، flock و crash guard. CI Backend (Pest/Pint/Larastan و Composer audit در SQLite/MySQL) برای 0.3.0 موفق است. تست عملی کل انتشار روی Ubuntu و دامنه اولیه هنوز باقی است.

تولید Changelog پیش از Build اجباری است؛ [قرارداد و راهنما](../release/README.md). فایل backend/VERSION باید معتبر باشد؛ در اولین انتشار از مرز release/CHANGELOG_BASE استفاده می‌شود. بدون اطلاعات فارسی بازبینی‌شده برای commit کاربرمحور، استقرار متوقف می‌شود.

Quasar CLI Vite v3 برای سه app PWA lockfile جدا در src-pwa دارد؛ build adapter علاوه بر lockfile workspace، هر lockfile حالت PWA را با --frozen-lockfile نصب می‌کند.

### بروزرسانی برنامه (0.10.0)
Build adapter شناسه نسخه و Build را در کد فرانت pin و فایل `release.json` حاوی یادداشت فارسی مجاز همان نقش را بعد از Build تولید می‌کند. در Nginx برای `release.json`، `runtime-config.json`، `sw.js` و `index.html` Cache-Control: no-store/no-cache تنظیم شود؛ assetهای hash شده immutable. عدم حذف فوری assetهای نسل قبلی لازمه ادامه نشست‌های باز است و در تنظیم host باید تامین شود. metadata با candidate و symlink همزمان جابه‌جا می‌شود. در حال حاضر کاربران نسخه‌های خیلی قدیمی صرفاً تغییرات آخرین release را می‌بینند؛ تاریخچه چند نسخه و policy سازگاری هنوز کامل نیست. آزمون روی مرورگر و موبایل واقعی staging و هوک‌های host باقی‌اند.
