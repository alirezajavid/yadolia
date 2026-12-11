# مدل داده و ERD یادولیا
نسخه پیشنهادی 0.1؛ طرح منطقی، نه migration اجراشده.

## قرارداد عمومی
id = BIGINT UNSIGNED AUTO_INCREMENT برای جداول دامنه؛ زمان UTC با دقت میلی‌ثانیه؛ درصدها decimal یا integer basis points؛ زمان فعال ms؛ nullable فقط در موارد معنی‌دار. جدول‌های tenant با school_id NOT NULL و UNIQUE(school_id,id)، و FK ترکیبی برای هر رابطه tenant داخلی؛ PK(id). FK به catalog جهانی مجاز است. catalog محلی با owner_school_id و visibility در جدول جدا یا scope صریح (global vs school)؛ هیچ NULL tenant در جدول عملیاتی. نسخه‌های immutable پس از publish؛ حذف رکورد تاریخی با سیاست retention، بدون cascade ناخواسته. فیلدهای created_at/updated_at، در نسخه‌های immutable published_at، و status در صورت نیاز. داده واقعی دانش‌آموز تنها در tenant. شاخص‌ها روی tenant و queryهای گزارش از آغاز.

## ۱. هویت و مدارس
| جدول | فیلدهای کلیدی |
|---|---|
| users | id, username? unique normalized, password_hash?, status, locale; username/password اجباری برای نقش‌های غیر Student؛ برای Student در حالت link_only nullable، برای password_only لازم و در both برای استفاده از روش رمز لازم |
| auth_sessions | id, user_id, school_id?, role_key, auth_method enum(password,student_link), session_hash, student_access_grant_id?, issued_at, expires_at, revoked_at?; tenant لازم غیر global admin |
| student_access_grants | school_id, student_id, token_hash unique, issued_by_membership_id, issued_at, expires_at, revoked_at?, last_redeemed_at?; FK tenant scoped |
| schools | id, name, slug unique, timezone, status, student_auth_mode enum(link_only,password_only,both) default link_only |
| memberships | school_id, user_id, status; unique(school_id,user_id) |
| membership_roles | school_id, membership_id, role_key; unique(membership_id,role_key) |
| global_roles | user_id, role_key |
| academic_years | school_id, title, starts_on, ends_on |
| terms | school_id, academic_year_id, starts_on, ends_on |
| classrooms | school_id, academic_year_id, grade_id, track_id?, name, state (draft/active/archived) |
| student_profiles | school_id, membership_id, display_name, alias?, accommodations_json |
| enrollments | school_id, student_id, classroom_id, joined_at, left_at? |
| classroom_subjects | school_id, classroom_id, subject_id, curriculum_version_id; unique(school_id,classroom_id,subject_id) |
| teacher_assignments | school_id, teacher_membership_id, classroom_subject_id, starts_at, ends_at?; FK(school_id,classroom_subject_id), FK(school_id,teacher_membership_id); unique(school_id,teacher_membership_id,classroom_subject_id,starts_at) |
| student_groups / group_members | school_id, classroom_id, title / group_id, student_id |
| parent_links | school_id, parent_membership_id, student_id, consent_state, verified_by_membership_id?, verified_at?, starts_at, revoked_at?; unique active relationship, tenant FK |
| audit_logs | school_id? (global audit separate logically), actor_id, action, entity_id, reason, redacted_diff, created_at |

```mermaid
erDiagram
 SCHOOL ||--o{ MEMBERSHIP : contains
 USER ||--o{ MEMBERSHIP : joins
 MEMBERSHIP ||--o{ MEMBERSHIP_ROLE : has
 SCHOOL ||--o{ ACADEMIC_YEAR : owns
 ACADEMIC_YEAR ||--o{ CLASSROOM : includes
 MEMBERSHIP ||--o| STUDENT_PROFILE : represents
 STUDENT_PROFILE ||--o{ ENROLLMENT : enrolls
 CLASSROOM ||--o{ ENROLLMENT : contains
 CLASSROOM ||--o{ CLASSROOM_SUBJECT : offers
 SUBJECT ||--o{ CLASSROOM_SUBJECT : course
 CLASSROOM_SUBJECT ||--o{ TEACHER_ASSIGNMENT : receives
 MEMBERSHIP ||--o{ TEACHER_ASSIGNMENT : teaches
```

### قیود هویت
Username برای چهار نقش غیر Student و دانش‌آموزان دارای ورود با رمز الزامی و canonical unique؛ هویت دانش‌آموز در هر مدرسه با روش مجاز همان tenant (credentials یا school/student access grant) تایید شود. تغییر student_auth_mode تراکنشی و audit شود؛ sessionهای روش غیرفعال revoke شوند و در زمان هر request کنترل policy ادامه داشته باشد. فعال‌کردن password_only بدون آماده بودن credentials دانش‌آموزان فعال رد شود؛ link grants غیرفعال‌شده با تغییر مجدد policy خودکار احیا نشوند و در صورت نیاز دوباره صادر شوند. hash توکن و session فقط در سرور؛ link revoke موجب revoke sessionهای مرتبط شود. role و tenant session در هر درخواست به membership معتبر و policy متصل باشد. روابط والد/فرزند چندبه‌چند با وضعیت تایید و تاریخ اعتبار؛ parent session به رابطه‌ای که لغو شده دسترسی ندارد. جزئیات [قرارداد هویت](security/YADOLIA-Identity-and-Role-Apps-v0.1.md).

### قیود تخصیص تدریس
کلاس به سال تحصیلی و پایه/رشته وابسته است. classroom_subjects دروس معتبر همان برنامه درسی را برای کلاس ثبت می‌کند. teacher_assignments رابطه چندبه‌چند عضویت معلم با درسِ ارائه‌شده در کلاس است؛ هیچ teacher_id منفردی در classroom وجود ندارد. یک معلم در چند کلاس/درس و یک کلاس با چند معلم مجاز است. تعداد ۱ تا ۳ معلم دبستان نمونه معمول است و حداکثر ثابت نیست. تخصیص تکراری با بازه هم‌پوشان برای همان معلم و همان درسِ کلاس در تراکنش با قفل ردیف classroom_subject رد شود؛ معلم مشترک متفاوت مجاز است. فقط عضویت فعال دارای نقش teacher در همان مدرسه و تاریخ معتبر در سال کلاس مجاز است. پایان تخصیص با ends_at، بدون حذف تاریخی؛ سیاست دسترسی جاری از تخصیص فعال و معتبر حاصل می‌شود.

### مدل فروش سرویس و اشتراک
| جدول | فیلدهای کلیدی |
|---|---|
| subscription_plans (global) | id, key unique, title, kind (trial/paid), status |
| subscription_plan_versions (global) | id, plan_id, version, max_active_classrooms?, max_active_students_per_classroom?, feature_entitlements_json, trial_duration_days?, price_minor?, currency?, billing_interval?, published_at; unique(plan_id,version) |
| school_subscriptions | school_id, plan_version_id, state, starts_at, ends_at?, ended_at?, activated_by_user_id, source, reason; تاریخچه، حداکثر یک اشتراک موثر در هر لحظه با lock |
| subscription_entitlement_overrides | school_id, school_subscription_id, entitlement_key, value_json, starts_at, ends_at?, issuer_user_id, reason; scope و عدم هم‌پوشانی کنترل شود |
| school_entitlement_locks | school_id PK; یک ردیف برای هر مدرسه، هماهنگ‌سازی عملیات quota و تغییر پلن |
| subscription_purchase_requests | school_id, requested_plan_version_id?, requester_membership_id, status, requested_at, resolved_at?, resolved_by_user_id? |
| subscription_billing_records | school_id, school_subscription_id, source, external_reference?, amount_minor?, currency?, status, recorded_at, actor_user_id; unique per source/reference when present |
| subscription_transitions | school_id, previous_subscription_id?, next_subscription_id?, actor_user_id, action, reason, occurred_at; audit |

```mermaid
erDiagram
 SUBSCRIPTION_PLAN ||--o{ PLAN_VERSION : versions
 PLAN_VERSION ||--o{ SCHOOL_SUBSCRIPTION : selected
 SCHOOL ||--o{ SCHOOL_SUBSCRIPTION : owns
 SCHOOL_SUBSCRIPTION ||--o{ ENTITLEMENT_OVERRIDE : grants
 SCHOOL_SUBSCRIPTION ||--o{ BILLING_RECORD : references
 SCHOOL ||--o{ PURCHASE_REQUEST : requests
```
- TrialVersion seed: max_active_classrooms=5, max_active_students_per_classroom=10؛ null ظرفیت تنها با تنظیم صریح unlimited در پلن معتبر، و null مدت به معنی عدم تعیین پایان است نه پرداخت نامحدود.
- مقادیر quota مثبت integer یا null؛ قیمت minor units با currency و interval منطبق، در MVP ثبت خرید دستی. state و بازه زمانی اشتراک و نسخه پلن به طور اتمیک مدیریت شوند. هیچ ربطی به تعداد تخصیص معلم/درس ندارد.
- کلاس active و enrollment با joined_at <= now و left_at خالی یا آینده در کلاس active شمارش شوند؛ دانش‌آموز به صورت distinct (student_id) در هر کلاس. active profile و عدم هم‌پوشانی ثبت‌نام در همان کلاس اعتبارسنجی شود. کلاس آرشیوی امکان enrollment/بازی جدید نداشته باشد.
- Index classrooms(school_id,state) و enrollments(school_id,classroom_id,student_id,joined_at,left_at)، subscriptions(school_id,starts_at,ends_at,state). بررسی ظرفیت در تراکنش و قفل ردیف entitlement مدرسه و کلاس‌های متاثر؛ ایجاد/فعال‌سازی، reactivation، import، انتقال و ارتقا همگی از همان مسیر عبور کنند.
- اشتراک به داده‌های آموزشی FK حذف cascading ندارد؛ انقضا یا تغییر پلن هیچ نتیجه گذشته را پاک نمی‌کند. مدل تفصیلی [اشتراک](business/YADOLIA-Subscriptions-v0.1.md).

### برند، درخواست عمومی مدرسه و انتشار نسخه
| جدول | فیلدهای کلیدی |
|---|---|
| school_branding_versions | school_id, version, display_name, logo_asset_id?, design_tokens_json, state, updated_by_user_id, published_at; unique(school_id,version) |
| school_access_requests (global pre-tenant) | id, opaque_reference unique, school_name, city?, contact_name, contact_role?, contact_phone?, contact_email?, message?, consent_at, consent_version, state, created_at, updated_at, converted_school_id?, reviewed_by_user_id?, reviewed_at? |
| school_request_transitions (global) | request_id, previous_state, next_state, actor_user_id, reason?, created_at |
| school_manager_invitations | school_id, request_id?, membership_id?, token_hash unique, expires_at, redeemed_at?, revoked_at?, created_by_user_id |
| product_releases (global) | id, product_version, build_id unique, backend_version, backend_sha, api_version, released_at, status |
| release_app_builds (global) | release_id, app_role (admin/manager/teacher/student/parent/public), app_version, app_build_id, frontend_sha, artifact_ref; unique(release_id,app_role) |
| release_notes (global) | release_id, audience, type, title_fa, description_fa, source_commit_refs_json, display_order |
| release_channels (global) | environment, app_role, current_release_id, minimum_supported_version, update_policy, updated_at; unique(environment,app_role) |
| release_deployments (global) | release_id, environment, state, smoke_passed_at?, activated_at?, actor, created_at |

Branding tenant-scoped، tokens whitelist و asset tenant-valid؛ فونت اصلی در design-system سراسری (نه per-school)، یک نسخه فعال تحت lock. Branding fallback عمومی. Lead قبل tenant، دسترسی فقط ادمین کل، حداقل یک contact و consent؛ conversion فقط از state approved و ایندکس/قفل request، یک school و Trial؛ token دعوت hash و محدود به مدرسه. نسخه‌ها و release notes immutable بعد از publish؛ channel pointer فقط با تایید smoke و audit؛ metadata PWA install preference در دستگاه/نقش بدون PII، ثبت نسخه مشاهده‌شده در کلاینت، telemetry اختیاری حداقلی.

## ۲. ساختار آموزشی و سوال
| جدول | فیلدهای کلیدی |
|---|---|
| education_systems | id, code, name, locale |
| curriculum_versions | system_id, version, effective_year, status |
| grades | system_id, code, level (1–12) |
| tracks | system_id, code, name |
| subjects | system_id, code, name |
| curriculum_nodes | version_id, parent_id?, kind (grade/track/subject/chapter/topic/skill/subskill), reference_id?, title, position |
| skills | system_id, stable_code unique per system, status |
| skill_versions | skill_id, version, title, definition, expected_time_ms?, level |
| curriculum_node_skills | node_id, skill_version_id |
| book_versions | curriculum_version_id, subject_id, grade_id, track_id?, edition, metadata |
| concepts | system_id, canonical_key unique per system, description |
| questions | id, scope, owner_school_id?, owner_user_id?, kind, status |
| question_versions | question_id, version, prompt_json, answer_spec_json (private), explanation_json, difficulty, expected_ms?, concept_id?, published_at |
| question_version_skills | question_version_id, skill_version_id, weight_bp |
| media_assets | id, scope, owner_school_id?, storage_key, mime, alt_text, status |

Curriculum node نوع و parent معتبر و بدون چرخه؛ یک skill در چند نسخه کتاب قابل استفاده؛ question version و skill link در زمان جلسه snapshot. وزن‌ها ۱۰۰۰۰ برای یک evidence مشترک؛ اگر چند outcome مستقل باشد هر outcome skill mapping جدا دارد.

```mermaid
erDiagram
 EDUCATION_SYSTEM ||--o{ CURRICULUM_VERSION : versions
 CURRICULUM_VERSION ||--o{ CURRICULUM_NODE : contains
 CURRICULUM_NODE o|--o{ CURRICULUM_NODE : nests
 CURRICULUM_NODE ||--o{ NODE_SKILL : maps
 SKILL ||--o{ SKILL_VERSION : versions
 SKILL_VERSION ||--o{ NODE_SKILL : mapped
 QUESTION ||--o{ QUESTION_VERSION : versions
 QUESTION_VERSION ||--o{ QUESTION_SKILL : measures
 SKILL_VERSION ||--o{ QUESTION_SKILL : linked
 CONCEPT o|--o{ QUESTION_VERSION : groups
```

## ۳. تعریف بازی و تخصیص
| جدول | فیلدهای کلیدی |
|---|---|
| engine_versions | id, engine_key, version, config_schema_json, response_schema_json, capabilities_json, status |
| theme_versions | id, theme_key, version, compatibility_json, assets_json, status |
| games | id, scope, owner_school_id?, owner_teacher_id?, title, status |
| game_versions | game_id, version, title, description, locale, definition_json, schema_version, content_hash, state |
| game_version_skills | game_version_id, skill_version_id |
| game_version_items | game_version_id, question_version_id, sequence?, weight |
| game_stages | game_version_id, stable_stage_key, title, engine_version_id, config_json, condition_json |
| stage_edges | game_version_id, from_stage_id, to_stage_id, branch_rule_json? |
| publication_reviews | game_version_id, reviewer_id, decision, reason, decided_at |
| assignments | school_id, game_version_id, actor_membership_id, starts_at, due_at, attempts_limit?, mandatory, status |
| assignment_targets | school_id, assignment_id, target_kind, classroom_id?, group_id?, student_id?, grade_id? (CHECK exactly appropriate); teacher scope required |
| assignment_revisions | school_id, assignment_id, revision, effective_config_json, hash, created_at |
| assignment_recipients | school_id, assignment_id, student_id, source_target_id, unique(assignment_id,student_id) |

چند مدرسه = چند assignment؛ هدف کل مدرسه با target_kind=school و بدون FK دیگر؛ معلم فقط در دامنه کلاس/درس خود و مدیر مدرسه در دامنه مدرسه. Assignment revisions مجاز در فیلدهای whitelist؛ start جلسات نسخه موثر را pin می‌کند. recipient پس از تغییر عضویت در آغاز جلسه دوباره کنترل شود.

## ۴. اجرای بازی، ارزیابی، مرحله و گزارش
| جدول | فیلدهای کلیدی (همه tenant scoped) |
|---|---|
| game_sessions | school_id, student_id, assignment_revision_id, game_version_id, game_stage_id?, engine_version_id, assessment_mode, purpose, effective_snapshot_hash, status, started_at, completed_at?, seed_private |
| item_instances | school_id, session_id, ordinal, question_version_id?, generator_key?, generator_version?, concept_key, variant_key, prompt_snapshot_json, answer_snapshot_private_json, difficulty, expected_ms, served_at, status; unique(session_id,ordinal) |
| item_instance_skills | school_id, item_instance_id, skill_version_id, weight_bp |
| performance_events | school_id, session_id, event_id, seq?, kind, item_id?, client_at?, received_at, payload_json, validation_flags; unique(school_id,event_id) |
| answer_attempts | school_id, item_instance_id, attempt_no, event_id, answer_json, correct, active_ms?, time_valid, hint_count, retry, eligible, earned_educational_bp, feedback_json; unique(item_instance_id,attempt_no), unique(event_id) |
| session_results | school_id, session_id unique, scored_count, offered_count, accuracy_bp?, speed_bp?, educational_bp?, completion_bp, policy_hash, finalized_at |
| skill_evidence | school_id, student_id, item_instance_id, attempt_id, skill_version_id, correct, timing_valid, active_ms?, difficulty, weight_bp, purpose, observed_at; unique(item_instance_id,skill_version_id) در MVP (اولین تلاش معتبر) |
| skill_states | school_id, student_id, skill_version_id, policy_version, evidence_count, distinct_sessions, mastery_bp?, accuracy_bp?, speed_bp?, state, updated_at; unique(student_id,skill_version_id,policy_version) |
| student_stage_states | school_id, student_id, assignment_id, stage_id, state, unlocked_at?, completed_at?, version; unique(student_id,assignment_id,stage_id) |
| stage_decisions | school_id, student_stage_state_id, session_id?, rule_hash, inputs_json, decision, actor_id?, reason?, decided_at |
| review_states | school_id, student_id, skill_version_id, interval_index, due_at, last_result, unique(student_id,skill_version_id) |
| placement_decisions | school_id, student_id, assignment_id, session_id?, chosen_stage_id, evidence_snapshot, actor_id?, reason |
| reward_ledger | school_id, student_id, event_id, rule_key, reward_type, amount, unique(event_id,rule_key,reward_type) |
| worksheets | school_id, student_id?, game_version_id?, snapshot_json, status, private_path, requested_by |
| worksheet_tokens | school_id, worksheet_id, token_hash unique, expires_at, revoked_at?, redeemed_at?, audience |
| outbox | school_id, event_id unique, kind, payload_json, created_at, processed_at?, retry_count |
| idempotency_keys | school_id, actor_id, action, key, payload_hash, result_json; unique(school_id,actor_id,action,key) |

```mermaid
erDiagram
 GAME ||--o{ GAME_VERSION : snapshots
 GAME_VERSION ||--o{ GAME_STAGE : stages
 GAME_VERSION ||--o{ ASSIGNMENT : allocated
 ASSIGNMENT ||--o{ ASSIGNMENT_REVISION : pins
 ASSIGNMENT_REVISION ||--o{ GAME_SESSION : starts
 STUDENT_PROFILE ||--o{ GAME_SESSION : plays
 GAME_SESSION ||--o{ ITEM_INSTANCE : offers
 ITEM_INSTANCE ||--o{ ANSWER_ATTEMPT : receives
 ITEM_INSTANCE ||--o{ ITEM_SKILL : links
 ANSWER_ATTEMPT ||--o{ SKILL_EVIDENCE : yields
 GAME_SESSION ||--o| SESSION_RESULT : summarizes
 STUDENT_PROFILE ||--o{ SKILL_STATE : learns
 STUDENT_PROFILE ||--o{ STAGE_STATE : progresses
 GAME_STAGE ||--o{ STAGE_STATE : tracks
 STAGE_STATE ||--o{ STAGE_DECISION : audits
```

## ۵. قیود و گزارش
- Session ownership، assignment revision و stage در تراکنش start؛ مرحله نسخه مرتبط و وضعیت unlocked بررسی شود. یک item فعال برای جلسه (قفل ردیف session).
- جواب مجدد network همان event_id → همان پاسخ؛ event_id با payload دیگر خطا؛ اولین تلاش معتبر تنها evidence رسمی پیش‌فرض؛ تلاش‌های اصلاح جدا ثبت.
- status: session active/completed/expired/abandoned؛ stage locked/unlocked/in_progress/completed؛ وضعیت مرور مستقل از stage.
- Index: attempt(school_id,item_instance_id,attempt_no)؛ evidence(school_id,student_id,skill_version_id,observed_at)؛ due(school_id,due_at)؛ session(school_id,student_id,started_at)؛ enrollment(school_id,classroom_id,left_at)؛ outbox(processed_at,created_at). read models کلاس با school_id/classroom_id/skill_version_id/period.
- محاسبات تجمیعی وزن‌دار با شمارش evidence معتبر، پوشش و زمان آخرین نمونه؛ میانگین ساده نمرات بازی ممنوع. تغییر تعریف مهارت به معنی نسخه جدید و سیاست انتقال صریح.
- Retention: داده‌های فردی، فایل PDF و audit هرکدام سیاست مصوب؛ هنگام حذف، وابستگی‌ها و backup expiration و اثر گزارش تجمیعی تعیین شود.
