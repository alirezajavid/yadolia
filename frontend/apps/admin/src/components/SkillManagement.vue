<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';

type Grade = { id: number; level: number; title: string };
type Subject = { id: number; grade_id: number; title: string };
type Skill = { id: string; skill_version_id: string; grade_id: number; grade_title: string; grade_level: number; subject_id: number; subject_title: string; stable_code: string; version: number; title: string; definition: string | null; expected_time_ms: number | null };
type SkillPage = { data: Skill[]; current_page: number; last_page: number; total: number; per_page: number };

const session = useSessionStore();
const grades = ref<Grade[]>([]), subjects = ref<Subject[]>([]), skills = ref<Skill[]>([]);
const grade = ref<number | null>(null), subject = ref<number | null>(null), search = ref(''), editing = ref<Skill | null>(null);
const title = ref(''), stableCode = ref(''), definition = ref(''), expected = ref<number | null>(null);
const error = ref(''), message = ref('');
const pagination = ref({ page: 1, rowsPerPage: 15, rowsNumber: 0 });
const subjectOptions = computed(() => subjects.value.filter((item) => !grade.value || item.grade_id === grade.value));
// In RTL Quasar alignment is logical; these fields must remain physically left.
const physicalLeftFields = new Set(['stable_code', 'version']);
const tableAlign = (name: string) => physicalLeftFields.has(name) ? 'right' as const : 'left' as const;
const columns = [
  { name: 'grade_title', label: 'پایه', field: 'grade_title', align: tableAlign('grade_title') },
  { name: 'subject_title', label: 'درس', field: 'subject_title', align: tableAlign('subject_title') },
  { name: 'title', label: 'مهارت', field: 'title', align: tableAlign('title') },
  { name: 'stable_code', label: 'کد پایدار', field: 'stable_code', align: tableAlign('stable_code') },
  { name: 'version', label: 'نسخه', field: 'version', align: tableAlign('version') },
  { name: 'actions', label: 'عملیات', field: 'id', align: tableAlign('actions') },
];

async function run(action: () => Promise<void>) { if (session.busy) return; session.busy = true; error.value = ''; message.value = ''; try { await action(); } catch (e) { error.value = e instanceof ApiError ? e.message : e instanceof Error ? e.message : 'ارتباط با سامانه برقرار نشد.'; } finally { session.busy = false; } }
async function loadCatalog() { grades.value = await api<Grade[]>('grades'); subjects.value = (await Promise.all(grades.value.map((item) => api<Subject[]>(`grades/${item.id}/subjects`)))).flat(); }
async function loadSkills(page = 1) { const query = new URLSearchParams({ page: String(page), per_page: String(pagination.value.rowsPerPage) }); if (grade.value) query.set('grade_id', String(grade.value)); if (subject.value) query.set('subject_id', String(subject.value)); if (search.value.trim()) query.set('search', search.value.trim()); const result = await api<SkillPage>(`skills?${query.toString()}`); skills.value = result.data; pagination.value = { page: result.current_page, rowsPerPage: result.per_page, rowsNumber: result.total }; }
async function load() { await loadCatalog(); await loadSkills(); }
function resetForm() { editing.value = null; title.value = ''; stableCode.value = ''; definition.value = ''; expected.value = null; }
function edit(skill: Skill) { editing.value = skill; title.value = skill.title; stableCode.value = skill.stable_code; definition.value = skill.definition || ''; expected.value = skill.expected_time_ms == null ? null : Math.round(skill.expected_time_ms / 1000); }
function chooseGrade(value: number | null) { grade.value = value; if (subject.value && !subjectOptions.value.some((item) => item.id === subject.value)) subject.value = null; void run(() => loadSkills(1)); }
function chooseSubject(value: number | null) { subject.value = value; const current = subjects.value.find((item) => item.id === value); grade.value = current?.grade_id || grade.value; void run(() => loadSkills(1)); }
function save() { void run(async () => { if (!editing.value) { if (!subject.value) throw new Error('برای ثبت مهارت ابتدا درس را انتخاب کنید.'); const current = subjects.value.find((item) => item.id === subject.value); if (!current) throw new Error('درس انتخاب‌شده معتبر نیست.'); const system = await collectPages<{ id: string; code: string }>(api, 'education-systems'); const iran = system.find((item) => item.code === 'ir') || system[0]; if (!iran) throw new Error('نظام آموزشی ایران پیدا نشد.'); await api(`education-systems/${iran.id}/skills`, 'POST', { subject_id: subject.value, stable_code: stableCode.value.trim(), title: title.value.trim(), definition: definition.value.trim() || null, expected_time_ms: expected.value == null || String(expected.value) === '' ? null : Number(expected.value) * 1000 }); } else { await api(`skills/${editing.value.id}`, 'PATCH', { stable_code: stableCode.value.trim(), title: title.value.trim(), definition: definition.value.trim() || null, expected_time_ms: expected.value == null || String(expected.value) === '' ? null : Number(expected.value) * 1000 }); } resetForm(); await loadSkills(pagination.value.page); message.value = 'مهارت ذخیره شد.'; }); }
function remove(skill: Skill) { if (!window.confirm('این مهارت حذف شود؟ اگر در برنامه درسی یا سوابق استفاده شده باشد حذف نخواهد شد.')) return; void run(async () => { await api(`skills/${skill.id}`, 'DELETE'); await loadSkills(Math.min(pagination.value.page, Math.max(1, Math.ceil((pagination.value.rowsNumber - 1) / pagination.value.rowsPerPage)))); message.value = 'مهارت حذف شد.'; }); }
function requestPage(props: { pagination: { page: number; rowsPerPage: number } }) { pagination.value = { ...pagination.value, ...props.pagination }; void run(() => loadSkills(props.pagination.page)); }
watch(search, () => { void run(() => loadSkills(1)); });
watch(() => session.busy, (busy) => { if (!busy && !grades.value.length) void run(load); }, { immediate: true });
</script>

<template>
  <q-card flat bordered class="q-pa-md q-mt-md skill-management">
    <div class="table-heading"><div><h1 class="text-h6 q-ma-none">مدیریت مهارت‌های درسی</h1><p class="text-caption text-grey-7 q-mb-none q-mt-sm">هر مهارت به یک درس از یک پایه متصل است؛ ویرایش مهارتِ منتشرشده نسخهٔ جدید می‌سازد تا سوابق قبلی محفوظ بماند.</p></div><div class="table-actions"><q-btn color="primary" icon="add" label="مهارت جدید" :disable="session.busy" @click="resetForm" /><q-btn flat round dense icon="refresh" aria-label="تازه‌سازی مهارت‌ها" :disable="session.busy" @click="run(loadSkills)"><q-tooltip>تازه‌سازی</q-tooltip></q-btn></div></div>
    <q-banner v-if="error" class="bg-orange-1 q-mb-md" role="alert">{{ error }}</q-banner>
    <q-banner v-if="message" class="bg-green-1 q-mb-md" role="status">{{ message }}</q-banner>
    <div class="filter-grid q-my-md"><q-select v-model="grade" outlined dense clearable :options="grades" option-label="title" option-value="id" emit-value map-options label="فیلتر پایه" @update:model-value="chooseGrade" /><q-select v-model="subject" outlined dense clearable :options="subjectOptions" option-label="title" option-value="id" emit-value map-options label="فیلتر درس" @update:model-value="chooseSubject" /><q-input v-model="search" outlined dense clearable debounce="300" label="جست‌وجوی عنوان یا کد" dir="rtl" /></div>
    <q-table flat dense separator="cell" :rows="skills" :columns="columns" v-model:pagination="pagination" :rows-per-page-options="[15, 30, 50]" row-key="id" no-data-label="مهارتی پیدا نشد" @request="requestPage">
      <template #body-cell-stable_code="props"><q-td :props="props"><span dir="ltr">{{ props.row.stable_code }}</span></q-td></template>
      <template #body-cell-version="props"><q-td :props="props"><span dir="ltr">v{{ props.row.version }}</span></q-td></template>
      <template #body-cell-actions="props"><q-td :props="props"><q-btn flat round dense color="primary" icon="edit" aria-label="ویرایش مهارت" @click="edit(props.row)"><q-tooltip>ویرایش مهارت</q-tooltip></q-btn><q-btn flat round dense color="negative" icon="delete_outline" aria-label="حذف مهارت" :disable="session.busy" @click="remove(props.row)"><q-tooltip>حذف مهارت</q-tooltip></q-btn></q-td></template>
    </q-table>
    <q-separator class="q-my-lg" />
    <q-form class="form-grid" @submit="save">
      <div class="form-heading"><h2 class="text-subtitle1 q-ma-none">{{ editing ? 'ویرایش مهارت' : 'افزودن مهارت' }}</h2><q-btn v-if="editing" flat dense icon="close" label="لغو ویرایش" @click="resetForm" /></div>
      <q-select v-model="grade" outlined :options="grades" option-label="title" option-value="id" emit-value map-options label="پایه" :disable="!!editing" required @update:model-value="chooseGrade" />
      <q-select v-model="subject" outlined :options="subjectOptions" option-label="title" option-value="id" emit-value map-options label="درس" :disable="!!editing" required @update:model-value="chooseSubject" />
      <q-input v-model="title" outlined label="عنوان مهارت" maxlength="120" required />
      <q-input v-model="stableCode" outlined dir="ltr" label="کد پایدار مهارت" hint="فقط حروف لاتین، عدد، نقطه، خط تیره و زیرخط" maxlength="120" required />
      <q-input v-model="definition" outlined type="textarea" autogrow label="تعریف و توضیح مهارت" maxlength="3000" class="full-span" />
      <q-input v-model.number="expected" outlined type="number" label="زمان مورد انتظار (ثانیه؛ اختیاری)" min="1" max="3600" />
      <div class="form-actions full-span"><q-btn color="primary" icon="save" :label="editing ? 'ذخیره تغییرات' : 'ثبت مهارت'" type="submit" :disable="session.busy" /><q-btn v-if="!editing" flat icon="clear" label="پاک‌کردن فرم" @click="resetForm" /></div>
    </q-form>
  </q-card>
</template>

<style scoped>
.filter-grid, .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; align-items: start; }
.form-heading, .form-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.form-heading, .full-span { grid-column: 1 / -1; }
</style>
