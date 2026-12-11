# یادولیا | استاندارد Backend Laravel
نسخه پیشنهادی 0.1

## ۱. الگوی معماری
Laravel-native Modular Monolith با ماژول‌های domain-oriented؛ استفاده از Eloquent، Service Container، Form Requests، Policies، API Resources، Events/Listeners، Jobs و Migrations. Controller نازک، Action/UseCase منطق کاربردی، Domain service/value object برای قواعد واقعی؛ Infrastructure برای IO. از Repository برای هر مدل CRUD ساده یا interface بی‌دلیل استفاده نشود؛ Repository فقط جایی که قرارداد persistence/complex query یا decoupling واقعی وجود دارد. Eloquent در ماژول مالک داده مجاز؛ قواعد آموزشی pure تا حد امکان بدون DB.

```
backend/
  app/
    Modules/
      School/
        Domain/
          Entities/  ValueObjects/  Rules/  Contracts/
        Application/
          Actions/  DTOs/  Services/  Queries/
        Infrastructure/
          Persistence/Models/  Repositories/  Jobs/
        Http/
          Controllers/  Requests/  Resources/  Policies/
        Providers/SchoolServiceProvider.php
        routes.php
      Identity/ Curriculum/ QuestionBank/ Game/ Theme/ Builder/
      Assignment/ Assessment/ Progression/ Adaptive/ Review/
      Placement/ Analytics/ Reward/ Worksheet/ Subscription/
      Release/
    Shared/
      Auth/ Tenant/ Database/ Exceptions/ Contracts/ Support/
  bootstrap/
  config/
  database/
    migrations/ factories/ seeders/
  routes/api.php
  tests/
    Unit/Modules/
    Feature/Modules/
    Integration/
  docs/contracts/
  composer.json
  composer.lock
```

مسیرها نمونه استاندارد canonical، پوشه‌های غیرمصرفی ساخته نشوند. Route registration/Provider و policy discovery صریح برای ماژول‌ها. Domain تابع framework نیست مگر مدل persistence در Infrastructure. Action یک use case (CreateClassroom, EnrollStudent, RedeemStudentAccess, SubmitAnswer). Service فقط رفتار مشترک معنی‌دار؛ Query/Projection برای reports. اتصالات بين ماژول با application contract یا event مستند؛ نه مدل Eloquent داخلی ماژول دیگر. Shared فقط زیرساخت و primitive عمومی، نه منطق تجاری مبهم.

## ۲. مسیر درخواست
Route با middleware authentication, role, tenant, rate limit → FormRequest validation + policy → Controller → Action/Query/DTO → DB transaction یا service → API Resource → پاسخ استاندارد. تمام داده ورودی allowlist و type/enum validate، mass assignment امن؛ $request->validated() نه all(). Policy روی resource واقعی و ترکیب tenant/class/subject بررسی؛ auth قبل از lookup حساس، tenant global scope + explicit repository scope/FK، cross-tenant read/write/export/job/cache تست شود.

## ۳. سبک و قرارداد PHP
- PHP strict_types در کد خود پروژه، type declarations، return types، enum برای status و value object برای percentage/elapsed/ID در صورت ارزش؛ exceptions حوزه‌ای با mapping مرکزی HTTP. عدم suppress خطا، عدم die/echo در لایه کاربردی.
- PSR-4 autoload، Laravel Pint (Laravel preset)، کلاس PascalCase، method/variable camelCase، table/column snake_case جمع/مفرد طبق Eloquent convention؛ ID عددی BIGINT UNSIGNED AUTO_INCREMENT؛ نمایش رشته عددی در API، UTC timestamp.
- Constructor DI و Container؛ use static facade در سطح infrastructure یا framework-native مجاز، ruleهای خالص تست‌پذیر. Controller بدون SQL یا محاسبه امتیاز؛ Model بدون workflow عظیم؛ Resource فقط serialize و safe fields.
- Eloquent query scoped + eager loading، select fields لازم، paginate؛ SQL raw فقط parameter binding. DB unique/FK/index/constraint لازم، soft delete فقط با semantics دامنه؛ عدم cascade destructive history. migration پس از انتشار تغییر داده نشود؛ forward migration, backfill, rollback plan؛ عملیات bulk اتمیک.
- Transactions برای ثبت پاسخ/امتیاز، quota و state transition؛ ترتیب lock مشخص، retry کنترل‌شده برای deadlock، idempotency key/payload hash. Outbox برای side-effect پس از commit، Job retry-safe با backoff، timeout و tenant context؛ dispatch before commit ممنوع مگر رفتار ارادی مستند.
- Laravel validation rule/form requests و policies؛ auth session role-specific با username/password یا student link؛ روش Student در هر tenant طبق student_auth_mode در Backend enforce شود و تغییر policy باعث revoke sessionهای روش غیرفعال شود؛ لاگ token/password/PII ممنوع. Password hashing استاندارد framework، CORS allowlist و CSRF، private assets signed scoped، rate limiting و audit.

## ۴. Dependency استاندارد
| ابزار | تصمیم |
|---|---|
| Laravel/PHP + Composer | framework اصلی، Eloquent، HTTP، validation، authorization، queue، scheduler |
| Laravel Pint | فرمت و style اجباری |
| Pest + PHPUnit | تست؛ Pest syntax اصلی تیم، PHPUnit runner/compatibility |
| PHPStan + Larastan | تحلیل استاتیک سطح شروع توافق، ارتقا تدریجی بدون baseline پنهان |
| OpenAPI | قرارداد رسمی REST، تولید types و validation CI |
| JSON Schema validator سازگار Draft 2020-12 | validation server-side موتور و رویداد؛ package پس از ارزیابی انتخاب و pin |
| MySQL | persistence؛ queue/cache driver اولیه database، Redis فقط نیاز واقعی |

Auth با session Laravel و guard/policy مناسب معماری cross-origin؛ package اضافی (Sanctum/permission) فقط پس از اثبات سازگاری role cookie/CSRF و انتخاب ADR، نه چند سیستم auth. هیچ کتابخانه payment/pdf خارج از نیاز فاز مربوط بدون review.

## ۵. آزمون و امنیت
Unit: domain rules (scoring, mastery, DSL, generator, quota calculator). Feature: controller/API، validation، authentication، authorization و error shape. Integration: MySQL واقعی، concurrency، transaction، outbox، idempotency، history immutable. تست دو مدرسه و هر role/subject، revoked links/session و relationship والد/فرزند. Factories/seeders داده ساختگی، clock/seed تزریق‌پذیر. CI composer install + pint --test + phpstan + tests؛ صحت schema/API و migration smoke. معیار عمومی در [Engineering Standards](YADOLIA-Engineering-Standards-v0.1.md).

## منابع
- [Laravel Directory Structure](https://laravel.com/docs/13.x/structure)
- [Laravel Validation](https://laravel.com/docs/13.x/validation)
- [Laravel Authorization](https://laravel.com/docs/13.x/authorization)

## پیکربندی محیط و URL
همه URLها و originهای deployment از config مرکزی Laravel؛ env فقط در config files، URL builder واحد برای لینک/QR/PDF، trusted host/proxy و validation در startup. DB شناسه/مسیر مرجع نه URL مطلق ثابت پلتفرم. تغییر دامنه بدون تغییر کد؛ [سند مهاجرت دامنه](../operations/YADOLIA-Domain-Configuration-and-Migration-v0.1.md).

ADR اجرایی 0.2.0: Laravel ^13.17، PHP ^8.3 با تست PHP 8.4، Pest 4، Larastan 3، Pint؛ composer.lock مرجع نسخه دقیق. Middleware نقش قبل از session اجرا می‌شود و Origin دقیق، نام cookie جدا، CSRF header و عضویت در هر درخواست لازم است. در این مرحله خدمات اولیه از Query Builder و FK مرکب با scope صریح استفاده می‌کنند؛ تفکیک FormRequest/Policy/Resource و Typeهای OpenAPI باید با تکمیل قابلیت‌ها ادامه یابد.
