<script setup lang="ts">
import TextbookLibrary from '@/components/TextbookLibrary.vue';
import { useRoute, useRouter } from 'vue-router';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { api } from '@/services/api';
import { ApiError } from '@yadolia/runtime-config';
import { useRuntimeConfigStore } from '@/stores/runtime-config';
import { useStudentStore } from '@/stores/student';
const config = useRuntimeConfigStore();
const student = useStudentStore();
const username = ref('');
const password = ref('');
const route = useRoute(), router = useRouter();
const activating = computed(() => route.path === '/activate');
const inviteToken = ref('');
const confirmPassword = ref('');
const activationMessage = ref('');
async function activateAccount() {
  if (student.busy) return;
  if (!/^[a-f0-9]{64}$/.test(inviteToken.value.trim()) || !/^[A-Za-z0-9_.-]{3,80}$/.test(username.value.trim()) ||
      new TextEncoder().encode(password.value).length > 72 || password.value.length < 10 || password.value !== confirmPassword.value) {
    activationMessage.value = 'کد دعوت، نام کاربری لاتین (۳ تا ۸۰ نویسه) و رمز حداقل ۱۰ نویسه با تکرار یکسان را بررسی کنید.'; return;
  }
  student.busy = true; activationMessage.value = '';
  try {
    await api('redeem-invitation','POST',{token:inviteToken.value.trim(),username:username.value.trim(),password:password.value,password_confirmation:confirmPassword.value});
    inviteToken.value = ''; void router.replace('/login'); activationMessage.value = 'حساب فعال شد. اکنون با نام کاربری و رمز عبور وارد شوید.';
  } catch(e) { activationMessage.value = e instanceof ApiError && e.status === 401 ? 'کد دعوت معتبر نیست یا منقضی شده است.' : e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.'; }
  finally { password.value = ''; confirmPassword.value = ''; student.busy = false; }
}
function toggleActivation() { void router.push(activating.value?'/login':'/activate'); password.value = ''; confirmPassword.value = ''; inviteToken.value = ''; activationMessage.value = ''; }

const school = ref('');
const options = ref<string[]>([]);
const blank = ref('');
const pairs = ref<Record<string,string>>({});
function appendOrder(id: string) { if (!options.value.includes(id)) options.value.push(id); }
function pairAnswer() { return {pairs: Object.entries(pairs.value).map(([itemId, optionId]) => ({itemId, optionId}))}; }
const value = ref<number | null>(null);
const remainder = ref<number | null>(null);
const install = ref<Event & {prompt: () => Promise<unknown>} | null>(null);
function handleInstall(e: Event) { e.preventDefault(); install.value = e as typeof install.value; }
async function installApp() { if (install.value) { await install.value.prompt(); install.value = null; } }
function visibility() { if (document.hidden) student.noteInterruption(); }
function login() { const secret = password.value; password.value = ''; void student.login(username.value.trim(), secret, school.value.trim()); }
watch(() => student.item?.id, () => { options.value = []; value.value = null; remainder.value = null; blank.value = ''; pairs.value = {}; });
onMounted(() => {
  window.addEventListener('beforeinstallprompt', handleInstall);
  document.addEventListener('visibilitychange', visibility);
  if (!config.config) return;
  const url = new URL(location.href);
  const token = typeof route.query.token === 'string' ? route.query.token : url.searchParams.get('token');
  if (token) { history.replaceState(history.state, '', url.pathname + '#/login'); void router.replace('/login'); }
  void student.init(token);
});
onUnmounted(() => {
  document.removeEventListener('visibilitychange', visibility);
  window.removeEventListener('beforeinstallprompt', handleInstall);
});
let starting = false;
async function syncRoute() {
  if (starting || !student.ready || student.busy) return;
  if (!student.me) { if (!['/login','/activate'].includes(route.path)) await router.replace('/login'); return; }
  if (['/','/login','/activate'].includes(route.path)) { await router.replace('/assignments'); return; }
  if (route.path === '/library') { if (student.assignment) await student.home(); return; }
  if (route.path === '/assignments') { if (student.assignment) await student.home(); return; }
  if (typeof route.params.id === 'string') {
    const item = student.assignments.find(a=>a.id===route.params.id);
    if (!item) { await router.replace('/assignments'); return; }
    if (student.assignment?.id !== item.id || (!route.params.sessionId && student.sessionId)) await student.select(item);
    if (route.params.sessionId && route.params.sessionId !== student.sessionId) await router.replace('/assignments/'+item.id);
  }
}
watch(()=>[student.ready,student.me,student.busy,route.path],()=>void syncRoute(),{immediate:true});
async function startStage(stage: Parameters<typeof student.start>[0]) {
  starting = true;
  try { await student.start(stage); if (student.assignment && student.sessionId) await router.push('/assignments/'+student.assignment.id+'/sessions/'+student.sessionId); } finally { starting = false; }
}
</script>

<template>
  <q-page class="q-pa-md">
    <div class="student-shell q-mx-auto">
      <q-banner v-if="config.failed" class="bg-orange-1">تنظیمات برنامه در دسترس نیست. لطفاً بعداً دوباره تلاش کن.</q-banner>
      <q-banner v-else-if="student.error" class="bg-orange-1 q-mb-md" role="alert">{{ student.error }}</q-banner>
      <q-linear-progress v-if="student.busy" indeterminate class="q-mb-md" />
      <q-card v-if="student.ready && !student.me" flat bordered class="q-pa-lg">
        <h1 class="text-h5 q-mt-none">به یادولیا خوش اومدی!</h1>
        <p>با لینک مدرسه وارد شو یا نام کاربری و رمز عبورت را بنویس.</p>
        <q-banner v-if="activationMessage" role="status" class="bg-blue-1 q-mb-md">{{ activationMessage }}</q-banner>
        <q-form v-if="activating" class="q-gutter-md" @submit="activateAccount">
          <p>کد دعوت یک‌بارمصرف را از مسئول مدرسه دریافت کنید. اعتبار کد ۲۴ ساعت است.</p>
          <q-input v-model="inviteToken" outlined label="کد دعوت" dir="ltr" type="password" autocomplete="off" required />
          <q-input v-model="username" outlined label="نام کاربری دلخواه (لاتین)" dir="ltr" autocomplete="username" required />
          <q-input v-model="password" outlined label="رمز عبور جدید" dir="ltr" type="password" autocomplete="new-password" required />
          <q-input v-model="confirmPassword" outlined label="تکرار رمز عبور" dir="ltr" type="password" autocomplete="new-password" required />
          <q-btn type="submit" color="primary" label="فعال‌سازی حساب" class="full-width" :disable="student.busy" />
        </q-form>
        <q-form v-else class="q-gutter-md" @submit="login">
          <q-input v-model="school" outlined label="شناسه مدرسه (در صورت داشتن چند مدرسه)" input-class="text-left" dir="ltr" />
          <q-input v-model="username" outlined label="نام کاربری" input-class="text-left" dir="ltr" autocomplete="username" required />
          <q-input v-model="password" outlined label="رمز عبور" type="password" dir="ltr" autocomplete="current-password" required />
          <q-btn type="submit" color="primary" label="ورود" class="full-width" :disable="student.busy" />
        </q-form>
        <q-btn flat color="primary" class="full-width q-mt-md" :label="activating ? 'بازگشت به ورود' : 'کد دعوت دارم'" :disable="student.busy" @click="toggleActivation" />
      </q-card>
      <template v-if="student.me">
        <div class="row items-center justify-between q-mb-md">
          <h1 class="text-h6 q-ma-none">سلام {{ student.me.name }}!</h1>
          <q-btn flat label="خروج" :disable="student.busy" @click="student.logout" />
        </div>
        <q-btn v-if="install" outline color="primary" label="نصب برنامه" class="full-width q-mb-md" @click="installApp" />
        <q-btn v-if="!student.assignment" outline color="primary" icon="local_library" label="کتابخانه" to="/library" class="q-mb-md" />
        <template v-if="route.path === '/library'"><q-btn flat label="بازگشت به بازی‌ها" to="/assignments" /><TextbookLibrary /></template>
        <template v-else-if="!student.assignment">
          <q-card v-if="student.rewards" flat bordered class="q-pa-md q-mb-md">
            <div class="row justify-around"><span>⭐ {{ student.rewards.stars }} ستاره</span><span>🪙 {{ student.rewards.coins }} سکه</span></div>
            <p v-if="student.rewards.badges.length" class="q-mt-sm q-mb-none">🏅 {{ student.rewards.badges.length }} نشان تلاش</p>
          </q-card>
          <h2 class="text-h5">بازی‌های من</h2>
          <p v-if="!student.assignments.length">هنوز بازی‌ای برای تو انتخاب نشده است.</p>
          <q-card v-for="a in student.assignments" :key="a.id" flat bordered class="q-mb-sm q-pa-md">
            <q-badge v-if="student.recommended.some((r) => r.id === a.id)" color="orange-9">پیشنهاد مرور</q-badge>
            <h3 class="text-h6 q-mt-sm">{{ a.title }}</h3>
            <q-btn color="primary" label="بزن بریم!" :disable="student.busy" class="full-width" :to="'/assignments/'+a.id" />
          </q-card>
        </template>
        <template v-else>
          <q-btn flat label="بازگشت به بازی‌ها" :disable="student.busy" to="/assignments" />
          <h2 class="text-h5">{{ student.assignment.title }}</h2>
          <q-card v-if="student.result" flat bordered class="q-pa-lg text-center">
            <h3 class="text-h5">آفرین! بازی تمام شد 🎉</h3>
            <p>امتیاز بازی: {{ student.result.game_score }}</p>
            <p v-if="student.result.reward">⭐ {{ student.result.reward.stars }} ستاره و {{ student.result.reward.coins }} سکه برای تلاش تو!</p>
            <p v-if="student.result.accuracy_bp != null">درصد پاسخ صحیح: {{ student.result.accuracy_bp / 100 }}٪</p>
            <q-btn label="بازگشت به مراحل" color="primary" :disable="student.busy" :to="'/assignments/'+student.assignment.id" />
          </q-card>
          <q-card v-else-if="student.item" flat bordered class="q-pa-lg">
            <q-linear-progress :value="(student.item.position - 1) / Math.max(1, student.total)" />
            <p class="q-mt-md">سؤال {{ student.item.position }} از {{ student.total }}</p>
            <h3 class="text-h5">{{ student.item.prompt.text }}</h3>
            <template v-if="student.item.kind === 'multiple_choice'">
              <q-checkbox v-for="o in student.item.prompt.options" :key="o.id" v-model="options" :val="o.id" :label="o.text" class="full-width q-py-sm" />
              <q-btn color="primary" label="ثبت پاسخ" class="full-width q-mt-md" :disable="student.busy || !options.length" @click="student.submit({optionIds: options})" />
            </template>
            <div v-else-if="student.item.kind === 'true_false'" class="row q-gutter-md">
              <q-btn color="positive" label="درست" class="col" :disable="student.busy" @click="student.submit({value: true})" />
              <q-btn color="negative" label="نادرست" class="col" :disable="student.busy" @click="student.submit({value: false})" />
            </div>
            <template v-else-if="student.item.kind === 'arithmetic'">
              <q-input v-model.number="value" outlined type="number" inputmode="numeric" :label="student.item.prompt.operation === 'divide' ? 'خارج قسمت' : 'پاسخ'" />
              <q-input v-if="student.item.prompt.operation === 'divide'" v-model.number="remainder" outlined type="number" inputmode="numeric" label="باقیمانده" class="q-mt-sm" />
              <q-btn color="primary" label="ثبت پاسخ" class="full-width q-mt-md" :disable="student.busy || !Number.isInteger(value) || (student.item.prompt.operation === 'divide' && !Number.isInteger(remainder))" @click="student.submit(student.item.prompt.operation === 'divide' ? {quotient: value, remainder} : {value})" />
            </template>
            <template v-else-if="student.item.kind === 'fill_in_blank'">
              <q-input v-model="blank" outlined label="پاسخ جای خالی" maxlength="500" />
              <q-btn color="primary" label="ثبت پاسخ" :disable="student.busy || !blank.trim()" class="full-width q-mt-md" @click="student.submit({text: blank})" />
            </template>
            <template v-else-if="student.item.kind === 'sequencing'">
              <p>به ترتیب صحیح روی گزینه‌ها بزن.</p>
              <q-btn v-for="o in student.item.prompt.options" :key="o.id" outline color="primary" class="full-width q-mb-sm" :disable="student.busy || options.includes(o.id)" :label="(options.includes(o.id) ? (options.indexOf(o.id)+1) + '. ' : '') + o.text" @click="appendOrder(o.id)" />
              <q-btn flat label="از نو مرتب کن" :disable="student.busy" @click="options = []" />
              <q-btn color="primary" label="ثبت ترتیب" class="full-width" :disable="student.busy || options.length !== student.item.prompt.options?.length" @click="student.submit({optionIds: options})" />
            </template>
            <template v-else-if="student.item.kind === 'matching' || student.item.kind === 'classification'">
              <q-select v-for="o in student.item.prompt.items" :key="o.id" v-model="pairs[o.id]" outlined emit-value map-options :options="student.item.prompt.options || []" option-label="text" option-value="id" :label="o.text" class="q-mb-sm" />
              <q-btn color="primary" label="ثبت پاسخ‌ها" class="full-width q-mt-md" :disable="student.busy || Object.keys(pairs).length !== student.item.prompt.items?.length || (student.item.kind === 'matching' && new Set(Object.values(pairs)).size !== Object.keys(pairs).length)" @click="student.submit(pairAnswer())" />
            </template>
            <q-banner v-else>این نوع بازی هنوز در این نسخه پشتیبانی نمی‌شود.</q-banner>
          </q-card>
          <q-card v-else-if="student.sessionId" flat bordered class="q-pa-lg text-center">
            <p>{{ student.feedback || 'ادامه بازی' }}</p>
            <q-btn color="primary" label="ادامه" :disable="student.busy" @click="student.advance" />
          </q-card>
          <q-card v-for="s in student.sessionId ? [] : student.stages" :key="s.id" flat bordered class="q-pa-md q-mb-sm">
            <h3 class="text-h6 q-mt-none">{{ s.title }} {{ s.passed_at ? '⭐' : '' }}</h3>
            <q-btn color="primary" :label="s.unlocked_at ? 'شروع' : 'هنوز باز نشده'" :disable="student.busy || !s.unlocked_at" class="full-width" @click="startStage(s)" />
          </q-card>
        </template>
      </template>
    </div>
  </q-page>
</template>

<style scoped>
.student-shell { max-width: 40rem; }
</style>
