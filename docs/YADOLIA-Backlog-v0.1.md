# Backlog یادولیا
نسخه پیشنهادی 0.1؛ شناسه‌ها داخلی این سندند، نه issue ثبت‌شده. اندازه هر ردیف تا حد امکان یک PR مستقل؛ موارد پیچیده به یک PR design + implementation تفکیک شوند. P0 ضروری، P1 تکمیل فاز، P2 آینده. هر ردیف شامل پذیرش قابل تست است.

## فاز ۱ — زیرساخت و vertical slice
| ID | کار | وابستگی | پذیرش |
|---|---|---|---|
| YAD-001 | Monorepo با backend/ تک API و frontend/ workspace شامل ۵ app مستقل + public، lint و CI | — | ساختار استاندارد Laravel/Quasar، ابزارها، lockfile، build/test مستقل، env نمونه بدون secret |
| YAD-002 | migrations هویت و مدارس | 001,056 | عضویت چند مدرسه با role مستقل؛ FK tenant mismatch رد |
| YAD-003 | login/logout/session/me چهار نقش با username/password | 002 | student password login فقط طبق policy مدرسه (058)، role-bound session، hash، invalid 401، rate limit، revoke |
| YAD-004 | TenantContext و policy | 003 | درخواست با school header جعلی، id مدرسه دیگر یا job اشتباه رد |
| YAD-005 | UI مدیریت مدارس و مدیران | 004 | فقط super admin ایجاد/ویرایش، audit |
| YAD-006 | سال/ترم/پایه/کلاس | 004,036,037 | manager مدرسه خود، سال معتبر و کلاس‌های متعدد |
| YAD-007 | تعریف مستقل معلمان و دروس کلاس؛ تخصیص چندبه‌چند کلاس/درس توسط مدیر | 006 | یک معلم چند درس و چند کلاس، کلاس دبستان با ۱ یا ۳ معلم و متوسطه با بیش از ۳ معلم؛ عدم وجود سقف سخت؛ تخصیص bulk، جلوگیری از تکرار هم‌پوشان، خاتمه با حفظ سابقه؛ ریاضی الف و علوم ب مجوز علوم الف نیست؛ tenant mismatch رد |
| YAD-008 | دانش‌آموز، enrollment، گروه | 007,037 | teacher در دامنه مجاز ایجاد و تخصیص؛ انتقال تاریخچه حفظ |
| YAD-009 | curriculum catalog & version | 004 | سلسله‌مراتب بدون cycle و نسخه کتاب immutable |
| YAD-010 | skill/subskill، mapping | 009 | mapping چند مهارت و تاریخچه نسخه دقیق |
| YAD-011 | بانک سؤال CRUD + scope | 010 | draft قابل اصلاح، انتشار immutable؛ private access protected |
| YAD-012 | موتور registry + interfaces | 011 | contract stub دیگر بدون تغییر runtime ثبت شود |
| YAD-013 | schema/version validation | 012 | config نامعتبر 422؛ schema version ناشناخته رد |
| YAD-014 | Theme registry و قالب پایه | 012 | theme ناسازگار رد؛ RTL و reduced motion |
| YAD-015 | MCQ Backend adapter پایلوت | 012 | single/multi، shuffled option، grading server صحیح؛ private جواب محفوظ |
| YAD-016 | MCQ renderer + runtime | 014,015 | submit از موبایل و کیبورد، timer از runtime، retry safe |
| YAD-017 | Game Builder draft + preview | 013,016 | ساخت دو بازی از engine واحد بدون code؛ preview بدون assessment رسمی |
| YAD-018 | publish/revision private & school | 017 | نسخه یخ زده، تغییر نسخه جدید؛ permission isolation |
| YAD-019 | تخصیص کلاس/گروه/فرد | 018,008 | deadline/attempt limit/mandatory و override whitelist؛ source immutable |
| YAD-020 | تخصیص مدرسه/پایه/چند مدرسه | 019 | فقط مدیر مجاز؛ ایجاد assignment جداگانه و بدون PII بین tenant |
| YAD-021 | student portal + start/resume | 019,051,052,058 | فقط assigned و stage unlocked؛ reload session درست؛ دو start همزمان کنترل |
| YAD-022 | item instance و generator contract | 021 | snapshot/seed private، retry همان item؛ concept/variant پایدار |
| YAD-023 | event ingestion و idempotency | 022 | duplicate یک نتیجه، mismatch 409، concurrent no duplicate، forged actor رد |
| YAD-024 | grade/attempt canonical | 023 | دستکاری score و answer flags بی‌اثر؛ hint/retry ثبت |
| YAD-025 | timing & flags | 024 | pause cap، invalid timing نه غلط، client clock trust ندارد |
| YAD-026 | assessment profiles/visibility | 025 | Free Play excluded؛ explicit/embedded/diagnostic؛ hidden no disclosure |
| YAD-027 | Accuracy/speed/completion score | 026 | fixture 90/85/88 و fast wrong صفر؛ null data |
| YAD-028 | stage graph + condition validation | 018 | DAG، all/any، metric whitelist، unknown false |
| YAD-029 | session finalize & progression | 027,028 | حداقل accuracy و دفعات مستقل، atomic unlock & duplicate safe |
| YAD-030 | teacher stage override | 029 | فقط دامنه مجاز؛ reason/audit و بدون تغییر mastery |
| YAD-031 | teacher report پایه | 027 | accuracy و evidence counts تا skill؛ filtering class/student |
| YAD-032 | outbox و گزارش projection پایه | 029,031 | retry idempotent؛ timestamps freshness |
| YAD-033 | audit export/security controls | 004,031 | تغییر حساس audit، گزارش/CSV unauthorized blocked |
| YAD-034 | deployment staging/backup | 001,032 | TLS، worker، scheduler، smoke و restore test |
| YAD-035 | تست E2E vertical slice | 034,040,049,050,054,057,059,060 | manager→teacher→builder→assign→student→report/unlock |
| YAD-036 | کاتالوگ پلن‌ها، نسخه و اشتراک مدرسه | 004 | seed Trial 5/10، پلن Paid configurable، tenant مستقل، نسخه منتشرشده immutable |
| YAD-037 | EntitlementService و enforcement سهمیه | 036 | کلاس ۶ و نفر ۱۱ رد؛ bulk/activation/transfer و race آزمایش شوند؛ مجوز معلم مستقل |
| YAD-038 | فعال‌سازی، ارتقا، انقضا و تمدید دستی | 036 | همان school_id و حفظ سوابق؛ transition audit، expiry/cancel، رد تغییر از مدیر مدرسه |
| YAD-039 | پنل اشتراک مدیر مدرسه و ادمین کل | 037,038 | ظرفیت مصرف‌شده واقعی، پیام فارسی quota، درخواست خرید و پنل تغییر پلن با RBAC |
| YAD-040 | تست یکپارچه و E2E اشتراک | 039,008 | دو مدرسه مستقل، 5×10، concurrent request، import و انتقال، ارتقا و کاهش بدون حذف داده |
| YAD-041 | school branding profile + theme tokens | 004,005,055 | دو مدرسه تم متفاوت؛ manager edit مجاز، fallback و logout/reset، بدون deploy |
| YAD-042 | سه PWA role shell/manifest/service worker روی origin جدا | 003,041,052,057 | نصب نقش‌ها همزمان، HTTPS، auth و start URL بدون token؛ no private cache |
| YAD-043 | اولین login و پیشنهاد نصب | 042 | native prompt یا راهنمای دستی؛ نصب قبلی/رد بدون مزاحمت و مسیر نصب در تنظیمات |
| YAD-044 | جلوگیری از زوم ناخواسته و mobile UI | 042 | focus/keyboard و لمس در iOS/Android بدون auto-zoom، responsive و accessibility |
| YAD-045 | release metadata و SemVer در UI/API | 001,004 | نسخه/build واقعی و minimum، no-store، 1.10 > 1.9، per-role channel |
| YAD-046 | Changelog و build release pipeline | 045 | تولید فارسی از بازه SHAهای pin شده یک repo و trailerهای بازبینی‌شده؛ CLI و integration mock آماده، API/history/PUBLISH واقعی باقی؛ بدون PII، release پس از smoke |
| YAD-047 | پیام update و تایید کاربر | 042,045,046 | مدیر/ادمین/معلم update یا بعداً؛ safe point، تازه‌سازی یک بار و بررسی build |
| YAD-048 | سایت عمومی معرفی و Trial | 036,041 | responsive RTL، امکانات واقعی، CTA و اعداد Trial از پلن |
| YAD-049 | فرم درخواست مدرسه و پنل ادمین | 048,038 | validation/rate limit، review، تبدیل idempotent به tenant+Trial، دعوت امن |
| YAD-050 | آزمون branding/PWA/update/onboarding | 043,044,047,049 | device matrix، offline/multi-tab/rollback، no data loss، lead isolation و تبدیل |
| YAD-051 | لینک امن مستقیم Student و exchange/revoke | 002,004,008 | بدون رمز فقط در mode مجاز، opaque hash، expiry/rotate، session revoke، scope، URL clear/no log؛ QR مجزا |
| YAD-052 | ۵ زیردامنه نقش و public، API مرکزی | 001,003 | جداگانه build/deploy؛ Nginx/TLS/CORS/CSRF، session role isolation، config محیطی بدون hardcode |
| YAD-053 | نقش Parent و رابطه تاییدشده والد/فرزند | 003,004,008 | چند فرزند و چند والد، دعوت با رمز، تایید/ابطال و عدم دسترسی به غیرمرتبط |
| YAD-054 | E2E هر سه حالت ورود Student/چهار نقش و origin isolation | 051,052,053,058 | نقش غلط، token expired/revoked، scope مدرسه، چند نقش، تغییر policy، CORS و PWA expiry |
| YAD-055 | design system و فونت اصلی مشترک | 001 | پیاده‌سازی فونت رسمی تاییدشده وزیرمتن، self-host WOFF2، RTL/typography tokens، school font ثابت، خوانایی موبایل/PDF |
| YAD-056 | Laravel module scaffold و کیفیت | 001 | controller/request/policy/action/resource، Pint/Pest/Larastan، OpenAPI و tenant tests |
| YAD-057 | Quasar workspace patterns و ابزارهای Frontend | 001,055 | Vue TS strict/Pinia/Axios/i18n/Ajv، structure یکسان، lint/vitest/playwright، API types و no cross-app import |
| YAD-058 | تنظیم روش ورود دانش‌آموز توسط مدیر مدرسه و راه‌اندازی رمز | 003,008,051 | link_only پیش‌فرض؛ password_only/both، دعوت/reset امن، آمادگی حساب‌ها، رد روش غیرفعال در API، ابطال session/لینک، audit و عدم اثر روی مدارس دیگر |
| YAD-059 | تنظیم مستقل دامنه و تمرین مهاجرت A→B | 052,057 | runtime config، Laravel URL builder، origin validation، یک artifact روی دو دامنه، PWA/session/QR migration، rollback و حفظ داده؛ بدون hardcode |
| YAD-060 | استقرار خودکار cron هر ۳۰ ثانیه روی دامنه اولیه | 034,052,056,057,059 | fetch شاخه main مخزن واحد، SHA compare، build همه appها، flock، migration سازگار، smoke، publish و rollback؛ تست mock آماده، تکمیل host hooks و staging واقعی باقی |

**Gate فاز ۱:** ۶۰ کار و مسیر واقعی آزمایشی MCQ؛ هیچ leakage، grading کلاینتی یا duplicate unlock. فاز ۱ شامل پیش‌نیاز یک موتور نمونه است، نه عرضه کامل همه موتورها.

## فاز ۲ — موتورهای قابل استفاده مجدد
| ID | کار | وابستگی | پذیرش |
|---|---|---|---|
| YAD-101 | arithmetic generator + basic ops | 035 | range، remainder distribution؛ seed deterministic، variant key |
| YAD-102 | arithmetic fractions/decimal/power/root/equation | 101 | exact rational؛ رد division zero و input نامعتبر |
| YAD-103 | Fill Blank | 035 | normalization فارسی عدد/متن و چند جای خالی |
| YAD-104 | Matching | 035 | pair cardinality و outcomes درست |
| YAD-105 | Classification | 035 | گروه‌های تک/چند عضوی validated |
| YAD-106 | Sequencing | 035 | order/ties؛ keyboard reorder |
| YAD-107 | Coloring | 035 | مستطیل/دایره/پیتزا/شکلات/محور؛ fraction equivalent |
| YAD-108 | Memory | 035 | جفت‌ها hidden و turn validation؛ no duplicate rewards |
| YAD-109 | Secret Code | 101,103 | رمز/جمله از سوال child؛ پاسخ خصوصی و چاپ DTO |
| YAD-110 | True/False | 035 | boolean canonical و feedback policy |
| YAD-111 | Image Labeling | 035 | normalized bounds و keyboard alternative |
| YAD-112 | Find Mistake | 035 | خطای متن/تصویر/محاسبه با IDs و پاسخ معتبر |
| YAD-113 | builder schema registry برای همه فاز ۲ | 101–112 | هر موتور schema و response schema + semantic validation + preview |
| YAD-114 | theme catalog (سن‌های مختلف) | 113 | themes compatible reuse، reduced motion، موبایل |
| YAD-115 | بازی ترکیبی چند stage | 113 | در یک game version stage engine متفاوت و skill reporting درست |
| YAD-116 | migration بازی قبلی (اختیاری) | 115 | بدون کد مدرسه اختصاصی، تایید mapping و حفظ تاریخچه فقط اگر قابل اعتماد |

## فاز ۳ — هوشمندی آموزشی و گزارش
| ID | کار | وابستگی | پذیرش |
|---|---|---|---|
| YAD-201 | skill evidence pipeline | 032 | فقط evidence eligible، first attempt، weights و version |
| YAD-202 | mastery, weak/consolidating/insufficient | 201 | ۱ نمونه ۱۰۰٪ mastery نیست؛ coverage و recency |
| YAD-203 | independence/retry/improvement/consistency | 201 | null کمبود داده، denominator مشخص |
| YAD-204 | adaptive sampling | 202,101 | quota 12/5/3 برای 20؛ fallback بدون خارج شدن از scope |
| YAD-205 | mastery & delayed stage gates | 202,029 | ضعف زیرمهارت مانع عبور حتی نمره بالا؛ عبور بعد از مرور |
| YAD-206 | spaced repetition | 202 | 1/3/7/14/30؛ failure دوباره practice، no automatic relock |
| YAD-207 | placement | 205 | شروع متناسب فقط با evidence؛ override audited |
| YAD-208 | skill individual dashboard | 203 | نقاط قوت/ضعف و سرعت/صحت، unknown و dates |
| YAD-209 | class heatmap & groups | 208 | cell unknown، denominator و recommendation قابل تخصیص |
| YAD-210 | school/period dashboard | 209 | class/year/term/date و isolation |
| YAD-211 | Reward ledger + stars/medals | 032 | duplicate ندارد و آموزشی جدا؛ hidden safe |
| YAD-212 | Reward UI / animation | 211,114 | encouragement و کاهش حرکت؛ بدون public weakness |
| YAD-213 | PDF rendering foundation | 101,107,109 | A4 RTL، font embedded، no cut-off، answer sheet separately |
| YAD-214 | personalized worksheet selection | 204,213 | متفاوت براساس نقاط ضعف، reproducible snapshot |
| YAD-215 | QR online exercise | 213,021 | random limited token، expiry/revoke، unauth unauthorized blocked |
| YAD-216 | student progress visibility | 208,211 | فقط خود و visibility setting؛ بدون رتبه تحقیرآمیز |

## فاز ۴ — توسعه پیشرفته
| ID | کار | وابستگی | پذیرش |
|---|---|---|---|
| YAD-301 | Map Navigation | 113 | مبدا/مقصد/راهنما و پذیرش شعاع configurable؛ data/provider licensing قبل عرضه |
| YAD-302 | Listening | 113 | صوت مجاز و replay limits؛ پاسخ via adapter |
| YAD-303 | Virtual Lab | 113 | simulation server deterministic؛ action constraints |
| YAD-304 | Adventure | 115 | mission DAG، اجرای child engine، evidence مستقل |
| YAD-305 | public gallery + moderation | 018 | approve version، بدون PII، reject/withdraw و source attribution |
| YAD-306 | داشبورد مستقل Parent و گزارش فرزندان | 053,208 | role تاییدشده؛ username/password، فقط فرزند تاییدشده، گزارش محدود و قابل لغو |
| YAD-307 | scale/performance/operations | 034 | load test مطابق SLA مصوب، backup + disaster recovery drill |
| YAD-308 | اتصال درگاه پرداخت پس از انتخاب ارائه‌دهنده | 038,039 | callback امضاشده و idempotent، فعال‌سازی تنها پس از تایید معتبر، عدم نگهداری کارت، تست replay |

## آزمون‌های غیرقابل حذف (Definition of Done)
- Unit: pure scoring, conditions, schema, selection, generators, normalization؛ fixture edge cases و invalid data.
- Integration: quota boundary و concurrent enforcement، tenant composite FK، cross-scope CRUD/export/media/cache/jobs؛ بازی version pin؛ server canonical grade، duplicate/replay/concurrency، outbox rollback؛ API auth & visibility؛ rule evaluator.
- E2E: مدیر/معلم/دانش‌آموز با دو مدرسه؛ ساخت بازی، تخصیص، پاسخ غلط، تمرین، ارزیابی مجدد، گزارش، unlock و QR؛ mobile viewport/RTL/keyboard/reduced-motion.
- پیاده‌سازی طبق [استاندارد مشترک](engineering/YADOLIA-Engineering-Standards-v0.1.md)، [Backend](engineering/YADOLIA-Backend-Standards-v0.1.md)، [Frontend](engineering/YADOLIA-Frontend-Standards-v0.1.md).
- هر PR دارای معیار پذیرش اجراشده، migration و rollback plan در صورت نیاز، docs/contracts به روز، آزمون مثبت و منفی، no secrets، no unnecessary PII.
- Gate هر فاز: staging demo، گزارش آزمون، accessibility spot-check، امنیت isolation، sign-off محصول. موارد ابهام در ADR/PRD ثبت شوند.

## وضعیت kickoff
- اسکلت محلی Frontend (YAD-001/055/057): شش app، سه PWA، RTL، Pinia، وزیرمتن، runtime-config و CI starter؛ lint/typecheck، ۳ تست config و ۶ build موفق. اسکلت در پوشه `frontend/` مخزن واحد قرار گرفته است؛ اجرای CI ریموت هنوز نیاز به تایید دارد. Backend و API هنوز تکمیل نشده‌اند؛ تسک‌ها بسته نشده‌اند.

### پیشرفت Backend — 0.2.0

Laravel 13 و composer.lock، هویت و session مجزا، تفکیک مدرسه با FK مرکب و scope صریح، ایجاد مدرسه/پلن/سال/کلاس/درس/معلم/دانش‌آموز، رابطه والد و سه حالت ورود دانش‌آموز و audit پایه آماده شده‌اند. ۴ Feature test با ۵۰۳ assertion و SQLite موفق، Pint/Larastan موفق. CI MySQL تعریف شد؛ تست concurrency، مرورگر، OpenAPI کامل، بازیابی رمز، نسخه‌بندی کامل catalog/اشتراک/branding، مدیریت درخواست و گروه/انتقال و سرویس‌های آموزشی باقی هستند؛ تسک‌های دارای معیارهای تکمیل نشده بسته نشده‌اند. جزئیات [API و راهنمای Backend](../backend/README.md).

### پیشرفت Backend — 0.3.0

Catalog نسخه‌دار تا زیرمهارت، مهارت دارای stable_code و revision مستقل، بانک سؤال MCQ/TF با scope و نسخه منتشرشده immutable و EngineRegistry اولیه اضافه شد. ۷ تست و ۷۳۶ assertion در SQLite، تحلیل Larastan و Pint با cache تازه موفق. کتاب‌های نسخه‌دار، taxonomy کامل، Game Builder، قرارداد JSON Schema runtime، اجرای session، ثبت رویداد/ارزیابی و پیشروی در مراحل بعد باقی هستند. CI MySQL و SQLite در نسخه 0.3.0 موفق شد (Pest، Pint، Larastan و Composer audit). E2E مرورگر، تست concurrency و staging همچنان قبل از عرضه ضروری هستند.

### پیشرفت Backend — 0.4.0

مسیر عمودی Game Builder پایه → publish → تخصیص کلاس/فرد با scope درس → اجرا و تصحیح MCQ/TF → event idempotency → ارزیابی صحت/سرعت → مرحله خطی با چند موفقیت فاصله‌دار → گزارش اولیه معلم پیاده شد. ۹ تست و ۱۱۲۴ assertion در SQLite، Pint با cache تازه و Larastan موفق. معیارهای کامل Frame/Theme/DSL، موتورهای دیگر، adaptive/mastery/review، placement، UI، آزمون concurrency/E2E/staging باقی هستند؛ تسک‌های ناقص بسته نمی‌شوند.

### پیشرفت Backend — 0.5.0

Mastery v1، انتخاب تطبیقی از pool، مرور دوره‌ای، شرط mastery/teacher approval، override با دلیل و گزارش فردی اضافه شد. تست‌ها شامل چند جلسه فاصله‌دار و شکست مرور هستند. Advanced concept/coverage و placement automatic، موتورهای جدید، بلوغ UI/PDF و استقرار هنوز باقی است. برای دو هشدار محدوده malformed Laravel، نسخه lock 13.46.0 با GHSA رسمی مقایسه و CI فقط همان دو مورد خارج از محدوده را می‌پذیرد؛ نسخه آسیب‌پذیر و هر هشدار دیگر رد می‌شود.

- به‌روزرسانی 0.6.0: مولد حساب صحیح و کلید مفهوم/شکل سؤال تکمیل شد؛ کسر، اعشار، توان، جذر و معادلات و سایر موتورهای بازی باقی مانده‌اند.

- به‌روزرسانی 0.7.0: ورود مستقل، نمایش اولیه نقش‌ها، تم مدرسه، اجرای سه موتور در اپ دانش‌آموز و سایت معرفی با فرم درخواست. صفحات مدیریت کامل، بازی‌ساز بصری، مدیریت انتشار و استقرار عملیاتی هنوز باقی‌اند.

- به‌روزرسانی 0.8.0: هفت موتور نسخه اولیه شامل چندگزینه‌ای، درست/نادرست، محاسبات صحیح، جای خالی، مرتب‌سازی، اتصال و دسته‌بندی؛ قرارداد و رابط دانش‌آموز. سایر موتورها و قابلیت‌های پیشرفته باقی‌اند.

- به‌روزرسانی 0.9.0: دفتر پاداش یکتا، ستاره/سکه/نشان تلاش شخصی و نمایش در اپ. پاداش‌های پیشرفته و فروشگاه ظاهری باقی‌اند.

- به‌روزرسانی 0.10.0: نسخه/Build و اعلان تغییرات فارسی نقش‌محور، تایید دستی بروزرسانی ادمین/مدیر/معلم؛ آزمون دستگاه واقعی و مدیریت تاریخچه چند انتشار باقی‌اند.

- به‌روزرسانی 0.11.0: گزارش مهارت و نقشه عملکرد کلاس، پیشنهاد تدریس مجدد و گزارش والد با رابطه تاییدشده؛ نمودارهای روند و تجمیع کل مدرسه باقی‌اند.

- به‌روزرسانی 0.12.0: هوک‌های Ubuntu و Nginx، CI gate، بکاپ، smoke و rollback آماده و تست‌های شبیه‌سازی موفق؛ آزمون سرور واقعی و موبایل باقی است.

- به‌روزرسانی 0.13.0: گردش کار ثبت مدرسه، پلن، ایجاد حساب با کد دعوت، تنظیم مدرسه، سال/کلاس/درس، تخصیص معلم، ثبت دانش‌آموز و لینک خصوصی از پنل‌ها آماده شد. بازی‌ساز بصری، مدیریت کامل بانک‌ها، بازی‌های پیشرفته، مدیریت چرخه بازیابی حساب و E2E دستگاه واقعی باقی‌اند.

- به‌روزرسانی 0.14.0: ویرایشگر برنامه درسی، بانک شش نوع سؤال، بازی‌ساز ادمین/معلم، تخصیص کلاس و گروه یا فرد، راهنمای پایلوت نخستین مدرسه در docs/engineering/first-school.fa.md. تست‌های API و build موفق؛ E2E مرورگر روی ابزار موجود به دلیل نبود فایل اجرایی Chromium انجام نشد. موتورهای پیشرفته، تم واقعی، فرم Schema داینامیک، پیش‌نمایش تعاملی، PDF و تعیین سطح خودکار باقی‌اند.
