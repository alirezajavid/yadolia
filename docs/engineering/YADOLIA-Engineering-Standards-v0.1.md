# یادولیا | استاندارد الزامی توسعه و کیفیت
نسخه پیشنهادی 0.1 — مرجع مشترک تمام ماژول‌ها و Appهای مخزن واحد

## ۱. اصول
- یک API مرکزی Laravel/MySQL (Modular Monolith)؛ پنج Frontend جداگانه Vue/Quasar روی زیردامنه مستقل و سایت معرفی روی دامنه اصلی. ماژولار، ساده، قابل تست، بدون تجرید اضافی یا Microservices زودهنگام.
- هر تغییر ابتدا معیار پذیرش و دامنه روشن داشته باشد. اصل DRY برای منطق تکراری، KISS، SOLID در حد لازم؛ از overengineering، utility عمومی بدون مصرف و duplicate source of truth خودداری.
- مرجع لایه‌ها [Backend](YADOLIA-Backend-Standards-v0.1.md)، [Frontend](YADOLIA-Frontend-Standards-v0.1.md)، [هویت](../security/YADOLIA-Identity-and-Role-Apps-v0.1.md)، قراردادهای schema و PRD. طرح کلی پیش از کد؛ تغییر تصمیم عمده با ADR، update API/Schema و تست.
- کد، نام کلاس/متغیر، commit و پیام فنی انگلیسی؛ UI رشته ترجمه‌پذیر فارسی، error code پایدار؛ مستندات توضیحی فارسی یا انگلیسی. UTF-8، LF، timezone سرور UTC، ارائه تاریخ/عدد محلی با locale، داده canonical بدون فارسی‌کردن ID و عدد در DB/API.
- مسئولیت هر ماژول، مالک داده و interface مشخص باشد؛ circular dependency، دسترسی مستقیم به جداول خصوصی سایر ماژول‌ها و import داخلی app دیگر ممنوع.

## ۲. ابزار و نسخه‌ها
Laravel/PHP و MySQL، Quasar/Vue 3 + TypeScript/Vite، Pinia، Vue Router، Vue I18n، Axios، Ajv، PHP Composer و npm registry با pnpm workspace. نسخه دقیق PHP/Node/Composer/pnpm و dependencyهای framework در kickoff براساس نسخه‌های پشتیبانی‌شده سازگار تثبیت و در lockfile، engines و CI ثبت شود؛ از latest شناور در build production پرهیز. dependency جدید مستلزم نیاز مشخص، مجوز سازگار، audit و ثبت تصمیم؛ دو کتابخانه هم‌هدف ممنوع. نصب reproducible با composer.lock و pnpm-lock.yaml؛ تغییر dependency در PR جداگانه یا توضیح‌دار.

## ۳. قرارداد API
- /api/v1؛ REST و resources؛ نام JSON fields camelCase، DB snake_case. DTO و OpenAPI منبع حقیقت API؛ types TypeScript از آن تولید و drift در CI کنترل. اگر schema بازی مستقل است، JSON Schema نسخه‌دار از Backend منتشر شود.
- قالب موفق data و metadata صفحه‌بندی؛ error یکنواخت شامل code، message قابل ترجمه، fields، request_id؛ 401/403/404/409/422/429/5xx معنادار؛ هیچ stacktrace یا secret به client نرسد. Request ID قابل ردیابی.
- اعتبارسنجی/مجوز/سهمیه/امتیاز معتبر در Backend؛ idempotency برای عملیات حساس، optimistic concurrency یا lock در mutation رقابتی و تراکنش اتمیک؛ عدم اعتماد به قیمت/role/score/tenant ارسالی client.
- تغییر breaking با نسخه API/ deprecation و compatibility plan؛ client قدیمی تا minimum supported version؛ rollout، changelog و rollback طبق سند انتشار.

## ۴. تست و کیفیت
| سطح | Backend | Frontend |
|---|---|---|
| Unit | Pest/PHPUnit، قواعد یادگیری، validators، services | Vitest، composables، stores، قواعد UI |
| Integration | HTTP feature tests، MySQL واقعی برای FK/transactions/tenant و race، queues | Vue Test Utils، mock API مطابق contract، store isolation |
| E2E | API + DB + seed مصنوعی | Playwright برای ۵ app و سایت عمومی، flows، multi-role/tenant، mobile، PWA |
| Static analysis | Laravel Pint، PHPStan/Larastan | ESLint + Prettier، vue-tsc strict |
| امنیت | SCA، secret scan، tenant negative tests، auth و quota | no private cache، CSRF/CORS، XSS، no token persistence |

در PR تمام checkها الزامی، fixture deterministic و اطلاعات واقعی مدارس/کودکان ممنوع. تست خوش‌مسیر و خطا، permission و boundary؛ پوشش بحرانی با تست رگرسیون، نه صرفاً درصد coverage. هر باگ با تست بازتولید رفع شود. تست SQLite جایگزین MySQL integration برای concurrency/FK نیست. Performance budget و SLA با تست پایلوت تثبیت؛ N+1، bundle و API latency در CI/staging پایش شوند.

## ۵. Git، CI و تحویل
- main محافظت‌شده؛ branch feature/fix/docs + PR کوچک، review، Conventional Commits (feat/fix/perf/refactor/test/docs/chore/ci). پشتیبانی از pipeline tag و SemVer مستقل app/build و product release.
- هر PR: هدف، scope، معیار پذیرش، تست‌ها، migration/rollback، security/privacy notes در صورت لزوم، screenshot برای UI. عدم commit فایل env، credential، dumps، node_modules/vendor/dist و داده واقعی.
- CI: dependency install lock → lint/format/check types → unit/integration/e2e مرتبط → build مستقل app → scan → artifact hash؛ CD staging، smoke، backup/migration backward-compatible، deploy و activation release. Production deploy قابل برگشت و manual approval/policy مصوب؛ تغییر DB مخرب جداگانه.
- تنظیم محلی .env.example بدون secret، dev setup با README واحد، seed/test fixtures. نسخه محیط‌ها staging/prod جدا و داده anonymized. Nginx، HTTPS، PHP-FPM، worker/scheduler و health checks؛ backend و appها قابلیت deploy مستقل با API compatibility.
- logging ساختاریافته، retention، request_id، alert خطا/queue؛ حداقل داده، no PII/answer/token، redact. audit تغییرات حساس.

## ۶. Definition of Done
کد خوانا و scope محدود، قرارداد همگام، تست معتبر، lint/typecheck بدون خطای جدید، RBAC/tenant/quota درست، accessibility و RTL رعایت، مستندات/Changelog به روز، رفتار mobile/PWA تست‌شده، rollback و عدم data loss. در صورت عدم اجرای تست به دلیل محیط، وضعیت واقعی و مانع مستند شود و کار production-ready اعلام نشود.

## ۷. مرجع
- [Laravel Documentation](https://laravel.com/docs)
- [Quasar Directory Structure](https://quasar.dev/quasar-cli-vite/directory-structure/)
- [Pinia Core Concepts](https://pinia.vuejs.org/core-concepts/)
