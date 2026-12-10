# یادولیا — Frontend workspace

مرحله نخست YAD-001 / YAD-055 / YAD-057 (اسکلت): شش app مستقل Quasar CLI Vite، Vue 3، TypeScript strict، Pinia، Vue Router و i18n فارسی. سه PWA برای مدیر، معلم و دانش‌آموز؛ سه SPA برای ادمین، والد و وب‌سایت عمومی. فونت وزیرمتن از Fontsource و self-hosted؛ نشان فعلی موقت است و طراحی برند نهایی در مرحله بعد.

## اجرای محلی
Node 24 و pnpm 11.25.0.
```bash
pnpm install --frozen-lockfile
pnpm test
pnpm lint
pnpm typecheck
pnpm build
pnpm --dir apps/teacher run dev
```

هر app قبل از دسترسی به API، فایل runtime-config.json روی origin خودش را بارگذاری می‌کند. نمونه در config/runtime-config.example.json است؛ فایل واقعی در زمان استقرار ایجاد شود و در git ثبت نشود. هیچ API یا دامنه عملیاتی hardcode نشده است؛ بدون config معتبر پوسته پیام مناسب می‌دهد و درخواست API ارسال نمی‌کند. برای توسعه محلی از localhost و پورت واقعی app/API استفاده کنید.

Quasar CLI v3 برای PWA فولدر src-pwa را جداگانه با package.json و lockfile مدیریت می‌کند. برای نصب reproducible، lockfile اصلی workspace و سه lockfile حالت PWA نگهداری می‌شوند؛ هر PWA قبل از Build با frozen lockfile نصب می‌شود. هیچ وابستگی در زمان انتشار بدون lockfile معتبر resolve نشود.

این پوسته اولیه است، نه محصول عملیاتی؛ احراز هویت، طراحی نهایی، API client، بازی‌ساز، prompt نصب و به‌روزرسانی با تایید کاربر و تست دستگاه واقعی هنوز پیاده نشده‌اند.
