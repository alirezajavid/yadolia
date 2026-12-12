<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useRuntimeConfigStore } from '@/stores/runtime-config';
import CurriculumEditor from '@/components/CurriculumEditor.vue';
import SchoolAdministration from '@/components/SchoolAdministration.vue';
import UserAdministration from '@/components/UserAdministration.vue';
import GameBuilder from '@/components/GameBuilder.vue';
import QuestionBank from '@/components/QuestionBank.vue';
import { api, useSessionStore } from '@/stores/session';
import { activateRelease, fetchReleaseNotice, type ReleaseNotice } from '@yadolia/runtime-config';
const config = useRuntimeConfigStore();
const session = useSessionStore();
const route = useRoute();
const router = useRouter();
const section = computed(() => route.path.split('/')[1] || 'schools');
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
const version = import.meta.env.QCLI_RELEASE_VERSION || '';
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
        <h1 class="text-h5 q-mt-none">ورود ادمین سامانه</h1>
        <q-form class="q-gutter-md" @submit="login">
          
          <q-input v-model="username" outlined label="نام کاربری" dir="ltr" autocomplete="username" required />
          <q-input v-model="password" outlined label="رمز عبور" dir="ltr" type="password" autocomplete="current-password" required />
          <q-btn color="primary" label="ورود" type="submit" class="full-width" :disable="session.busy" />
        </q-form>
      </q-card>
      <template v-if="session.me">
        <div class="row justify-between items-center q-mb-md"><h1 class="text-h5 q-ma-none">سلام {{ session.me.name }}</h1><q-btn flat label="خروج" :disable="session.busy" @click="session.logout" /></div>
        <h2 v-if="session.school" class="text-h6">{{ session.school.branding?.display_name || session.school.name }}</h2>
        <q-btn v-if="install" outline color="primary" label="نصب برنامه" class="full-width q-mb-md" @click="installApp" />
        <UserAdministration v-if="section === 'users'" />
        <SchoolAdministration v-else-if="['schools','plans','school-requests','subjects'].includes(section)" :key="section" />
        <CurriculumEditor v-if="section === 'education-systems'" />
        <QuestionBank v-if="section === 'questions'" global />
        <GameBuilder v-if="section === 'games'" global />
        <q-card v-if="section === 'account'" flat bordered class="q-pa-md">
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
</style>
