# یادولیا | استاندارد Frontend، طراحی رابط و فونت
نسخه پیشنهادی 0.1

## ۱. ابزارهای ثابت
| ابزار | کاربرد و قانون |
|---|---|
| Vue 3 + Composition API | SFC با script setup lang=ts؛ Options API برای کد جدید استفاده نشود |
| Quasar Framework + Quasar CLI Vite | component/layout و SPA/PWA build؛ UI framework دیگر اضافه نشود |
| TypeScript strict | types کامل؛ no implicit any؛ any فقط مرز خارجی با دلیل و normalize |
| Pinia | state مشترک قابل استفاده چند component/page؛ setup stores با defineStore |
| Vue Router | route و guard، lazy routes؛ guard جایگزین مجوز سرور نیست |
| Vue I18n | ترجمه با key، fa پیش‌فرض، RTL و locale؛ UI text پراکنده hardcode نشود |
| Axios | HTTP client مشترک در یک package با API base URL، credentials، timeout و error normalization؛ direct fetch/axios پراکنده ممنوع |
| Ajv | validation JSON Schema فرم‌های بازی (همان schema نسخه‌دار Backend)؛ نه validator نهایی |
| pnpm workspace | package manager و lockfile مرکزی workspace؛ ۶ app مستقل و library مشترک؛ استثنای رسمی lockfile حالت PWA |
| ESLint + Prettier + vue-tsc | style/typecheck اجباری |
| Vitest + Vue Test Utils + Playwright | unit/component/integration/E2E |

در scaffold اولیه Quasar CLI Vite v3 ساختار رسمی src-pwa را با package.json و lockfile مستقل نیاز دارد؛ برای سه حالت PWA، lockfile رسمی هر mode کنار lockfile اصلی workspace حفظ و install با --frozen-lockfile اجرا شود. هیچ dependency بدون lockfile resolve نشود. نسخه دقیق framework و library در kickoff و CI تثبیت شود. UI iconset یکسان از Quasar/Material Symbols یا مجموعه نهایی مصوب؛ استفاده از چند icon library ممنوع مگر استثنای مستند. import on demand و lazy route برای bundle. از Vuetify/Bootstrap/Vuex یا state/query/HTTP library دوم بدون ADR استفاده نشود.

## ۲. فولدر و مرز App
```
frontend/
  apps/
    admin/
    manager/
    teacher/
    student/
    parent/
    public/
  packages/
    api-client/       # Axios instance, auth/CSRF, error mapper, generated types
    auth/             # role session composables/contracts; no privileged data
    design-system/    # tokens, typography, components, icons
    i18n/             # shared locale & formatting functions
    game-contracts/   # generated schemas / DTO; engine runtime types
    release-client/   # build/version/update safe-point
    test-utils/       # fixtures/mocks
  pnpm-workspace.yaml
  package.json
  pnpm-lock.yaml
  tsconfig.base.json
  eslint.config.*
```
هر app مستقل Quasar CLI scaffold:
```
apps/<role>/
  quasar.config.ts
  src/
    App.vue
    boot/            # init API, i18n, Pinia integration
    router/          # routes, guards
    layouts/
    pages/           # route-level views; orchestrate features
    components/      # components مشترک همان app
    features/        # ماژول‌های دامنه app
      classrooms/
        components/
        composables/
        stores/      # Pinia, if shared state is needed
        api/         # domain calls via shared api-client
        types/
        utils/
        tests/
    stores/          # app-wide stores: session, branding, release, UI prefs
    composables/
    css/
    assets/
    i18n/
  public/
  src-pwa/           # فقط appهای دارای PWA
  tests/e2e/
```
Quasar convention حفظ شود. هیچ import از داخل app دیگر؛ فقط package عمومی با exports و types. نقش‌ها layout/component مخصوص خود را داشته باشند؛ کد مشترک فقط با نیاز واقعی استخراج شود. Student game runtime/adapter در feature مستقل، قرارداد نسخه‌دار؛ Theme تنها appearance. تمام appها build/test/deploy مستقل روی host خود؛ website عمومی بدون auth state مگر نیاز.

## ۳. Pinia و مدیریت وضعیت
- Pinia برای state چند صفحه/کامپوننت یا session/tenant/branding/release و runtime لازم است؛ state محلی در ref/reactive، derived در computed؛ modal/input/form ساده در component/composable باقی بماند. Store عظیم مشترک همه نقش‌ها ممنوع.
- هر store یک حوزه (useSessionStore, useBrandingStore, useClassroomsStore, useGameSessionStore)، setup-style defineStore، ID یکتا و state typed؛ getters computed، actions mutation و orchestration، API domain module جدا. از storeToRefs هنگام destructuring state/getters استفاده شود. Store UI component/router coupling نداشته باشد؛ navigation در router/composable؛ side effect قابل تست.
- Student UI روش ورود مجاز مدرسه (نام کاربری/رمز، لینک، یا هر دو) را بر اساس context معتبر نمایش دهد؛ کنترل نهایی همیشه API است. پس از انقضای session یا تغییر policy، ورود مجدد با روش مجاز و بدون ذخیره credentials/token در state پایدار انجام شود.
- داده سرور source of truth در API؛ state server با loading/error/idle/success، pagination و invalidation بعد از mutation، cancel stale request و race guard، cache فقط موقت با tenant+role keys. Store برای داده لازم، نه تمام پاسخ‌ها. secrets، token لینک، PII یا گزارش دانش‌آموز در localStorage/persisted Pinia ذخیره نشود. عدم استفاده از pinia persisted-state برای auth. logout/switch tenant reset همه storeهای خصوصی و cancel درخواست.
- دامنه آموزشی مدرسه tenant-scoped است: هر مدرسه مجموعه پایه‌های خودش را دارد و فرانت‌اند نباید فهرست ثابت یا سراسری پایه‌ها را فرض کند. پایه‌های قابل انتخاب باید از API معتبر همان مدرسه/سال تحصیلی بیاید (مثلاً یک مدرسه ۳ پایه، دیگری ۶ پایه و دیگری ۹ پایه) و هنگام تعویض مدرسه، سال یا نشست دوباره بارگذاری و در Store پاک‌سازی شود؛ role/tenant سمت کلاینت مجوز ایجاد نمی‌کند.
- shared app-wide boot تنها setup مسئول؛ feature API از Axios مشترک، ممنوعیت HTTP داخل template یا direct component پراکنده. composable برای behavior قابل استفاده مجدد؛ state lifecycle و cleanup timers/listeners؛ async errors نمایش یکنواخت.

## ۴. الگوی کامپوننت و UI
- اسم PascalCase.vue، composable useX.ts، store useXStore.ts، api x.api.ts، types x.types.ts، test *.spec.ts؛ props/emits typed، v-model explicit، component کوچک و یک مسئولیت. Page فقط orchestrate و UI؛ business rule authoritative Backend؛ هیچ محاسبه آموزشی نهایی در frontend.
- Design system source of truth: semantic tokens رنگ، spacing 4/8، radius، typography، elevation، state disabled/error/loading/focus؛ theme مدرسه فقط رنگ/لوگو/پس‌زمینه مجاز را override کند، فونت اصلی ثابت. Quasar Q components، آیکن و interaction یکسان؛ mobile first، RTL CSS logical properties، large touch target حداقل 44px پیشنهادی، keyboard navigation، labels، contrast، reduced motion؛ عدم استفاده از رنگ به تنهایی برای صحت/خطا.
- loading skeleton، empty و error state؛ invalid form fields فارسی، LTR برای username/password و ID فنی، متن فارسی RTL؛ digit normalization در ورود، locale برای نمایش. سوال ریاضی با اعداد و علامت درست، کسر عمودی layout استاندارد. game drag/tap جایگزین قابل دسترس، حفظ focus، timer دقیق اما ارزیابی server.
- دسترسی موبایل: input font >=16px، بدون auto zoom، viewport، safe-area، breakpoints Quasar، 320px عرض و tablet/desktop، بدون horizontal overflow. zoom عمدی برای accessibility حفظ شود.
- PWA سه role، cache static فقط، auth/private no-store؛ update طبق نسخه و تایید؛ safe point بازی و فرم. CSS scoped یا design tokens؛ inline styles پراکنده و !important بی‌دلیل ممنوع؛ از یک stylesheet/token set مشترک استفاده شود.
- الگوی صفحات مدیریتی: مسیرها با Hash Router و پیشوند `/#/` ساخته می‌شوند و تغییر مسیر باید با Vue Router انجام شود تا back/forward مرورگر حفظ شود. Page فقط orchestration و نمایش جدول موجودیت‌هاست؛ Store Pinia و ماژول API از Page جدا می‌مانند. ایجاد/ویرایش از مسیرهای REST-like مانند `/#/schools/new` و `/#/schools/:id/edit` انجام می‌شود، mutation پس از موفقیت جدول و pagination را invalidate می‌کند، و حذف همیشه قبل از ارسال با تأیید صریح کاربر انجام می‌شود.
- عملیات جدول: دکمه‌های «افزودن» و «ویرایش» در خارج/داخل جدول از آیکن استاندارد design-system استفاده می‌کنند؛ در ستون جدول فقط آیکن با `aria-label` و tooltip قابل دسترس نمایش داده شود. رنگ، فاصله، radius، typography، حالت‌های hover/focus/disabled/error و اندازه کنترل‌ها فقط از توکن‌ها و کامپوننت‌های استاندارد مشترک بیاید؛ رنگ‌بندی محلی یا inline برای هر صفحه ممنوع است.

## ۵. فونت رسمی تاییدشده: Vazirmatn (وزیرمتن)
فونت اصلی مشترک همه appها، سایت معرفی، متن بازی و PDF تا حد سازگاری renderer، وزیرمتن الزام استاندارد است. فونت فارسی/عربی sans-serif با وزن‌های متنوع و مجوز OFL؛ از upstream رسمی، نسخه pin شده و فایل WOFF2 variable self-hosted در packages/design-system/fonts همراه OFL.txt؛ TTF همان خانواده برای PDF در صورت نیاز. هیچ CDN خارجی برای فونت؛ fallback sans-serif فقط در خطای بارگذاری. اگر متن کتاب/مبحث خاص نیاز به شکل آموزشی خاص داشته باشد، مورد استثنا با تایید محصول، نه فونت متفاوت در هر مدرسه. School Branding فونت اصلی را عوض نمی‌کند.
| کاربرد | اندازه پیشنهادی پایه | وزن |
|---|---|---|
| متن پنل مدیر/معلم/والد | 16px | 400–500 |
| متن و دستور بازی دانش‌آموز | 18–20px | 400–500 |
| سوال اصلی / عدد در بازی | 26–40px responsive | 600–700 |
| عنوان صفحات | 24–32px | 600–700 |
| دکمه و input | 16–18px | 500–600 |
| راهنما/برچسب ثانویه | 14–16px | 400–500 |

line-height فارسی حدود 1.7 به عنوان نقطه شروع، متن دانش‌آموز بدون فشردگی؛ با نمونه حروف مشابه، اعداد فارسی، ی/ک، نیم‌فاصله، کسر، علائم و دستگاه واقعی بررسی خوانایی شود. این انتخاب در ۱۰ دسامبر ۲۰۲۶ تایید شد؛ همه appها باید یک فونت یکسان و تنظیمات متمرکز داشته باشند. تست خوانایی روی دستگاه واقعی همچنان معیار پذیرش پیاده‌سازی است.

## ۶. آزمون و تحویل
Vitest/VTU برای component, composable و Pinia (mock API، role/tenant reset)، Playwright برای flowهای هر app، موبایل/PWA/زوم، login، update/reload/unsaved form، public lead؛ cross-origin و invalid role. lint + vue-tsc + tests + quasar build در CI per app. Bundle size و lazy loading پایش؛ no devtool/secret در production و no personal data cache. منابع:
- [Quasar Directory Structure](https://quasar.dev/quasar-cli-vite/directory-structure/)
- [Quasar TypeScript Support](https://quasar.dev/quasar-cli-vite/typescript-support/)
- [Pinia Core Concepts](https://pinia.vuejs.org/core-concepts/)
- [Vazirmatn official project](https://github.com/rastikerdar/vazirmatn)

## Runtime configuration
پیش از bootstrap، config عمومی versioned و validated از مسیر same-origin با no-store و خارج SW cache بارگذاری شود. API base URL و cross-app links فقط از آن، بدون دامنه ثابت یا fallback production. manifest/SW/internal route relative. همان artifact روی دو دامنه آزمایش شود. [سند مهاجرت دامنه](../operations/YADOLIA-Domain-Configuration-and-Migration-v0.1.md).

### مسیرهای رابط کاربری (از نسخه ۰.۱۵)

هر شش برنامه از Hash Router استفاده می‌کنند. مسیرهای مجموعه و اعضای آن نام جمع دارند؛ برای نمونه `/#/schools`، `/#/schools/new` و `/#/schools/:id/edit`. نسخه‌های سؤال و بازی در مسیر تودرتوی `/questions/:questionId/versions/:id/edit` و `/games/:gameId/versions/:id/edit` هستند. صفحات مدیریتی جدول و عملیات مجاز دارند؛ حذف سوابق منتشرشده یا دارای وابستگی ممنوع است. درخواست مدرسه توسط متقاضی ثبت می‌شود و ادمین آن را بررسی، بسته یا به فرم ایجاد مدرسه منتقل می‌کند.
