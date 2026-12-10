# الگوریتم‌های آموزشی یادولیا
نسخه پیشنهادی 0.1؛ آستانه‌های نمونه، نه استاندارد قطعی علمی؛ در پایلوت با معلم تنظیم شوند.

## ۱. مدل شواهد
- visibility: explicit / embedded؛ purpose: practice / formative / diagnostic / placement / review؛ assessmentEligible=false برای Free Play. Diagnostic و Placement با visibility مستقل.
- هر item یک مشاهده اصلی دارد؛ اولین تلاش معتبر بدون راهنمایی برای mastery پیش‌فرض. پاسخ اصلاحی جدا برای retry و بهبود؛ hint قبل از پاسخ بر استقلال اثر دارد. عدم پاسخ/انقضا در completion و در accuracy جلسه به عنوان ناموفق اگر سوال عرضه شده و فرصت معتبر داشته؛ session abandoned جدا و نه نمره نهایی. وقفه فنی verified به عنوان invalid (نه غلط). شواهد دارای وزن مهارت، difficulty، وقت، policyVersion و sessionId.
- برای جلوگیری از تمرین یک سوال ثابت، شمارش distinct concepts/variants و sessions در شرط پوشش مهارت. تعداد متفاوت زیرمهارت‌ها و اثر سوال ترکیبی روشن باشد؛ داده ناکافی ≠ ضعف.

## ۲. محاسبه شاخص‌ها
N = تعداد item های آموزشی معتبر عرضه‌شده و فرصت پایان‌یافته؛ C = تعداد پاسخ نخست صحیح. accuracy A=100*C/N. اگر N=0 خروجی null. پاسخ صحیح مستقل را I=100*independentCorrect/C (اگر C=0 و N>0، I=0). completion=100*answered/offered، سوال فاقد اعتبار فنی از denominator حذف؛ همه answered معتبر در این شاخص.
برای سرعت صحیح معتبر i، t زمان فعال، T زمان مورد انتظار مثبت متناسب با پایه/سختی/نیاز. سرعت نرمال s_i=min(1,T/max(t,epsilon)). برای پاسخ نادرست s_i=0. برای درست با timing نامعتبر s_i=null. S=100*sum(s_i)/count(non-null s_i) فقط اگر حداقل timing coverage برقرار و حداقل یک درست با timing معتبر؛ در غیر این صورت null. سرعت گزارش خام: median فعال پاسخ‌های صحیح دارای timing معتبر. الگوریتم می‌تواند سقف و منحنی دیگر نسخه‌دار داشته باشد؛ بدون مقایسه خام دانش‌آموز با accommodation متفاوت.
E= wA*A + wS*S (weights کسری sum=1)، در پروفایل وزنی چند معیار normalize؛ اگر معیار لازم null، E=null و علت نمایش داده شود (تغییر وزن موقت فقط با policy مشخص). سرعت نمی‌تواند برای جواب نادرست امتیاز دهد. برای اثر بر عبور شرط حداقل A جدا از E.
مثال ضرب: ۱۰ سوال، ۹ درست؛ هشت صحیح ۴ ثانیه و یک صحیح ۸ ثانیه با T=۴. A=90، S=85 (۸*۱+۰.۵+۰)/۱۰؛ E=0.6*90+0.4*85=88. اگر ۱۰ پاسخ سریع اما نادرست، A=0، گزارش سرعت null و امتیاز ترکیبی 0 (guard no correct). اگر درست اما timing قابل اعتماد نیست، ارزیابی صحت معتبر است اما شرط سرعت برقرار نیست.
Consistency: انحراف معیار A در ۳ تا ۵ جلسه قابل مقایسه؛ 100-max(0,min(100,sd*2)) نمونه؛ کمتر از ۳ جلسه null. Improvement = A جدید - A قدیم (percentage point) یا اختلاف سرعت صحیح در مجموعه هم‌سختی با نمونه کافی؛ کم بودن داده null. Retry correction = 100*items corrected/items wrong and retried، بدون retry null؛ mastery رسمی مستقل.
وزن‌های نمونه: ضرب ۶۰/۴۰، تقسیم ۸۵/۱۵، کسر ۱۰۰/۰، نگارش ۹۰/۱۰، آزمایشگاه ۱۰۰/۰. امتیاز انگیزشی در این فرمول وارد نمی‌شود.

## ۳. تسلط مهارتی
M = 100 * sum(w_i * correct_i)/sum(w_i) بر شواهد معتبر اخیر، w = skill attribution * recency * difficultyWeight. در MVP difficultyWeight پیش‌فرض ۱ و اختلاف سطح به صورت coverage/gate؛ recency برای ۳۰ روز اخیر ۱، پیش از آن در پنجره ۹۰ روز ۰.۵، خارج از پنجره ۰؛ قابل تنظیم و نسخه‌دار. نمونه حداقل ۱۰ مشاهده معتبر در حداقل ۳ جلسه جدا و پوشش مفاهیم لازم؛ تکلیف سنگین همزمان ۳ بار مستقل محسوب نمی‌شود (حداقل جدایی قابل تنظیم). سه وضعیت پایه:
- insufficient_data: شواهد کمتر از حداقل یا نبود پوشش، حتی با ۱۰۰٪ صحت.
- needs_practice: کف شواهد برقرار ولی M<80.
- consolidating: 80<=M<90 یا شواهد کافی ولی شرط تثبیت/پوشش زمانی برقرار نیست.
- mastered: M>=90 و همه شروط تثبیت/پوشش برقرار.
- due_review: پرچم زمانی مستقل، نه برچسب تسلط. شکست در مرور می‌تواند پس از سیاست مشخص state را به consolidating برگرداند و ضعف اخیر را نشان دهد.
مقادیر و پنجره‌ها نمونه و قابل تغییرند؛ نسخه policy در نتایج ثبت شود. به جای برچسب «ضعیف» روی کودک، وضعیت هر skill نشان داده شود.

## ۴. مرحله‌بندی
Rule DSL اظهارکننده، نه کد اجرایی:
```json
{"all":[
  {"metric":"session.accuracy","op":"gte","value":90},
  {"metric":"session.successfulDistinctCount","op":"gte","value":3},
  {"metric":"skills.allMastered","op":"eq","value":true},
  {"metric":"session.speed","op":"gte","value":75},
  {"metric":"review.delayedSuccess","op":"eq","value":true}
]}
```
Metric allowlist: prerequisite.completed, session.accuracy, session.educationalScore, session.speed, session.activeTimeMs, session.successfulDistinctCount, session.consecutiveSuccesses, skills.mastery, skills.allMastered, skills.unresolvedWeakCount, skills.coverage, review.delayedSuccess, schedule.after, teacher.approved. ops eq/gte/lte; all/any recursive with depth/count cap. metric null => false (unknown)، عدم داده شرط را خودبه‌خود true نمی‌کند.
شرط stage success (برای شمارش جلسات موفق) باید از unlock rule جدا باشد؛ در غیر این صورت وابستگی دوری ایجاد می‌شود. در نمونه: success predicate = A>=90 و S>=75 با حداقل N؛ هر session یک بار؛ سه جلسه مستقل موفق، پوشش هدف، رفع ضعف و review حداقل ۲۴ ساعت پس از success qualifying (روز تقویمی یا elapsed به صراحت policy). unlock rule همه را چک کند. Failed session شمارش total success را حفظ می‌کند اما consecutive را صفر می‌کند.
Graph DAG؛ stage اول یا placement باز؛ stage بعد فقط اگر prereq و gates؛ Any branch صریح؛ الگوریتم adaptive ترتیب تمرین را تغییر می‌دهد نه bypass gates. Completion result و next unlock در تراکنش دارای lock stage یا optimistic version؛ تصمیم و inputs ثبت. Teacher override با scope/actor/reason و audit، نه دستکاری evidence. Override معلوم کند open یا complete؛ تکمیل دستی معادل تسلط آماری نیست.
مرور ضعیف تمرین را دوباره ایجاد می‌کند؛ به طور پیش‌فرض مرحله بازشده باز می‌ماند و قفل مجدد نمی‌شود. در صورت تعریف سیاست قفل مجدد، با اطلاع قبلی، نه پنهانی.

## ۵. Adaptive
1. از skill state/material coverage و آخرین خطاها سه bucket weakness, consolidating, mastered due تشکیل بده؛ insufficient_data به diagnostic مستقل (اگر تنظیم شده سهم از quota قبل از allocation).
2. برای n سوال با وزن ۶۰/۲۵/۱۵ تعداد صحیح با largest remainder؛ ۲۰ → ۱۲/۵/۳.
3. انتخاب وزن‌دار: recency wrong، overdue، concept تکرارشونده؛ جلوگیری از سوال یکسان پشت‌سرهم و سقف تکرار صورت سوال. seed server و ثبت دلیل انتخاب.
4. bucket خالی: quota متناسب بین دیگر bucket واجد شرایط تقسیم شود؛ اگر pool کوچک است، generator معتبر یا کاهش تعداد با اعلان؛ هرگز از مدرسه دیگر یا مهارت خارج assignment استفاده نشود.
5. صورت متفاوت سوال، گزینه shuffled، مفاهیم یکسان با variant متفاوت؛ نتیجه به همان skill و concept برگردد.
6. Free Play می‌تواند انتخاب تمرین را با داده غیررسمی راهنمایی کند اگر policy مشخص است؛ به آمار تسلط وارد نشود.

## ۶. مرور و تعیین سطح
Review intervals نمونه [1,3,7,14,30] روز؛ due_at بعد از mastery یا مرور موفق؛ success مستقل بدون hint و طبق حداقل coverage؛ success index++ تا سقف، failure index=max(0,index-2) و due=now+interval[index]؛ failure مهارت را برای تمرین فوری علامت بزند. عدم انجام به معنی failure نیست. زمان‌بندی UTC، نمایش محلی؛ چند رویداد یکسان باعث دو تغییر نشود.
Placement: آزمون sample stratified روی پیش‌نیازها؛ stage مناسب نخستین مرحله‌ای که پیش‌نیازهایش با شواهد معتبر و کافی محقق است؛ اگر داده ناکافی از مرحله محافظه‌کارانه شروع/تشخیص تکمیلی؛ از گذراندن مراحل وابسته بدون evidence جلوگیری شود. override معلم بدون ساختن شواهد مصنوعی.

## ۷. Analytics و Reward
چهار ربع سرعت و صحت فقط skill-scoped و هنگام وجود حداقل evidence و timing معتبر: A>=90 و S>=75 دقیق/سریع؛ A>=90 و S<75 دقیق/کندتر؛ در صورت صحت پایین، برچسب سرعت تنها اگر تعداد پاسخ صحیح کافی و سرعت مشروط به صحیح (median/T) معتبر باشد؛ سریع/کم‌دقت یا نیازمند تمرین. S مرکب نمره برای grading است، سرعت مشروط دقیق برای تشخیص. در غیر این صورت «داده ناکافی برای سرعت».
کلاس: heatmap با سلول null خاکستری، درصد دانش‌آموزان هر وضعیت و denominator، پوشش، freshness؛ گزارش مدرسه weighted per evidence/skill با توضیح، از امتیاز بازی مستقل. پاداش ledger بر اساس رویداد یکتا + قانون؛ تشویق correction، کوشش، ادامه و پیشرفت، سقف ضد farming؛ hidden assessment reward نباید پاسخ درست را لو دهد.
