<script setup lang="ts">
import TextbookLibrary from '@/components/TextbookLibrary.vue';
import { useRoute, useRouter } from 'vue-router';
import { onMounted, onUnmounted, ref, computed, watch } from 'vue';
import { api } from '@/stores/session';
import { ApiError } from '@yadolia/runtime-config';
import { useRuntimeConfigStore } from '@/stores/runtime-config';
import { useSessionStore } from '@/stores/session';
import SchoolOperations from '@/components/SchoolOperations.vue';
import GameAssignment from '@/components/GameAssignment.vue';
import ClassReport from '@/components/ClassReport.vue';
import { activateRelease, fetchReleaseNotice, type ReleaseNotice } from '@yadolia/runtime-config';
const config = useRuntimeConfigStore();
const session = useSessionStore();
const username = ref('');
const password = ref('');
const route = useRoute();
const router = useRouter();
const activating = computed(() => route.path === '/activate');
const inviteToken = ref('');
const confirmPassword = ref('');
const activationMessage = ref('');
async function activateAccount() {
  if (session.busy) return;
  if (!/^[a-f0-9]{64}$/.test(inviteToken.value.trim()) || !/^[A-Za-z0-9_.-]{3,80}$/.test(username.value.trim()) ||
      new TextEncoder().encode(password.value).length > 72 || password.value.length < 10 || password.value !== confirmPassword.value) {
    activationMessage.value = 'کد دعوت، نام کاربری لاتین (۳ تا ۸۰ نویسه) و رمز حداقل ۱۰ نویسه با تکرار یکسان را بررسی کنید.'; return;
  }
  session.busy = true; activationMessage.value = '';
  try {
    await api('redeem-invitation','POST',{token:inviteToken.value.trim(),username:username.value.trim(),password:password.value,password_confirmation:confirmPassword.value});
    inviteToken.value = ''; void router.replace('/login'); activationMessage.value = 'حساب فعال شد. اکنون با نام کاربری و رمز عبور وارد شوید.';
  } catch(e) { activationMessage.value = e instanceof ApiError && e.status === 401 ? 'کد دعوت معتبر نیست یا منقضی شده است.' : e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.'; }
  finally { password.value = ''; confirmPassword.value = ''; session.busy = false; }
}
function toggleActivation() { void router.push(activating.value ? '/login' : '/activate'); password.value = ''; confirmPassword.value = ''; inviteToken.value = ''; activationMessage.value = ''; }

const currentPassword = ref('');
const newPassword = ref('');
const newConfirmation = ref('');
async function changePassword() {
  await session.changePassword(currentPassword.value, newPassword.value, newConfirmation.value);
  currentPassword.value = ''; newPassword.value = ''; newConfirmation.value = '';
}
const build = import.meta.env.QCLI_RELEASE_BUILD || '';
const version = import.meta.env.QCLI_RELEASE_VERSION || '';
const available = ref<ReleaseNotice|null>(null);
const upgradeBusy = ref(false);
const upgradeError = ref('');
let updateTimer: ReturnType<typeof setInterval> | undefined;
async function checkUpdate() {
  try { available.value = await fetchReleaseNotice('manager', build); } catch { /* Offline or invalid metadata: leave current build active. */ }
}
async function upgrade() {
  if (upgradeBusy.value || session.busy) return;
  upgradeBusy.value = true; upgradeError.value = '';
  try { await activateRelease(true); }
  catch { upgradeError.value = 'بروزرسانی هنوز آماده نیست. کمی بعد دوباره تلاش کنید.'; }
  finally { upgradeBusy.value = false; }
}

const install = ref<Event & {prompt: () => Promise<unknown>} | null>(null);
function handleInstall(e: Event) { e.preventDefault(); install.value = e as typeof install.value; }
async function installApp() { if (install.value) { await install.value.prompt(); install.value = null; } }
function login() { const secret = password.value; password.value = ''; void session.login(username.value.trim(), secret); }
function selectSchool() { if (session.busy || !session.availableSchools.length) return; void session.selectSchool(schoolId.value); }
const schoolId = ref('');
onMounted(() => { window.addEventListener('beforeinstallprompt', handleInstall); if (config.config) void session.init(); void checkUpdate(); updateTimer = setInterval(() => void checkUpdate(), 60000); });
onUnmounted(() => { window.removeEventListener('beforeinstallprompt', handleInstall); if (updateTimer) clearInterval(updateTimer); });
watch(() => [session.ready, session.me, route.path], () => {
  if (!session.ready) return;
  if (!session.me && !['/login','/activate'].includes(route.path)) void router.replace('/login');
  else if (session.me?.must_change_password && route.path !== '/account/password') void router.replace('/account/password');
  else if (session.me && !session.me.must_change_password && ['/', '/login','/activate','/account/password'].includes(route.path)) void router.replace('/school');
}, { immediate: true });
</script>
<template>
  <q-page class="q-pa-md">
    <main class="portal-shell q-mx-auto">
      <p v-if="version" class="text-caption">نسخه {{ version }}</p>
      <q-card v-if="available" flat bordered class="q-pa-md q-mb-md">
        <h2 class="text-h6 q-mt-none">نسخه {{ available.version }} آماده بروزرسانی است</h2>
        <ul v-if="available.notes.length"><li v-for="(n,i) in available.notes" :key="i">{{ n.title }} — {{ n.description }}</li></ul>
        <q-banner v-if="upgradeError" class="bg-orange-1" role="alert">{{ upgradeError }}</q-banner>
        <q-btn color="primary" label="بروزرسانی با تأیید من" :loading="upgradeBusy" :disable="session.busy" @click="upgrade" />
      </q-card>
      <q-banner v-if="config.failed" class="bg-orange-1">تنظیمات سامانه در دسترس نیست.</q-banner>
      <q-banner v-else-if="session.error" class="bg-orange-1 q-mb-md" role="alert">{{ session.error }}</q-banner>
      <q-linear-progress v-if="session.busy" indeterminate class="q-mb-md" />
      <q-card v-if="session.ready && !session.me" flat bordered class="foundation-card q-pa-lg q-mx-auto">
        <h1 class="text-h5 q-mt-none">ورود مدیر مدرسه</h1>
        <q-banner v-if="activationMessage" role="status" class="bg-blue-1 q-mb-md">{{ activationMessage }}</q-banner>
        <q-form v-if="activating" class="q-gutter-md" @submit="activateAccount">
          <p>کد دعوت یک‌بارمصرف را از مسئول مدرسه دریافت کنید. اعتبار کد ۲۴ ساعت است.</p>
          <q-input v-model="inviteToken" outlined label="کد دعوت" dir="ltr" type="password" autocomplete="off" required />
          <q-input v-model="username" outlined label="نام کاربری دلخواه (لاتین)" dir="ltr" autocomplete="username" required />
          <q-input v-model="password" outlined label="رمز عبور جدید" dir="ltr" type="password" autocomplete="new-password" required />
          <q-input v-model="confirmPassword" outlined label="تکرار رمز عبور" dir="ltr" type="password" autocomplete="new-password" required />
          <q-btn type="submit" color="primary" label="فعال‌سازی حساب" class="full-width" :disable="session.busy" />
        </q-form>
        <q-form v-else class="q-gutter-md" @submit="login">
          <q-input v-model="username" outlined label="نام کاربری" dir="ltr" autocomplete="username" required />
          <q-input v-model="password" outlined label="رمز عبور" dir="ltr" type="password" autocomplete="current-password" required />
          <q-btn color="primary" label="ورود" type="submit" class="full-width" :disable="session.busy" />
        </q-form>
        <q-btn flat color="primary" class="full-width q-mt-md" :label="activating ? 'بازگشت به ورود' : 'کد دعوت دارم'" :disable="session.busy" @click="toggleActivation" />
      </q-card>
      <q-card v-if="session.me?.must_change_password" flat bordered class="q-pa-lg">
        <h1 class="text-h5">تغییر رمز اولیه</h1>
        <p>برای دسترسی به پنل، ابتدا رمز عبور جدید با حداقل ۱۲ نویسه تعیین کنید.</p>
        <q-form class="q-gutter-md" @submit="changePassword">
          <q-input v-model="currentPassword" outlined label="رمز فعلی" type="password" dir="ltr" autocomplete="current-password" required />
          <q-input v-model="newPassword" outlined label="رمز جدید" type="password" dir="ltr" autocomplete="new-password" required />
          <q-input v-model="newConfirmation" outlined label="تکرار رمز جدید" type="password" dir="ltr" autocomplete="new-password" required />
          <q-btn type="submit" color="primary" label="تغییر رمز و ورود مجدد" :disable="session.busy" />
          <q-btn flat label="خروج" :disable="session.busy" @click="session.logout" />
        </q-form>
      </q-card>
      <q-card v-else-if="session.me && !session.me.school_id" flat bordered class="q-pa-lg">
        <h1 class="text-h5 q-mt-none">انتخاب مدرسه</h1>
        <p>برای ادامه، مدرسه فعال این نشست را صریحاً انتخاب کنید.</p>
        <q-form class="q-gutter-md" @submit="selectSchool">
          <q-select v-model="schoolId" outlined :options="session.availableSchools" option-label="name" option-value="id" emit-value map-options label="مدرسه مجاز" required />
          <q-btn type="submit" color="primary" label="ورود به مدرسه انتخاب‌شده" :disable="session.busy || !schoolId" />
        </q-form>
        <q-btn flat label="خروج" :disable="session.busy" @click="session.logout" />
      </q-card>
      <template v-else-if="session.me && session.me.school_id">
<nav class="row q-gutter-sm q-mb-md" aria-label="منوی پنل"><q-btn outline color="primary" label="مدیریت مدرسه" to="/school" :disable="session.busy" /><q-btn outline color="primary" label="تخصیص بازی" to="/assignments" :disable="session.busy" /><q-btn outline color="primary" label="گزارش‌ها" to="/reports" :disable="session.busy" /><q-btn outline color="primary" icon="local_library" label="کتابخانه" to="/library" :disable="session.busy" /></nav>
        <TextbookLibrary v-if="route.path === '/library'" />
        <div class="row justify-between items-center q-mb-md"><h1 class="text-h5 q-ma-none">سلام {{ session.me.name }}</h1><q-btn flat label="خروج" :disable="session.busy" @click="session.logout" /></div>
        <h2 v-if="session.school" class="text-h6">{{ session.school.branding?.display_name || session.school.name }}</h2>
        <q-btn v-if="install" outline color="primary" label="نصب برنامه" class="full-width q-mb-md" @click="installApp" />
        <SchoolOperations v-if="route.path === '/school'" />
        <GameAssignment v-if="route.path === '/assignments'" />
        <ClassReport v-if="route.path === '/reports'" />
      </template>
    </main>
  </q-page>
</template>
<style scoped>
.portal-shell { max-width: 56rem; }
</style>
