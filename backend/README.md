# یادولیا — Backend Laravel 13

API مرکزی، PHP >= 8.3 (آزمون محلی با 8.4)، MySQL 8.4 هدف production؛ Modular Monolith. وابستگی‌ها در composer.lock قفل شده‌اند. Source در backend و برنامه‌های Quasar در frontend همان مخزن هستند.

## اجرا در محیط توسعه
```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
# DB و originهای نقش‌ها را در .env تنظیم کنید.
php artisan migrate --seed
php artisan yadolia:create-admin admin "Administrator"
php artisan serve
```
`migrate --seed` کاتالوگ پایه، ساختار آموزشی و فهرست کتاب‌های درسی را هم ایجاد می‌کند. PDFهای دانلودشده باید در `../docs/book/` نسبت به پوشهٔ `backend`، یعنی `docs/book/` در ریشهٔ مخزن، قرار بگیرند.
رمز ادمین تنها به‌صورت تعاملی و مخفی وارد می‌شود. هیچ حساب پیش‌فرض عملیاتی یا password در seed وجود ندارد. ابتدا DB خالی و امن بسازید؛ migrate:fresh فقط در محیط تست و نه production.

ادمین پس از ورود می‌تواند رمز خودش را از صفحه حساب با وارد کردن رمز فعلی تغییر دهد. اگر رمز فعلی را فراموش کرده، اپراتور دارای دسترسی به کنسول سرور می‌تواند برای حساب فعال ادمین دستور زیر را اجرا کند. رمز جدید در دو ورودی مخفی دریافت می‌شود. پس از تغییر یا بازنشانی، نشست‌های قبلی ادمین باطل می‌شوند و ورود مجدد لازم است.

```sh
php artisan yadolia:reset-admin-password admin
```

برای local روی HTTP می‌توان SESSION_SECURE_COOKIE=false را فقط در محیط توسعه تعیین کرد؛ production باید HTTPS و Secure cookie داشته باشد. originهای مستقل و دقیق (scheme + host + port، بدون slash انتهایی) برای هر نقش در YADOLIA_*_ORIGIN الزامی‌اند. دامنه داخل سورس قرار نگرفته است. به API برای همه درخواست‌های خصوصی Origin صحیح و credentialed fetch ارسال شود. جدول‌های session/cache/queue توسط migrations ایجاد می‌شوند.

## قرارداد REST اولیه

Prefix: `/api/v1`. مسیرهای {} در جدول، پارامتر ULID یا نقش هستند. نقش‌ها admin/manager/teacher/student/parent؛ همه پاسخ‌ها JSON. ابتدا GET /{role}/csrf، سپس با cookie همان نقش و X-CSRF-TOKEN، POST login یا exchange؛ توکن CSRF پس از ورود/خروج عوض می‌شود. Cookie HttpOnly، secure در محیط HTTPS و host-only است. همه endpointهای خصوصی نقش و عضویت فعال و مدرسه را از session معتبر می‌گیرند؛ school_id در mutationها از client پذیرفته نمی‌شود. نقش غیرمجاز 403، مدرسه/کلاس خارج scope با 404، login نامعتبر 401، CSRF نامعتبر 419، ظرفیت 409، validation 422. پاسخ‌های احراز هویت no-store. توکن‌های دعوت/لینک فقط در پاسخ صدور قابل مشاهده‌اند؛ در لاگ، storage مرورگر یا URL query قرار نگیرند.

| مسیر نسبی | روش | دسترسی / داده ضروری |
|---|---|---|
| /health | GET | بررسی DB و نسخه محصول |
| /public/school-requests | POST | origin سایت عمومی؛ school_name, contact_name, contact_phone یا contact_email, consent, consent_version، message اختیاری |
| /{role}/csrf | GET | origin نقش؛ csrf_token |
| /{role}/login | POST | username,password,school_id برای غیر ادمین |
| /student/exchange | POST | token |
| /{role}/redeem-invitation | POST | token,username,password,password_confirmation |
| /{role}/me, /{role}/logout | GET, POST | session معتبر |
| /admin/schools | GET, POST | name,slug,manager_name در POST؛ دعوت ۲۴ساعته مدیر |
| /admin/school-requests | GET | درخواست‌های ثبت‌شده |
| /admin/plans | GET, POST | key,title,max_classrooms,max_students_per_classroom؛ null صریح = نامحدود |
| /admin/schools/{school}/subscription | POST | plan_id؛ ارتقا دستی با حفظ مدرسه و تاریخچه |
| /{role}/school | GET | نقش مدرسه؛ برند و تنظیم ورود |
| /manager/school/branding | PATCH | display_name,primary,secondary رنگ HEX |
| /manager/subscription | GET | اشتراک و تعداد کلاس فعال |
| /manager/staff | GET, POST | name,role (teacher/parent)؛ دعوت یک‌بارمصرف |
| /manager/academic-years | GET, POST | title,starts_on,ends_on میلادی ISO |
| /{role}/classrooms | GET | manager یا teacher مجاز |
| /manager/classrooms | POST | academic_year_id,grade_id,name |
| /manager/classrooms/{classroom}/archive | POST | بایگانی بدون حذف تاریخچه |
| /manager/classrooms/{classroom}/teacher-assignments | POST | subject_id,teacher_membership_id |
| /manager/classrooms/{classroom}/teacher-assignments/{assignment} | DELETE | پایان تخصیص، نه حذف تاریخچه |
| /{role}/classrooms/{classroom}/students | GET, POST | manager یا teacher تخصیص‌یافته؛ display_name در POST |
| /manager/classrooms/{classroom}/students/{student} | DELETE | پایان ثبت‌نام |
| /{role}/classrooms/{classroom}/students/{student}/access-link | POST, DELETE | manager/teacher مجاز؛ صدور/ابطال؛ token در پاسخ صدور (fragment URL فقط در Frontend) |
| /manager/school/student-auth-mode | PATCH | mode: link_only, password_only, both |
| /manager/parents/{parent}/children/{student} | POST, DELETE | consent_verified=true پس از تایید واقعی؛ revoke |
| /parent/children | GET | فقط فرزندان تاییدشده همان مدرسه |
| /{role}/grades | GET | catalog پایه‌های ۱ تا ۱۲ |
| /{role}/grades/{grade}/subjects | GET | catalog دروس پایه |
| /admin/grades/{grade}/subjects | POST | title |

## برنامه درسی و بانک سؤال (0.3.0)

| مسیر نسبی | روش | دسترسی / داده ضروری |
|---|---|---|
| /{role}/education-systems | GET | همه نقش‌های دارای جلسه |
| /admin/education-systems | POST | code,title,locale |
| /{role}/education-systems/{system}/versions | GET | فقط منتشرشده؛ admin همه |
| /admin/education-systems/{system}/versions | POST | title؛ شماره نسخه خودکار |
| /admin/education-systems/{system}/skills | POST | stable_code,title,definition?,expected_time_ms?؛ تکرار stable_code نسخه مستقل می‌سازد |
| /{role}/curriculum-versions/{version}/nodes | GET | نسخه منتشرشده یا admin |
| /admin/curriculum-versions/{version}/nodes | POST | kind,title,parent_id?,position?,skill_version_id برای skill/subskill |
| /admin/curriculum-versions/{version}/publish | POST | پس از تعریف حداقل یک مهارت؛ نسخه immutable |
| /{role}/questions | GET, POST | admin یا teacher؛ POST داده نمونه زیر |
| /{role}/questions/{question}/versions | GET, POST | فهرست مجاز؛ POST فقط مالک |
| /{role}/questions/{question}/versions/{questionVersion} | GET | admin/teacher مجاز؛ داده خصوصی پاسخ |
| /{role}/questions/{question}/versions/{questionVersion}/publish | POST | فقط مالک؛ نسخه immutable |

سلسله‌مراتب: grade → track (اختیاری) → subject → chapter → topic → skill → subskill. ایجاد node فقط با والد در همان نسخه و نوع مجاز. نسخه منتشرشده و skill version قابل بازنویسی نیست. مدل book و پیوند کامل catalog به کلاس در مرحله بعد تکمیل می‌شود.

نمونه سؤال (teacher: private/school و admin: global):
```json
{
  "scope": "school",
  "kind": "multiple_choice",
  "prompt": {"text": "۷ × ۸؟", "options": [{"id": "a", "text": "۵۶"}, {"id": "b", "text": "۵۴"}]},
  "answer_spec": {"optionIds": ["a"]},
  "difficulty": 3,
  "expected_time_ms": 8000,
  "skills": [{"skill_version_id": "01J00000000000000000000001", "weight_bp": 10000}]
}
```
شناسه مهارت نمونه باید با ULID واقعی نسخه مهارت منتشرشده جایگزین شود. در true_false پاسخ answer_spec برابر {"value": true} یا false و prompt بدون options است. وزن مجموع ۱۰۰۰۰، پاسخ صحیح شناسه معتبر و بدون تکرار. داده صحیح فقط در API مدیریت بانک برای معلم مجاز/ادمین ارائه می‌شود؛ هیچ endpoint دانش‌آموز برای دریافت جواب وجود ندارد. EngineRegistry قرارداد کوچک AnswerEngine و دو adapter محاسبه سمت سرور را فراهم می‌کند؛ هنوز Game Builder یا اجرای جلسه آنلاین نیست.

## آزمون
```bash
composer validate --strict --no-check-publish
vendor/bin/pint --test
composer analyse
vendor/bin/pest
composer audit --locked
```
آزمون‌های API از CAS یا actingAs مصنوعی استفاده نمی‌کنند؛ cookie رمزنگاری‌شده واقعی و CSRF بررسی می‌شوند. پیش‌فرض SQLite حافظه‌ای برای Feature؛ CI نسخه 0.3.0 در هر دو محیط SQLite و MySQL 8.4 موفق شد. E2E مرورگر و Ubuntu staging هنوز باید تایید شوند. مسیرهای پایدار در جدول بالا؛ OpenAPI کامل، Forms/Resources/Policies/refactor ماژول‌ها پس از تثبیت interfaceها تکمیل شود.

## محدوده این نسخه
زیرساخت اولیه؛ پلن آزمایشی seed با ۵ کلاس و ۱۰ نفر، lock مدرسه برای عملیات quota، FK مرکب برای روابط tenant، role cookie isolation، دعوت، links و auth mode، والد/فرزند، theme ساده و درخواست مدرسه. برای حالت password_only تمام دانش‌آموزان فعال فعلی باید رمز داشته باشند؛ تغییر mode همه sessionهای فعلی دانش‌آموز را نامعتبر می‌کند و password_only لینک‌ها را لغو می‌کند. TTL لینک پیش‌فرض ۳۰ روز قابل تنظیم؛ دعوت ۲۴ ساعت و session دو ساعت.

در این نسخه هنوز workflow بررسی/تبدیل درخواست، حساب چندمدرسه‌ای قابل دعوت مجدد، reset/recovery، MFA، انتقال و گروه‌ها، گزارش، مدیریت نسخه کتاب و پیوند کامل curriculum، game builder و اجرای session، assessment/progression و metadata انتشار عملیاتی پیاده نشده‌اند. مدل داده فعلی پایه است و برای قرارداد کامل نسخه‌بندی پلن و branding و سایر اجزا migrationهای بعدی افزوده می‌شوند. اتصال UI، کنترل end-to-end در مرورگر، بررسی concurrency و hookهای deploy الزامی پیش از استفاده مدرسه‌اند؛ تست CI MySQL موفق است.

## چرخه بازی (0.4.0)

- `GET /{role}/game-contract` برای teacher/manager/admin: JSON Schema اجرایی ایجاد بازی و descriptor دو موتور بانک سؤال. طرح جامع schema در docs مستقل از زیرمجموعه اجرایی است. Laravel validation و قواعد معنایی در سرور اعمال می‌شوند.
- `GET/POST /{role}/games`، `POST /{role}/games/{game}/versions`، `GET /{role}/game-versions/{version}`، `POST /{role}/games/{game}/versions/{version}/publish`: تعریف نسخه و انتشار immutable؛ نقش‌های author طبق scope. تنظیمات نمونه در schema؛ دو موتور در یک مرحله قابل ترکیب، theme فقط کلید ظاهر.
- `GET/POST /{role}/assignments` برای teacher/manager، POST با game_version_id,classroom_id,student_ids? (خالی یعنی همه دانش‌آموزان فعال فعلی)، starts_at?,due_at?,attempt_limit? (هر مرحله),mandatory?. تنها نسخه منتشرشده و درس مجاز همان کلاس. Student GET فهرست مجاز را می‌بیند.
- `GET /student/assignments/{assignment}/stages`: وضعیت باز/عبور؛ `POST /student/assignments/{assignment}/sessions`: stage_id,request_id (ULID ثابت در retry). `POST /student/sessions/{session}/next`: سؤال جاری بدون پاسخ یا seed؛ `POST /student/sessions/{session}/events`: envelope استاندارد schemaVersion,eventId,sessionId,itemId?,type,payload. برای answer.submitted payload.answer شکل descriptor است؛ session.complete_requested بدون itemId و payload خالی. Replay همان eventId و payload همان نتیجه را می‌دهد؛ تغییر payload => 409. فعالیت paused/resumed اعتبار زمان را حذف می‌کند.
- `GET /{role}/assignments/{assignment}/report` و `/skills`: teacher دارای تخصیص همان کلاس/درس یا manager مدرسه؛ آمار جلسه، وزن پاسخ‌های صحیح هر skill و تعداد شواهد. Free Play هیچ evidence رسمی تولید نمی‌کند. Embedded در پاسخ دانش‌آموز صحت/نمره تخصصی ندارد. Game score مستقل و به تعداد پاسخ‌های تکمیل‌شده؛ Educational score در basis points / 10000. مرحله‌های خطی تا رسیدن به حداقل صحت/امتیاز و تعداد موفقیت با فاصله زمانی باز نمی‌شوند.

محدوده: MCQ و True/False از بانک سؤال، مراحل خطی، انتشار خصوصی/مدرسه‌ای/عمومی ادمین، تخصیص کلاس یا افراد. هنوز موتورهای دیگر، شاخه‌بندی و DSL کامل، override، adaptive/mastery پیشرفته، مرور، گزارش مدرسه، UI و staging باقی هستند. Pause زمان را نامعتبر می‌کند و زمان غیرقابل اعتماد به صحت آسیب نمی‌زند. این نسخه ادعای ضدتقلب کامل ندارد.

## یادگیری تطبیقی و مرور (0.5.0)

در assessment تنظیم اختیاری purpose (practice/diagnostic/placement/review)، adaptive={enabled,weak,consolidating,review} با مجموع ۱۰۰ و review_intervals=[1,3,7,14,30] (صعودی یکتا)؛ برای مرحله require_all_mastered و teacher_approval اختیاری. Mastery policy v1، حداقل ۱۰ مشاهده، ۳ جلسه و برای mastered حداقل یک ساعت فاصله بین سه جلسه، آستانه ۸۰/۹۰ درصد و وزن تازگی ۳۰/۹۰ روز. insufficient_data از needs_practice متمایز است. شواهد رسمی فقط session کامل؛ review schedule با موفقیت موعددار جلو می‌رود و شکست آن را از ابتدا به چرخه تمرین برمی‌گرداند. انتخاب سوال در pool مرحله و fallback از دسته دیگر، بدون تکرار سوال در جلسه.

- `GET /teacher/assignments/{assignment}/students/{student}/mastery` (یا manager مجاز): وضعیت و شمارش شواهد و موعد مرور.
- `POST /{role}/assignments/{assignment}/stage-overrides`: teacher/manager دارای scope، student_id,stage_id,action=unlock/approve,reason اجباری؛ ثبت تصمیم بدون حذف سوابق.
- `GET /student/recommended-assignments`: پیشنهاد بازی تخصیص‌یافته دارای مهارت موعد مرور، بدون افشای جزئیات تخصصی Embedded.

قواعد فوق مبنای نسخه اول شفاف هستند؛ placement خودکار، پوشش مفهوم/زیرمهارت پیشرفته، الگوریتم adaptive دقیق روی concept، DSL شاخه‌ای و تولید خودکار تمرین در نسخه‌های بعدی. هشدارهای Composer برای دو advisory دارای بازه malformed با بررسی دقیق نسخه قفل‌شده و GHSA رسمی کنترل می‌شوند؛ هیچ هشدار دیگر یا نسخه آسیب‌پذیر پذیرفته نمی‌شود. `python3 scripts/check-audit.py`.

### مولد حساب صحیح (0.6.0)

مرحله با `question_version_ids: []` و `generator` تعریف می‌شود (قرارداد arithmetic-v1). عملگرها add/subtract/multiply/divide، دو بازه هر یک حداکثر ۱۰۰ مقدار، سیاست remainder و skill_version_id؛ نگاشت اختیاری concept_skills برای زیرمهارت. پاسخ صحیح در سرور ذخیره می‌شود؛ پاسخ JSON عدد صحیح value یا quotient/remainder. کسر، اعشار و معادله در این نسخه پیاده نشده‌اند.

### ورود از پنل‌ها (0.7.0)

برای حساب با دقیقاً یک عضویت فعال در نقش، school_id اختیاری است؛ در عضویت چند مدرسه شناسه لازم است. لینک دانش‌آموز با مسیر `/#token=TOKEN` تعریف شود تا secret به سرور وب فرانت ارسال نشود؛ پنل قبل از exchange fragment را از history حذف می‌کند.

### موتورهای بانک (0.8.0)

fill_in_blank: پاسخ text با تطبیق ی/ک و ارقام؛ sequencing: آرایه optionIds به ترتیب؛ matching و classification: pairs شامل itemId و optionId. matching نگاشت یک‌به‌یک و classification نگاشت چندبه‌یک است. گزینه‌ها و موارد در runtime درهم‌ریخته می‌شوند. هر پاسخ کامل یک رویداد است؛ ارزیابی جزئی در این نسخه انجام نمی‌شود.

### موتور پاداش (0.9.0)

`reward` اختیاری در تعریف جدید بازی: enabled، stars (0..3)، coins (0..100). پیش‌فرض بازی جدید ۱ ستاره و ۵ سکه برای نخستین تکمیل مرحله در هر تخصیص، بدون وابستگی به صحت یا سرعت. نسخه‌های قدیمی فاقد پروفایل پاداش بدون تغییر باقی می‌مانند. `GET /student/rewards` فقط مالک نشست و مدرسه خودش؛ نشان‌ها از تعداد تکمیل‌های یکتا (۱/۵/۲۰) محاسبه می‌شوند. فروشگاه ظاهری و پاداش پیشرفت مهارتی در این نسخه نیست.

نسخه بسته محصول اکنون 0.10.0؛ metadata انتشار UI از Build و Changelog همان SHA در فرایند deploy تولید می‌شود.

### گزارش مهارت کلاس و والد (0.11.0)

GET /{role}/classrooms/{id}/subjects و /{role}/classrooms/{id}/skill-report?subject_id=...&from=YYYY-MM-DD&to=YYYY-MM-DD برای manager/teacher؛ teacher فقط درس تخصیص‌یافته. والد GET /parent/children/{student}/skill-report با رابطه فعال. بازه پیش‌فرض ۳۰ روز، حداکثر ۳۶۶ روز؛ کلاس بزرگ‌تر از ۵۰۰ نفر یا خروجی بیش از ۱۰۰۰ سلول نیاز به تقسیم گزارش دارد. شاخص سرعت فقط پاسخ صحیح دارای زمان معتبر؛ ۵ پاسخ و ۲ جلسه برای توصیف اولیه جهت گزارش، نه تسلط تثبیت‌شده. بازه‌ها YYYY-MM-DD میلادی/UTC هستند.

### کنترل production (0.12.0)

`php artisan yadolia:check-production yadolia` قبل از migration محیط امن، DB و originهای تنظیم‌شده را بررسی می‌کند. مسیر استقرار: `deploy/README.md` در ریشه.

### مدیریت مدارس (0.13.0)

GET /manager/classrooms/{classroom}/teacher-assignments: فهرست تخصیص‌های فعال همان مدرسه. پاسخ POST access-link شامل URL مبتنی بر origin تنظیم‌شده و fragment خصوصی است. GET /admin/schools وضعیت و عنوان پلن فعال را برمی‌گرداند.

### بانک سؤال و بازی‌ساز (0.14.0)

GET /{admin|teacher}/question-versions فهرست مجاز نسخه‌ها با متن سؤال و وضعیت انتشار را برمی‌گرداند، بدون پاسخ صحیح؛ پیش‌نویس مدرسه‌ای دیگران مخفی است. GET games شامل can_edit برای مالکیت کاربر است. فرم UI برای بانک سؤال یک مهارت اصلی و برای مراحل خطی بانک یا مولد حساب صحیح ارائه می‌دهد. قراردادهای API قبلی حفظ شده‌اند.
