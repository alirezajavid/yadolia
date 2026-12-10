<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { useRuntimeConfigStore } from '@/stores/runtime-config';
import { useSessionStore } from '@/stores/session';
import ChildReport from '@/components/ChildReport.vue';
const config = useRuntimeConfigStore();
const session = useSessionStore();
const username = ref('');
const password = ref('');
const schoolId = ref('');
const install = ref<Event & {prompt: () => Promise<unknown>} | null>(null);
function handleInstall(e: Event) { e.preventDefault(); install.value = e as typeof install.value; }
async function installApp() { if (install.value) { await install.value.prompt(); install.value = null; } }
function login() { const secret = password.value; password.value = ''; void session.login(username.value.trim(), secret, schoolId.value.trim()); }
onMounted(() => { window.addEventListener('beforeinstallprompt', handleInstall); if (config.config) void session.init(); });
onUnmounted(() => window.removeEventListener('beforeinstallprompt', handleInstall));
</script>
<template>
  <q-page class="q-pa-md">
    <main class="portal-shell q-mx-auto">
      <q-banner v-if="config.failed" class="bg-orange-1">تنظیمات سامانه در دسترس نیست.</q-banner>
      <q-banner v-else-if="session.error" class="bg-orange-1 q-mb-md" role="alert">{{ session.error }}</q-banner>
      <q-linear-progress v-if="session.busy" indeterminate class="q-mb-md" />
      <q-card v-if="session.ready && !session.me" flat bordered class="foundation-card q-pa-lg q-mx-auto">
        <h1 class="text-h5 q-mt-none">ورود والدین</h1>
        <q-form class="q-gutter-md" @submit="login">
          <q-input v-model="schoolId" outlined label="شناسه مدرسه (فقط در صورت عضویت در چند مدرسه)" dir="ltr" />
          <q-input v-model="username" outlined label="نام کاربری" dir="ltr" autocomplete="username" required />
          <q-input v-model="password" outlined label="رمز عبور" dir="ltr" type="password" autocomplete="current-password" required />
          <q-btn color="primary" label="ورود" type="submit" class="full-width" :disable="session.busy" />
        </q-form>
      </q-card>
      <template v-if="session.me">
        <div class="row justify-between items-center q-mb-md"><h1 class="text-h5 q-ma-none">سلام {{ session.me.name }}</h1><q-btn flat label="خروج" :disable="session.busy" @click="session.logout" /></div>
        <h2 v-if="session.school" class="text-h6">{{ session.school.branding?.display_name || session.school.name }}</h2>
        <q-btn v-if="install" outline color="primary" label="نصب برنامه" class="full-width q-mb-md" @click="installApp" />
        <q-card flat bordered class="q-pa-md">
          <h2 class="text-h6 q-mt-none">فرزندان</h2>
          <p v-if="!session.rows.length && !session.busy">هنوز موردی ثبت نشده است.</p>
          <q-list separator><q-item v-for="row in session.rows" :key="row.id"><q-item-section>{{ row.display_name }}</q-item-section></q-item></q-list>
        </q-card>
        <ChildReport :children="session.rows" />
      </template>
    </main>
  </q-page>
</template>
<style scoped>
.portal-shell { max-width: 56rem; }
</style>
