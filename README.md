# یادولیا | بسته طراحی پیش از پیاده‌سازی
نسخه 0.1 پیشنهادی — ۱۰ دسامبر ۲۰۲۶

شعار: بازی کن، کشف کن، شکوفا شو.

مرجع اصلی: سند ۲۶ بخشی بنیان‌گذار در گفتگوی پروژه. این فایل‌ها آن نیازمندی را به طرح اجرایی تبدیل می‌کنند، جایگزین سند اصلی نیستند. این مخزن واحد (Monorepo) مرجع سورس، مستندات و قراردادهای محصول است. اسکلت شش برنامه Quasar در `frontend/` قرار دارد؛ API مرکزی Laravel 13 در `backend/` با هویت، مدیریت مدارس، اشتراک، برنامه درسی، مهارت‌ها و بانک سؤال، بازی‌ساز پایه و چرخه اجرای بازی تا گزارش معلم پایه‌گذاری شده است. هر برنامه زیردامنه، build و artifact مستقل دارد. استقرار عملیاتی هنوز انجام نشده است.

دامنه نهایی شرط شروع نیست؛ استقرار موقت و مهاجرت دامنه با config محیطی و بدون تغییر سورس الزامی است.

دامنه اولیه استقرار: `javid-tajrishi.ir` (فقط تنظیم محیطی، نه hardcode). [اسکریپت و راهنمای استقرار خودکار](deploy/README.md).

[تاریخچه تغییرات فارسی](CHANGELOG.fa.md) و [ابزار تولید Changelog هر نسخه](release/README.md).

| فایل | هدف |
|---|---|
| [YADOLIA-Domain-Configuration-and-Migration-v0.1.md](docs/operations/YADOLIA-Domain-Configuration-and-Migration-v0.1.md) | پیکربندی مرکزی دامنه، runtime config و مهاجرت امن |
| [YADOLIA-PRD-v0.1.md](docs/YADOLIA-PRD-v0.1.md) | اهداف، نقش‌ها، قابلیت‌ها، فازها و معیار پذیرش محصول |
| [YADOLIA-Architecture-v0.1.md](docs/YADOLIA-Architecture-v0.1.md) | Modular Monolith، ماژول‌ها، API، امنیت، repo و ADR |
| [YADOLIA-Data-Model-v0.1.md](docs/YADOLIA-Data-Model-v0.1.md) | جداول، ERD، قیود جداسازی، نسخه‌ها، شاخص‌ها |
| [YADOLIA-Game-Contract-v0.1.md](docs/YADOLIA-Game-Contract-v0.1.md) | قرارداد ۱۶ موتور، قالب، runtime، event و server grading |
| [YADOLIA-Learning-Algorithms-v0.1.md](docs/YADOLIA-Learning-Algorithms-v0.1.md) | امتیاز، mastery، مرحله‌بندی، تطبیق، مرور و گزارش |
| [YADOLIA-Engineering-Standards-v0.1.md](docs/engineering/YADOLIA-Engineering-Standards-v0.1.md) | قواعد مشترک پیاده‌سازی، API، تست، Git و CI/CD |
| [YADOLIA-Backend-Standards-v0.1.md](docs/engineering/YADOLIA-Backend-Standards-v0.1.md) | الگوی Laravel، لایه‌ها، فولدرها و ابزارهای کیفیت |
| [YADOLIA-Frontend-Standards-v0.1.md](docs/engineering/YADOLIA-Frontend-Standards-v0.1.md) | Quasar/Vue/TypeScript، Pinia، فولدرها، کتابخانه‌ها و فونت |
| [YADOLIA-Identity-and-Role-Apps-v0.1.md](docs/security/YADOLIA-Identity-and-Role-Apps-v0.1.md) | ورود با نام کاربری/رمز برای چهار نقش، ورود دانش‌آموز با رمز یا لینک طبق تنظیمات مدرسه و یک API مرکزی روی زیردامنه مستقل |
| [YADOLIA-Branding-and-PWA-v0.1.md](docs/frontend/YADOLIA-Branding-and-PWA-v0.1.md) | برند اختصاصی مدارس، سه PWA و نصب هنگام ورود |
| [YADOLIA-Public-Website-v0.1.md](docs/frontend/YADOLIA-Public-Website-v0.1.md) | وب‌سایت معرفی، فرم درخواست مدرسه و تایید ادمین |
| [YADOLIA-Release-and-Update-v0.1.md](docs/operations/YADOLIA-Release-and-Update-v0.1.md) | مدیریت نسخه، تایید به‌روزرسانی، Changelog از کامیت‌ها |
| [YADOLIA-Subscriptions-v0.1.md](docs/business/YADOLIA-Subscriptions-v0.1.md) | فروش سرویس به مدارس، Trial با ظرفیت ۵ کلاس × ۱۰ دانش‌آموز، ارتقا و مدیریت اشتراک |
| [YADOLIA-Backlog-v0.1.md](docs/YADOLIA-Backlog-v0.1.md) | تسک‌ها، وابستگی‌ها، پذیرش و تست |
| [YADOLIA-GameVersion.schema.json](docs/contracts/YADOLIA-GameVersion.schema.json) | پیش‌نویس ساختار استاندارد و تنظیمات هر ۱۶ موتور |
| [YADOLIA-GameVersion.example.json](docs/contracts/YADOLIA-GameVersion.example.json) | مثال ضرب در ۷ همراه با ارزیابی، مرحله‌بندی، مرور |
| [YADOLIA-PerformanceEvent.schema.json](docs/contracts/YADOLIA-PerformanceEvent.schema.json) | پیش‌نویس envelope رویداد کلاینت |

## اعتبارسنجی انجام‌شده
هر دو Schema با Draft 2020-12 اعتبارسنجی ساختاری شده‌اند؛ مثال ضرب معتبر است. وزن ۱۰۱٪، نوع عملیات نامعتبر و رویداد پاسخ بدون itemId رد شدند؛ نمونه رویداد پاسخ معتبر است. این آزمون‌ها اثبات‌کننده عملکرد موتور، DB، امنیت یا الگوریتم اجراشده نیستند؛ هنوز محصول پیاده‌سازی نشده است. رابطه‌ها، جمع وزن‌ها، مجوزها، چرخه مراحل و schema پاسخ باید با Backend تست شوند.

## تصمیم‌های پیشنهادی برای بازبینی
- جداسازی مدارس در یک DB با school_id و FK ترکیبی، تحت سیاست دسترسی چندلایه.
- پایلوت چندگزینه‌ای کوچک در فاز ۱ تا قرارداد واقعی و گزارش قابل آزمون باشد؛ ضرب در فاز ۲ به عنوان نخستین موتور محاسباتی.
- نسخه تغییرناپذیر بازی/سوال، snapshot تخصیص، امتیاز Backend و گزارش مبتنی بر شواهد.
- اشتراک مدرسه و کنترل سهمیه نسخه‌دار؛ مدت Trial، قیمت، پلن‌های Paid و درگاه پرداخت نیازمند تعیین هستند.
- نسخه دقیق ابزارها، مدت اعتبار لینک ورود دانش‌آموز، دامنه نهایی، سیاست نگهداری داده، آستانه‌های آموزشی و SLA باز هستند.
- فونت رسمی مشترک وزیرمتن (Vazirmatn) تایید شد؛ تست خوانایی روی دستگاه‌های واقعی در زمان پیاده‌سازی الزامی است.
- در PR تغییر معماری ADR به‌روز شود و سند ۲۶ بخشی به عنوان مرجع محصول نگهداری شود.

اصل: مراحل بازی تابع یادگیری دانش‌آموز باشند، نه یادگیری دانش‌آموز تابع مراحل بازی.

## ساختار مخزن

- `backend/`: Laravel REST API و VERSION محصول
- `frontend/apps/`: admin، manager، teacher، student، parent، public
- `frontend/packages/`: کتابخانه‌های مشترک
- `deploy/`: انتشار هماهنگ از یک commit شاخه main
- `release/`: Changelog فارسی و تاریخچه انتشار
- `docs/`: مستندات و قراردادها

## اجرای Backend

برای نصب و تست API نسخه 0.5.0 به [راهنمای Backend](backend/README.md) مراجعه کنید. امکانات آموزشی و استقرار production هنوز کامل نیستند.

- به‌روزرسانی 0.6.0: مولد حساب صحیح و کلید مفهوم/شکل سؤال تکمیل شد؛ کسر، اعشار، توان، جذر و معادلات و سایر موتورهای بازی باقی مانده‌اند.

- به‌روزرسانی 0.7.0: ورود مستقل، نمایش اولیه نقش‌ها، تم مدرسه، اجرای سه موتور در اپ دانش‌آموز و سایت معرفی با فرم درخواست. صفحات مدیریت کامل، بازی‌ساز بصری، مدیریت انتشار و استقرار عملیاتی هنوز باقی‌اند.

- به‌روزرسانی 0.8.0: هفت موتور نسخه اولیه شامل چندگزینه‌ای، درست/نادرست، محاسبات صحیح، جای خالی، مرتب‌سازی، اتصال و دسته‌بندی؛ قرارداد و رابط دانش‌آموز. سایر موتورها و قابلیت‌های پیشرفته باقی‌اند.

- به‌روزرسانی 0.9.0: دفتر پاداش یکتا، ستاره/سکه/نشان تلاش شخصی و نمایش در اپ. پاداش‌های پیشرفته و فروشگاه ظاهری باقی‌اند.

- به‌روزرسانی 0.10.0: نسخه/Build و اعلان تغییرات فارسی نقش‌محور، تایید دستی بروزرسانی ادمین/مدیر/معلم؛ آزمون دستگاه واقعی و مدیریت تاریخچه چند انتشار باقی‌اند.

- به‌روزرسانی 0.11.0: گزارش مهارت و نقشه عملکرد کلاس، پیشنهاد تدریس مجدد و گزارش والد با رابطه تاییدشده؛ نمودارهای روند و تجمیع کل مدرسه باقی‌اند.

- به‌روزرسانی 0.12.0: هوک‌های Ubuntu و Nginx، CI gate، بکاپ، smoke و rollback آماده و تست‌های شبیه‌سازی موفق؛ آزمون سرور واقعی و موبایل باقی است.
