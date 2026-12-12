<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';

type Title = { id: string; title: string };
type Version = Title & { version: number; published_at: string | null };
type Node = Title & { kind: string; parent_id: string | null; skill_version_id: string | null };
type ClassRow = { id: string; name: string; state: string };
type Game = Version & { version_id: string; scope: string; subject_id: string; can_edit: number | boolean };
type Question = { id: string; title: string; version: number; scope: string; published_at: string | null; expected_time_ms: number | null };
type Stage = {
  source: 'generator' | 'bank'; title: string; question_version_ids: string[]; question_count: number;
  min_accuracy: number; min_educational_score: number | null; successes_required: number;
  min_gap_seconds: number; require_all_mastered: boolean; teacher_approval: boolean;
  generator: { operation: string; a_min: number; a_max: number; b_min: number; b_max: number; remainder: string; allow_negative: boolean; difficulty: number; expected_time_ms: number | null; skill_version_id: string };
};
type WizardStep = 'basics' | 'design' | 'stages' | 'review';

const props = defineProps<{ global?: boolean }>();
const session = useSessionStore();
const route = useRoute();
const form = computed(() => route.path.endsWith('/new') || route.path.endsWith('/edit'));
const pagination = { rowsPerPage: 15 };
const wizardStep = ref<WizardStep>('basics');
const previewMode = ref('player');

const columns = [
  { name: 'title', label: 'عنوان بازی', field: 'title', align: 'left' as const },
  { name: 'version', label: 'نسخه', field: 'version', align: 'right' as const },
  { name: 'published_at', label: 'زمان انتشار', field: 'published_at', align: 'right' as const },
  { name: 'actions', label: 'عملیات', field: 'id', align: 'left' as const },
];

const grades = ref<Title[]>([]), classes = ref<ClassRow[]>([]), subjects = ref<Title[]>([]);
const systems = ref<Title[]>([]), versions = ref<Version[]>([]), nodes = ref<Node[]>([]), games = ref<Game[]>([]), bank = ref<Question[]>([]);
const classroom = ref(''), subject = ref(''), system = ref(''), curriculum = ref('');
const title = ref(''), description = ref(''), scope = ref(props.global ? 'global' : 'private');
const theme = ref('forest'), mode = ref('explicit'), speed = ref(0), adaptive = ref(true), reward = ref(true);
const error = ref(''), message = ref(''), reviseGame = ref(''), created = ref<{ id: string; version_id: string } | null>(null);
const stages = ref<Stage[]>([]);

const presets = [
  { id: 'multiplication', icon: 'calculate', title: 'تمرین ضرب پایه', description: 'یک بازی کوتاه و استاندارد برای تمرین ضرب با سؤال‌های تولیدشده.', source: 'generator' as const },
  { id: 'review', icon: 'menu_book', title: 'مرور از بانک سؤال', description: 'چند سؤال منتشرشده را در یک مرحله مرور و ارزیابی کنید.', source: 'bank' as const },
  { id: 'journey', icon: 'route', title: 'مسیر یادگیری دو مرحله‌ای', description: 'مرحله اول تمرین و مرحله دوم مرور تثبیتی؛ مناسب یک فعالیت کامل کلاسی.', source: 'generator' as const },
];

function makeStage(index: number, source: 'generator' | 'bank' = 'generator'): Stage {
  return {
    source, title: `مرحله ${index}`, question_version_ids: [], question_count: source === 'bank' ? 5 : 10,
    min_accuracy: 90, min_educational_score: null, successes_required: 3, min_gap_seconds: 0,
    require_all_mastered: false, teacher_approval: false,
    generator: { operation: 'multiply', a_min: 2, a_max: 9, b_min: 2, b_max: 9, remainder: 'any', allow_negative: false, difficulty: 2, expected_time_ms: 10000, skill_version_id: '' },
  };
}
const newStage = () => makeStage(stages.value.length + 1);
const bankOptions = computed(() => bank.value.filter((q) => q.published_at && (scope.value === 'private' || q.scope !== 'private') && (Number(speed.value) === 0 || q.expected_time_ms)).map((q) => ({ id: q.id, title: `${q.title} — نسخه ${q.version}` })));
const skills = computed(() => nodes.value.filter((n) => n.skill_version_id).map((n) => ({ id: n.skill_version_id!, title: path(n) })));
const selectedClassLabel = computed(() => (props.global ? grades.value.find((g) => g.id === classroom.value)?.title : classes.value.find((c) => c.id === classroom.value)?.name) || 'انتخاب نشده');
const selectedSubjectLabel = computed(() => subjects.value.find((s) => s.id === subject.value)?.title || 'انتخاب نشده');
const selectedThemeLabel = computed(() => ({ simple: 'ساده', space: 'فضایی', forest: 'جنگل' }[theme.value] || theme.value));
const selectedModeLabel = computed(() => ({ explicit: 'آزمون آشکار', embedded: 'ارزیابی در جریان بازی', free_play: 'تمرین آزاد' }[mode.value] || mode.value));
const sourceLabel = (source: Stage['source']) => source === 'generator' ? 'مولد ریاضی' : 'بانک سؤال منتشرشده';
const previewAnswers = computed(() => stages.value[0]?.generator.operation === 'multiply' ? ['۱۲', '۱۸', '۲۴', '۳۰'] : ['گزینه نمونه ۱', 'گزینه نمونه ۲', 'گزینه نمونه ۳']);
const stageProgress = (stage: Stage) => Math.min(1, Math.max(0.1, Number(stage.question_count || 0) / 20));

function path(node: Node): string { const parent = nodes.value.find((item) => item.id === node.parent_id); return parent ? `${path(parent)} / ${node.title}` : node.title; }
function sampleQuestions(stage: Stage): string[] {
  if (stage.source === 'bank') return bankOptions.value.slice(0, 4).map((q) => q.title);
  const a = Number(stage.generator.a_min) || 2, b = Number(stage.generator.b_min) || 2;
  const symbol = ({ add: '+', subtract: '−', multiply: '×', divide: '÷' }[stage.generator.operation] || '×');
  return Array.from({ length: 4 }, (_, index) => {
    const left = stage.generator.operation === 'divide' ? Math.max(2, b) * (index + 2) : a + index;
    const right = stage.generator.operation === 'subtract' ? Math.min(left, b + index) : b + index;
    return `${left} ${symbol} ${right} = ؟`;
  });
}
function resetNewGame() { classroom.value = ''; subject.value = ''; system.value = ''; curriculum.value = ''; scope.value = props.global ? 'global' : 'private'; reviseGame.value = ''; created.value = null; applyPreset('multiplication'); }
function applyPreset(id: string) {
  const preset = presets.find((item) => item.id === id) || presets[0]!;
  title.value = preset.title; description.value = preset.description; theme.value = id === 'review' ? 'simple' : 'forest'; mode.value = id === 'journey' ? 'embedded' : 'explicit'; speed.value = 0; adaptive.value = true; reward.value = true;
  if (id === 'review') stages.value = [makeStage(1, 'bank')];
  else if (id === 'journey') stages.value = [{ ...makeStage(1), title: 'تمرین گرم‌کردن' }, { ...makeStage(2, 'bank'), title: 'مرور تثبیتی' }];
  else stages.value = [makeStage(1)];
  wizardStep.value = 'basics';
}
async function fill() {
  const game = games.value.find((item) => item.version_id === route.params.id && item.id === route.params.gameId);
  if (!game) { resetNewGame(); return; }
  reviseGame.value = ''; created.value = null; title.value = game.title; description.value = ''; subject.value = ''; classroom.value = ''; system.value = ''; curriculum.value = ''; stages.value = [makeStage(1)]; useAsRevision(game);
  const data = await api<{ description: string | null; subject_id: string; definition: { theme: string; assessment: { mode: string; speed_weight: number; adaptive?: { enabled: boolean } }; reward?: { enabled: boolean }; stages: (Omit<Stage, 'source' | 'generator'> & { generator: Stage['generator'] | null })[] } }>(`game-versions/${game.version_id}`);
  description.value = data.description || ''; theme.value = data.definition.theme; mode.value = data.definition.assessment.mode; speed.value = data.definition.assessment.speed_weight; adaptive.value = data.definition.assessment.adaptive?.enabled ?? true; reward.value = data.definition.reward?.enabled ?? true;
  for (const grade of grades.value) { const rows = await api<Title[]>(`grades/${grade.id}/subjects`); if (rows.some((row) => row.id === data.subject_id)) { classroom.value = grade.id; subjects.value = rows; subject.value = data.subject_id; break; } }
  stages.value = data.definition.stages.map((stage, index) => ({ ...makeStage(index + 1, stage.generator ? 'generator' : 'bank'), ...stage, source: stage.generator ? 'generator' : 'bank', generator: stage.generator ? { ...makeStage(index + 1).generator, ...stage.generator } : makeStage(index + 1).generator })); wizardStep.value = 'review';
}
async function run(action: () => Promise<void>) { if (session.busy) return; session.busy = true; error.value = ''; message.value = ''; try { await action(); } catch (e) { error.value = e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.'; } finally { session.busy = false; } }
async function loadGames() { games.value = await collectPages<Game>(api, 'games'); }
async function load() { systems.value = await collectPages<Title>(api, 'education-systems'); if (props.global) grades.value = await api('grades'); else classes.value = (await collectPages<ClassRow>(api, 'classrooms')).filter((item) => item.state === 'active'); await loadGames(); bank.value = await collectPages<Question>(api, 'question-versions'); await fill(); }
let initialized = false;
watch(() => session.busy, (busy) => { if (!busy && !session.busy && !initialized) { initialized = true; void run(load); } }, { immediate: true });
watch(() => route.fullPath, () => { void run(fill); });
function chooseClass(id: string) { classroom.value = id; subject.value = ''; subjects.value = []; if (id) void run(async () => { subjects.value = await api(props.global ? `grades/${id}/subjects` : `classrooms/${id}/subjects`); }); }
function chooseSystem(id: string) { system.value = id; curriculum.value = ''; versions.value = []; nodes.value = []; stages.value.forEach((stage) => { stage.generator.skill_version_id = ''; }); if (id) void run(async () => { versions.value = (await collectPages<Version>(api, `education-systems/${id}/versions`)).filter((item) => item.published_at); }); }
function chooseCurriculum(id: string) { curriculum.value = id; nodes.value = []; stages.value.forEach((stage) => { stage.generator.skill_version_id = ''; }); if (id) void run(async () => { nodes.value = await collectPages<Node>(api, `curriculum-versions/${id}/nodes`); }); }
function save() {
  if (!title.value.trim() || !subject.value || !stages.value.length || stages.value.some((stage) => stage.source === 'generator' ? !stage.generator.skill_version_id : stage.question_version_ids.length < Number(stage.question_count)) || (mode.value === 'free_play' && stages.value.length !== 1)) { error.value = 'عنوان، درس، مهارت همه مراحل و تعداد سؤال‌ها را بررسی کنید.'; wizardStep.value = 'review'; return; }
  void run(async () => {
    const definition = { title: title.value, description: description.value, subject_id: subject.value, theme: theme.value, assessment: { mode: mode.value, accuracy_weight: 100 - Number(speed.value), speed_weight: Number(speed.value), purpose: 'practice', adaptive: { enabled: adaptive.value, weak: 60, consolidating: 25, review: 15 }, review_intervals: [1, 3, 7, 14, 30] }, reward: { enabled: reward.value, stars: 1, coins: 5 }, stages: stages.value.map(({ source, ...stage }) => ({ ...stage, question_version_ids: source === 'bank' ? stage.question_version_ids : [], question_count: Number(stage.question_count), min_accuracy: Number(stage.min_accuracy), successes_required: Number(stage.successes_required), min_gap_seconds: Number(stage.min_gap_seconds), generator: source === 'bank' ? null : { ...stage.generator, a_min: Number(stage.generator.a_min), a_max: Number(stage.generator.a_max), b_min: Number(stage.generator.b_min), b_max: Number(stage.generator.b_max), difficulty: Number(stage.generator.difficulty), expected_time_ms: stage.generator.expected_time_ms == null || String(stage.generator.expected_time_ms) === '' ? null : Number(stage.generator.expected_time_ms) } })) };
    if (reviseGame.value) { const result = await api<{ id: string }>(`games/${reviseGame.value}/versions`, 'POST', definition); created.value = { id: reviseGame.value, version_id: result.id }; } else created.value = await api('games', 'POST', { ...definition, scope: scope.value });
    message.value = 'پیش‌نویس بازی ذخیره شد؛ پس از بررسی آن را منتشر کنید.'; await loadGames();
  });
}
function publish() { if (!created.value || !window.confirm('این نسخه بدون امکان تغییر منتشر شود؟')) return; void run(async () => { const game = created.value!; await api(`games/${game.id}/versions/${game.version_id}/publish`, 'POST'); created.value = null; reviseGame.value = ''; message.value = 'نسخه بازی منتشر شد.'; await loadGames(); }); }
function useAsRevision(game: Game) { reviseGame.value = game.id; scope.value = game.scope; created.value = null; title.value = game.title; message.value = 'تنظیمات جدید را وارد کنید؛ نسخه قبلی تغییر نمی‌کند.'; }
function remove(game: Game) { if (window.confirm('پیش‌نویس حذف شود؟')) void run(async () => { await api(`games/${game.id}/versions/${game.version_id}`, 'DELETE'); await loadGames(); }); }
function publishDraft(game: Game) { if (!window.confirm(`نسخه ${game.version} منتشر شود؟`)) return; void run(async () => { await api(`games/${game.id}/versions/${game.version_id}/publish`, 'POST'); await loadGames(); message.value = 'بازی منتشر شد.'; }); }
</script>

<template>
  <q-card flat bordered class="q-pa-md q-mt-md game-builder">
    <div class="table-heading"><div><h2 class="text-h6 q-ma-none">بازی‌ساز آموزشی</h2><p class="builder-subtitle q-mb-none">ساخت یک تجربه یادگیری مرحله‌به‌مرحله، قابل فهم و قابل ارزیابی</p></div><div class="table-actions"><q-btn v-if="!form" color="primary" icon="add" label="ساخت بازی با راهنما" to="/games/new" /><q-btn flat round dense icon="refresh" aria-label="تازه‌سازی فهرست بازی‌ها" :disable="session.busy" @click="run(load)"><q-tooltip>تازه‌سازی</q-tooltip></q-btn><q-btn v-if="form" flat icon="arrow_back" label="بازگشت" to="/games" /></div></div>
    <q-banner v-if="!form" class="bg-blue-1 q-mb-md"><template #avatar><q-icon name="lightbulb" color="primary" /></template>برای شروع سریع، وارد ساخت بازی شوید؛ یک قالب استاندارد ضرب و پیش‌نمایش سؤال‌ها به‌صورت خودکار آماده می‌شود و قبل از ذخیره قابل تغییر است.</q-banner>
    <q-banner v-if="error" class="bg-orange-1 q-mb-md" role="alert">{{ error }}</q-banner><q-banner v-if="message" class="bg-green-1 q-mb-md" role="status">{{ message }}</q-banner>
    <template v-if="form">
      <div class="builder-layout">
        <q-form class="builder-form" @submit="save">
          <q-card flat bordered class="quick-start q-mb-md"><div class="quick-start-heading"><div><h3 class="text-subtitle1 q-ma-none">شروع سریع با قالب آماده</h3><p class="text-caption text-grey-7 q-mb-none">قالب فقط فرم را آماده می‌کند؛ ذخیره نهایی همیشه با تأیید شما انجام می‌شود.</p></div><q-icon name="auto_awesome" color="primary" size="28px" /></div><div class="preset-grid"><q-card v-for="preset in presets" :key="preset.id" flat bordered class="preset-card" :class="{ 'preset-card--active': title === preset.title }" clickable @click="applyPreset(preset.id)"><q-icon :name="preset.icon" color="primary" size="28px" /><strong>{{ preset.title }}</strong><span>{{ preset.description }}</span><q-btn flat dense color="primary" label="انتخاب قالب" @click.stop="applyPreset(preset.id)" /></q-card></div></q-card>
          <q-stepper v-model="wizardStep" flat bordered animated header-nav class="game-stepper">
            <q-step name="basics" title="پایه بازی" caption="برای چه کسی و چه درسی؟" icon="school" :done="wizardStep !== 'basics'">
              <div class="step-intro"><q-icon name="info" color="primary" /><span>ابتدا هدف آموزشی بازی را مشخص کنید. این اطلاعات در کارت بازی و گزارش معلم نمایش داده می‌شود.</span></div><div class="form-grid"><q-input v-model="title" outlined label="عنوان بازی" hint="مثلاً: سفر ضرب‌های طلایی" maxlength="120" required /><q-input v-model="description" outlined type="textarea" label="هدف و توضیح کوتاه" hint="دانش‌آموز بعد از بازی چه چیزی را تمرین می‌کند؟" maxlength="3000" /><q-select v-if="global" :model-value="classroom" outlined :options="grades" option-label="title" option-value="id" emit-value map-options label="پایه برای انتخاب درس" :disable="session.busy" @update:model-value="chooseClass" /><q-select v-else :model-value="classroom" outlined :options="classes" option-label="name" option-value="id" emit-value map-options label="کلاس برای انتخاب درس" :disable="session.busy" @update:model-value="chooseClass" /><q-select v-model="subject" outlined :options="subjects" option-label="title" option-value="id" emit-value map-options label="درس" hint="بازی باید دقیقاً به یک درس متصل باشد" :disable="session.busy" /><q-select :model-value="system" outlined :options="systems" option-label="title" option-value="id" emit-value map-options label="نظام آموزشی" :disable="session.busy" @update:model-value="chooseSystem" /><q-select :model-value="curriculum" outlined :options="versions" option-label="title" option-value="id" emit-value map-options label="نسخه منتشرشده برنامه درسی" :disable="session.busy" @update:model-value="chooseCurriculum" /></div><q-expansion-item icon="help_outline" label="چرا انتخاب پایه و درس مهم است؟" class="help-panel q-mt-md"><p>پایه، فهرست درس‌های معتبر را محدود می‌کند و درس، ارتباط بازی با برنامه درسی و مهارت‌های قابل سنجش را مشخص می‌سازد. نظام و نسخه برنامه درسی هم فهرست مهارت‌های معتبر را برای مولد سؤال آماده می‌کنند.</p></q-expansion-item><q-stepper-navigation><q-btn color="primary" label="ادامه: طراحی تجربه" icon-right="arrow_back" :disable="!subject" @click="wizardStep = 'design'" /></q-stepper-navigation>
            </q-step>
            <q-step name="design" title="طراحی تجربه" caption="ظاهر و شیوه ارزیابی" icon="palette" :done="wizardStep === 'stages' || wizardStep === 'review'">
              <div class="step-intro"><q-icon name="tune" color="primary" /><span>گزینه‌ها را بر اساس هدف آموزشی انتخاب کنید، نه صرفاً جذابیت ظاهری.</span></div><div class="form-grid"><q-select v-if="!global && !reviseGame" v-model="scope" outlined :options="[{ label: 'خصوصی — فقط خودم', value: 'private' }, { label: 'مدرسه‌ای — قابل استفاده در مدرسه', value: 'school' }]" emit-value map-options label="محدوده انتشار" /><q-select v-model="theme" outlined :options="[{ label: 'ساده — تمرکز روی سؤال', value: 'simple' }, { label: 'فضایی — اکتشاف و ماجراجویی', value: 'space' }, { label: 'جنگل — مسیر آرام و کودکانه', value: 'forest' }]" emit-value map-options label="حال‌وهوای بازی" /><q-select v-model="mode" outlined :options="[{ label: 'آزمون آشکار — نتیجه‌گیری مستقیم', value: 'explicit' }, { label: 'ارزیابی در جریان بازی — نامحسوس‌تر', value: 'embedded' }, { label: 'تمرین آزاد — بدون نمره آموزشی', value: 'free_play' }]" emit-value map-options label="شیوه ارزیابی" /><q-input v-model.number="speed" outlined type="number" label="سهم سرعت در ارزیابی (۰ تا ۹۹٪)" min="0" max="99" /></div><div class="weight-preview"><span>سهم صحت</span><strong>{{ 100 - Number(speed) }}٪</strong><q-linear-progress rounded size="10px" :value="(100 - Number(speed)) / 100" color="positive" track-color="grey-3" /></div><div class="form-checks"><q-checkbox v-model="adaptive" label="تمرین تطبیقی و مرور فاصله‌دار" /><q-checkbox v-model="reward" label="پاداش تکمیل مرحله" /></div><q-expansion-item icon="help_outline" label="تفاوت گزینه‌های ارزیابی چیست؟" default-opened class="help-panel q-mt-md"><div class="help-grid"><div><strong>آزمون آشکار</strong><span>دانش‌آموز می‌داند عملکرد او سنجیده می‌شود؛ مناسب آزمون کوتاه.</span></div><div><strong>در جریان بازی</strong><span>ارزیابی در تجربه بازی حل می‌شود؛ مناسب کاهش اضطراب.</span></div><div><strong>تمرین آزاد</strong><span>برای تمرین و تکرار است و فقط یک مرحله دارد.</span></div></div></q-expansion-item><q-stepper-navigation><q-btn flat label="بازگشت" icon="arrow_forward" @click="wizardStep = 'basics'" /><q-btn color="primary" label="ادامه: ساخت مراحل" icon-right="arrow_back" @click="wizardStep = 'stages'" /></q-stepper-navigation>
            </q-step>
            <q-step name="stages" title="مراحل و سؤال‌ها" caption="محتوای واقعی بازی" icon="view_carousel" :done="wizardStep === 'review'">
              <div class="step-intro"><q-icon name="route" color="primary" /><span>هر مرحله یک هدف روشن، چند سؤال و یک معیار عبور دارد. از مرحله‌های کوتاه شروع کنید.</span></div><div class="stage-list"><q-card v-for="(stage, index) in stages" :key="index" flat bordered class="stage-card"><div class="stage-card-heading"><div><q-chip dense color="primary" text-color="white">مرحله {{ index + 1 }}</q-chip><h3 class="text-subtitle1 q-my-sm">{{ stage.title }}</h3></div><q-btn v-if="stages.length > 1" flat round dense color="negative" icon="delete_outline" aria-label="حذف مرحله" :disable="session.busy" @click="stages.splice(index, 1)" /></div><div class="form-grid"><q-input v-model="stage.title" outlined label="نام مرحله" maxlength="120" required /><q-select v-model="stage.source" outlined :options="[{ label: 'مولد ریاضی — سؤال‌های تازه و قابل تنظیم', value: 'generator' }, { label: 'بانک سؤال — سؤال‌های از قبل منتشرشده', value: 'bank' }]" emit-value map-options label="منبع سؤال" /></div><q-banner v-if="stage.source === 'bank'" dense class="bg-grey-2 q-mt-md">از بانک سؤال، سؤال‌های مناسب همین درس و محدوده را انتخاب کنید. اگر سهم سرعت بیشتر از صفر است، سؤال‌ها باید زمان مورد انتظار داشته باشند.</q-banner><q-select v-if="stage.source === 'bank'" v-model="stage.question_version_ids" class="q-mt-md" outlined multiple use-chips :options="bankOptions" option-label="title" option-value="id" emit-value map-options label="سؤال‌های مرحله" /><template v-else><div class="form-grid q-mt-md"><q-select v-model="stage.generator.skill_version_id" outlined :options="skills" option-label="title" option-value="id" emit-value map-options label="مهارت هدف" hint="این مهارت، اتصال بازی به برنامه درسی است" /><q-select v-model="stage.generator.operation" outlined :options="[{ label: 'جمع', value: 'add' }, { label: 'تفریق', value: 'subtract' }, { label: 'ضرب', value: 'multiply' }, { label: 'تقسیم', value: 'divide' }]" emit-value map-options label="عملگر" /></div><div class="row q-col-gutter-sm q-mt-sm"><q-input v-model.number="stage.generator.a_min" class="col-6 col-md-3" outlined type="number" label="عدد اول از" /><q-input v-model.number="stage.generator.a_max" class="col-6 col-md-3" outlined type="number" label="عدد اول تا" /><q-input v-model.number="stage.generator.b_min" class="col-6 col-md-3" outlined type="number" label="عدد دوم از" /><q-input v-model.number="stage.generator.b_max" class="col-6 col-md-3" outlined type="number" label="عدد دوم تا" /></div><q-select v-if="stage.generator.operation === 'divide'" v-model="stage.generator.remainder" class="q-mt-md" outlined :options="[{ label: 'هر دو نوع', value: 'any' }, { label: 'بدون باقیمانده', value: 'zero' }, { label: 'باقیمانده‌دار', value: 'nonzero' }]" emit-value map-options label="نوع باقیمانده" /><q-checkbox v-if="stage.generator.operation === 'subtract'" v-model="stage.generator.allow_negative" label="پاسخ منفی مجاز باشد" /><div class="form-grid q-mt-sm"><q-input v-model.number="stage.generator.difficulty" outlined type="number" label="سطح سختی (۱ تا ۵)" min="1" max="5" /><q-input v-model.number="stage.generator.expected_time_ms" outlined type="number" label="زمان پاسخ (میلی‌ثانیه)" min="100" max="3600000" /></div></template><div class="form-grid q-mt-md"><q-input v-model.number="stage.question_count" outlined type="number" label="تعداد سؤال مرحله" min="1" max="100" required /><q-input v-model.number="stage.min_accuracy" outlined type="number" label="حداقل صحت عبور (درصد)" min="1" max="100" required /><q-input v-model.number="stage.successes_required" outlined type="number" label="تعداد موفقیت لازم" min="1" max="20" required /><q-input v-model.number="stage.min_gap_seconds" outlined type="number" label="فاصله مرور (ثانیه)" min="0" max="2592000" required /></div><div class="form-checks q-mt-sm"><q-checkbox v-model="stage.require_all_mastered" label="تسلط همه مهارت‌ها الزامی باشد" /><q-checkbox v-model="stage.teacher_approval" label="تأیید معلم الزامی باشد" /></div><q-expansion-item icon="help_outline" label="راهنمای معیارهای مرحله" class="help-panel q-mt-sm"><div class="help-grid"><div><strong>حداقل صحت</strong><span>درصد پاسخ درست برای عبور از مرحله.</span></div><div><strong>موفقیت لازم</strong><span>چند بار موفقیت آموزشی قبل از تثبیت مرحله.</span></div><div><strong>فاصله مرور</strong><span>حداقل فاصله بین ارزیابی‌ها برای مرور مؤثر.</span></div></div></q-expansion-item></q-card></div><q-btn outline color="primary" icon="add" label="افزودن مرحله" class="q-mt-md" :disable="session.busy || stages.length >= 30 || mode === 'free_play'" @click="stages.push(newStage())" /><q-banner v-if="mode === 'free_play'" dense class="bg-blue-1 q-mt-md">تمرین آزاد فقط یک مرحله دارد؛ برای مسیر چندمرحله‌ای، شیوه ارزیابی را تغییر دهید.</q-banner><q-stepper-navigation><q-btn flat label="بازگشت" icon="arrow_forward" @click="wizardStep = 'design'" /><q-btn color="primary" label="بررسی و پیش‌نمایش" icon-right="visibility" :disable="!stages.length" @click="wizardStep = 'review'" /></q-stepper-navigation>
            </q-step>
            <q-step name="review" title="بررسی نهایی" caption="پیش‌نمایش قبل از ذخیره" icon="fact_check"><q-banner class="bg-green-1"><template #avatar><q-icon name="check_circle" color="positive" /></template>پیش‌نمایش سمت چپ، تجربه دانش‌آموز و سؤال‌های نمونه را نشان می‌دهد. اگر همه چیز درست است، پیش‌نویس را ذخیره کنید.</q-banner><div class="review-grid q-mt-md"><div><strong>هدف</strong><span>{{ selectedSubjectLabel }} · {{ selectedClassLabel }}</span></div><div><strong>قالب</strong><span>{{ selectedThemeLabel }}</span></div><div><strong>ارزیابی</strong><span>{{ selectedModeLabel }}</span></div><div><strong>مراحل</strong><span>{{ stages.length }} مرحله · {{ stages.reduce((total, stage) => total + Number(stage.question_count || 0), 0) }} سؤال</span></div></div><q-stepper-navigation><q-btn flat label="بازگشت به مراحل" icon="arrow_forward" @click="wizardStep = 'stages'" /><q-btn type="submit" color="primary" icon="save" :label="reviseGame ? 'ذخیره نسخه جدید' : 'ذخیره پیش‌نویس'" :disable="session.busy || !!created || !subject" /></q-stepper-navigation></q-step>
          </q-stepper>
        </q-form>
        <aside class="builder-preview"><q-card flat bordered class="preview-card"><div class="preview-heading"><div><q-chip dense color="primary" text-color="white">پیش‌نمایش زنده</q-chip><h3 class="text-h6 q-my-sm">{{ title || 'عنوان بازی شما' }}</h3><p class="text-caption text-grey-7 q-mb-none">{{ description || 'هدف بازی را کوتاه و روشن توضیح دهید.' }}</p></div><q-icon name="preview" color="primary" size="32px" /></div><div class="preview-meta"><q-chip dense icon="school">{{ selectedSubjectLabel }}</q-chip><q-chip dense icon="layers">{{ stages.length }} مرحله</q-chip><q-chip dense icon="quiz">{{ stages.reduce((total, stage) => total + Number(stage.question_count || 0), 0) }} سؤال</q-chip></div><q-tabs v-model="previewMode" dense active-color="primary" indicator-color="primary" class="q-mt-md"><q-tab name="player" label="نمای دانش‌آموز" /><q-tab name="summary" label="خلاصه مراحل" /></q-tabs><q-tab-panels v-model="previewMode" animated class="preview-panels"><q-tab-panel name="player" class="q-pa-none q-pt-md"><div class="player-preview"><div class="player-preview-top"><span>مرحله ۱ از {{ stages.length || 1 }}</span><span>{{ stages[0]?.question_count || 0 }} سؤال</span></div><q-linear-progress rounded size="8px" :value="stages[0] ? stageProgress(stages[0]) : 0.1" color="primary" track-color="grey-3" /><div class="question-preview"><small>نمونه سؤال</small><strong>{{ stages[0] ? sampleQuestions(stages[0])[0] : '۲ × ۳ = ؟' }}</strong><div class="preview-answer-grid"><q-btn v-for="answer in previewAnswers" :key="answer" outline color="primary" :label="answer" disable /></div></div><p class="text-caption text-grey-7 q-mb-none">این پاسخ‌ها فقط نمایشی هستند؛ سؤال واقعی بر اساس تنظیمات مرحله و مهارت انتخاب‌شده تولید می‌شود.</p></div></q-tab-panel><q-tab-panel name="summary" class="q-pa-none q-pt-md"><div v-for="(stage, index) in stages" :key="index" class="preview-stage"><div class="row items-center justify-between"><strong>{{ index + 1 }}. {{ stage.title }}</strong><q-chip dense>{{ sourceLabel(stage.source) }}</q-chip></div><q-linear-progress rounded size="7px" :value="stageProgress(stage)" color="positive" track-color="grey-3" class="q-mt-sm" /><ul class="preview-question-list"><li v-for="question in sampleQuestions(stage)" :key="question">{{ question }}</li></ul></div></q-tab-panel></q-tab-panels><q-banner dense class="bg-blue-1 q-mt-md"><template #avatar><q-icon name="tips_and_updates" color="primary" /></template>پیشنهاد UX: از ۵ تا ۱۰ سؤال کوتاه شروع کنید و تنها یک هدف آموزشی را در هر مرحله نگه دارید.</q-banner></q-card></aside>
      </div>
    </template>
    <q-banner v-if="created" class="bg-blue-1 q-mt-md">پیش‌نویس ذخیره شد.<q-btn color="primary" label="انتشار" :disable="session.busy" @click="publish" /><q-btn flat label="بعداً منتشر می‌کنم" @click="created = null" /></q-banner>
    <q-table v-if="!form" flat dense separator="cell" :rows="games" :columns="columns" :pagination="pagination" :rows-per-page-options="[15, 30, 50]" row-key="version_id"><template #body-cell-actions="p"><q-td :props="p"><q-btn flat color="primary" label="ویرایش (نسخه جدید)" :to="`/games/${p.row.id}/versions/${p.row.version_id}/edit`" /><q-btn flat color="negative" label="حذف" :disable="!!p.row.published_at || session.busy" @click="remove(p.row)" /><q-btn v-if="!p.row.published_at" flat color="primary" label="انتشار" :disable="session.busy" @click="publishDraft(p.row)" /></q-td></template></q-table>
  </q-card>
</template>

<style scoped>
.game-builder { overflow: visible; }
.builder-subtitle { color: var(--q-grey-7); font-size: .82rem; }
.builder-layout { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(290px, .8fr); gap: 20px; align-items: start; }
.builder-preview { position: sticky; top: 16px; min-width: 0; }
.quick-start, .preview-card, .game-stepper { border-color: #d7dfeb; }
.quick-start { padding: 16px; background: #fbfcfe; }
.quick-start-heading, .preview-heading, .stage-card-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; }
.preset-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 14px; }
.preset-card { display: flex; flex-direction: column; align-items: flex-start; gap: 7px; padding: 12px; transition: border-color .2s, box-shadow .2s; }
.preset-card span { min-height: 38px; color: var(--q-grey-7); font-size: .78rem; line-height: 1.6; }
.preset-card--active { border: 2px solid var(--q-primary); box-shadow: 0 5px 18px rgba(67, 56, 202, .12); }
.game-stepper { background: white; }
.step-intro { display: flex; align-items: center; gap: 8px; padding: 10px 12px; border-radius: 10px; background: #eef5ff; color: #28415f; line-height: 1.7; }
.form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; align-items: start; }
.form-checks { display: flex; flex-wrap: wrap; gap: 8px 20px; align-items: center; }
.help-panel { border: 1px solid #e1e7f0; border-radius: 10px; background: #fbfcfe; }
.help-panel p { margin: 0; line-height: 1.8; }
.help-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; padding: 4px 0 8px; }
.help-grid div, .review-grid div { display: flex; flex-direction: column; gap: 4px; padding: 10px; border-radius: 8px; background: white; }
.help-grid span, .review-grid span { color: var(--q-grey-7); font-size: .78rem; line-height: 1.6; }
.weight-preview { display: grid; grid-template-columns: auto auto 1fr; gap: 10px; align-items: center; margin: 14px 0; padding: 10px 12px; border-radius: 10px; background: #f5f7fb; }
.weight-preview strong { color: var(--q-positive); }
.stage-list { display: grid; gap: 14px; }
.stage-card { padding: 16px; background: #fcfdff; }
.review-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
.preview-card { padding: 18px; background: linear-gradient(160deg, #ffffff 0%, #f5f8ff 100%); }
.preview-meta { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 14px; }
.preview-panels { background: transparent; }
.player-preview { padding: 14px; border: 1px solid #dce5f2; border-radius: 14px; background: white; }
.player-preview-top { display: flex; justify-content: space-between; color: var(--q-grey-7); font-size: .75rem; margin-bottom: 8px; }
.question-preview { margin-top: 18px; padding: 18px 12px; border-radius: 12px; background: #eef5ff; text-align: center; }
.question-preview small { display: block; color: var(--q-grey-7); margin-bottom: 10px; }
.question-preview strong { display: block; font-size: 1.35rem; direction: ltr; }
.preview-answer-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; margin-top: 18px; }
.preview-stage { padding: 10px 0; border-bottom: 1px solid #e2e8f0; }
.preview-stage:last-child { border-bottom: 0; }
.preview-question-list { margin: 8px 0 0; padding-right: 20px; color: var(--q-grey-8); font-size: .78rem; line-height: 1.8; }
@media (max-width: 1000px) { .builder-layout { grid-template-columns: 1fr; } .builder-preview { position: static; } }
@media (max-width: 700px) { .preset-grid, .help-grid, .review-grid, .form-grid { grid-template-columns: 1fr; } .quick-start, .preview-card, .stage-card { padding: 12px; } }
</style>
