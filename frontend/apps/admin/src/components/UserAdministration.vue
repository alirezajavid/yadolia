<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';

type Role = { role: string; school_id: string; school_name: string };
type School = { id: string; name: string };
type User = { id: string; name: string; first_name: string | null; last_name: string | null; username: string | null; national_id: string | null; mobile: string | null; active: boolean | number; super_admin: boolean | number; manager_candidate: boolean | number; roles: Role[] };

const session = useSessionStore();
const rows = ref<User[]>([]);
const form = ref(false);
const editing = ref<User | null>(null);
const search = ref('');
const error = ref('');
const message = ref('');
const firstName = ref(''), lastName = ref(''), username = ref(''), nationalId = ref(''), mobile = ref(''), password = ref('');
const active = ref(true), superAdmin = ref(false), managerCandidate = ref(false);
const schools = ref<School[]>([]), roleSchool = ref(''), roleName = ref('teacher');
const columns = [
  { name: 'name', label: 'نام', field: 'name', align: 'right' as const },
  { name: 'username', label: 'نام کاربری', field: 'username', align: 'right' as const },
  { name: 'mobile', label: 'موبایل', field: 'mobile', align: 'right' as const },
  { name: 'roles', label: 'نقش‌ها و مدارس', field: 'roles', align: 'right' as const },
  { name: 'status', label: 'وضعیت', field: 'active', align: 'right' as const },
  { name: 'actions', label: 'عملیات', field: 'id', align: 'right' as const },
];
const filteredRows = computed(() => { const query = search.value.trim().toLocaleLowerCase(); return query ? rows.value.filter((row) => `${row.name} ${row.username || ''} ${row.mobile || ''}`.toLocaleLowerCase().includes(query)) : rows.value; });

function resetForm() { editing.value = null; firstName.value = ''; lastName.value = ''; username.value = ''; nationalId.value = ''; mobile.value = ''; password.value = ''; active.value = true; superAdmin.value = false; managerCandidate.value = false; form.value = true; }
function editRow(row: User) { editing.value = row; firstName.value = row.first_name || row.name.split(' ')[0] || ''; lastName.value = row.last_name || row.name.split(' ').slice(1).join(' '); username.value = row.username || ''; nationalId.value = row.national_id || ''; mobile.value = row.mobile || ''; password.value = ''; active.value = !!Number(row.active); superAdmin.value = !!Number(row.super_admin); managerCandidate.value = !!Number(row.manager_candidate); form.value = true; }
function closeForm() { form.value = false; editing.value = null; }
async function run(action: () => Promise<void>) { if (session.busy) return; session.busy = true; error.value = ''; message.value = ''; try { await action(); } catch (e) { error.value = e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.'; } finally { session.busy = false; } }
async function load() { await run(async () => { [rows.value, schools.value] = await Promise.all([collectPages<User>(api, 'users'), collectPages<School>(api, 'schools')]); }); }
function payload() { return { first_name: firstName.value.trim(), last_name: lastName.value.trim(), username: username.value.trim().toLocaleLowerCase(), national_id: nationalId.value.trim() || null, mobile: mobile.value.trim() || null, password: password.value || null, active: active.value, super_admin: superAdmin.value, manager_candidate: managerCandidate.value }; }
async function save() { await run(async () => { await api(editing.value ? `users/${editing.value.id}` : 'users', editing.value ? 'PATCH' : 'POST', payload()); message.value = editing.value ? 'کاربر ذخیره شد.' : 'کاربر ساخته شد.'; closeForm(); rows.value = await collectPages<User>(api, 'users'); }); }
async function disable(row: User) { if (!window.confirm(`حساب «${row.name}» غیرفعال شود؟ سوابق او حفظ می‌شود.`)) return; await run(async () => { await api(`users/${row.id}`, 'DELETE'); message.value = 'حساب غیرفعال شد و سوابق آن باقی ماند.'; rows.value = await collectPages<User>(api, 'users'); }); }
async function addRole() { if (!editing.value || !roleSchool.value) return; await run(async () => { await api(`users/${editing.value?.id}/roles`, 'POST', { school_id: roleSchool.value, role: roleName.value }); message.value = 'نقش اضافه شد.'; rows.value = await collectPages<User>(api, 'users'); editing.value = rows.value.find((row) => row.id === editing.value?.id) || editing.value; }); }
async function removeRole(user: User, role: Role) { if (!window.confirm(`نقش «${role.role}» از مدرسهٔ «${role.school_name}» حذف شود؟`)) return; await run(async () => { await api(`users/${user.id}/roles/${role.school_id}/${role.role}`, 'DELETE'); message.value = 'نقش حذف شد.'; rows.value = await collectPages<User>(api, 'users'); if (editing.value?.id === user.id) editing.value = rows.value.find((row) => row.id === user.id) || editing.value; }); }
onMounted(() => { void load(); });
</script>

<template>
  <q-card flat bordered class="q-pa-md">
    <q-banner v-if="error" class="bg-orange-1 q-mb-md" role="alert">{{ error }}</q-banner>
    <q-banner v-if="message" class="bg-green-1 q-mb-md" role="status">{{ message }}</q-banner>
    <template v-if="!form">
      <div class="row items-center q-col-gutter-md q-mb-md"><div class="col-12 col-sm"><h1 class="text-h6 q-ma-none">مدیریت کاربران و نقش‌ها</h1></div><div class="col-12 col-sm-4"><q-input v-model="search" dense outlined clearable label="جستجوی نام، نام کاربری یا موبایل" /></div><div class="col-auto"><q-btn color="primary" icon="person_add" label="کاربر جدید" :disable="session.busy" @click="resetForm" /></div><div class="col-auto"><q-btn flat icon="refresh" aria-label="تازه‌سازی" :disable="session.busy" @click="load" /></div></div>
      <q-table flat :rows="filteredRows" :columns="columns" row-key="id" no-data-label="کاربری پیدا نشد">
        <template #body-cell-roles="props"><q-td :props="props"><div v-if="props.row.super_admin">ادمین سامانه</div><div v-if="props.row.manager_candidate">نامزد مدیر مدرسه</div><div v-for="role in props.row.roles" :key="`${role.school_id}-${role.role}`" class="row items-center no-wrap q-gutter-xs"><span>{{ role.role }} — {{ role.school_name }}</span><q-btn v-if="['teacher', 'parent', 'student'].includes(role.role)" flat round dense color="negative" icon="remove_circle" :aria-label="`حذف نقش ${role.role} از ${role.school_name}`" @click="removeRole(props.row, role)" /></div></q-td></template>
        <template #body-cell-status="props"><q-td :props="props">{{ Number(props.row.active) ? 'فعال' : 'غیرفعال' }}</q-td></template>
        <template #body-cell-actions="props"><q-td :props="props"><q-btn flat round color="primary" icon="edit" :aria-label="`ویرایش ${props.row.name}`" @click="editRow(props.row)" /><q-tooltip>ویرایش کاربر</q-tooltip><q-btn flat round color="negative" icon="person_off" :aria-label="`غیرفعال‌سازی ${props.row.name}`" :disable="session.busy || !Number(props.row.active)" @click="disable(props.row)" /><q-tooltip>غیرفعال‌سازی</q-tooltip></q-td></template>
      </q-table>
    </template>
    <template v-else>
      <div class="row items-center justify-between q-mb-md"><h1 class="text-h6 q-ma-none">{{ editing ? 'ویرایش کاربر' : 'ساخت کاربر' }}</h1><q-btn flat icon="arrow_back" label="بازگشت" @click="closeForm" /></div>
      <q-form class="q-gutter-md" @submit="save"><div class="row q-col-gutter-md"><q-input v-model="firstName" class="col-12 col-sm-6" outlined label="نام" required maxlength="60" /><q-input v-model="lastName" class="col-12 col-sm-6" outlined label="نام خانوادگی" required maxlength="60" /></div><div class="row q-col-gutter-md"><q-input v-model="username" class="col-12 col-sm-4" outlined label="نام کاربری یکتا" dir="ltr" required maxlength="80" /><q-input v-model="nationalId" class="col-12 col-sm-4" outlined label="کد ملی" dir="ltr" maxlength="10" /><q-input v-model="mobile" class="col-12 col-sm-4" outlined label="موبایل" dir="ltr" maxlength="11" /></div><q-input v-model="password" outlined type="password" :label="editing ? 'رمز جدید (اختیاری)' : 'رمز عبور'" dir="ltr" autocomplete="new-password" :required="!editing" minlength="12" maxlength="72" /><div class="q-gutter-md"><q-checkbox v-model="managerCandidate" label="قابل انتخاب به‌عنوان مدیر مدرسه" /><q-checkbox v-model="superAdmin" label="ادمین سامانه" /><q-checkbox v-model="active" label="حساب فعال" /></div><q-banner class="bg-blue-1">حذف فیزیکی انجام نمی‌شود؛ غیرفعال‌سازی سوابق و روابط کاربر را حفظ می‌کند.</q-banner><q-btn color="primary" icon="save" label="ذخیره" type="submit" :disable="session.busy" /></q-form>
      <q-separator v-if="editing" class="q-my-lg" /><div v-if="editing"><div class="text-subtitle1 q-mb-sm">افزودن نقش مدرسه‌ای</div><div class="row q-col-gutter-md items-center"><q-select v-model="roleSchool" class="col-12 col-sm-6" outlined emit-value map-options :options="schools.map((school) => ({ label: school.name, value: school.id }))" label="مدرسه" /><q-select v-model="roleName" class="col-12 col-sm-3" outlined emit-value map-options :options="[{ label: 'معلم', value: 'teacher' }, { label: 'والد', value: 'parent' }, { label: 'دانش‌آموز', value: 'student' }]" label="نقش" /><div class="col-auto"><q-btn color="secondary" icon="add_circle" label="افزودن نقش" :disable="session.busy || !roleSchool" @click="addRole" /></div></div></div>
    </template>
  </q-card>
</template>
