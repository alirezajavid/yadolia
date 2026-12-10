<script setup lang="ts">
import { watch, ref } from 'vue';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';
type School = {id:string;name:string;slug:string;plan_title:string|null;plan_kind:string|null;subscription_state:string|null};
type Plan = {id:string;title:string;kind:string;max_classrooms:number|null;max_students_per_classroom:number|null};
type RequestRow = {id:string;school_name:string;contact_name:string;contact_phone:string|null;contact_email:string|null;message:string|null};
type Title = {id:string;title:string};
const session = useSessionStore();
const schools=ref<School[]>([]), plans=ref<Plan[]>([]), requests=ref<RequestRow[]>([]);
const grades=ref<Title[]>([]), subjects=ref<Title[]>([]);
const name=ref(''), slug=ref(''), manager=ref(''), invite=ref('');
const planTitle=ref(''), planKey=ref(''), maxClasses=ref<number|null>(null), maxStudents=ref<number|null>(null);
const schoolId=ref(''), planId=ref(''), gradeId=ref(''), subject=ref('');
const error=ref(''), message=ref('');
async function run(action:()=>Promise<void>) {
  if(session.busy) return; session.busy=true; error.value=''; message.value='';
  try {await action();} catch(e) {error.value=e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.';} finally {session.busy=false;}
}
async function load() {
  [schools.value,plans.value,requests.value,grades.value]=await Promise.all([
    collectPages<School>(api,'schools'),collectPages<Plan>(api,'plans'),collectPages<RequestRow>(api,'school-requests'),api<Title[]>('grades')
  ]);
}
let initialized = false;
watch(()=>session.busy, busy=>{if(!busy && !session.busy && !initialized) {initialized=true; void run(load);}}, {immediate:true});
function createSchool() { void run(async()=>{
  const result=await api<{invitation_token:string}>('schools','POST',{name:name.value,slug:slug.value,manager_name:manager.value});
  invite.value=result.invitation_token; name.value=''; slug.value=''; manager.value=''; message.value='مدرسه با پلن آزمایشی ساخته شد.';
  schools.value=await collectPages<School>(api,'schools');
}); }
function createPlan() { void run(async()=>{
  await api('plans','POST',{title:planTitle.value,key:planKey.value,max_classrooms:maxClasses.value==null || String(maxClasses.value)==='' ? null : Number(maxClasses.value),max_students_per_classroom:maxStudents.value==null || String(maxStudents.value)==='' ? null : Number(maxStudents.value)});
  planTitle.value=''; planKey.value=''; maxClasses.value=null; maxStudents.value=null; message.value='پلن تجاری ساخته شد.'; plans.value=await collectPages<Plan>(api,'plans');
}); }
function activatePlan() {
  if(!window.confirm('پلن فعال قبلی مدرسه جایگزین می‌شود. مطمئن هستید؟')) return;
  void run(async()=>{ await api('schools/'+schoolId.value+'/subscription','POST',{plan_id:planId.value}); message.value='پلن مدرسه فعال شد.'; schools.value=await collectPages<School>(api,'schools'); });
}
function selectGrade(id:string) { gradeId.value=id; subjects.value=[]; if(id) void run(async()=>{subjects.value=await api('grades/'+id+'/subjects');}); }
function createSubject() { void run(async()=>{ await api('grades/'+gradeId.value+'/subjects','POST',{title:subject.value}); subject.value=''; subjects.value=await api('grades/'+gradeId.value+'/subjects'); message.value='درس ایجاد شد.'; }); }
function chooseRequest(r:RequestRow) { name.value=r.school_name; manager.value=r.contact_name; }
async function copyInvite() { try { await navigator.clipboard.writeText(invite.value); message.value='کد دعوت کپی شد.'; } catch {error.value='کد را از کادر انتخاب و کپی کنید.';} }
</script>
<template>
  <div class="q-gutter-y-md">
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner>
    <q-banner v-if="message" class="bg-green-1" role="status">{{ message }}</q-banner>
    <q-btn outline color="primary" label="تازه‌سازی فهرست‌ها" :disable="session.busy" @click="run(load)" />
    <q-card flat bordered class="q-pa-md">
      <h2 class="text-h6 q-mt-none">درخواست‌های مدارس</h2>
      <p v-if="!requests.length">درخواستی ثبت نشده است.</p>
      <q-list separator><q-item v-for="r in requests" :key="r.id" class="q-px-none"><q-item-section>
        <q-item-label>{{ r.school_name }} — {{ r.contact_name }}</q-item-label>
        <q-item-label caption>{{ r.contact_phone }} {{ r.contact_email }}</q-item-label>
        <q-item-label>{{ r.message }}</q-item-label>
        <q-btn outline color="primary" label="انتقال به فرم ثبت مدرسه" :disable="session.busy" class="q-mt-sm" @click="chooseRequest(r)" />
      </q-item-section></q-item></q-list>
    </q-card>
    <q-card flat bordered class="q-pa-md">
      <h2 class="text-h6 q-mt-none">تعریف مدرسه آزمایشی</h2>
      <p>پیش‌فرض: ۵ کلاس و ۱۰ دانش‌آموز در هر کلاس.</p>
      <q-form class="q-gutter-md" @submit="createSchool">
        <q-input v-model="name" outlined label="نام مدرسه" required maxlength="120" />
        <q-input v-model="slug" outlined label="شناسه لاتین مدرسه (حروف کوچک، عدد و خط تیره)" dir="ltr" required maxlength="80" />
        <q-input v-model="manager" outlined label="نام مدیر مدرسه" required maxlength="120" />
        <q-btn color="primary" label="ثبت مدرسه" type="submit" :disable="session.busy || !!invite" />
      </q-form>
      <q-banner v-if="invite" class="bg-blue-1 q-mt-md">
        کد دعوت یک‌بارمصرف مدیر؛ فقط به خود مدیر تحویل دهید. کد بعد از ۲۴ ساعت منقضی می‌شود.
        <q-input :model-value="invite" readonly outlined dir="ltr" class="q-mt-sm" />
        <q-btn flat label="کپی کد" @click="copyInvite" />
        <q-btn flat label="کد را تحویل گرفتم" @click="invite=''" />
      </q-banner>
      <q-list separator class="q-mt-md"><q-item v-for="s in schools" :key="s.id"><q-item-section>{{ s.name }} <q-item-label caption>{{ s.slug }} — {{ s.plan_title || "بدون اشتراک" }} ({{ s.plan_kind === "trial" ? "آزمایشی" : s.plan_kind === "paid" ? "تجاری" : "نامشخص" }})</q-item-label></q-item-section></q-item></q-list>
    </q-card>
    <q-card flat bordered class="q-pa-md">
      <h2 class="text-h6 q-mt-none">پلن‌های تجاری</h2>
      <q-list separator><q-item v-for="p in plans" :key="p.id"><q-item-section>{{ p.title }} — {{ p.max_classrooms ?? 'نامحدود' }} کلاس، {{ p.max_students_per_classroom ?? 'نامحدود' }} نفر در هر کلاس</q-item-section></q-item></q-list>
      <q-form class="q-gutter-md q-mt-sm" @submit="createPlan">
        <q-input v-model="planTitle" outlined label="نام پلن" required />
        <q-input v-model="planKey" outlined label="شناسه لاتین پلن" dir="ltr" required />
        <q-input v-model.number="maxClasses" outlined type="number" min="1" max="100000" label="سقف کلاس‌ها (خالی = نامحدود)" />
        <q-input v-model.number="maxStudents" outlined type="number" min="1" max="100000" label="سقف دانش‌آموز هر کلاس (خالی = نامحدود)" />
        <q-btn type="submit" label="ساخت پلن" color="primary" :disable="session.busy" />
      </q-form>
      <q-separator class="q-my-md" />
      <q-form class="q-gutter-md" @submit="activatePlan">
        <q-select v-model="schoolId" outlined :options="schools" option-label="name" option-value="id" emit-value map-options label="مدرسه" />
        <q-select v-model="planId" outlined :options="plans.filter(p=>p.kind==='paid')" option-label="title" option-value="id" emit-value map-options label="پلن خریداری‌شده" />
        <q-btn type="submit" color="primary" label="فعال‌سازی پلن پس از تأیید خرید" :disable="session.busy || !schoolId || !planId" />
      </q-form>
    </q-card>
    <q-card flat bordered class="q-pa-md">
      <h2 class="text-h6 q-mt-none">تعریف درس برای پایه</h2>
      <q-select :model-value="gradeId" outlined :options="grades" option-label="title" option-value="id" emit-value map-options label="پایه" :disable="session.busy" @update:model-value="selectGrade" />
      <q-list><q-item v-for="s in subjects" :key="s.id"><q-item-section>{{ s.title }}</q-item-section></q-item></q-list>
      <q-form class="q-gutter-md" @submit="createSubject"><q-input v-model="subject" outlined label="نام درس" required maxlength="100" /><q-btn type="submit" color="primary" label="ثبت درس" :disable="session.busy || !gradeId" /></q-form>
    </q-card>
  </div>
</template>
