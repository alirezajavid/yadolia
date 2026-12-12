<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';

type Title = { id: string; title: string };
type ManagerUser = { id: string; name: string; username: string | null; active: boolean | number; manager_candidate: boolean; roles?: { role: string; school_name: string }[] };
type School = { id: string; active: boolean | number; name: string; slug: string; address: string | null; manager_id: string | null; manager_name: string | null; grade_ids: string[]; plan_title: string | null; plan_kind: string | null; subscription_state: string | null };
type Plan = { id: string; key: string; title: string; kind: string; max_classrooms: number | null; max_students_per_classroom: number | null };
type RequestRow = { id: string; state: string; school_name: string; contact_name: string; contact_phone: string | null; contact_email: string | null; message: string | null };

const session = useSessionStore();
const route = useRoute();
const router = useRouter();
const section = computed(() => route.path.split('/')[1] || 'schools');
const editing = computed(() => typeof route.params.id === 'string' ? route.params.id : '');
const form = computed(() => route.path.endsWith('/new') || route.path.endsWith('/edit'));
// In the RTL table theme, Quasar's alignment classes render these values on the opposite physical side.
const physicalLeftFields = new Set(['kind', 'key', 'slug', 'max_classrooms', 'max_students_per_classroom', 'contact_phone', 'contact_email', 'code', 'locale']);
const fields = (pairs: [string, string][]) => pairs.map(([name, label]) => ({ name, label, field: name, align: physicalLeftFields.has(name) ? 'right' as const : 'left' as const })).concat([{ name: 'actions', label: 'عملیات', field: 'id', align: 'left' as const }]);
const schoolColumns = fields([['name', 'نام مدرسه'], ['address', 'آدرس'], ['manager_name', 'مدیر مدرسه'], ['plan_title', 'پلن'], ['active', 'فعال']]);
const planColumns = fields([['title', 'عنوان'], ['kind', 'نوع'], ['max_classrooms', 'سقف کلاس'], ['max_students_per_classroom', 'سقف دانش‌آموز']]);
const requestColumns = fields([['school_name', 'مدرسه'], ['contact_name', 'مسئول'], ['contact_phone', 'تلفن'], ['contact_email', 'ایمیل'], ['message', 'پیام'], ['state', 'وضعیت']]);
const subjectColumns = fields([['title', 'درس']]);

const schools = ref<School[]>([]), plans = ref<Plan[]>([]), requests = ref<RequestRow[]>([]), grades = ref<Title[]>([]), subjects = ref<Title[]>([]), managerUsers = ref<ManagerUser[]>([]), managerOptions = ref<ManagerUser[]>([]);
const name = ref(''), slug = ref(''), address = ref(''), active = ref(true), managerMode = ref<'existing' | 'new'>('existing'), managerId = ref(''), gradeIds = ref<string[]>([]);
const manager = reactive({ first_name: '', last_name: '', national_id: '', mobile: '', username: '', password: '' });
const planTitle = ref(''), planKey = ref(''), maxClasses = ref<number | null>(null), maxStudents = ref<number | null>(null), schoolId = ref(''), planId = ref(''), gradeId = ref(''), subject = ref('');
const error = ref(''), message = ref('');

function newRow() { void router.push({ path: `/${section.value}/new`, query: section.value === 'subjects' ? { grade: gradeId.value } : {} }); }
function editRow(id: string) { void router.push({ path: `/${section.value}/${id}/edit`, query: section.value === 'subjects' ? { grade: gradeId.value } : {} }); }
function resetSchoolForm() { name.value = ''; slug.value = ''; address.value = ''; active.value = true; managerMode.value = 'existing'; managerId.value = ''; gradeIds.value = []; Object.assign(manager, { first_name: '', last_name: '', national_id: '', mobile: '', username: '', password: '' }); }
function fill() {
  if (section.value === 'schools' && editing.value) { const school = schools.value.find((row) => row.id === editing.value); name.value = school?.name || ''; slug.value = school?.slug || ''; address.value = school?.address || ''; active.value = school ? !!Number(school.active) : true; managerId.value = school?.manager_id || ''; gradeIds.value = school?.grade_ids || []; }
  else if (section.value === 'schools' && !editing.value) resetSchoolForm();
  const plan = plans.value.find((row) => row.id === editing.value); const currentSubject = subjects.value.find((row) => row.id === editing.value); planTitle.value = plan?.title || ''; planKey.value = plan?.key || ''; maxClasses.value = plan?.max_classrooms ?? null; maxStudents.value = plan?.max_students_per_classroom ?? null; subject.value = currentSubject?.title || '';
}
function filterManagers(value: string, update: (callback: () => void) => void) { update(() => { const query = value.trim().toLocaleLowerCase(); managerOptions.value = query ? managerUsers.value.filter((user) => `${user.name} ${user.username || ''}`.toLocaleLowerCase().includes(query)) : managerUsers.value; }); }
async function run(action: () => Promise<void>) { if (session.busy) return; session.busy = true; error.value = ''; message.value = ''; try { await action(); } catch (e) { error.value = e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.'; } finally { session.busy = false; } }
async function load() {
  const [schoolRows, planRows, requestRows, gradeRows, users] = await Promise.all([collectPages<School>(api, 'schools'), collectPages<Plan>(api, 'plans'), collectPages<RequestRow>(api, 'school-requests'), api<Title[]>('grades'), collectPages<ManagerUser>(api, 'users?role=manager')]);
  schools.value = schoolRows; plans.value = planRows; requests.value = requestRows; grades.value = gradeRows; managerUsers.value = users; managerOptions.value = users;
  if (section.value === 'subjects' && typeof route.query.grade === 'string') { gradeId.value = route.query.grade; subjects.value = await api<Title[]>(`grades/${gradeId.value}/subjects`); }
  fill(); const request = requests.value.find((row) => row.id === route.query.request); if (request && section.value === 'schools' && !editing.value) name.value = request.school_name;
}
let initialized = false;
watch(() => session.busy, (busy) => { if (!busy && !session.busy && !initialized) { initialized = true; void run(load); } }, { immediate: true });
watch(() => route.fullPath, () => { fill(); });
async function remove(id: string) { const prompt = section.value === 'schools' ? 'مدرسه غیرفعال شود؟ اطلاعات مدرسه حفظ می‌شود.' : section.value === 'school-requests' ? 'درخواست بسته شود؟' : 'این مورد حذف شود؟'; if (!window.confirm(prompt)) return; await run(async () => { await api(section.value === 'subjects' ? `grades/${gradeId.value}/subjects/${id}` : `${section.value}/${id}`, 'DELETE'); await load(); if (gradeId.value) subjects.value = await api<Title[]>(`grades/${gradeId.value}/subjects`); message.value = 'عملیات انجام شد.'; }); }
function createSchool() { void run(async () => { if (editing.value) { const payload: Record<string, unknown> = { name: name.value, address: address.value, grade_ids: gradeIds.value, active: active.value }; if (managerId.value) payload.manager_id = managerId.value; await api(`schools/${editing.value}`, 'PATCH', payload); await load(); await router.push('/schools'); return; } const payload: Record<string, unknown> = { name: name.value, slug: slug.value, address: address.value, grade_ids: gradeIds.value }; if (managerMode.value === 'existing') payload.manager_id = managerId.value; else payload.manager = { ...manager, national_id: manager.national_id.trim(), mobile: manager.mobile.trim(), username: manager.username.trim().toLocaleLowerCase() }; await api('schools', 'POST', payload); message.value = 'مدرسه با موفقیت ساخته شد.'; await load(); await router.push('/schools'); }); }
function createPlan() { void run(async () => { await api(editing.value ? `plans/${editing.value}` : 'plans', editing.value ? 'PATCH' : 'POST', { title: planTitle.value, key: planKey.value, max_classrooms: maxClasses.value == null || String(maxClasses.value) === '' ? null : Number(maxClasses.value), max_students_per_classroom: maxStudents.value == null || String(maxStudents.value) === '' ? null : Number(maxStudents.value) }); planTitle.value = ''; planKey.value = ''; maxClasses.value = null; maxStudents.value = null; message.value = 'پلن ذخیره شد.'; plans.value = await collectPages<Plan>(api, 'plans'); await router.push('/plans'); }); }
function activatePlan() { if (!window.confirm('پلن فعال قبلی مدرسه جایگزین می‌شود. مطمئن هستید؟')) return; void run(async () => { await api(`schools/${schoolId.value}/subscription`, 'POST', { plan_id: planId.value }); message.value = 'پلن مدرسه فعال شد.'; schools.value = await collectPages<School>(api, 'schools'); }); }
function selectGrade(id: string) { void router.replace({ path: '/subjects', query: { grade: id } }); gradeId.value = id; subjects.value = []; if (id) void run(async () => { subjects.value = await api<Title[]>(`grades/${id}/subjects`); }); }
function createSubject() { void run(async () => { await api(`grades/${gradeId.value}/subjects${editing.value ? `/${editing.value}` : ''}`, editing.value ? 'PATCH' : 'POST', { title: subject.value }); subject.value = ''; subjects.value = await api<Title[]>(`grades/${gradeId.value}/subjects`); message.value = 'درس ذخیره شد.'; await router.push({ path: '/subjects', query: { grade: gradeId.value } }); }); }
function chooseRequest(request: RequestRow) { void router.push({ path: '/schools/new', query: { request: request.id } }); }
</script>

<template>
  <q-card flat bordered class="q-pa-md">
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner><q-banner v-if="message" class="bg-green-1" role="status">{{ message }}</q-banner>
    <div v-if="form" class="q-mb-md"><q-btn flat icon="arrow_back" label="بازگشت" :to="{ path: `/${section}`, query: section === 'subjects' ? { grade: gradeId } : {} }" :disable="session.busy" /></div>
    <template v-if="section === 'school-requests'"><div class="table-heading"><h2 class="text-h6 q-ma-none">درخواست‌های مدارس</h2><q-btn flat round dense icon="refresh" aria-label="تازه‌سازی درخواست‌ها" :disable="session.busy" @click="run(load)"><q-tooltip>تازه‌سازی</q-tooltip></q-btn></div><q-table flat dense separator="cell" :rows="requests" :columns="requestColumns" :pagination="{ rowsPerPage: 15 }" :rows-per-page-options="[15, 30, 50]" row-key="id" no-data-label="درخواستی ثبت نشده است"><template #body-cell-actions="props"><q-td :props="props"><q-btn flat color="primary" icon="add_business" label="ثبت مدرسه" :disable="props.row.state === 'closed'" @click="chooseRequest(props.row)" /><q-btn flat color="negative" icon="close" label="بستن درخواست" :disable="session.busy || props.row.state === 'closed'" @click="remove(props.row.id)" /></q-td></template></q-table></template>
    <template v-if="section === 'schools'">
      <div v-if="!form" class="table-heading"><h2 class="text-h6 q-ma-none">مدارس</h2><div class="table-actions"><q-btn color="primary" icon="add" label="افزودن مدرسه" @click="newRow" /><q-btn flat round dense icon="refresh" aria-label="تازه‌سازی مدارس" :disable="session.busy" @click="run(load)"><q-tooltip>تازه‌سازی</q-tooltip></q-btn></div></div>
      <template v-if="!form"><q-table flat dense separator="cell" :rows="schools" :columns="schoolColumns" :pagination="{ rowsPerPage: 15 }" :rows-per-page-options="[15, 30, 50]" row-key="id" no-data-label="مدرسه‌ای ثبت نشده است"><template #body-cell-active="props"><q-td :props="props">{{ Number(props.row.active) ? 'فعال' : 'غیرفعال' }}</q-td></template><template #body-cell-actions="props"><q-td :props="props"><q-btn flat round color="primary" icon="edit" :aria-label="`ویرایش ${props.row.name}`" @click="editRow(props.row.id)" /><q-tooltip>ویرایش مدرسه</q-tooltip><q-btn flat round color="negative" icon="block" :aria-label="`غیرفعال‌سازی ${props.row.name}`" :disable="session.busy || !Number(props.row.active)" @click="remove(props.row.id)" /><q-tooltip>غیرفعال‌سازی</q-tooltip></q-td></template></q-table></template>
      <q-form v-else class="admin-form q-gutter-lg" @submit="createSchool">
        <section class="form-section">
          <h2 class="text-subtitle1 q-mt-none">اطلاعات مدرسه</h2>
          <div class="form-grid">
            <q-input v-model="name" outlined label="نام مدرسه" required maxlength="120" />
            <q-input v-model="slug" outlined label="شناسه لاتین مدرسه" dir="ltr" :readonly="!!editing" required maxlength="80" />
            <q-select v-model="gradeIds" outlined multiple use-chips :options="grades" option-label="title" option-value="id" emit-value map-options label="پایه‌های تحصیلی مدرسه" required />
            <q-input v-model="address" class="form-field-full" outlined type="textarea" label="آدرس مدرسه" required maxlength="500" autogrow />
          </div>
        </section>
        <section v-if="!editing" class="form-section">
          <h2 class="text-subtitle1 q-mt-none">مدیر مدرسه</h2>
          <q-btn-toggle v-model="managerMode" class="manager-mode-toggle full-width q-mb-md" spread unelevated toggle-color="primary" :options="[{ label: 'انتخاب مدیر موجود', value: 'existing' }, { label: 'ساخت مدیر جدید', value: 'new' }]" />
          <q-select v-if="managerMode === 'existing'" v-model="managerId" outlined use-input input-debounce="0" :options="managerOptions" option-label="name" option-value="id" emit-value map-options label="مدیر مدرسه" :disable="session.busy" required @filter="filterManagers"><template #option="props"><q-item v-bind="props.itemProps"><q-item-section><q-item-label>{{ props.opt.name }}</q-item-label><q-item-label caption dir="ltr">{{ props.opt.username || 'بدون نام کاربری' }}</q-item-label></q-item-section></q-item></template></q-select>
          <template v-if="managerMode === 'new'">
            <div class="text-subtitle2 q-mb-md">مشخصات مدیر جدید</div>
            <div class="form-grid">
              <q-input v-model="manager.first_name" outlined label="نام" required maxlength="60" />
              <q-input v-model="manager.last_name" outlined label="نام خانوادگی" required maxlength="60" />
              <q-input v-model="manager.national_id" outlined label="کد ملی" dir="ltr" required maxlength="10" />
              <q-input v-model="manager.mobile" outlined label="موبایل" dir="ltr" required maxlength="11" />
              <q-input v-model="manager.username" outlined label="نام کاربری یکتا" dir="ltr" required maxlength="80" />
              <q-input v-model="manager.password" outlined type="password" label="رمز عبور مدیر" dir="ltr" autocomplete="new-password" required minlength="12" maxlength="72" />
            </div>
          </template>
        </section>
        <section v-else class="form-section"><q-toggle v-model="active" label="مدرسه فعال" /></section>
        <div class="form-actions"><q-btn color="primary" icon="save" label="ذخیره مدرسه" type="submit" :disable="session.busy || (managerMode === 'existing' && !managerId)" /></div>
      </q-form>
    </template>
    <template v-if="section === 'plans'"><div v-if="!form" class="table-heading"><h2 class="text-h6 q-ma-none">پلن‌های اشتراک</h2><div class="table-actions"><q-btn color="primary" icon="add" label="افزودن پلن" @click="newRow" /><q-btn flat round dense icon="refresh" aria-label="تازه‌سازی پلن‌ها" :disable="session.busy" @click="run(load)"><q-tooltip>تازه‌سازی</q-tooltip></q-btn></div></div><template v-if="!form"><q-table flat dense separator="cell" :rows="plans" :columns="planColumns" :pagination="{ rowsPerPage: 15 }" :rows-per-page-options="[15, 30, 50]" row-key="id"><template #body-cell-actions="props"><q-td :props="props"><q-btn flat round color="primary" icon="edit" aria-label="ویرایش پلن" :disable="props.row.kind === 'trial'" @click="editRow(props.row.id)" /><q-btn flat round color="negative" icon="delete" aria-label="حذف پلن" :disable="props.row.kind === 'trial' || session.busy" @click="remove(props.row.id)" /></q-td></template></q-table><q-form class="q-gutter-md" @submit="activatePlan"><q-select v-model="schoolId" outlined :options="schools" option-label="name" option-value="id" emit-value map-options label="مدرسه" /><q-select v-model="planId" outlined :options="plans.filter((plan) => plan.kind === 'paid')" option-label="title" option-value="id" emit-value map-options label="پلن خریداری‌شده" /><q-btn type="submit" color="primary" label="فعال‌سازی پلن پس از تأیید خرید" :disable="session.busy || !schoolId || !planId" /></q-form></template><q-form v-else class="q-gutter-md" @submit="createPlan"><q-input v-model="planTitle" outlined label="نام پلن" required /><q-input v-model="planKey" outlined label="شناسه لاتین پلن" dir="ltr" :readonly="!!editing" required /><q-input v-model.number="maxClasses" outlined type="number" min="1" max="100000" label="سقف کلاس‌ها (خالی = نامحدود)" /><q-input v-model.number="maxStudents" outlined type="number" min="1" max="100000" label="سقف دانش‌آموز هر کلاس (خالی = نامحدود)" /><q-btn type="submit" label="ذخیره پلن" color="primary" icon="save" :disable="session.busy" /></q-form></template>
    <template v-if="section === 'subjects'"><div class="table-heading"><h2 class="text-h6 q-ma-none">دروس پایه‌های تحصیلی</h2><div class="table-actions"><q-btn class="q-mt-md" color="primary" icon="add" label="افزودن درس" :disable="!gradeId" @click="newRow" /><q-btn flat round dense icon="refresh" aria-label="تازه‌سازی دروس" :disable="session.busy" @click="run(load)"><q-tooltip>تازه‌سازی</q-tooltip></q-btn></div></div><q-select :model-value="gradeId" outlined :options="grades" option-label="title" option-value="id" emit-value map-options label="پایه" :disable="session.busy || form" @update:model-value="selectGrade" /><template v-if="!form"><q-table flat dense separator="cell" :rows="subjects" :columns="subjectColumns" :pagination="{ rowsPerPage: 15 }" :rows-per-page-options="[15, 30, 50]" row-key="id"><template #body-cell-actions="props"><q-td :props="props"><q-btn flat round color="primary" icon="edit" aria-label="ویرایش درس" @click="editRow(props.row.id)" /><q-btn flat round color="negative" icon="delete" aria-label="حذف درس" :disable="session.busy" @click="remove(props.row.id)" /></q-td></template></q-table></template><q-form v-else class="q-gutter-md q-mt-md" @submit="createSubject"><q-input v-model="subject" outlined label="نام درس" required maxlength="100" /><q-btn type="submit" color="primary" icon="save" label="ذخیره درس" :disable="session.busy || !gradeId" /></q-form></template>
  </q-card>
</template>

<style scoped>
.form-section { padding: 18px; border: 1px solid var(--q-separator-color); border-radius: 12px; }
.form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 16px; align-items: start; }
.form-field-full { grid-column: 1 / -1; }
.form-actions { display: flex; flex-wrap: wrap; gap: 12px 24px; align-items: center; }
.manager-mode-toggle { max-width: 720px; }
@media (max-width: 599px) { .form-section { padding: 12px; } .form-grid { grid-template-columns: minmax(0, 1fr); } }
</style>
