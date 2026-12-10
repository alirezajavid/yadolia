# یادولیا | احراز هویت، برنامه‌های مستقل نقش‌ها و API مرکزی
نسخه پیشنهادی 0.1 — تصمیم تاییدشده محصول

## ۱. معماری استقرار
یک Backend Laravel و یک REST API مرکزی با دیتابیس MySQL و Modular Monolith. همه اپ‌های Quasar/Vue با API یکسان کار می‌کنند. پنج Frontend مستقل با build و deploy مستقل؛ وب‌سایت عمومی یک برنامه جداگانه است. دامنه اصلی هنوز انتخاب نشده؛ yadolia.example فقط نمونه است.

| برنامه | زیردامنه نمونه | روش ورود |
|---|---|---|
| Super Admin | admin.yadolia.example | نام کاربری و رمز عبور |
| School Manager | manager.yadolia.example | نام کاربری و رمز عبور |
| Teacher | teacher.yadolia.example | نام کاربری و رمز عبور |
| Student | student.yadolia.example | نام کاربری و رمز عبور یا لینک مستقیم امن اختصاصی، مطابق تنظیمات مدرسه |
| Parent | parent.yadolia.example | نام کاربری و رمز عبور |
| Public website | yadolia.example | بدون ورود؛ فرم درخواست مدرسه |
| Central API | api.yadolia.example | REST /api/v1؛ احراز هویت و مجوز متمرکز |

هر Frontend برنامه، router، layout، build artifacts، entry point، تنظیمات و DNS/TLS مستقل دارد؛ نه صرفاً مسیرهای متفاوت در یک SPA و نه پنج Backend. سازماندهی مصوب: یک مخزن Monorepo با `backend/` و `frontend/` از نوع pnpm workspace با apps/admin, manager, teacher, student, parent, public و packages مشترک مثل API client، design tokens، auth helpers، RTL/i18n. هر app مستقل build/test/deploy شود؛ در آینده تفکیک repoها ممکن است. نام دامنه مستقل از ساختار مخزن و قابل تنظیم در runtime است. هیچ کد نقش دیگر لزوماً در bundle app قرار نگیرد. تمام ارتباطات HTTP/HTTPS به API مرکزی؛ Frontend هرگز DB مستقیم ندارد.

## ۲. ورود چهار نقش با نام کاربری/رمز
- Super Admin، School Manager، Teacher و Parent همگی از username + password در Frontend خود استفاده می‌کنند. ایمیل اختیاری برای تماس/بازیابی تاییدشده است و الزام به عنوان نام کاربری ندارد. Student نیز از این مسیر فقط در نقش Student و مدرسه‌ای که ورود با رمز را مجاز کرده پذیرفته شود؛ عضویت مستقل دیگر مطابق policy همان نقش بررسی شود.
- username canonical و یکتا در کل سامانه؛ ورود و نمایش اطلاعات در tenant/role انتخاب‌شده و تاییدشده. شخص با چند نقش/مدرسه می‌تواند از همان credentials در اپ‌های مجاز استفاده کند ولی session و دامنه هر نقش مستقل است. نقش غیرمجاز با رمز صحیح هم وارد آن اپ نشود.
- ادمین کل حساب مدیر را فعال می‌کند، مدیر حساب معلم و والد را در محدوده مجاز تعریف/دعوت می‌کند؛ دعوت اولیه با توکن یک‌بارمصرف و تعیین رمز توسط صاحب حساب؛ هیچ رمز خام در گزارش، DB یا پیام ذخیره نشود.
- password hash استاندارد Laravel، rate limit، پیام خطای بدون افشای کاربر، session rotation، expiry، logout/revoke، recovery channel تاییدشده (یا reset امن از مدیر مجاز). MFA برای Super Admin و نقش‌های حساس توصیه می‌شود، به عنوان عامل تکمیلی نه جایگزین username/password.
- sessions مستقل role-bound و tenant-aware؛ permission در هر request از هویت/عضویت/نقش/رابطه/اشتراک محاسبه شود، نه از زیردامنه، route یا role ارسالی client به تنهایی.

## ۳. تنظیم روش ورود دانش‌آموز
مدیر مدرسه در تنظیمات احراز هویت مدرسه یکی از حالت‌های زیر را تعیین کند؛ این تنظیم فقط بر دانش‌آموزان همان مدرسه اعمال می‌شود و بر سایر نقش‌ها یا مدارس اثر ندارد.

| حالت | نام کاربری و رمز | لینک مستقیم |
|---|---|---|
| `link_only` (پیش‌فرض) | غیرمجاز | مجاز |
| `password_only` | مجاز | غیرمجاز |
| `both` | مجاز | مجاز |

- در ورود با رمز، دانش‌آموز نام کاربری و رمز شخصی خود را در اپ Student وارد می‌کند؛ مدرسه‌ و عضویت معتبر انتخاب/تایید شوند. مدیر یا مسئول دارای مجوز از طریق دعوت یک‌بارمصرف یا reset امن رمز را راه‌اندازی کند؛ رمز موجود قابل مشاهده نیست. برای Student نیز hash، rate limit، session rotation و پیام خطای بدون افشای هویت لازم است.
- فعال‌کردن `password_only` تا آماده بودن حساب‌های دانش‌آموزان فعال مجاز نیست. در حالت `both` دانش‌آموز با لینک معتبر یا credentials آماده وارد می‌شود. فرم ورود و پیام راهنما بر اساس context مجاز مدرسه نمایش داده شوند؛ تنظیمات خصوصی یا وجود حساب پیش از احراز هویت افشا نشود. UI به‌تنهایی کنترل امنیت نیست.
- Backend هنگام ورود، exchange، صدور لینک و هر درخواست session اعتبار mode و membership همان مدرسه را بررسی کند. تغییر mode با ثبت actor، مقدار قبلی/جدید و زمان، sessionهای روش غیرفعال را ابطال کند؛ لینک‌های غیرفعال‌شده ابطال شوند و هنگام فعال‌سازی مجدد خودکار احیا نشوند. سوابق آموزشی، امتیازها و حساب‌ها حذف نمی‌شوند. هیچ مسیر دیگر نقش‌ها یا QR تمرین نباید این محدودیت را دور بزند.

### ۳.۱. ورود مستقیم دانش‌آموز
اگر policy مدرسه لینک را مجاز کند، معلم/مدیر مجاز برای هر دانش‌آموز لینک شخصی قابل ابطال ایجاد می‌کند؛ لینک می‌تواند روی QR نیز چاپ شود. دانش‌آموز با باز کردن آن مستقیماً وارد پنل خودش و مدرسه مجاز می‌شود بدون فرم username/password.

نمونه ساختاری: https://student.yadolia.example/#/login?token=OPAQUE_RANDOM_TOKEN

- token تصادفی رمزنگارانه با حداقل ۲۵۶ بیت entropy، مستقل از ID و نام دانش‌آموز، فقط برای role=student و school/student مشخص؛ در DB فقط hash ذخیره شود. لینک نمایان فقط هنگام صدور؛ در صورت نیاز صدور مجدد و ابطال لینک قبلی.
- URL fragment برای جلوگیری از ارسال توکن در URL HTTP معمول؛ صفحه access بدون third-party script/analytics و با Referrer-Policy: no-referrer، client توکن را با POST به API مرکزی exchange کند و پس از موفقیت یا خطای امن fragment پاک شود. هیچ توکن در log/APM/error/changelog/cache/PWA manifest ذخیره نشود.
- توکن لینک برای استفاده مستقیم تکراری تا expiration/revocation قابل تنظیم است؛ TTL دقیق و سقف استفاده در rollout مصوب. Session حاصل کوتاه‌مدت/تمدید محدود و فقط دانش‌آموز؛ revoke لینک و student membership باید sessionهای وابسته را نیز بی‌اعتبار کند. لینک را در کانال خصوصی و فقط برای خانواده/دانش‌آموز ارسال کنند؛ دارنده لینک می‌تواند وارد شود، پس انتشار عمومی ممنوع و لینک گمشده فوراً rotate شود.
- مدیر مدرسه و معلم دارای مجوز مشخص فقط برای دانش‌آموزان در scope مجاز صدور/ابطال کنند؛ صدور/ابطال audit شود. اختیار معلم برای لینک دانش‌آموز دارای چند کلاس با policy مدرسه بررسی شود.
- لینک تمرین Worksheet QR مستقل و محدود به تکلیف است؛ توکن worksheet و student access grant قابل جایگزینی نیستند. خروج از student session توکن اصلی را لزوماً ابطال نمی‌کند؛ ابطال مدیریتی جداست.
- PWA پس از اولین ورود موفق با هر روش مجاز نصب‌پذیر است؛ start_url بدون secret، باز کردن از آیکن از session معتبر استفاده کند و در انقضا مسیر ورود مجاز مدرسه (رمز و/یا بازکردن لینک شخصی مجدد) را ارائه دهد. هیچ لینک خام در localStorage ذخیره نشود.

## ۴. والدین (نقش تاییدشده)
Parent نقش مستقل و تاییدشده محصول است؛ یک والد می‌تواند چند فرزند حتی در مدارس مختلف داشته باشد، هر دانش‌آموز چند سرپرست تاییدشده. ارتباط parent/student با school_id، رضایت/تایید، تاریخ اعتبار و امکان ابطال توسط مدیر مجاز؛ دسترسی هر درخواست به رابطه فعال و scope داده آموزشی محدود است. حساب والد با username/password و دعوت امن؛ مشاهده گزارش و پیشرفت فرزندان مجاز، تمرین‌ها و پیشنهاد آموزشی؛ بدون دسترسی به سایر دانش‌آموزان یا تغییر ارزیابی، نمره، بازی و اشتراک مدرسه. تغییر/ابطال رابطه باید فوراً اعمال و ثبت شود. role schema و معماری parent از فاز ۱؛ داشبورد کامل طبق فاز ۴ موجود مگر تغییر اولویت مصوب.

## ۵. امنیت cross-origin و استقرار
- API مرکزی در origin مستقل؛ CORS allowlist دقیق originهای تاییدشده و credentials فقط در appهای احراز هویت؛ wildcard ممنوع برای چنین درخواست‌هایی. Origin/CORS مجوز دسترسی نیست؛ RBAC و tenant policies در API الزامی‌اند.
- پیشنهاد session cookieهای role-specific با نام مستقل، HttpOnly، Secure، host-only API بدون Domain مشترک، SameSite مناسب برای زیردامنه‌های همان سایت و Path=/؛ csrf token معتبر روی درخواست‌های تغییردهنده، Origin validation و session rotation. Cookie نقش از نقش route/server context معتبر انتخاب شود، هیچ client دیگری از session ادمین استفاده نکند. API با app_role context و endpoint policy role mismatch را رد کند؛ برای درخواست credentialed مرورگر mapping الزامی origin→role در سمت سرور قبل از انتخاب cookie و برای همه endpointهای private، از جمله GET، کنترل شود. صرف تنظیم CORS کافی نیست. تنظیم نهایی با تست مرورگر و threat model زیر دامنه‌ها.
- separate PWA/service worker per origin (student/teacher/manager طبق الزام قبلی)، parent و admin وب مستقل؛ PWA برای این دو فعلاً الزام صریح نیست. تمام data private خارج cache و در logout/switch tenant پاک شود.
- Nginx server block مستقل، TLS و DNS برای هر host، static SPA fallback فقط همان app، /api/v1 روی API host به Laravel PHP-FPM. API accepts requests فقط با policy/credentials معتبر. CSP و عدم ثبت توکن در access logs. frontend release metadata per app role؛ یک نسخه محصول می‌تواند build متفاوت هر app را pin کند.

## ۶. پذیرش
1. چهار نقش با username/password در زیردامنه خود وارد شوند؛ Student در هر سه حالت فقط با روش مجاز وارد شود. لینک معتبر در حالت مجاز بدون فرم رمز، و لینک نامعتبر/منقضی/باطل رد شود. رمز صحیح در حالت link_only و لینک معتبر در password_only نیز رد شوند؛ تغییر policy و ابطال session آزمون شود.
2. یک معلم در app ادمین یا والد با credentials صرف موفق نشود؛ user دارای چند نقش با session مجزا مجاز باشد.
3. تغییر tenant و لینک دانش‌آموز دیگر باعث دسترسی خارج scope نشود؛ link rotate/revoke sessionهای مربوط را بی‌اعتبار کند؛ URL پاک، token hash و no logging.
4. والد با دو فرزند تاییدشده گزارش همان‌ها را ببیند؛ parent link revoked و فرزند مدرسه دیگر بدون تایید رد.
5. هر ۵ app و public مستقل test/build/deploy؛ downtime یا نسخه جدید یکی به تعویض bundle بقیه منجر نشود؛ تنها یک API و schema مرکزی.
6. CORS/CSRF، role cookie isolation، XSS/token handling، PWA start URL و session expiry E2E تست شوند.

## منابع فنی
- [OWASP Session Management](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html)
- [OWASP Forgot Password – URL token safeguards](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html) (اصول حفاظت از توکن؛ لینک ورود دانش‌آموز با reset token یک‌بارمصرف تفاوت دارد).
- [MDN RequestInit](https://developer.mozilla.org/en-US/docs/Web/API/RequestInit)

## ۷. Origin و تغییر دامنه
Origin allowlist و mapping نقش، trusted hosts و callback URLها از config معتبر محیط بارگذاری شوند؛ هیچ دامنه واقعی یا موقت هاردکد نشود. لینک‌ساز از canonical URL همان نقش استفاده کند. در تغییر دامنه cookie/session به origin جدید منتقل نشود؛ ورود مجدد و مدیریت امن لینک‌های قبلی طبق [سند مهاجرت دامنه](../operations/YADOLIA-Domain-Configuration-and-Migration-v0.1.md).

- از نسخه ۰.۱۵ رمز ادمین با رمز فعلی و تکرار رمز جدید تغییر می‌کند؛ تغییر موفق تمام نشست‌های قبلی ادمین را بی‌اعتبار می‌کند. مسیرهای رابط از Hash Router استفاده می‌کنند و لینک‌های قدیمی دانش‌آموز نیز پذیرفته می‌شوند.
