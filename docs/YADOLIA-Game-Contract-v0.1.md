# قرارداد موتور بازی و داده
نسخه پیشنهادی 0.1 — قرارداد طراحی پیش از پیاده‌سازی

## ۱. هسته مشترک
Backend EngineAdapter:
- descriptor(): شناسه، نسخه، schema تنظیمات، schema جواب، capabilities، theme compatibility، printable
- validateConfig(config, scope): خطاهای schema + قواعد معنایی (دسترسی سوال، ظرفیت، محدوده، چرخه)
- buildItem(context, selection, privateSeed): ItemInstance {publicPrompt, privateAnswerSpec, conceptKey, variantKey, skillLinks, difficulty, expectedMs}; نمونه immutable و retry-safe
- validateResponse(item, payload): پاسخ canonical یا خطای 422
- grade(item, canonicalResponse): GradeResult {correct, scoreBp, outcomes[], safeFeedback}; فقط سرور
- renderWorksheet(item, locale): layout DTO در موتورهای printable
- optional nextMission(context): نیازمند اجرای orchestration در هسته، بدون دور زدن assessment.

Frontend Renderer:
- mount(publicItem, publicConfig, theme); emit پاسخ/راهنمایی/وقفه طبق قرارداد.
- dispose، keyboard navigation، reduced motion؛ از timer خارجی مشترک استفاده؛ submit با request id ثابت تا دریافت پاسخ.
- template فقط props/slots/assets؛ منطق grading و unlock در theme نیست. پاسخ و seed خصوصی به client نمی‌رسد.
- هیچ موتور اختصاصی محتوا، مدرسه یا معلم را hardcode نکند. Engine key و version immutable، نسخه جدید با adapter مستقل؛ engine config در publish و start validate شود.

## ۲. موتورهای ثبت‌شدنی
هر موتور schema ویژه و response schema دارد؛ جدول زیر حداقل فیلد و قرارداد معنایی را مشخص می‌کند. فایل schema همراه common config و پیش‌نویس تنظیمات هر ۱۶ موتور ارائه شده است؛ پاسخ‌نامه و schema اختصاصی پاسخ هر موتور با adapter و آزمون‌های آن تکمیل شود.
| key | config ویژه | شکل پاسخ / grading | چاپ |
|---|---|---|---|
| multiple_choice | selectionMode single/multi, shuffleOptions, min/max selections | optionIds؛ set equality، بدون ترتیب | بله |
| fill_blank | blanks, acceptedAnswers, normalizationPolicy | map(blankId,value)؛ canonical text/numeric، بدون fuzzy مگر سیاست | بله |
| matching | left/right items, pairing cardinality | pairs[]؛ هر اتصال outcome | بله |
| classification | groups, items, allowMultipleGroups | map(itemId,groupIds) | بله |
| sequencing | elements, tieGroups | orderedIds؛ sequence/partial order | بله |
| arithmetic | operation, ranges, difficulty, remainder, generator, answer format | rational/integer/decimal canonical؛ division quotient/remainder | بله |
| interactive_coloring | shape, segments, randomShapes, taskType | segmentIds یا rational regions؛ exact fraction/symmetry | بله (طرح) |
| memory_cards | pairs, layout, revealPolicy, maxAttempts | pair selection sequence؛ server validates turns | محدود |
| map_navigation | origin/destination, CRS, hint, acceptanceRadiusM, bounds | position lat/lng + progress evidence؛ server distance, plausible movement | محدود |
| secret_code | symbols, hiddenText, sourceEngine, encoding | child answers + decoded string؛ grading child engine | بله |
| image_labeling | imageAsset, hotspots, labels, tolerance | mappings or normalized positions؛ bounds/tolerance | بله |
| find_mistake | passage/image/steps, errorRegions | errorIds or corrected values | بله |
| true_false | question pool, shuffle | boolean | بله |
| listening | audioAsset, replayLimit, subtype, answerSpec | answer via child adapter؛ server replay counters | متن محدود |
| virtual_laboratory | scenario version, allowedActions, targetStates | ordered actions؛ server simulates deterministic state | محدود |
| adventure | mission graph, prerequisites, child configurations | child submissions؛ aggregate validated outcomes | محدود |

No-code به معنای تعریف بازی با موتور موجود است؛ ساخت مکانیزم جدید نیازمند توسعه adapter است. Theme compatibility بر اساس capability (input method، layout، age bands، reduced motion). Asset references only؛ کد JS/HTML دلخواه معلم اجرا نشود.

## ۳. JSON و نسخه‌ها
GameVersion = meta + engine/config + content + theme + rules + assessment + progression + rewards + adaptive + review. JSON Schema draft 2020-12؛ allOf/if/then برای نمونه موتورها. مقادیر درصدی در config به صورت 0..100 و تبدیل به basis points در ذخیره؛ weights sum=100 با validation معنایی. JSON Schema جایگزین policy/RBAC یا validation رابطه‌ای نیست. stage graph acyclic، condition AST whitelist، هر stage می‌تواند adapter خودش را pin کند. قوانین مجاز override با whitelist explicit؛ hash canonical config و version هر پروفایل هنگام session.
Question bank: immutable question version؛ MCQ public options شناسه تصادفی/پایدار؛ private correct ids. نسخه generator و canonical concept key مستقل از wording. مثال: multiplication/7/8 در 7×8 و 8×7 مشترک؛ ordered variant multiplication/7/8 و multiplication/8/7 متمایز. تقسیم commutative نیست. پاسخ rational با gcd و علامت normalize شود؛ decimal بدون float equality.

## ۴. رویداد و ارسال پاسخ
Envelope:
```json
{
  "schemaVersion": 1,
  "eventId": "01J00000000000000000000001",
  "sessionId": "01J00000000000000000000002",
  "itemId": "01J00000000000000000000003",
  "type": "answer.submitted",
  "clientSequence": 3,
  "clientOccurredAt": "2026-12-10T09:00:05.000Z",
  "payload": {"answer":{"optionIds":["b"]}}
}
```
Client events: item.presented (اطلاع‌رسانی)، activity.paused/resumed، hint.requested، answer.submitted، session.complete_requested. Server canonical: session.started, item.served, answer.graded, session.completed, skill.updated, stage.unlocked, reward.granted. Server derives school/student/game/version/engine/stage/skills/difficulty/assessment from session and item; ignores supplied score/correctness/student IDs. Canonical event adds occurredAt(server), receivedAt, correlationId, validated payload, policyHash, timingFlags. Append-only per retention; distinct producer for canonical events. Ordering server sequence + client advisory; duplicate ID with same hash returns prior result; same ID different content 409. Concurrent submissions locked by session/item row; submitted answers past completion rejected. Hint request authoritative from backend. Active response time from elapsed server monotonic-compatible interval, minus capped corroborated pauses; client focus timing advisory. Timing suspicious/unavailable does not mean wrong. Not an anti-cheat guarantee in browser.

## ۵. پاسخ API
```json
{
  "itemId": "01J00000000000000000000003",
  "attempt": 1,
  "accepted": true,
  "feedback": {"kind":"encouragement","messageKey":"game.keepGoing"},
  "display": {"gameScoreDelta": 1},
  "sessionStatus":"active"
}
```
نمونه Embedded؛ correctness و educational score فقط با policy نمایش. پاسخ معتبر سرور ممکن است در Explicit شامل correctness، explanation، آموزشی و زمان شود. Game Score delta از Reward مستقل، بر اساس policy و idempotent؛ اگر correctness پنهان است متن/animation/reward فوری نباید آن را ناخواسته افشا کند (فقط پاداش مشارکت یا پایان). پاسخ نامعتبر schema فرصت جدید محسوب نشود مگر قانون مستقل abuse. completion idempotent، immutable result، projection eventual.

## ۶. اعتبارسنجی
- JSON Schema در client برای فرم و server الزامی؛ قواعد بین‌فیلدی: وزن‌ها، محدوده صحیح، پاسخ معتبر و یکتا، منبع سوال غیرخالی، تعداد کافی یا قواعد fallback، stage graph سالم.
- Engine contract tests: deterministic seed; private-answer exclusion; grading edge cases; serialization round trip; retry safety; theme keyboard/reduced motion; locale; invalid configuration rejected.
- Schema تنظیمات هر ۱۶ موتور پیش‌نویس است؛ در این مرحله تنها نمونه محاسبات و دو fixture منفی اعتبارسنجی ماشینی شده‌اند. پیش از عرضه هر موتور، schema پاسخ، قواعد معنایی و fixture مثبت/منفی اختصاصی آن باید در CI تکمیل شوند.
