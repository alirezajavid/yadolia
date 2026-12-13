<script setup lang="ts">
import TextbookLibrary from '@/components/TextbookLibrary.vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useRuntimeConfigStore } from '@/stores/runtime-config';
import CurriculumEditor from '@/components/CurriculumEditor.vue';
import SchoolAdministration from '@/components/SchoolAdministration.vue';
import UserAdministration from '@/components/UserAdministration.vue';
import GameBuilder from '@/components/GameBuilder.vue';
import QuestionBank from '@/components/QuestionBank.vue';
import SkillManagement from '@/components/SkillManagement.vue';
import loginBackground from '@/assets/admin-login-iran.webp';
import { api, useSessionStore } from '@/stores/session';
import { activateRelease, fetchReleaseNotice, type ReleaseNotice } from '@yadolia/runtime-config';
const config = useRuntimeConfigStore();
const session = useSessionStore();
const route = useRoute();
const router = useRouter();
const section = computed(() => route.path.split('/')[1] || 'schools');
const accountPage = computed(() => route.path.split('/')[2] || 'profile');
const currentPassword = ref(''), newPassword = ref(''), confirmation = ref(''), passwordError = ref('');
watch(()=>route.path,()=>{currentPassword.value=''; newPassword.value=''; confirmation.value=''; passwordError.value='';});
async function changePassword() {
  if (newPassword.value !== confirmation.value || newPassword.value.length < 12) { passwordError.value = 'رمز جدید حداقل ۱۲ نویسه و تکرار آن یکسان باشد.'; return; }
  session.busy = true;
  try {
    await api('account/password','PATCH',{current_password:currentPassword.value,password:newPassword.value,password_confirmation:confirmation.value});
    session.me = null;
    await router.replace('/login');
  } catch(e) { passwordError.value = e instanceof Error ? e.message : 'تغییر رمز انجام نشد.'; }
  finally { session.busy = false; currentPassword.value = ''; newPassword.value = ''; confirmation.value = ''; }
}
watch(() => [session.ready, session.me, route.path], () => {
  if (!session.ready) return;
  if (!session.me && route.path !== '/login') void router.replace('/login');
  else if (session.me && ['/', '/login'].includes(route.path)) void router.replace('/schools');
}, {immediate:true});
const username = ref('');
const password = ref('');
const schoolId = ref('');
const build = import.meta.env.QCLI_RELEASE_BUILD || '';
const loginPageStyle = computed(() => ({
  backgroundImage: `linear-gradient(90deg, rgba(7, 28, 48, .82), rgba(7, 28, 48, .45)), url("${loginBackground}")`,
  backgroundPosition: 'center',
  backgroundRepeat: 'no-repeat',
  backgroundSize: 'cover',
}));
const available = ref<ReleaseNotice|null>(null);
const upgradeBusy = ref(false);
const upgradeError = ref('');
let updateTimer: ReturnType<typeof setInterval> | undefined;
async function checkUpdate() {
  try { available.value = await fetchReleaseNotice('admin', build); } catch { /* Offline or invalid metadata: leave current build active. */ }
}
async function upgrade() {
  if (upgradeBusy.value || session.busy) return;
  upgradeBusy.value = true; upgradeError.value = '';
  try { await activateRelease(false); }
  catch { upgradeError.value = 'بروزرسانی هنوز آماده نیست. کمی بعد دوباره تلاش کنید.'; }
  finally { upgradeBusy.value = false; }
}

const install = ref<Event & {prompt: () => Promise<unknown>} | null>(null);
function handleInstall(e: Event) { e.preventDefault(); install.value = e as typeof install.value; }
async function installApp() { if (install.value) { await install.value.prompt(); install.value = null; } }
function login() { const secret = password.value; password.value = ''; void session.login(username.value.trim(), secret, schoolId.value.trim()); }
onMounted(() => { window.addEventListener('beforeinstallprompt', handleInstall); if (config.config) void session.init(); void checkUpdate(); updateTimer = setInterval(() => void checkUpdate(), 60000); });
onUnmounted(() => { window.removeEventListener('beforeinstallprompt', handleInstall); if (updateTimer) clearInterval(updateTimer); });
</script>
<template>
  <q-page class="q-pa-md admin-page" :class="{ 'login-page': session.ready && !session.me }">
    <div v-if="session.ready && !session.me" class="login-background-layer" :style="loginPageStyle" aria-hidden="true" />
    <main class="portal-shell q-mx-auto">
      <q-card v-if="available" flat bordered class="q-pa-md q-mb-md">
        <h2 class="text-h6 q-mt-none">نسخه {{ available.version }} آماده بروزرسانی است</h2>
        <ul v-if="available.notes.length"><li v-for="(n,i) in available.notes" :key="i">{{ n.title }} — {{ n.description }}</li></ul>
        <q-banner v-if="upgradeError" class="bg-orange-1" role="alert">{{ upgradeError }}</q-banner>
        <q-btn color="primary" label="بروزرسانی با تأیید من" :loading="upgradeBusy" :disable="session.busy" @click="upgrade" />
      </q-card>
      <q-banner v-if="config.failed" class="bg-orange-1">تنظیمات سامانه در دسترس نیست.</q-banner>
      <q-banner v-else-if="session.error" class="bg-orange-1 q-mb-md" role="alert">{{ session.error }}</q-banner>
      <q-linear-progress v-if="session.busy" indeterminate class="q-mb-md" />
      <div v-if="session.ready && !session.me" class="login-stage">
        <q-card flat bordered class="admin-login-card q-pa-xl">
          <q-icon name="school" size="42px" color="primary" aria-hidden="true" />
          <h1 class="text-h4 q-mt-md q-mb-sm">ورود به مدیریت یادولیا</h1>
          <p class="text-body2 text-grey-7 q-mt-none">مدیریت کاربران، مدارس و محتوای آموزشی</p>
          <q-form class="q-gutter-md" @submit="login">
          <q-input v-model="username" outlined label="نام کاربری" dir="ltr" autocomplete="username" required />
          <q-input v-model="password" outlined label="رمز عبور" dir="ltr" type="password" autocomplete="current-password" required />
            <q-btn color="primary" icon="login" label="ورود به سامانه" type="submit" class="full-width" :disable="session.busy" />
          </q-form>
        </q-card>
      </div>
      <template v-if="session.me">
        <h2 v-if="session.school" class="text-h6">{{ session.school.branding?.display_name || session.school.name }}</h2>
        <q-btn v-if="install" outline color="primary" label="نصب برنامه" class="full-width q-mb-md" @click="installApp" />
        <TextbookLibrary v-if="section === 'library'" />
        <UserAdministration v-if="section === 'users'" />
        <SchoolAdministration v-else-if="['schools','plans','school-requests','subjects'].includes(section)" :key="section" />
        <CurriculumEditor v-if="section === 'education-systems'" />
        <SkillManagement v-if="section === 'skills'" />
        <QuestionBank v-if="section === 'questions'" global />
        <GameBuilder v-if="section === 'games'" global />
        <q-card v-if="section === 'account' && accountPage === 'profile'" flat bordered class="q-pa-md">
          <h2 class="text-h6 q-mt-none">پروفایل کاربری</h2>
          <dl class="profile-grid">
            <div><dt>نام</dt><dd>{{ session.me.name }}</dd></div>
            <div><dt>نام کاربری</dt><dd dir="ltr">{{ session.me.username || '—' }}</dd></div>
            <div><dt>نقش</dt><dd>{{ session.me.role === 'admin' ? 'ادمین سامانه' : session.me.role }}</dd></div>
          </dl>
        </q-card>
        <q-card v-if="section === 'account' && accountPage === 'password'" flat bordered class="q-pa-md">
          <h2 class="text-h6">تغییر رمز عبور ادمین</h2>
          <p>پس از تغییر رمز، برای امنیت بیشتر دوباره وارد شوید.</p>
          <q-banner v-if="passwordError" class="bg-orange-1" role="alert">{{ passwordError }}</q-banner>
          <q-form class="q-gutter-md" @submit="changePassword">
            <q-input v-model="currentPassword" outlined type="password" dir="ltr" label="رمز فعلی" autocomplete="current-password" required />
            <q-input v-model="newPassword" outlined type="password" dir="ltr" label="رمز جدید" autocomplete="new-password" required />
            <q-input v-model="confirmation" outlined type="password" dir="ltr" label="تکرار رمز جدید" autocomplete="new-password" required />
            <q-btn color="primary" type="submit" label="تغییر رمز عبور" :disable="session.busy" />
          </q-form>
        </q-card>
      </template>
    </main>
  </q-page>
</template>
<style scoped>
.portal-shell { max-width: 90rem; }
.login-page { position: relative; display: flex; min-height: calc(100vh - 50px); align-items: center; justify-content: center; overflow: hidden; background-color: #071c30; }
.login-background-layer { position: absolute; z-index: 0; inset: 0; background-position: center; background-repeat: no-repeat; background-size: cover; pointer-events: none; }
.login-page > .portal-shell { position: relative; z-index: 1; }
.login-stage { width: min(100%, 480px); }
.admin-login-card { border: 0; border-radius: 24px; box-shadow: 0 24px 70px rgba(2, 20, 36, .28); }
.profile-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin: 0; }
.profile-grid div { padding: 14px; border-radius: 12px; background: var(--q-grey-2); }
.profile-grid dt { color: var(--q-grey-7); font-size: .85rem; }
.profile-grid dd { margin: 4px 0 0; font-weight: 600; }
</style>
