<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';

const props = defineProps<{ global?: boolean }>();
type Title = { id: string; title: string };
type System = Title & { code: string };
type Grade = { id: number; level: number; title: string };
type Subject = { id: number; grade_id: number; title: string };
type Version = Title & { published_at: string | null; version: number };
type Node = Title & { kind: string; parent_id: string | null; skill_version_id: string | null };
type Question = Version & { question_id: string; kind: string; scope: string; can_edit: number | boolean; grade_id: number; grade_title: string; subject_id: number; subject_title: string };
type QuestionDetail = Question & { system_id: string; curriculum_version_id: string | null; prompt: { text: string; options?: { id: string; text: string }[]; items?: { id: string; text: string }[] }; answer_spec: { value?: boolean; text?: string; optionIds?: string[]; pairs?: { itemId: string; optionId: string }[] }; explanation: string | null; difficulty: number; expected_time_ms: number | null; concept_key: string | null; skills: { skill_version_id: string; weight_bp: number }[] };
type QuestionPage = { data: Question[]; current_page: number; last_page: number; total: number; per_page: number };

const session = useSessionStore();
const route = useRoute();
const conceptKey = ref<string | null>(null);
const form = computed(() => route.path.endsWith('/new') || route.path.endsWith('/edit'));
const editForm = computed(() => route.path.endsWith('/edit'));
const revise = ref('');
const originalSkills = ref<{ skill_version_id: string; weight_bp: number }[]>([]);
// Quasar's align classes are logical in RTL; use the opposite value for
// columns that must be physically left-aligned, matching school management.
const physicalLeftFields = new Set(['version']);
const tableAlign = (name: string) => physicalLeftFields.has(name) ? 'right' as const : 'left' as const;
const columns = [
  { name: 'title', label: 'متن سؤال', field: 'title', align: tableAlign('title') },
  { name: 'grade_title', label: 'پایه تحصیلی', field: 'grade_title', align: tableAlign('grade_title') },
  { name: 'subject_title', label: 'درس', field: 'subject_title', align: tableAlign('subject_title') },
  { name: 'version', label: 'نسخه', field: 'version', align: tableAlign('version') },
  { name: 'kind', label: 'نوع سؤال', field: 'kind', align: tableAlign('kind') },
  { name: 'actions', label: 'عملیات', field: 'id', align: tableAlign('actions') },
];

const systems = ref<System[]>([]), versions = ref<Version[]>([]), nodes = ref<Node[]>([]), questions = ref<Question[]>([]), grades = ref<Grade[]>([]), subjects = ref<Subject[]>([]);
const system = ref(''), version = ref(''), grade = ref<number | null>(null), subject = ref<number | null>(null), filterGrade = ref<number | null>(null), filterSubject = ref<number | null>(null), skill = ref(''), title = ref(''), scope = ref(props.global ? 'global' : 'private'), kind = ref('multiple_choice'), explanation = ref(''), difficulty = ref(2), expected = ref<number | null>(null), trueValue = ref(true), blank = ref(''), options = ref(''), items = ref(''), correct = ref<number[]>([]), pairs = ref<Record<number, number>>({}), error = ref(''), message = ref('');
const pending = ref<{ id: string; version_id: string } | null>(null);
const pagination = ref({ page: 1, rowsPerPage: 15, rowsNumber: 0 });
const loadedSubjectGrades = new Set<number>();
const kinds = [{ label: 'چندگزینه‌ای', value: 'multiple_choice' }, { label: 'درست یا نادرست', value: 'true_false' }, { label: 'جای خالی', value: 'fill_in_blank' }, { label: 'مرتب‌سازی', value: 'sequencing' }, { label: 'اتصال', value: 'matching' }, { label: 'دسته‌بندی', value: 'classification' }];
const lines = (text: string) => text.split('\n').map((s) => s.trim()).filter(Boolean);
const choices = computed(() => lines(options.value).map((text, index) => ({ id: 'o' + index, text, index })));
const itemRows = computed(() => lines(items.value).map((text, index) => ({ id: 'i' + index, text, index })));
const hasOptions = computed(() => !['true_false', 'fill_in_blank'].includes(kind.value));
const hasItems = computed(() => ['matching', 'classification'].includes(kind.value));
function path(node: Node): string { const parent = nodes.value.find((item) => item.id === node.parent_id); return parent ? path(parent) + ' / ' + node.title : node.title; }
const subjectOptions = computed(() => subjects.value.filter((item) => item.grade_id === grade.value));
const filterSubjectOptions = computed(() => subjects.value.filter((item) => item.grade_id === filterGrade.value));
const skills = computed(() => { const gradeTitle = grades.value.find((item) => item.id === grade.value)?.title; const subjectTitle = subjects.value.find((item) => item.id === subject.value)?.title; return nodes.value.filter((item) => !!item.skill_version_id).filter((item) => !gradeTitle || !subjectTitle || path(item).includes(gradeTitle + ' / ' + subjectTitle)).map((item) => ({ id: item.skill_version_id!, title: path(item) })); });
watch([options, items, kind], () => { correct.value = []; pairs.value = {}; });

async function run(action: () => Promise<void>) { if (session.busy) return; session.busy = true; error.value = ''; message.value = ''; try { await action(); } catch (e) { error.value = e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.'; } finally { session.busy = false; } }
async function loadSubjectsForGrade(gradeId: number | null) { if (!gradeId || loadedSubjectGrades.has(gradeId)) return; const rows = await api<Subject[]>('grades/' + gradeId + '/subjects'); subjects.value = [...subjects.value.filter((item) => item.grade_id !== gradeId), ...rows]; loadedSubjectGrades.add(gradeId); }
async function loadQuestions(page = 1) { const query = new URLSearchParams({ page: String(page), per_page: String(pagination.value.rowsPerPage) }); if (filterGrade.value) query.set('grade_id', String(filterGrade.value)); if (filterSubject.value) query.set('subject_id', String(filterSubject.value)); const result = await api<QuestionPage>('question-versions?' + query.toString()); questions.value = result.data; pagination.value = { page: result.current_page, rowsPerPage: result.per_page, rowsNumber: result.total }; }
async function loadCurriculum(systemId: string, versionId: string | null = null) { system.value = systemId; versions.value = (await collectPages<Version>(api, 'education-systems/' + systemId + '/versions')).filter((item) => item.published_at); version.value = versionId && versions.value.some((item) => item.id === versionId) ? versionId : (versions.value[0]?.id || ''); nodes.value = version.value ? await collectPages<Node>(api, 'curriculum-versions/' + version.value + '/nodes') : []; }
function resetFormState() { revise.value = ''; pending.value = null; originalSkills.value = []; conceptKey.value = null; skill.value = ''; title.value = ''; kind.value = 'multiple_choice'; explanation.value = ''; difficulty.value = 2; expected.value = null; trueValue.value = true; blank.value = ''; options.value = ''; items.value = ''; correct.value = []; pairs.value = {}; }
async function applyQuestionDetail(detail: QuestionDetail) { revise.value = detail.question_id; kind.value = detail.kind; title.value = detail.prompt.text; options.value = (detail.prompt.options || []).map((item) => item.text).join('\n'); items.value = (detail.prompt.items || []).map((item) => item.text).join('\n'); explanation.value = detail.explanation || ''; difficulty.value = detail.difficulty; expected.value = detail.expected_time_ms; trueValue.value = detail.answer_spec.value ?? true; blank.value = detail.answer_spec.text || ''; grade.value = detail.grade_id; subject.value = detail.subject_id; await nextTick(); correct.value = (detail.answer_spec.optionIds || []).map((id) => (detail.prompt.options || []).findIndex((item) => item.id === id)); pairs.value = Object.fromEntries((detail.answer_spec.pairs || []).map((pair) => [(detail.prompt.items || []).findIndex((item) => item.id === pair.itemId), (detail.prompt.options || []).findIndex((item) => item.id === pair.optionId)])); conceptKey.value = detail.concept_key; originalSkills.value = detail.skills; skill.value = detail.skills[0]?.skill_version_id || ''; }
async function loadForm() { systems.value = await collectPages<System>(api, 'education-systems'); const iran = systems.value.find((item) => item.code === 'ir') || systems.value[0]; if (!iran) return; if (editForm.value) { const detail = await api<QuestionDetail>('questions/' + String(route.params.questionId) + '/versions/' + String(route.params.id)); await loadSubjectsForGrade(detail.grade_id); await applyQuestionDetail(detail); await loadCurriculum(detail.system_id, detail.curriculum_version_id); return; } resetFormState(); grade.value = grades.value[0]?.id || null; await loadSubjectsForGrade(grade.value); subject.value = subjects.value.find((item) => item.grade_id === grade.value)?.id || null; await loadCurriculum(iran.id); }
async function load() { grades.value = await api<Grade[]>('grades'); subjects.value = []; loadedSubjectGrades.clear(); if (form.value) await loadForm(); else await loadQuestions(1); }
function setFilterGrade(id: number | null) { filterGrade.value = id; filterSubject.value = null; void run(async () => { await loadSubjectsForGrade(id); await loadQuestions(1); }); }
function setFilterSubject(id: number | null) { filterSubject.value = id; void run(() => loadQuestions(1)); }
function chooseGrade(id: number | null) { grade.value = id; subject.value = null; skill.value = ''; void run(async () => { await loadSubjectsForGrade(id); subject.value = subjects.value.find((item) => item.grade_id === id)?.id || null; }); }
function chooseSubject(id: number | null) { subject.value = id; skill.value = ''; }
function requestPage(request: { pagination: { page: number; rowsPerPage: number } }) { pagination.value = { ...pagination.value, ...request.pagination }; void run(() => loadQuestions(request.pagination.page)); }
function remove(question: Question) { if (window.confirm('پیش‌نویس حذف شود؟')) void run(async () => { await api('questions/' + question.question_id + '/versions/' + question.id, 'DELETE'); await loadQuestions(pagination.value.page); }); }
function kindLabel(value: string) { return kinds.find((item) => item.value === value)?.label || value; }

let initialized = false;
watch(() => session.busy, (busy) => { if (!busy && !session.busy && !initialized) { initialized = true; void run(load); } }, { immediate: true });
watch(() => route.fullPath, () => { void run(load); });

function save() {
  if (!grade.value || !subject.value || !skill.value || (hasOptions.value && (choices.value.length < 2 || choices.value.length > 10)) || (kind.value === 'multiple_choice' && !correct.value.length) || (kind.value === 'fill_in_blank' && !blank.value.trim()) || (hasItems.value && (itemRows.value.length < 2 || itemRows.value.length > 10 || itemRows.value.some((item) => pairs.value[item.index] === undefined)))) { error.value = 'پایه، درس، مهارت، گزینه‌ها و پاسخ صحیح را بررسی کنید.'; return; }
  const prompt = { text: title.value, ...(hasOptions.value ? { options: choices.value.map(({ id, text }) => ({ id, text })) } : {}), ...(hasItems.value ? { items: itemRows.value.map(({ id, text }) => ({ id, text })) } : {}) };
  const answer = kind.value === 'true_false' ? { value: trueValue.value } : kind.value === 'fill_in_blank' ? { text: blank.value } : kind.value === 'multiple_choice' ? { optionIds: correct.value.map((index) => 'o' + index) } : kind.value === 'sequencing' ? { optionIds: choices.value.map((choice) => choice.id) } : { pairs: itemRows.value.map((item) => ({ itemId: item.id, optionId: 'o' + pairs.value[item.index] })) };
  void run(async () => { const data = { subject_id: subject.value, prompt, answer_spec: answer, concept_key: conceptKey.value, explanation: explanation.value, difficulty: Number(difficulty.value), expected_time_ms: expected.value == null || String(expected.value) === '' ? null : Number(expected.value), skills: revise.value && originalSkills.value.some((item) => item.skill_version_id === skill.value) ? originalSkills.value : [{ skill_version_id: skill.value, weight_bp: 10000 }] }; if (revise.value) { const result = await api<{ id: string }>('questions/' + revise.value + '/versions', 'POST', data); pending.value = { id: revise.value, version_id: result.id }; } else pending.value = await api('questions', 'POST', { ...data, kind: kind.value, scope: scope.value }); message.value = 'پیش‌نویس سؤال ذخیره شد.'; });
}
function publish(id: string, versionId: string) { if (!window.confirm('نسخه سؤال منتشر شود؟ پس از انتشار قابل تغییر نیست.')) return; void run(async () => { await api('questions/' + id + '/versions/' + versionId + '/publish', 'POST'); if (pending.value?.version_id === versionId) pending.value = null; if (!form.value) await loadQuestions(pagination.value.page); message.value = 'سؤال منتشر شد.'; }); }
</script>
<template>
  <q-card flat bordered class="q-pa-md q-mt-md">
    <div class="table-heading"><h2 class="text-h6 q-ma-none">بانک سؤال</h2><div class="table-actions"><q-btn v-if="!form" color="primary" icon="add" label="افزودن سؤال" to="/questions/new" /><q-btn flat round dense icon="refresh" aria-label="تازه‌سازی فهرست سؤال‌ها" :disable="session.busy" @click="run(load)"><q-tooltip>تازه‌سازی</q-tooltip></q-btn><q-btn v-if="form" flat icon="arrow_back" label="بازگشت" to="/questions" /></div></div>
    <p>سؤال آموزشی مستقل از بازی ذخیره و با نسخه منتشرشده قابل استفاده مجدد است.</p>
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner><q-banner v-if="message" class="bg-green-1" role="status">{{ message }}</q-banner>
    <q-form v-if="form" class="q-gutter-md" @submit="save">
      <q-select v-model="kind" outlined :options="kinds" emit-value map-options label="نوع سؤال" :disable="!!revise" />
      <q-select v-if="!global" v-model="scope" outlined :options="[{label:'خصوصی',value:'private'},{label:'مدرسه‌ای',value:'school'}]" emit-value map-options label="محدوده انتشار" />
      <q-banner dense class="bg-grey-2">نظام آموزشی: ایران</q-banner>
      <q-select :model-value="grade" outlined :options="grades" option-label="title" option-value="id" emit-value map-options label="پایه تحصیلی" :disable="session.busy" @update:model-value="chooseGrade" />
      <q-select :model-value="subject" outlined :options="subjectOptions" option-label="title" option-value="id" emit-value map-options label="درس" :disable="!grade||session.busy" @update:model-value="chooseSubject" />
      <q-select v-model="skill" outlined :options="skills" option-label="title" option-value="id" emit-value map-options label="مهارت" :disable="!subject" />
      <q-input v-model="title" outlined type="textarea" label="متن سؤال" maxlength="4000" required />
      <q-input v-if="hasOptions" v-model="options" outlined type="textarea" :label="kind==='sequencing'?'موارد به ترتیب صحیح (هر خط یک مورد)':'گزینه‌ها (هر خط یک گزینه، ۲ تا ۱۰)'" />
      <div v-if="kind==='multiple_choice'"><p>گزینه‌های صحیح را انتخاب کنید:</p><q-checkbox v-for="choice in choices" :key="choice.id" v-model="correct" :val="choice.index" :label="choice.text" class="full-width" /></div>
      <q-option-group v-if="kind==='true_false'" v-model="trueValue" :options="[{label:'درست',value:true},{label:'نادرست',value:false}]" />
      <q-input v-if="kind==='fill_in_blank'" v-model="blank" outlined label="پاسخ جای خالی" maxlength="500" />
      <template v-if="hasItems"><q-input v-model="items" outlined type="textarea" label="موارد (هر خط یک مورد، ۲ تا ۱۰)" /><q-select v-for="item in itemRows" :key="item.id" v-model="pairs[item.index]" outlined :options="choices" option-label="text" option-value="index" emit-value map-options :label="'پاسخ '+item.text" /></template>
      <q-input v-model="explanation" outlined type="textarea" label="توضیح آموزشی (اختیاری)" maxlength="4000" />
      <q-input v-model.number="difficulty" outlined type="number" label="سختی (۱ تا ۵)" min="1" max="5" required />
      <q-input v-model.number="expected" outlined type="number" label="زمان مورد انتظار (میلی‌ثانیه؛ اختیاری)" min="100" max="3600000" />
      <q-btn type="submit" color="primary" label="ذخیره پیش‌نویس سؤال" :disable="session.busy||!!pending||!skill||!subject" />
    </q-form>
    <q-banner v-if="pending" class="bg-blue-1 q-mt-md">پیش‌نویس ذخیره شد.<q-btn color="primary" label="انتشار" :disable="session.busy" @click="publish(pending.id,pending.version_id)" /><q-btn flat label="بعداً" @click="pending=null" /></q-banner>
    <div v-if="!form" class="row q-col-gutter-sm q-mb-md">
      <div class="col-12 col-md-4"><q-select :model-value="filterGrade" outlined clearable :options="grades" option-label="title" option-value="id" emit-value map-options label="فیلتر پایه تحصیلی" @update:model-value="setFilterGrade" /></div>
      <div class="col-12 col-md-4"><q-select :model-value="filterSubject" outlined clearable :options="filterSubjectOptions" option-label="title" option-value="id" emit-value map-options label="فیلتر درس" :disable="!filterGrade" @update:model-value="setFilterSubject" /></div>
    </div>
    <q-table v-if="!form" flat dense separator="cell" :rows="questions" :columns="columns" v-model:pagination="pagination" :rows-per-page-options="[15, 30, 50]" row-key="id" no-data-label="سؤالی پیدا نشد" @request="requestPage">
      <template #body-cell-version="tableProps"><q-td :props="tableProps"><span dir="ltr">{{ tableProps.row.version }}</span></q-td></template>
      <template #body-cell-kind="tableProps"><q-td :props="tableProps">{{ kindLabel(tableProps.row.kind) }}</q-td></template>
      <template #body-cell-actions="tableProps"><q-td :props="tableProps"><q-btn flat round dense color="primary" icon="edit" :to="'/questions/'+tableProps.row.question_id+'/versions/'+tableProps.row.id+'/edit'"><q-tooltip>ویرایش و ایجاد نسخه جدید</q-tooltip></q-btn><q-btn flat round dense color="negative" icon="delete_outline" :disable="!!tableProps.row.published_at || session.busy" @click="remove(tableProps.row)"><q-tooltip>حذف پیش‌نویس</q-tooltip></q-btn><q-btn v-if="!tableProps.row.published_at" flat round dense color="primary" icon="publish" :disable="session.busy" @click="publish(tableProps.row.question_id,tableProps.row.id)"><q-tooltip>انتشار</q-tooltip></q-btn></q-td></template>
    </q-table>
  </q-card>
</template>
