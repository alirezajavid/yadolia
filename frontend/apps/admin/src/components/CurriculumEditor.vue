<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';

type Title = { id: string; title: string; code?: string; locale?: string };
type Version = Title & { version: number; published_at: string | null };
type Node = Title & { kind: string; parent_id: string | null; skill_version_id: string | null };
type Grade = { id: number; level: number; title: string };
type Subject = { id: number; grade_id: number; title: string };

const session = useSessionStore();
const route = useRoute();
const router = useRouter();
const versionForm = ref(false), editVersion = ref(''), nodeForm = ref(false), editNode = ref('');
const systems = ref<Title[]>([]), versions = ref<Version[]>([]), nodes = ref<Node[]>([]), grades = ref<Grade[]>([]), subjects = ref<Subject[]>([]);
const system = ref(''), version = ref(''), versionTitle = ref(''), nodeTitle = ref(''), kind = ref('grade'), parent = ref(''), stableCode = ref(''), expected = ref<number | null>(null), skillId = ref('');
const error = ref(''), message = ref('');

const iranSystem = computed(() => systems.value.find((item) => item.code === 'ir'));
const columns = [
  { name: 'title', label: 'نظام آموزشی', field: 'title', align: 'left' as const },
  { name: 'code', label: 'کد', field: 'code', align: 'right' as const },
  { name: 'locale', label: 'زبان', field: 'locale', align: 'right' as const },
  { name: 'actions', label: 'عملیات', field: 'id', align: 'left' as const },
];
const types = [{ label: 'پایه', value: 'grade' }, { label: 'رشته', value: 'track' }, { label: 'درس', value: 'subject' }, { label: 'فصل', value: 'chapter' }, { label: 'مبحث', value: 'topic' }, { label: 'مهارت', value: 'skill' }, { label: 'زیرمهارت', value: 'subskill' }];
const allowed: Record<string, string[]> = { grade: [], track: ['grade'], subject: ['grade', 'track'], chapter: ['subject'], topic: ['chapter'], skill: ['topic'], subskill: ['skill'] };
const isSkill = computed(() => kind.value === 'skill' || kind.value === 'subskill');
const draft = computed(() => versions.value.some((item) => item.id === version.value && !item.published_at));
const parents = computed(() => nodes.value.filter((item) => allowed[kind.value]?.includes(item.kind)).map((item) => ({ id: item.id, title: path(item) })));

function path(node: Node): string { const parentNode = nodes.value.find((item) => item.id === node.parent_id); return parentNode ? `${path(parentNode)} / ${node.title}` : node.title; }
async function run(action: () => Promise<void>) { if (session.busy) return; session.busy = true; error.value = ''; message.value = ''; try { await action(); } catch (e) { error.value = e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.'; } finally { session.busy = false; } }
async function load() { systems.value = await collectPages<Title>(api, 'education-systems'); grades.value = await api<Grade[]>('grades'); subjects.value = (await Promise.all(grades.value.map((grade) => api<Subject[]>(`grades/${grade.id}/subjects`)))).flat(); await sync(); }
async function sync() { system.value = typeof route.params.id === 'string' && route.path.includes('/versions') ? route.params.id : ''; version.value = ''; versions.value = []; nodes.value = []; versionForm.value = false; nodeForm.value = false; if (system.value) { await loadVersions(); if (typeof route.params.version === 'string') { version.value = route.params.version; await loadNodes(); } } }
watch(() => route.fullPath, () => void run(sync));
let initialized = false;
watch(() => session.busy, (busy) => { if (!busy && !session.busy && !initialized) { initialized = true; void run(load); } }, { immediate: true });
async function loadVersions() { versions.value = await collectPages<Version>(api, `education-systems/${system.value}/versions`); }
function selectSystem(id: string) { void router.push(`/education-systems/${id}/versions`); }
async function loadNodes() { nodes.value = await collectPages<Node>(api, `curriculum-versions/${version.value}/nodes`); }
function selectVersion(id: string) { void router.push(`/education-systems/${system.value}/versions/${id}/nodes`); }
function subjectForParent(parentId: string): number | null {
  let current = nodes.value.find((item) => item.id === parentId);
  while (current) {
    if (current.kind === 'subject') {
      const gradeNode = nodes.value.find((item) => item.id === current?.parent_id && item.kind === 'grade');
      const grade = grades.value.find((item) => item.title === gradeNode?.title);
      const subject = subjects.value.find((item) => item.grade_id === grade?.id && item.title === current?.title);
      return subject?.id || null;
    }
    current = nodes.value.find((item) => item.id === current?.parent_id);
  }
  return null;
}
function createVersion() { void run(async () => { await api(`education-systems/${system.value}/versions${editVersion.value ? `/${editVersion.value}` : ''}`, editVersion.value ? 'PATCH' : 'POST', { title: versionTitle.value }); versionTitle.value = ''; versionForm.value = false; editVersion.value = ''; await loadVersions(); message.value = 'نسخه برنامه درسی ذخیره شد.'; }); }
function deleteVersion(id: string) { if (window.confirm('پیش‌نویس خالی حذف شود؟')) void run(async () => { await api(`education-systems/${system.value}/versions/${id}`, 'DELETE'); await loadVersions(); }); }
function deleteNode(id: string) { if (window.confirm('گره حذف شود؟')) void run(async () => { await api(`curriculum-versions/${version.value}/nodes/${id}`, 'DELETE'); await loadNodes(); }); }
function createNode() { void run(async () => {
  if (editNode.value) { await api(`curriculum-versions/${version.value}/nodes/${editNode.value}`, 'PATCH', { title: nodeTitle.value }); editNode.value = ''; nodeForm.value = false; await loadNodes(); return; }
  if (isSkill.value && !skillId.value) { const subjectId = subjectForParent(parent.value); if (!subjectId) throw new Error('والد مهارت به یک درس معتبر متصل نیست.'); const skill = await api<{ id: string }>(`education-systems/${system.value}/skills`, 'POST', { stable_code: stableCode.value, subject_id: subjectId, title: nodeTitle.value, expected_time_ms: expected.value == null || String(expected.value) === '' ? null : Number(expected.value) * 1000 }); skillId.value = skill.id; }
  await api(`curriculum-versions/${version.value}/nodes`, 'POST', { kind: kind.value, title: nodeTitle.value, parent_id: parent.value || null, skill_version_id: isSkill.value ? skillId.value : null, position: nodes.value.length });
  skillId.value = ''; nodeForm.value = false; nodeTitle.value = ''; stableCode.value = ''; expected.value = null; await loadNodes(); message.value = 'گره آموزشی ثبت شد.';
}); }
function publish() { if (!window.confirm('پس از انتشار این نسخه قابل تغییر نیست. منتشر شود؟')) return; void run(async () => { await api(`curriculum-versions/${version.value}/publish`, 'POST'); await loadVersions(); message.value = 'نسخه برنامه درسی منتشر شد.'; }); }
</script>

<template>
  <q-card flat bordered class="q-pa-md q-mt-md curriculum-editor">
    <div class="table-heading"><h2 class="text-h6 q-ma-none">برنامه درسی و مهارت‌ها</h2><div class="table-actions"><q-btn flat round dense icon="refresh" aria-label="تازه‌سازی برنامه درسی" :disable="session.busy" @click="run(load)"><q-tooltip>تازه‌سازی</q-tooltip></q-btn></div></div>
    <p>در نسخه فعلی، نظام آموزشی ایران ثابت است؛ نسخه‌های برنامه درسی و ساختار آن از پایه تا مهارت قابل مدیریت‌اند.</p>
    <q-banner v-if="error" class="bg-orange-1 q-mb-md" role="alert">{{ error }}</q-banner>
    <q-banner v-if="message" class="bg-green-1 q-mb-md" role="status">{{ message }}</q-banner>
    <template v-if="!system">
      <q-banner class="bg-blue-1 q-my-md">نظام آموزشی ایران با کد <span dir="ltr">ir</span> و زبان <span dir="ltr">fa</span> در سیستم فعال است. افزودن نظام دیگر در این نسخه لازم نیست.</q-banner>
      <q-table flat dense separator="cell" :columns="columns" :rows="iranSystem ? [iranSystem] : []" :pagination="{ rowsPerPage: 15 }" :rows-per-page-options="[15, 30, 50]" row-key="id" no-data-label="نظام آموزشی ایران هنوز seed نشده است">
        <template #body-cell-actions="props"><q-td :props="props"><q-btn flat color="primary" label="نسخه‌ها" :disable="session.busy" @click="selectSystem(props.row.id)" /></q-td></template>
      </q-table>
    </template>
    <template v-else>
      <q-btn flat label="بازگشت به نظام آموزشی ایران" to="/education-systems" />
      <template v-if="!version">
        <h3 class="text-h6">نسخه‌های برنامه درسی ایران</h3>
        <q-btn color="primary" label="افزودن نسخه" @click="versionForm = true; editVersion = ''; versionTitle = ''" />
        <q-form v-if="versionForm" class="form-grid q-my-md" @submit="createVersion"><q-input v-model="versionTitle" outlined label="عنوان نسخه" required /><div class="form-actions"><q-btn type="submit" color="primary" label="ذخیره" :disable="session.busy" /><q-btn flat label="لغو" @click="versionForm = false" /></div></q-form>
        <q-table flat dense separator="cell" :rows="versions" :pagination="{ rowsPerPage: 15 }" :rows-per-page-options="[15, 30, 50]" row-key="id" :columns="[{ name: 'title', label: 'عنوان', field: 'title', align: 'left' }, { name: 'version', label: 'نسخه', field: 'version', align: 'right' }, { name: 'actions', label: 'عملیات', field: 'id', align: 'left' }]">
          <template #body-cell-actions="props"><q-td :props="props"><q-btn flat label="گره‌ها" @click="selectVersion(props.row.id)" /><q-btn flat color="primary" label="ویرایش" :disable="!!props.row.published_at" @click="versionForm = true; editVersion = props.row.id; versionTitle = props.row.title" /><q-btn flat color="negative" label="حذف" :disable="!!props.row.published_at" @click="deleteVersion(props.row.id)" /></q-td></template>
        </q-table>
      </template>
      <template v-if="version">
        <q-btn flat label="بازگشت به نسخه‌ها" :to="`/education-systems/${system}/versions`" />
        <h3 class="text-h6">گره‌های آموزشی</h3>
        <q-btn color="primary" label="افزودن گره" :disable="!draft" @click="nodeForm = true; editNode = ''; nodeTitle = ''" />
        <q-table flat dense separator="cell" :rows="nodes" :pagination="{ rowsPerPage: 15 }" :rows-per-page-options="[15, 30, 50]" :columns="[{ name: 'title', label: 'عنوان', field: 'title', align: 'left' }, { name: 'kind', label: 'نوع', field: 'kind', align: 'right' }, { name: 'actions', label: 'عملیات', field: 'id', align: 'left' }]" row-key="id">
          <template #body-cell-title="props"><q-td :props="props">{{ path(props.row) }}</q-td></template>
          <template #body-cell-actions="props"><q-td :props="props"><q-btn flat color="primary" label="ویرایش" :disable="!draft" @click="nodeForm = true; editNode = props.row.id; nodeTitle = props.row.title" /><q-btn flat color="negative" label="حذف" :disable="!draft" @click="deleteNode(props.row.id)" /></q-td></template>
        </q-table>
        <q-form v-if="draft && nodeForm" class="form-grid q-mt-md" @submit="createNode">
          <q-select v-if="!editNode" v-model="kind" outlined :options="types" emit-value map-options label="نوع گره" :disable="session.busy || !!skillId" @update:model-value="parent = ''" />
          <q-select v-if="!editNode && kind !== 'grade'" v-model="parent" outlined :options="parents" option-label="title" option-value="id" emit-value map-options label="والد" :disable="session.busy" />
          <q-input v-model="nodeTitle" outlined label="عنوان" maxlength="120" required :disable="!!skillId" />
          <template v-if="isSkill && !editNode"><q-input v-model="stableCode" outlined dir="ltr" label="شناسه پایدار مهارت (لاتین)" maxlength="120" required :disable="!!skillId" /><q-input v-model.number="expected" outlined type="number" label="زمان مورد انتظار (ثانیه؛ اختیاری)" min="1" max="3600" :disable="!!skillId" /></template>
          <p v-if="skillId" class="form-help">مهارت ذخیره شده است؛ برای اتصال آن، ثبت گره را دوباره بزنید.</p>
          <div class="form-actions"><q-btn color="primary" type="submit" label="ذخیره گره" :disable="session.busy || (!editNode && kind !== 'grade' && !parent)" /><q-btn flat label="لغو" @click="nodeForm = false" /></div>
        </q-form>
        <q-btn v-if="draft" color="positive" label="انتشار برنامه درسی" class="q-mt-md" :disable="session.busy || !nodes.some((item) => !!item.skill_version_id)" @click="publish" />
      </template>
    </template>
  </q-card>
</template>

<style scoped>
.form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; align-items: start; }
.form-actions { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
.form-help { grid-column: 1 / -1; margin: 0; }
</style>
