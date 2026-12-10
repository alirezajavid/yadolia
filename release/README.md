# Changelog فارسی و نسخه‌بندی

هر نسخه محصول از فایل `backend/VERSION` (SemVer) و شناسه generation یکتا ساخته می‌شود. هیچ نسخه عملیاتی قبل از Smoke Test اعلام نمی‌شود؛ buildهای یک SemVer با buildId متمایزند. تغییر API ناسازگار → MAJOR، قابلیت سازگار → MINOR، رفع خطای سازگار → PATCH؛ در دوره 0.x تصمیم شکستن سازگاری صریح مستند شود.

در هر commit قابل نمایش کاربر، Conventional Commit و trailerهای فارسی بازبینی‌شده الزامی است:

```text
fix(teacher): correct class report

Changelog-fa: اصلاح گزارش عملکرد کلاس
Changelog-description-fa: نتیجه تمرین دانش‌آموزان به‌درستی نمایش داده می‌شود.
Changelog-audience: teacher,manager
```

Audience مجاز: admin,manager,teacher,student,parent,public یا all. commit فنی بدون تغییر قابل نمایش می‌تواند `Changelog-audience: internal` داشته باشد. feat/fix/perf/security بدون تصمیم صریح Changelog پذیرفته نمی‌شود. Breaking change باید audience=all داشته باشد. پیام فنی، شناسه و داده شخصی، لینک خصوصی، رمز و token نباید در متن کاربرمحور باشند؛ فیلتر ساده ابزار جایگزین review نیست. در squash PR، trailerهای تأییدشده باید در commit نهایی وجود داشته باشند.

`generate-changelog.py` بدون dependency خارجی، commitهای مخزن واحد از آخرین SHA انتشار موفق تا SHA هدف را بررسی می‌کند؛ متن خام commit منتشر نمی‌شود، یادداشت تکراری حذف و JSON به تفکیک نقش همراه Markdown فارسی تولید می‌شود.

```bash
python3 release/generate-changelog.py \
  --version 0.1.1 --build-id example-build \
  --repo /path/to/yadolia.git --from OLD_SHA --to NEW_SHA \
  --output /path/to/new-candidate/release-notes
```

در نخستین انتشار deploy، مرز تاریخچه اولیه از `release/CHANGELOG_BASE` خوانده می‌شود تا کامیت‌های مستندات اولیه خارج از یادداشت محصول بمانند. در انتشارهای بعد، SHA قبلی از نسل موفق و VERSION از سورس pin شده خوانده می‌شوند. تولید یادداشت ناموفق مانع Build/activation است؛ دو فایل CHANGELOG.fa.md و changelog.fa.json در candidate ذخیره می‌شوند. PUBLISH_HOOK باید پس از Smoke، یادداشت تولیدشده و metadata معتبر را اتمیک ثبت کند و تاریخچه buildها را نگه دارد تا API تغییرات بین نسخه فعلی و نسخه جدید را به کاربر نشان دهد. API و UI نمایش تغییرات در تسک‌های 045/047 تکمیل می‌شوند.

تست‌ها:
```bash
PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover -s release/tests -v
bash deploy/tests/test-deploy.sh
```
