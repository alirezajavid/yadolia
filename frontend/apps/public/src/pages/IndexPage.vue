<script setup lang="ts">
import { ref } from 'vue';
import { useRoute } from 'vue-router';
const route = useRoute();
import { useRuntimeConfigStore } from '@/stores/runtime-config';
const state = useRuntimeConfigStore();
const schoolName = ref('');
const contactName = ref('');
const contactPhone = ref('');
const email = ref('');
const message = ref('');
const consent = ref(false);
const busy = ref(false);
const error = ref('');
const reference = ref('');
async function submit() {
  if (!state.config || busy.value || !consent.value) return;
  if (!contactPhone.value.trim() && !email.value.trim()) { error.value = 'شماره تماس یا ایمیل را وارد کنید.'; return; }
  busy.value = true; error.value = '';
  try {
    const response = await fetch(state.config.apiBaseUrl + '/public/school-requests', {
      method: 'POST', credentials: 'omit', redirect: 'error', cache: 'no-store',
      headers: {Accept: 'application/json', 'Content-Type': 'application/json'},
      body: JSON.stringify({school_name: schoolName.value, contact_name: contactName.value, contact_phone: contactPhone.value || null, contact_email: email.value || null, message: message.value || null, consent: consent.value, consent_version: 'school-request-1'}),
    });
    if (!response.ok) throw new Error(response.status === 422 ? 'اطلاعات فرم را بررسی کنید.' : response.status === 429 ? 'لطفاً کمی صبر کنید و دوباره تلاش کنید.' : 'ثبت درخواست ممکن نشد.');
    const data = await response.json() as {reference: string};
    reference.value = data.reference;
    schoolName.value = ''; contactName.value = ''; contactPhone.value = ''; email.value = ''; message.value = ''; consent.value = false;
  } catch (e) { error.value = e instanceof Error ? e.message : 'ارتباط با سامانه برقرار نشد.'; }
  finally { busy.value = false; }
}
const features = [
  {title: 'بازی‌های آموزشی', description: 'تمرین جذاب برای مهارت‌های مختلف و پایه‌های اول تا دوازدهم.'},
  {title: 'ارزیابی مستمر', description: 'تشخیص نقاط نیازمند تمرین و پیگیری پیشرفت دانش‌آموزان.'},
  {title: 'مسیر یادگیری شخصی', description: 'تمرین بر اساس عملکرد کودک، بدون رقابت ناسالم.'},
  {title: 'مدیریت مدرسه', description: 'مدیریت کلاس و معلم، تخصیص تمرین و گزارش آموزشی.'},
];
</script>
<template>
  <q-page class="q-pa-md">
    <main class="site-shell q-mx-auto">
      <template v-if="route.path === '/'"><section class="hero q-pa-xl q-mb-lg">
        <p class="text-subtitle1">یادولیا</p>
        <h1 class="text-h3 q-mt-none">بازی کن، کشف کن، شکوفا شو.</h1>
        <p class="text-h6">آموزش مبتنی بر بازی برای مدرسه، معلم و دانش‌آموز.</p>
        <p>با یادولیا مسیر یادگیری هر دانش‌آموز را بهتر بشناسید و تمرین مناسب او را انتخاب کنید.</p>
        <q-btn unelevated color="white" text-color="primary" label="درخواست دسترسی مدرسه" to="/school-requests/new" />
      </section>
      <h2 class="text-h5">یادولیا برای چه ساخته شده است؟</h2>
      <p>قابلیت‌های محصول مرحله‌به‌مرحله توسعه می‌یابند.</p>
      <div class="row q-col-gutter-md q-mb-xl">
        <div v-for="f in features" :key="f.title" class="col-12 col-sm-6">
          <q-card flat bordered class="q-pa-md full-height"><h3 class="text-h6 q-mt-none">{{ f.title }}</h3><p>{{ f.description }}</p></q-card>
        </div>
      </div>
      </template>
      <q-card v-else id="school-request" flat bordered class="q-pa-lg">
        <q-btn flat to="/" label="بازگشت" /><h2 class="text-h5 q-mt-none">درخواست دسترسی آزمایشی</h2>
        <p>مدارس می‌توانند با ظرفیت اولیه حداکثر ۵ کلاس و ۱۰ دانش‌آموز در هر کلاس درخواست دسترسی کنند.</p>
        <q-banner v-if="state.failed" class="bg-orange-1">سامانه ثبت درخواست در دسترس نیست.</q-banner>
        <q-banner v-else-if="reference" class="bg-green-1" role="status">درخواست شما ثبت شد. کد پیگیری: <span dir="ltr">{{ reference }}</span></q-banner>
        <q-form v-else class="q-gutter-md" @submit="submit">
          <q-input v-model="schoolName" outlined label="نام مدرسه" maxlength="120" required />
          <q-input v-model="contactName" outlined label="نام مسئول پیگیری" maxlength="120" required />
          <q-input v-model="contactPhone" outlined label="شماره تماس" type="tel" maxlength="40" />
          <q-input v-model="email" outlined label="ایمیل" type="email" maxlength="254" />
          <q-input v-model="message" outlined label="توضیحات (اختیاری)" type="textarea" maxlength="2000" />
          <q-checkbox v-model="consent" label="موافقم اطلاعات تماس صرفاً برای ثبت و پیگیری این درخواست استفاده شود." />
          <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner>
          <q-btn color="primary" type="submit" class="full-width" label="ثبت درخواست" :loading="busy" :disable="!state.config || !consent" />
        </q-form>
      </q-card>
    </main>
  </q-page>
</template>
<style scoped>
.site-shell { max-width: 62rem; }
.hero { background: linear-gradient(140deg, #4d45ba, #215a8d); color: white; border-radius: 24px; }
@media (max-width: 599px) { .hero { padding: 24px; } .hero h1 { font-size: 2rem; } }
</style>
