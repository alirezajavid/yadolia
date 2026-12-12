<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';

type Role = { role: string; school_id: string; school_name: string };
type School = { id: string; name: string };
type User = { id: string; name: string; first_name: string | null; last_name: string | null; username: string | null; national_id: string | null; mobile: string | null; active: boolean | number; super_admin: boolean | number; manager_candidate: boolean | number; roles: Role[] };

const session = useSessionStore();
const rows = ref<User[]>([]), schools = ref<School[]>([]);
const form = ref(false), editing = ref<User | null>(null), search = ref(''), error = ref(''), message = ref('');
const roleFilter = ref('all');
const firstName = ref(''), lastName = ref(''), username = ref(''), nationalId = ref(''), mobile = ref(''), password = ref('');
const active = ref(true), superAdmin = ref(false), managerCandidate = ref(false), roleSchool = ref(''), roleName = ref('teacher');
const columns = [
  { name: 'name', label: 'نام', field: 'name', align: 'right' as const },
  { name: 'username', label: 'نام کاربری', field: 'username', align: 'right' as const },
  { name: 'mobile', label: 'موبایل', field: 'mobile', align: 'right' as const },
  { name: 'roles', label: 'نقش‌ها و مدارس', field: 'roles', align: 'right' as const },
  { name: 'status', label: 'وضعیت', field: 'active', align: 'right' as const },
  { name: 'actions', label: 'عملیات', field: 'id', align: 'right' as const },
];
const roleLabels: Record<string, string> = { admin: 'ادمین سامانه', manager: 'مدیر مدرسه', teacher: 'معلم', parent: 'والد', student: 'دانش‌آموز', manager_candidate: 'قابل انتصاب به‌عنوان مدیر مدرسه' };
const roleOrder: Record<string, number> = { admin: 0, manager: 1, teacher: 2, parent: 3, student: 4 };
const roleFilterOptions = [
  { label: 'همه نقش‌ها', value: 'all' },
  { label: 'ادمین سامانه', value: 'admin' },
  { label: 'مدیر مدرسه', value: 'manager' },
  { label: 'معلم', value: 'teacher' },
  { label: 'والد', value: 'parent' },
  { label: 'دانش‌آموز', value: 'student' },
  { label: 'قابل انتصاب به‌عنوان مدیر مدرسه', value: 'manager_candidate' },
];
function displayRoleName(role: string) { return roleLabels[role] || role; }
function rowRoles(row: User) { return [...(row.roles || [])].sort((a, b) => (roleOrder[a.role] ?? 99) - (roleOrder[b.role] ?? 99) || a.school_name.localeCompare(b.school_name, 'fa')); }
function roleKeys(row: User) { return [...(row.roles || []).map((role) => role.role), ...(Number(row.super_admin) ? ['admin'] : []), ...(Number(row.manager_candidate) ? ['manager_candidate'] : [])]; }
const filteredRows = computed(() => {
  const query = search.value.trim().toLocaleLowerCase();
  return rows.value.filter((row) => {
    const matchesQuery = !query || `${row.name} ${row.username || ''} ${row.mobile || ''}`.toLocaleLowerCase().includes(query);
    const matchesRole = roleFilter.value === 'all' || roleKeys(row).includes(roleFilter.value);
    return matchesQuery && matchesRole;
  });
});
const schoolOptions = computed(() => schools.value.map((school) => ({ label: school.name, value: school.id })));
const roleOptions = [{ label: 'معلم', value: 'teacher' }, { label: 'والد', value: 'parent' }, { label: 'دانش‌آموز', value: 'student' }];
const isSchoolManager = computed(() => !!editing.value?.roles.some((role) => role.role === 'manager'));

function resetForm() { editing.value = null; firstName.value = ''; lastName.value = ''; username.value = ''; nationalId.value = ''; mobile.value = ''; password.value = ''; active.value = true; superAdmin.value = false; managerCandidate.value = false; roleSchool.value = ''; form.value = true; }
function editRow(row: User) { editing.value = row; firstName.value = row.first_name || row.name.split(' ')[0] || ''; lastName.value = row.last_name || row.name.split(' ').slice(1).join(' '); username.value = row.username || ''; nationalId.value = row.national_id || ''; mobile.value = row.mobile || ''; password.value = ''; active.value = !!Number(row.active); managerCandidate.value = !!Number(row.manager_candidate); superAdmin.value = !!Number(row.super_admin) && !row.roles.some((role) => role.role === 'manager'); roleSchool.value = ''; form.value = true; }
function setManagerCandidate(value: boolean) { managerCandidate.value = value; if (value) superAdmin.value = false; }
function closeForm() { form.value = false; editing.value = null; }
async function run(action: () => Promise<void>) { if (session.busy) return; session.busy = true; error.value = ''; message.value = ''; try { await action(); } catch (e) { error.value = e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.'; } finally { session.busy = false; } }
async function load() { await run(async () => { [rows.value, schools.value] = await Promise.all([collectPages<User>(api, 'users'), collectPages<School>(api, 'schools')]); }); }
function payload() { return { first_name: firstName.value.trim(), last_name: lastName.value.trim(), username: username.value.trim().toLocaleLowerCase(), national_id: nationalId.value.trim() || null, mobile: mobile.value.trim() || null, password: password.value || null, active: active.value, super_admin: superAdmin.value, manager_candidate: managerCandidate.value }; }
async function save() { await run(async () => { await api(editing.value ? `users/${editing.value.id}` : 'users', editing.value ? 'PATCH' : 'POST', payload()); message.value = editing.value ? 'کاربر ذخیره شد.' : 'کاربر ساخته شد.'; closeForm(); rows.value = await collectPages<User>(api, 'users'); }); }
async function disable(row: User) { if (!window.confirm(`حساب «${row.name}» غیرفعال شود؟ سوابق او حفظ می‌شود.`)) return; await run(async () => { await api(`users/${row.id}`, 'DELETE'); message.value = 'حساب غیرفعال شد و سوابق آن باقی ماند.'; rows.value = await collectPages<User>(api, 'users'); }); }
async function addRole() { if (!editing.value || !roleSchool.value) return; await run(async () => { const userId = editing.value?.id; await api(`users/${userId}/roles`, 'POST', { school_id: roleSchool.value, role: roleName.value }); message.value = 'نقش اضافه شد.'; rows.value = await collectPages<User>(api, 'users'); editing.value = rows.value.find((row) => row.id === userId) || editing.value; }); }
async function removeRole(user: User, role: Role) { if (!window.confirm(`نقش «${role.role}» از مدرسهٔ «${role.school_name}» حذف شود؟`)) return; await run(async () => { await api(`users/${user.id}/roles/${role.school_id}/${role.role}`, 'DELETE'); message.value = 'نقش حذف شد.'; rows.value = await collectPages<User>(api, 'users'); if (editing.value?.id === user.id) editing.value = rows.value.find((row) => row.id === user.id) || editing.value; }); }
onMounted(() => { void load(); });
</script>

<template>
  <q-card flat bordered class="q-pa-md admin-form-card">
    <q-banner v-if="error" class="bg-orange-1 q-mb-md" role="alert">{{ error }}</q-banner>
    <q-banner v-if="message" class="bg-green-1 q-mb-md" role="status">{{ message }}</q-banner>
    <template v-if="!form">
      <div class="row items-center q-col-gutter-md q-mb-md"><div class="col-12 col-sm"><h1 class="text-h6 q-ma-none">مدیریت کاربران و نقش‌ها</h1></div><div class="col-12 col-md-4"><q-input v-model="search" dense outlined clearable label="جستجوی نام، نام کاربری یا موبایل" /></div><div class="col-12 col-md-3"><q-select v-model="roleFilter" dense outlined emit-value map-options :options="roleFilterOptions" label="فیلتر بر اساس نقش" /></div><div class="col-auto"><q-btn color="primary" icon="person_add" label="کاربر جدید" :disable="session.busy" @click="resetForm" /></div><div class="col-auto"><q-btn flat round dense icon="refresh" aria-label="تازه‌سازی" :disable="session.busy" @click="load"><q-tooltip>تازه‌سازی فهرست کاربران</q-tooltip></q-btn></div></div>
      <q-table flat dense separator="cell" :rows="filteredRows" :columns="columns" row-key="id" no-data-label="کاربری پیدا نشد">
        <template #body-cell-roles="props"><q-td :props="props"><div v-if="Number(props.row.super_admin)"><q-chip dense color="deep-purple-1" text-color="deep-purple-10">ادمین سامانه</q-chip></div><div v-if="Number(props.row.manager_candidate)"><q-chip dense color="blue-grey-1" text-color="blue-grey-10">قابل انتصاب به‌عنوان مدیر مدرسه</q-chip></div><div v-for="role in rowRoles(props.row)" :key="`${role.school_id}-${role.role}`" class="row items-center no-wrap q-gutter-xs"><q-chip dense color="grey-2" text-color="grey-10">{{ displayRoleName(role.role) }} · {{ role.school_name }}</q-chip><q-btn v-if="['teacher', 'parent', 'student'].includes(role.role)" flat round dense color="negative" icon="remove_circle" :aria-label="`حذف نقش ${displayRoleName(role.role)} از ${role.school_name}`" @click="removeRole(props.row, role)" /></div></q-td></template>
        <template #body-cell-status="props"><q-td :props="props">{{ Number(props.row.active) ? 'فعال' : 'غیرفعال' }}</q-td></template>
        <template #body-cell-actions="props"><q-td :props="props"><q-btn flat round color="primary" icon="edit" :aria-label="`ویرایش ${props.row.name}`" @click="editRow(props.row)" /><q-tooltip>ویرایش کاربر</q-tooltip><q-btn flat round color="negative" icon="person_off" :aria-label="`غیرفعال‌سازی ${props.row.name}`" :disable="session.busy || !Number(props.row.active)" @click="disable(props.row)" /><q-tooltip>غیرفعال‌سازی</q-tooltip></q-td></template>
      </q-table>
    </template>
    <template v-else>
      <div class="row items-center justify-between q-mb-md"><h1 class="text-h6 q-ma-none">{{ editing ? 'ویرایش کاربر' : 'ساخت کاربر' }}</h1><q-btn flat icon="arrow_back" label="بازگشت" @click="closeForm" /></div>
      <q-form class="admin-form q-gutter-lg" @submit="save">
        <section class="form-section">
          <h2 class="text-subtitle1 q-mt-none">اطلاعات هویتی و ورود</h2>
          <div class="form-grid">
            <q-input v-model="firstName" outlined label="نام" required maxlength="60" />
            <q-input v-model="lastName" outlined label="نام خانوادگی" required maxlength="60" />
            <q-input v-model="username" outlined label="نام کاربری یکتا" dir="ltr" required maxlength="80" />
            <q-input v-model="password" outlined type="password" :label="editing ? 'رمز جدید (اختیاری)' : 'رمز عبور'" dir="ltr" autocomplete="new-password" :required="!editing" minlength="12" maxlength="72" />
            <q-input v-model="nationalId" outlined label="کد ملی" dir="ltr" maxlength="10" />
            <q-input v-model="mobile" outlined label="موبایل" dir="ltr" maxlength="11" />
          </div>
        </section>
        <section class="form-section">
          <h2 class="text-subtitle1 q-mt-none">دسترسی و وضعیت</h2>
          <div class="form-checks"><q-checkbox :model-value="managerCandidate" label="قابل انتخاب به‌عنوان مدیر مدرسه" @update:model-value="setManagerCandidate" /><q-checkbox v-model="superAdmin" label="ادمین سامانه" :disable="managerCandidate || isSchoolManager" /><q-checkbox v-model="active" label="حساب فعال" /></div>
          <q-banner v-if="managerCandidate || isSchoolManager" class="bg-blue-1 q-mt-md">مدیر مدرسه فقط به پنل مدرسه دسترسی دارد و نمی‌تواند ادمین سامانه باشد.</q-banner>
          <q-banner class="bg-blue-1 q-mt-md">حذف فیزیکی انجام نمی‌شود؛ غیرفعال‌سازی سوابق و روابط کاربر را حفظ می‌کند.</q-banner>
        </section>
        <div class="form-actions"><q-btn color="primary" icon="save" label="ذخیره کاربر" type="submit" :disable="session.busy" /></div>
      </q-form>
      <section v-if="editing" class="form-section q-mt-lg">
        <h2 class="text-subtitle1 q-mt-none">افزودن نقش مدرسه‌ای</h2>
        <div class="form-grid">
          <q-select v-model="roleSchool" outlined emit-value map-options :options="schoolOptions" label="مدرسه" />
          <q-select v-model="roleName" outlined emit-value map-options :options="roleOptions" label="نقش" />
        </div>
        <div class="form-actions q-mt-md"><q-btn color="secondary" icon="add_circle" label="افزودن نقش" :disable="session.busy || !roleSchool" @click="addRole" /></div>
      </section>
    </template>
  </q-card>
</template>

<style scoped>
.form-section { padding: 18px; border: 1px solid var(--q-separator-color); border-radius: 12px; }
.form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 16px; align-items: start; }
.form-checks, .form-actions { display: flex; flex-wrap: wrap; gap: 12px 24px; align-items: center; }
@media (max-width: 599px) { .form-section { padding: 12px; } .form-grid { grid-template-columns: minmax(0, 1fr); } }
</style>
