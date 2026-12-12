# استقرار یادولیا روی Ubuntu / Nginx

نسخه 0.12.0: اسکریپت دپلوی، هوک‌های Ubuntu، تنظیم Nginx، ساخت محیط ثابت، CI gate، بکاپ MySQL، Migration، smoke و rollback پیاده‌سازی شده‌اند. تست‌های خودکار با محیط شبیه‌سازی‌شده موفق‌اند. اجرای واقعی روی سرور و بررسی موبایل/HTTPS هنوز لازم است. این راهنما سرور اختصاصی یا فضای مستقل از سرویس‌های دیگر را فرض می‌کند؛ فایل‌های سایر سایت‌ها را تغییر ندهید.

## ۱. پیش‌نیازها

- Ubuntu، Nginx، PHP 8.4 CLI/FPM (با mbstring, xml, curl, mysql, zip, intl)، Composer 2، MySQL 8.4 یا MySQL سازگار، Python 3، Git، flock، gzip، SSH، gh و Node.js 24 + pnpm 11.25.0.
- دامنه پایه و همه زیردامنه‌ها به IP سرور اشاره کنند: دامنه اصلی، api، admin، manager، teacher، student، parent. گواهی TLS معتبر باید همه هفت میزبان را پوشش دهد (wildcard همراه با خود دامنه پایه). DNS و TLS با اپراتور است؛ اسکریپت گواهی صادر نمی‌کند.
- نصب ابزارها از مخازن معتبر و متناسب با نسخه Ubuntu انجام شود. برای نمونه اگر مخزن سرور PHP 8.4 دارد: `php8.4-cli php8.4-fpm php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-intl`. Node و pnpm را در PATH قابل دسترس cron نصب کنید.
- مخزن `git@github.com:alirezajavid/yadolia.git`. کلید deploy فقط read-only؛ GitHub CLI نیز برای بررسی Actions همان مخزن نیاز به دسترسی خواندن دارد، بدون مجوز نوشتن. برای main حفاظت شاخه و جلوگیری از force push پیشنهاد می‌شود.
- دیتابیس خالی اختصاصی، کاربر MySQL محدود به همان DB؛ رمز قوی تولیدشده `openssl rand -hex 24` را در محیط تعاملی تنظیم کنید، نه command line و git. کاربر به عملیات معمول اپ و migration روی همین DB (شامل DDL) نیاز دارد؛ بکاپ از همان حساب با single-transaction گرفته می‌شود. در صورت استفاده از حساب backup جداگانه، تنظیم cnf و مجوزها را بررسی کنید.

## ۲. کاربر و ساختار نصب (یک بار، توسط اپراتور)

دستورهای زیر نمونه نصب روی سرور تازه‌اند. در سرور موجود ابتدا مالکیت و مسیرها را بررسی کنید؛ حساب کاربری یا فایل موجود را بی‌دلیل تغییر ندهید.

```bash
sudo useradd --system --create-home --shell /bin/bash --gid www-data yadolia-deploy
sudo install -d -o yadolia-deploy -g www-data -m 2750 /opt/yadolia
sudo install -d -o yadolia-deploy -g www-data -m 2750 /opt/yadolia/{git,releases,state,shared,log}
sudo install -d -o root -g www-data -m 0750 /opt/yadolia/control
sudo install -d -o root -g root -m 0755 /etc/yadolia
```

کد کنترل را از checkout مورد اعتماد و بررسی‌شده main نصب کنید (نه از candidate فعال). این بخش root-owned است و در صورت تغییر قرارداد دپلوی باید به‌طور آگاهانه بروزرسانی شود:

```bash
# از ریشه ریپوزیتوری
sudo cp -a deploy /opt/yadolia/control/
sudo chown -R root:www-data /opt/yadolia/control/deploy
sudo chmod -R g+rX,o-rwx /opt/yadolia/control/deploy
sudo install -m 0644 deploy/deploy.conf.example /etc/yadolia/deploy.conf
sudoedit /etc/yadolia/deploy.conf
```

مقدار `BASE_DOMAIN=javid-tajrishi.ir` (یا دامنه مورد نظر) و سرویس PHP-FPM واقعی را تنظیم کنید؛ دامنه در کد hardcode نشده است. پیکربندی پیش‌فرض تمام URLها را از BASE_DOMAIN می‌سازد. در صورت override همزمان Nginx و .env و URLهای نقش‌ها را تطبیق دهید؛ مولد Nginx فقط الگوی استاندارد زیردامنه‌ها را تولید می‌کند. اجازه reload فقط به سرویس مشخص از طریق `sudo visudo -f /etc/sudoers.d/yadolia-deploy`، نمونه برای PHP 8.4:

```
yadolia-deploy ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.4-fpm.service
```

کاربر deploy نباید sudo عمومی داشته باشد. به همین کاربر SSH deploy key و known_hosts معتبر بدهید و `gh auth login` را با مجوز read-only Actions انجام دهید؛ رمز و token در فایل repo یا log قرار ندهید. با این کاربر `git ls-remote git@github.com:alirezajavid/yadolia.git refs/heads/main` و `gh auth status` را بررسی کنید.

## ۳. تنظیم محیط دائمی

بعد از ساخت دیتابیس و کاربر، با کاربر deploy اجرا کنید. رمز در ورودی مخفی وارد می‌شود؛ APP_KEY با CSPRNG تولید و فایل‌های موجود هرگز جایگزین نمی‌شوند.

```bash
sudo -u yadolia-deploy -H python3 /opt/yadolia/control/deploy/init-env.py \
  --domain javid-tajrishi.ir --database yadolia --user yadolia
```

فایل‌های `/opt/yadolia/shared/backend.env` (0640) و `mysql-backup.cnf` (0600) ایجاد می‌شوند. APP_KEY، DB و storage در تمام releaseها ثابت و خارج git هستند. این فایل‌ها را امن بکاپ بگیرید؛ حذف یا تغییر APP_KEY نشست‌ها را نامعتبر می‌کند. تنظیمات production قبل از migration معتبرسازی می‌شوند؛ APP_DEBUG=false، Secure/HttpOnly session، role-specific origin، و DB مشترک لازم‌اند. برای DB remote از --host/--port و تنظیمات هماهنگ استفاده کنید.

## ۴. تولید تنظیم Nginx

مسیر گواهی و socket واقعی را کنترل کنید. دستور زیر صرفاً فایل تنظیمات تولید می‌کند؛ cert صادر یا Nginx را تغییر نمی‌دهد.

```bash
python3 deploy/nginx-config.py --domain javid-tajrishi.ir \
  --php-socket /run/php/php8.4-fpm.sock \
  --cert /etc/letsencrypt/live/javid-tajrishi.ir/fullchain.pem \
  --key /etc/letsencrypt/live/javid-tajrishi.ir/privkey.pem > /tmp/yadolia.nginx.conf
# پس از بررسی فایل:
sudo install -m 0644 /tmp/yadolia.nginx.conf /etc/nginx/sites-available/yadolia
sudo ln -s /etc/nginx/sites-available/yadolia /etc/nginx/sites-enabled/yadolia
sudo nginx -t
sudo systemctl reload nginx
```

فایل سایت دیگری را حذف نکنید. اگر لینک یادولیا از قبل موجود است، همان را بررسی کنید. قبل از نخستین deploy، 404/502 برای مسیرهای جدید طبیعی است. Nginx از `current` سرو می‌کند، API را با realpath به PHP-FPM می‌فرستد، runtime config و metadata بدون cache هستند، و assets نام‌هش‌دار نسل‌های پیشین در shared نگهداری می‌شوند. انتشار `release.json` از symlink جداگانه `published` تنها بعد از smoke است.

## ۵. اولین انتشار و ساخت ادمین

```bash
sudo -u yadolia-deploy -H /opt/yadolia/control/deploy/deploy.sh
```

اسکریپت fail closed است: commit بدون موفقیت هر دو Workflow لازم روی همان SHA منتشر نمی‌شود، fetch/build ناموفق symlink فعال را تغییر نمی‌دهد، قبل از migration نسخه پشتیبان MySQL تهیه می‌شود، seed پایه‌ها و پلن آزمایشی idempotent است، پس از switch PHP-FPM reload، سلامت HTTPS هر شش پنل و API و CORS/عدم دسترسی مهمان بررسی می‌شود، سپس metadata منتشر می‌شود. در شکست بعد از switch نسخه قبلی برمی‌گردد؛ rollback خودکار دیتابیس عمداً ممنوع است. در صورت قطع ناگهانی و باقی‌ماندن journal، cron ادامه نمی‌دهد تا وضعیت بررسی شود.

پس از نخستین انتشار موفق، ادمین بدون ثبت رمز در command line ساخته شود:

```bash
sudo -u yadolia-deploy -H bash -c 'cd /opt/yadolia/current/backend && php artisan yadolia:create-admin admin "مدیر سامانه"'
```

پنل admin را باز کنید و ورود را عملاً بررسی کنید. پس از تست همه نقش‌ها Cron را فعال کنید.

## ۶. Cron و آپدیت دستی

```bash
sudo -u yadolia-deploy crontab -e
```

```cron
SHELL=/bin/bash
PATH=/usr/local/bin:/usr/bin:/bin
* * * * * /opt/yadolia/control/deploy/deploy.sh >> /opt/yadolia/log/deploy.log 2>&1
* * * * * sleep 30 && /opt/yadolia/control/deploy/deploy.sh >> /opt/yadolia/log/deploy.log 2>&1
```

اجرای دستی: `sudo -u yadolia-deploy -H /opt/yadolia/control/deploy/deploy.sh --force`؛ lock و CI همچنان اعمال می‌شوند. اگر Node/Composer/gh در مسیر دیگری نصب شده‌اند PATH cron را تنظیم کنید. برنامه هر ۳۰ ثانیه SHA main را بررسی می‌کند؛ در صورت عدم تغییر خروج سریع، و در صورت اجرای همزمان با flock skip می‌کند.

## ۷. عملیات و محدودیت‌ها

- MySQL backup در پوشه خصوصی backups قبل از هر migration. صحت gzip کنترل می‌شود؛ restore drill، بکاپ offsite رمزگذاری‌شده، سیاست retention و monitoring مصرف دیسک را قبل از استفاده واقعی تنظیم کنید. حذف خودکار نسخه و بکاپ وجود ندارد تا تاریخچه از بین نرود.
- هوک‌ها root-owned و executable، اجرا با deploy user؛ reload فقط PHP-FPM. API فعلاً job غیرهمزمان عملیاتی ندارد؛ در صورت افزودن job، worker supervisor و restart امن را جداگانه تکمیل کنید.
- اگر migration جدید ناسازگار باشد، rollback کد به تنهایی کافی نیست. Migrationها باید به روش expand/contract و با staging ارزیابی شوند.
- `pending` را بدون بررسی وضعیت current/published و DB پاک نکنید. در صورت خرابی DB، recovery از بکاپ با مجوز اپراتور؛ نه خودکار.
- تغییر دامنه با DNS/TLS، config، shared backend.env، Nginx و deploy --force؛ کاربران نشست جدید خواهند داشت. گواهی TLS و CORS واقعی باید بررسی شوند.
- اپ‌های بسیار قدیمی فقط یادداشت آخرین انتشار را مشاهده می‌کنند؛ تجمیع تاریخچه چند انتشار هنوز کامل نیست.
- هیچ دسترسی به سرور واقعی در تست‌های repo وجود ندارد: `nginx -t`، آزمون HTTPS، ورود واقعی، backup/restore، PHP-FPM و PWA موبایل در staging/سرور شما باید تایید شوند.

## تست‌های repository

```bash
python3 deploy/tests/test-host.py
python3 deploy/tests/test-app-release.py
bash deploy/tests/test-deploy.sh
```

تست‌ها پیکربندی امنیتی، جداسازی نقش، نگهداری assets، CI gate exact SHA، عدم جایگزینی secret، no-op، lock، rollback و crash guard را پوشش می‌دهند. [Changelog](../CHANGELOG.fa.md).

### حساب اولیه مدیران سه مدرسه

Seeder مدارس افق، مهر و امام را به همراه مدیران ثبت می‌کند. رمز اولیه در مخزن نگهداری نمی‌شود. پیش از استقرار، متغیر `YADOLIA_INITIAL_MANAGER_PASSWORD` را در فایل پایدار `shared/backend.env` تنظیم کنید (فایل با مجوز 640). در نبود این تنظیم، حساب‌های اولیه بدون رمز و غیرقابل ورود می‌مانند؛ تنظیم متغیر در استقرار بعدی فقط حساب‌های اولیه فاقد رمز را فعال می‌کند. رمز تغییرکرده بازنویسی نمی‌شود. پس از فعال‌سازی، متغیر را حذف کنید. نام‌های کاربری مدیران به ترتیب pirayesh، dindar و baghdadchi است. در صورت عضویت در فقط یک مدرسه، وارد کردن شناسه مدرسه ضروری نیست.

### مهاجرت بزرگ شناسه‌های عددی (0.18.0)

- این نسخه ۴۲ جدول دامنه و جداول واسط را به کلید اصلی عددی Auto Increment تبدیل می‌کند. توکن نشست، کلید cache و شناسه هم‌بستگی رویداد/درخواست بازی، کلیدهای پروتکلی هستند و عددی نمی‌شوند.
- پیش از استقرار روی دیتابیس واقعی، از سالم بودن بکاپ و توقف عملیات نوشتن اطمینان حاصل کنید. مهاجرت عمداً در production بدون maintenance mode اجرا نمی‌شود.
- ابتدا جدول‌های سایه با کلیدهای خارجی جدید ساخته و رکوردها تبدیل می‌شوند؛ پس از کنترل تعداد رکوردها و روابط، جدول‌ها جابه‌جا می‌شوند. نسخه قدیمی جدول‌ها با پیشوند old_ فقط برای بررسی و بازیابی باقی می‌ماند؛ پس از تایید و بکاپ، پاکسازی آن‌ها را جداگانه انجام دهید.
- کاربران باید دوباره وارد شوند. لینک‌های قدیمی مبتنی بر ULID موجودیت‌ها نامعتبر می‌شوند؛ توکن‌های دعوت و دسترسی دانش‌آموز حفظ می‌شوند.
- بازگردانی کد قدیمی روی طرح جدید مجاز نیست؛ در صورت شکست پس از جابه‌جایی، باید با توقف دسترسی، از بکاپ پیش از مهاجرت و نسخه قبلی استفاده شود. اگر جدول‌های سایه یا قدیمی باقی مانده باشند، مهاجرت تکراری به‌طور خودکار متوقف می‌شود تا اپراتور وضعیت را بررسی کند.


### توقف موقت انتشار سایت عمومی

در فایل root-owned `/etc/yadolia/deploy.conf` مقدار `DEPLOY_PUBLIC=false` را تنظیم کنید.
پیش‌فرض true است. حالت false فقط Build، ساخت runtime config، دارایی‌ها و Smoke Test سایت عمومی را حذف می‌کند؛ پنج پنل و API همچنان از همان SHA با CI، بکاپ، migration، smoke و rollback منتشر می‌شوند.
این حالت برای سایت عمومی غیرفعال یا مستقل از symlinkهای current/published است؛ اگر سایت عمومی هنوز از این symlinkها سرو می‌شود، ابتدا آن را از پیکربندی یادولیا جدا کنید. مولد Nginx گزینه `--no-public` دارد؛ هیچ تنظیم Nginx به‌طور خودکار تغییر نمی‌کند.
برای بازگشت، تنظیم true و vhost/TLS معتبر را برقرار و deploy --force اجرا کنید.

کد کنترل نصب‌شده روی سرور خودکار به‌روز نمی‌شود؛ فایل‌های deploy را از SHA بازبینی‌شده با مالکیت root و مجوزهای قبلی نصب کنید و تنظیم موجود را جایگزین نکنید.
اگر journal قبلی باقی مانده و current به previous برگشته است، پس از بررسی سازگاری DB و سلامت بکاپ، با کاربر deploy دستور `deploy.sh --reconcile` را اجرا کنید. این فرمان تحت lock، مسیرهای journal را کنترل می‌کند، rollback hook و smoke نسخه قبلی را اجرا و فقط در صورت موفقیت journal را به reconciled.* منتقل می‌کند؛ هیچ migration یا restore دیتابیس انجام نمی‌دهد. اگر current به candidate اشاره دارد یا وضعیت نامشخص است، بازیابی دستی لازم است.
