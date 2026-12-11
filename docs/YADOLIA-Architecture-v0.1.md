# معماری فنی یادولیا
نسخه پیشنهادی 0.1

## ۱. معماری و مرز ماژول‌ها
Modular Monolith در Laravel؛ ارتباط از طریق Application Services و قراردادهای DTO/Event؛ خواندن جدول داخلی ماژول دیگر از Repository عمومی ممنوع (کلید خارجی DB و read model گزارش مجاز با قرارداد). تراکنش نهایی ثبت پاسخ و امتیاز قطعی در یک DB؛ outbox برای Projection گزارش و پاداش، پردازش قابل تکرار. Redis/queue اختیاری بعد از سنجش، نه وابستگی الزامی؛ ابتدا database queue. طراحی سایت SPA با Quasar و API نسخه‌دار.

| ماژول | مالکیت | وابستگی منطقی |
|---|---|---|
| Identity and Access | identities, permissions, sessions | school membership policy |
| School Management | schools, terms, classrooms, enrollment, teacher assignments | identity, entitlement |
| Subscription & Entitlement | plans, versions, subscriptions, effective quotas, purchase requests, audit | identity / school registry |
| School Management (branding & onboarding) | tenant branding, pre-tenant school requests, invitation/conversion | identity / entitlement |
| Release Management (shared infrastructure) | version/build metadata, compatibility, release notes, rollout | CI/CD / identity |
| Curriculum | catalog/versions/skills | مستقل |
| Question Bank | سوالات و نسخ و مفاهیم | curriculum |
| Game Engine | registry, session, item instances, grading adapter | question bank |
| Theme Engine | theme releases, asset compatibility | engine registry |
| Game Builder | definitions, versions, publish approvals | curriculum/engine/theme/profiles |
| Game Assignment | targets, effective rules, availability | school/game builder |
| Assessment | contracts, evidence, educational outcomes | validated engine attempts |
| Progression | stage graph, conditions, student status | assessment |
| Adaptive | next item selection, practice weights | assessment/question bank |
| Spaced Repetition | due dates, review state | assessment |
| Placement | diagnostic policy, initial stage | assessment/progression |
| Analytics | scoped read models, heatmaps | assessment/progression/school |
| Reward | reward rules & ledger | validated events |
| PDF/Worksheet | worksheet snapshots, rendering, secure QR | bank/adaptive/assignment |

  Client → REST → Authentication → Tenant + Scope policy → Application Command → Domain + DB
  DB transaction → Outbox → queue worker → Analytics/Reward projections

## ۲. مخزن واحد و اجزا
```
backend/
  app/Modules/{Identity,School,Subscription,Curriculum,QuestionBank,Game,Theme,Builder,
    Assignment,Assessment,Progression,Adaptive,Review,Placement,Analytics,Reward,Worksheet}/
    Domain/ Application/ Infrastructure/ Http/
  app/Shared/ (TenantContext, IDs, clock, event envelope, validation)
  routes/api.php
  database/migrations/
  tests/{Unit,Feature,Integration}/
  docs/contracts/
frontend/ (pnpm workspace در همان مخزن)
  apps/{admin,manager,teacher,student,parent,public}/
    src/{boot,router,layouts,pages,components,features,stores}/
    quasar.config.* ; tests/{unit,e2e}/
  packages/{api-client,auth,design-system,i18n,game-contracts,release-client}/
  apps/{student,teacher,manager}/src-pwa/ (manifest/SW per origin)
  CI/CD: build/test/deploy مستقل هر app
```
No frontend DB assumptions. TypeScript strict الزامی؛ Pinia، Vue Composition API، Quasar CLI Vite و workspace مشترک مطابق [استاندارد Frontend](engineering/YADOLIA-Frontend-Standards-v0.1.md). الگوی اجرایی [Backend Laravel](engineering/YADOLIA-Backend-Standards-v0.1.md) و [استاندارد مشترک](engineering/YADOLIA-Engineering-Standards-v0.1.md) الزام مرجع است. OpenAPI از قراردادها تولید/نگهداری و در CI اختلاف بررسی شود. یک نسخه منبع حقیقت برای schema (Backend)، frontend فقط نسخه بسته‌بندی/دریافت‌شده را مصرف کند.

## ۳. امنیت و جداسازی
یک DB با school_id اجباری روی داده‌های عملیاتی مدرسه (پیشنهادی، نه DB جدا). Global scope + policies + scoped repositories + composite FK (school_id,id) برای روابط حساس. Tenant از هویت و membership معتبر انتخاب شود، نه صرف Header، query یا body. Global catalog جدا از school data؛ محتوای عمومی بعد از تایید و پاک‌سازی داده شخصی. برای دسترسی میان‌مدرسه‌ای، ادمین عملیات انتشار/تخصیص مجاز را به ثبت‌های جداگانه هر مدرسه تبدیل کند؛ نه query بدون scope. Cache keys، job payloads، logs و فایل‌های object/private storage نیز school scoped. هیچ توکن QR حاوی نام/شناسه قابل حدس کافی برای ورود نباشد؛ random token با hash ذخیره‌شده، expiry، audience و revoke، محدود به تمرین و در صورت نیاز احراز هویت. پاسخ صحیح و seed خصوصی به client ارسال نشوند. Rate limit، CSRF برای session cookie، HTTPS، password hash، backup encryption، audit log. محدودیت دسترسی گزارش تا کلاس/درس، عضویت و بازه زمانی؛ export همان سیاست API. اطلاعات حساس در لاگ عمومی ممنوع. retention و deletion با نظر مدرسه و قانون؛ اطلاعات مالی خرید فقط در محدوده مجاز مدیریت اشتراک و جدا از گزارش آموزشی؛ اطلاعات کارت ذخیره نشود.

### محدوده دسترسی تدریس
مبنای مجوز معلم یک تخصیص فعال (teacher_membership_id, classroom_subject_id) است؛ مجوز کلاس و درس نباید به طور مستقل union یا ضرب دکارتی شوند. مثلا تخصیص ریاضی کلاس الف و علوم کلاس ب مجوز علوم کلاس الف نیست. تخصیص چندگانه فقط توسط مدیر مدرسه با کنترل نقش معلم، سال، پایه/رشته و tenant معتبر ایجاد می‌شود؛ عملیات bulk اتمیک و audit شده است. گزارش/تخصیص بازی بین چند درس فقط وقتی مجاز است که همه درس‌های هدف در همان کلاس پوشش مجاز داشته باشند. پایان تخصیص، دسترسی جاری را لغو می‌کند، با حفظ سابقه.

### کنترل مجوز تجاری
Subscription & Entitlement مالک پلن‌ها و وضعیت مدرسه است. School Management برای ظرفیت کلاس و enrollment، و سایر ماژول‌ها برای feature flags از EntitlementService استفاده می‌کنند. تصمیم مجوز = authentication + tenant/role/class/subject policy + subscription entitlement. سهمیه در server transaction به همراه lock مشترک مدرسه و کلاس، پیش از mutation و در bulk/import/reactivation کنترل شود؛ cache نمایشی جایگزین بررسی معتبر نیست. PlanVersion منتشرشده تغییرناپذیر است؛ ارتقای اشتراک تراکنشی و دارای audit. جزئیات [مدل اشتراک](business/YADOLIA-Subscriptions-v0.1.md).

### پوسته برنامه و انتشار
Public website فقط محتوای معرفی و ثبت درخواست روی دامنه اصلی؛ پنج Frontend مستقل admin/manager/teacher/student/parent هر کدام روی زیردامنه خود؛ فقط یک API مرکزی روی api. سه PWA student/teacher/manager با manifest و SW در origin خود. admin و parent نسخه وب مستقل‌اند. ورود چهار نقش با username/password؛ دانش‌آموز با username/password یا لینک مستقیم امن مطابق policy مدرسه (`link_only` پیش‌فرض، `password_only`، `both`). جزئیات [هویت و زیردامنه‌ها](security/YADOLIA-Identity-and-Role-Apps-v0.1.md). Tenant brand با مجوز و reset هنگام logout/switch؛ private API و داده ارزیابی خارج cache SW؛ default public branding. نسخه product و build و compatibility از CI/CD؛ release metadata تنها بعد از smoke معتبر و update با user confirmation/safe point. اسناد: [برند و PWA](frontend/YADOLIA-Branding-and-PWA-v0.1.md)، [وب‌سایت](frontend/YADOLIA-Public-Website-v0.1.md)، [انتشار](operations/YADOLIA-Release-and-Update-v0.1.md).

## ۴. REST API
تمام مسیرها زیر /api/v1؛ tenant انتخاب‌شده از context احراز شده؛ JSON با UTF-8، شناسه عددی مثبت (در JSON رشته ده‌دهی)، timestamp UTC ISO 8601، pagination cursor، error:{code,message,fields,request_id}. برای create/start/submit/publish/override کلید idempotency با payload hash و پاسخ ذخیره‌شده؛ اختلاف payload با کلید یکسان → 409. 401 unauthenticated؛ 403 مجوز دامنه؛ 404 برای عدم افشای موجودیت خارج tenant؛ 422 اعتبارسنجی.

| Method/Path | کاربرد |
|---|---|
| POST /auth/login ; POST /auth/logout ; GET /me | username/password برای admin/manager/teacher/parent و Student فقط در مدرسه‌ای که رمز را مجاز کرده؛ tenant و session role-bound |
| POST /auth/student-access/redeem | ورود مستقیم با توکن opaque فقط اگر policy مدرسه لینک را مجاز کند |
| GET /schools/{schoolId}/student-auth-policy ; PATCH /schools/{schoolId}/student-auth-policy | مشاهده/تغییر روش ورود توسط مدیر مجاز؛ validation، audit و revoke sessionهای روش غیرفعال |
| POST /students/{id}/credentials/invite ; POST /students/{id}/credentials/reset | راه‌اندازی/بازنشانی امن رمز دانش‌آموز توسط مدیر یا مسئول دارای مجوز، بدون افشای رمز موجود |
| POST /students/{id}/access-links ; POST /students/{id}/access-links/{grantId}/revoke | صدور/ابطال لینک در scope مجاز و invalidate session |
| GET /parent/children ; GET /parent/children/{id}/progress | فقط فرزندان تاییدشده؛ گزارش مجاز |
| GET/POST /parent-links ; POST /parent-links/{id}/revoke | مدیر مجاز؛ رابطه والد/فرزند و رضایت |
| GET /school/branding ; PATCH /school/branding | برند tenant، ویرایش فقط مدیر مجاز |
| GET /releases/current?app=... ; GET /releases/notes?from=...&to=... | نسخه و changelog پالایش‌شده، no-store |
| GET /admin/releases ; POST /admin/releases/{id}/activate | مدیریت انتشار با Super Admin یا pipeline مجاز |
| GET /public/plans/trial ; POST /public/school-requests | معرفی و ثبت درخواست مدرسه عمومی، rate limit |
| GET /admin/school-requests ; POST /admin/school-requests/{id}/transitions ; POST /admin/school-requests/{id}/convert | بررسی، تایید و تبدیل به مدرسه + Trial |
| GET/POST /schools ; PATCH /schools/{id} | ادمین |
| GET/POST /admin/plans ; POST /admin/plans/{id}/versions | Super Admin: پلن و نسخه‌ها |
| GET /admin/schools/{id}/subscription ; POST /admin/schools/{id}/subscription/transitions | Super Admin: فعال‌سازی Trial/Paid، تغییر و تمدید |
| GET /subscription ; GET /subscription/usage ; POST /subscription/upgrade-requests | مدیر مدرسه: مشاهده مصرف و درخواست خرید/تمدید |
| GET/POST /academic-years ; /classes ; /users ; /enrollments ; /teacher-assignments | دامنه مدرسه |
| GET/POST /classes/{id}/subjects ; POST /teacher-assignments/bulk ; PATCH /teacher-assignments/{id} | مدیر مدرسه: درس‌های کلاس، تخصیص چند کلاس/درس، خاتمه تخصیص |
| GET /curriculum ; GET /skills/{id} ; POST /curriculum/versions | کاتالوگ و نسخه |
| GET/POST /questions ; POST /questions/{id}/versions | بانک سوال |
| GET /engines ; GET /engines/{key}/versions/{version}/schema ; GET /themes | موتور/قالب مجاز |
| GET/POST /games ; POST /games/{id}/versions ; POST /game-versions/{id}/preview | ساخت |
| POST /game-versions/{id}/publish ; POST /game-versions/{id}/moderation | انتشار/بازبینی |
| GET/POST /assignments ; PATCH /assignments/{id} | تخصیص و مجوز تغییر آینده |
| GET /student/assignments ; GET /student/progress | بازی‌ها و مراحل فردی |
| POST /assignments/{id}/sessions ; GET /sessions/{id} | شروع/ازسرگیری |
| POST /sessions/{id}/items/next | تولید/دریافت سوال فعال؛ retry همان item |
| POST /sessions/{id}/events ; POST /sessions/{id}/submissions | رویداد و ارسال پاسخ |
| POST /sessions/{id}/complete | نهایی‌سازی (idempotent) |
| GET /students/{id}/skills ; GET /classes/{id}/analytics ; GET /school/analytics | گزارش‌های مجاز |
| POST /students/{id}/stage-overrides ; POST /students/{id}/placement | تعیین سطح/override با دلیل |
| GET /student/reviews ; POST /worksheets ; GET /worksheets/{id}/file | مرور و PDF؛ ایجاد async |
| POST /worksheet-access/redeem | QR محدود |

APIهای mutation از schema تعیین کنند چه فیلدهایی قابل ویرایش یا override هستند. کلاینت stage unlock و grade اعلام نکند؛ سرور نتیجه را با filtering طبق visibility برگرداند. خروجی گزارش زمان آخرین projection را نشان دهد؛ unlock در Backend قبل از پاسخ یا با status pending.

## ۵. استقرار و آزمون
یک repo از نوع Monorepo (backend/ تک API و frontend/ workspace شامل ۵ app نقش + public)، main محافظت‌شده، PR + CI، lint و unit/integration/e2e، artifact نسخه‌دار. Nginx روی Ubuntu: HTTPS و server block مجزا برای هر زیردامنه Frontend، SPA fallback همان app؛ server block api به Laravel PHP-FPM؛ CORS allowlist و CSRF؛ worker تحت systemd؛ scheduler cron؛ DB backup و health check. انتشار staging → migrations سازگار عقب‌رو → release → smoke test → rollback code در صورت خطا؛ migration destructive نیازمند برنامه جداگانه. Secret در ENV خارج repo. نسخه دقیق PHP/Laravel/MySQL/Node/Quasar در kickoff و با آزمون سازگاری تثبیت شود. لاگ ساختاریافته با request/session correlation بدون متن حساس، health endpoint محدود، queue backlog، error rate، latency و backup restore tests.

## ۶. ADR اولیه (پیشنهادی)
ADR-01: Modular Monolith به جای Microservices برای تراکنش ساده و هزینه کم؛ قرارداد ماژول امکان جداسازی بعدی.
ADR-02: Single DB tenant-scoped + composite constraints + policies؛ اگر الزامات قانونی DB جدا بخواهد بازبینی شود.
ADR-03: Immutable published versions + effective assignment snapshot + deterministic item instances برای اعتبار تاریخچه.
ADR-04: Backend grading و امتیاز canonical؛ frontend صرف UX و telemetry غیرقطعی.
ADR-05: Event envelope + idempotency + transactional outbox؛ بدون event-sourcing کامل.
ADR-06: Rules declarative بدون اجرای کد معلم؛ engine extension فقط توسط توسعه‌دهنده.
ADR-07: الگوریتم تطبیقی توضیح‌پذیر و فاقد وابستگی ضروری به AI.
ADR-08: ابتدا یک vertical slice چندگزینه‌ای؛ موتورهای بعدی با همان قرارداد بدون تخصیص اختصاصی به مدرسه.
ADR-09: Subscription & Entitlement مستقل از RBAC، نسخه پلن immutable، سهمیه تراکنشی در Backend و ارتقای همان tenant بدون حذف اطلاعات. MVP بدون وابستگی به درگاه آنلاین.
ADR-10: برند tenant مستقل از theme بازی؛ سه PWA در origin مستقل، manifest ثابت و کتابخانه مشترک؛ عدم ذخیره داده خصوصی در SW.
ADR-11: Semantic Version + build ID، release metadata و changelog تولیدشده در CI، آپدیت تاییدشده با safe point.
ADR-12: وب‌سایت عمومی و Lead pre-tenant؛ تبدیل درخواست به مدرسه و Trial فقط با تایید ادمین و idempotency.
ADR-13: یک API مرکزی و پنج برنامه Frontend مستقل روی زیردامنه‌های نقش، به علاوه public مستقل؛ workspace مشترک پیشنهادی، build/deploy مستقل.
ADR-14 (به‌روزشده): username/password برای چهار نقش؛ روش ورود Student بر اساس policy مدرسه (رمز، لینک opaque یا هر دو)؛ session role-bound و tenant-bound با ثبت auth_method و ابطال روش غیرفعال؛ کنترل رابطه والد/فرزند و tenant در API.
ADR-15: استانداردهای پیاده‌سازی Laravel-native Modular Monolith و Quasar/Vue Composition API+TypeScript strict+Pinia؛ یک design system و فونت رسمی مشترک Vazirmatn با تایید محصول (۱۰ دسامبر ۲۰۲۶).

ADR-16: Domain-agnostic deployment — دامنه‌ها/URLهای عمومی، API و originهای نقش از تنظیمات محیطی واحد؛ frontend runtime config و manifest relative؛ URL builder backend؛ تغییر دامنه بدون تغییر سورس یا rebuild artifacts و با مهاجرت کنترل‌شده PWA/session/QR. [قرارداد کامل](operations/YADOLIA-Domain-Configuration-and-Migration-v0.1.md).

ADR-17: استقرار خودکار coordinated generation با cron هر ۳۰ ثانیه و flock، fetch یک repo از main، build کل مجموعه با SHA واحد pin شده، activation واحد، smoke و سپس release metadata؛ در خطا حفظ/rollback نسخه قبلی. دامنه شروع javid-tajrishi.ir به‌صورت config محیطی. [اسکریپت و راهنما](../deploy/README.md).

ADR-18: Quasar CLI Vite v3 ساختار رسمی src-pwa با lockfile mode-specific؛ یک workspace مرکزی و سه lockfile PWA مطابق رفتار CLI، نصب frozen همه lockfileها در CI و Deploy. مستقل بودن appها و سایر استانداردها بدون تغییر.

ADR-19: طبق تایید مالک محصول، تصمیم اولیه دو مخزن مستقل با Monorepo جایگزین شد. Backend و Frontend در پوشه‌های مستقل همان مخزن هستند. `main`، تاریخچه Git و SHA انتشار واحد است؛ build، تست، artifact، زیردامنه و مرزهای هر برنامه مستقل می‌ماند. نسخه محصول `backend/VERSION` و Changelog فارسی از تاریخچه همین مخزن تولید می‌شوند.
