<script setup lang="ts">
import { computed, watch, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';
type School = {id:string;active:boolean|number;name:string;slug:string;manager_id:string|null;manager_name:string|null;plan_title:string|null;plan_kind:string|null;subscription_state:string|null};
type Plan = {id:string;key:string;title:string;kind:string;max_classrooms:number|null;max_students_per_classroom:number|null};
type RequestRow = {id:string;state:string;school_name:string;contact_name:string;contact_phone:string|null;contact_email:string|null;message:string|null};
type Title = {id:string;title:string};
const session = useSessionStore();
const route = useRoute(), router = useRouter();
const section = computed(() => route.path.split('/')[1]);
const editing = computed(() => typeof route.params.id === 'string' ? route.params.id : '');
const form = computed(() => route.path.endsWith('/new') || route.path.endsWith('/edit'));
const active = ref(true);
const fields = (pairs: [string,string][]) => pairs.map(([name,label]) => ({name,label,field:name,align:'right' as const})).concat([{name:'actions',label:'عملیات',field:'id',align:'right' as const}]);
const schoolColumns = fields([['name','نام مدرسه'],['slug','شناسه'],['manager_name','مدیر مدرسه'],['manager_id','شناسه مدیر'],['plan_title','پلن'],['active','فعال']]);
const planColumns = fields([['title','عنوان'],['kind','نوع'],['max_classrooms','سقف کلاس'],['max_students_per_classroom','سقف دانش‌آموز']]);
const requestColumns = fields([['school_name','مدرسه'],['contact_name','مسئول'],['contact_phone','تلفن'],['contact_email','ایمیل'],['message','پیام'],['state','وضعیت']]);
const subjectColumns = fields([['title','درس']]);
function newRow() { void router.push({path:'/'+section.value+'/new',query:section.value==='subjects'?{grade:gradeId.value}:{}}); }
function editRow(id:string) { void router.push({path:'/'+section.value+'/'+id+'/edit',query:section.value==='subjects'?{grade:gradeId.value}:{}}); }
function fill() {
  const sc=schools.value.find(r=>r.id===editing.value);
  const pl=plans.value.find(r=>r.id===editing.value);
  const su=subjects.value.find(r=>r.id===editing.value);
  name.value=sc?.name||''; slug.value=sc?.slug||''; active.value=sc?!!Number(sc.active):true; manager.value=sc?.manager_name||''; managerId.value=sc?.manager_id||'';
  planTitle.value=pl?.title||''; planKey.value=pl?.key||''; maxClasses.value=pl?.max_classrooms??null; maxStudents.value=pl?.max_students_per_classroom??null;
  subject.value=su?.title||'';
}
async function remove(id:string) {
  if(!window.confirm(section.value==='schools'?'مدرسه غیرفعال شود؟ اطلاعات مدرسه حفظ می‌شود.':section.value==='school-requests'?'درخواست بسته شود؟':'حذف این مورد تأیید می‌شود؟')) return;
  await run(async()=>{ await api(section.value==='subjects'?'grades/'+gradeId.value+'/subjects/'+id:section.value+'/'+id,'DELETE'); await load(); if(gradeId.value) subjects.value=await api('grades/'+gradeId.value+'/subjects'); message.value='عملیات انجام شد.'; });
}

const schools=ref<School[]>([]), plans=ref<Plan[]>([]), requests=ref<RequestRow[]>([]);
const grades=ref<Title[]>([]), subjects=ref<Title[]>([]);
const name=ref(''), slug=ref(''), manager=ref(''), managerId=ref(''), invite=ref('');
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
  if (section.value === "subjects" && typeof route.query.grade === "string") { gradeId.value=route.query.grade; subjects.value=await api("grades/"+gradeId.value+"/subjects"); }
  fill();
  const request = requests.value.find(r=>r.id===route.query.request); if(request){name.value=request.school_name; manager.value=request.contact_name;}
}
let initialized = false;
watch(()=>session.busy, busy=>{if(!busy && !session.busy && !initialized) {initialized=true; void run(load);}}, {immediate:true});
function createSchool() { void run(async()=>{
  if (editing.value) { await api("schools/"+editing.value,"PATCH",{name:name.value,active:active.value,...(managerId.value?{manager_id:managerId.value,manager_name:manager.value}:{})}); await load(); await router.push("/schools"); return; }
  const result=await api<{invitation_token:string;manager_id:string}>('schools','POST',{name:name.value,slug:slug.value,manager_name:manager.value});
  managerId.value=result.manager_id; invite.value=result.invitation_token; name.value=''; slug.value=''; manager.value=''; message.value='مدرسه با پلن آزمایشی ساخته شد.';
  schools.value=await collectPages<School>(api,'schools');
}); }
function createPlan() { void run(async()=>{
  await api(editing.value?'plans/'+editing.value:'plans',editing.value?'PATCH':'POST',{title:planTitle.value,key:planKey.value,max_classrooms:maxClasses.value==null || String(maxClasses.value)==='' ? null : Number(maxClasses.value),max_students_per_classroom:maxStudents.value==null || String(maxStudents.value)==='' ? null : Number(maxStudents.value)});
  planTitle.value=''; planKey.value=''; maxClasses.value=null; maxStudents.value=null; message.value='پلن ذخیره شد.'; plans.value=await collectPages<Plan>(api,'plans'); await router.push('/plans');
}); }
function activatePlan() {
  if(!window.confirm('پلن فعال قبلی مدرسه جایگزین می‌شود. مطمئن هستید؟')) return;
  void run(async()=>{ await api('schools/'+schoolId.value+'/subscription','POST',{plan_id:planId.value}); message.value='پلن مدرسه فعال شد.'; schools.value=await collectPages<School>(api,'schools'); });
}
function selectGrade(id:string) { void router.replace({path:'/subjects',query:{grade:id}}); gradeId.value=id; subjects.value=[]; if(id) void run(async()=>{subjects.value=await api('grades/'+id+'/subjects');}); }
function createSubject() { void run(async()=>{ await api('grades/'+gradeId.value+'/subjects'+(editing.value?'/'+editing.value:''),editing.value?'PATCH':'POST',{title:subject.value}); subject.value=''; subjects.value=await api('grades/'+gradeId.value+'/subjects'); message.value='درس ذخیره شد.'; await router.push({path:'/subjects',query:{grade:gradeId.value}}); }); }
function chooseRequest(r:RequestRow) { void router.push({path:'/schools/new',query:{request:r.id}}); }
async function copyInvite() { try { await navigator.clipboard.writeText(invite.value); message.value='کد دعوت کپی شد.'; } catch {error.value='کد را از کادر انتخاب و کپی کنید.';} }
watch(()=>route.fullPath,()=>{fill();});
</script>
<template>
  <q-card flat bordered class="q-pa-md">
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner>
    <q-banner v-if="message" class="bg-green-1" role="status">{{ message }}</q-banner>
    <q-btn v-if="form" flat label="بازگشت" :to="{path:'/'+section,query:section==='subjects'?{grade:gradeId}:{}}" :disable="session.busy || !!invite" />
    <q-btn v-else flat label="تازه‌سازی" :disable="session.busy" @click="run(load)" />
    <template v-if="section==='school-requests'">
      <h2 class="text-h6">درخواست‌های مدارس</h2>
      <q-table flat :rows="requests" :columns="requestColumns" row-key="id" no-data-label="درخواستی ثبت نشده است">
        <template #body-cell-actions="p"><q-td :props="p"><q-btn flat color="primary" label="ثبت مدرسه" :disable="p.row.state==='closed'" @click="chooseRequest(p.row)" /><q-btn flat color="negative" label="بستن درخواست" :disable="session.busy || p.row.state==='closed'" @click="remove(p.row.id)" /></q-td></template>
      </q-table>
    </template>
    <template v-if="section==='schools'">
      <h2 class="text-h6">مدارس</h2>
      <template v-if="!form">
        <q-btn color="primary" label="افزودن مدرسه" @click="newRow" />
        <q-table flat :rows="schools" :columns="schoolColumns" row-key="id" no-data-label="مدرسه‌ای ثبت نشده است">
          <template #body-cell-active="p"><q-td :props="p">{{ Number(p.row.active)?'فعال':'غیرفعال' }}</q-td></template>
          <template #body-cell-actions="p"><q-td :props="p"><q-btn flat label="ویرایش" color="primary" @click="editRow(p.row.id)" /><q-btn flat label="غیرفعال‌سازی" color="negative" :disable="session.busy || !Number(p.row.active)" @click="remove(p.row.id)" /></q-td></template>
        </q-table>
      </template>
      <q-form v-else class="q-gutter-md" @submit="createSchool">
        <q-input v-model="name" outlined label="نام مدرسه" required maxlength="120" />
        <q-input v-model="slug" outlined label="شناسه لاتین مدرسه" dir="ltr" :readonly="!!editing" required maxlength="80" />
        <q-input v-model="manager" :readonly="!!editing && !managerId" outlined label="نام مدیر مدرسه" required maxlength="120" />
        <q-input v-if="editing" :model-value="managerId" readonly outlined label="شناسه مدیر مدرسه" dir="ltr" />
        <q-toggle v-if="editing" v-model="active" label="مدرسه فعال" />
        <q-btn color="primary" label="ذخیره مدرسه" type="submit" :disable="session.busy || !!invite" />
      </q-form>
      <q-banner v-if="invite" class="bg-blue-1 q-mt-md">
        شناسه مدیر: {{ managerId }}. کد دعوت یک‌بارمصرف مدیر؛ فقط به خود مدیر تحویل دهید. کد بعد از ۲۴ ساعت منقضی می‌شود.
        <q-input :model-value="invite" readonly outlined dir="ltr" />
        <q-btn flat label="کپی کد" @click="copyInvite" />
        <q-btn flat label="کد را تحویل گرفتم" @click="invite=''; router.push('/schools')" />
      </q-banner>
    </template>
    <template v-if="section==='plans'">
      <h2 class="text-h6">پلن‌های اشتراک</h2>
      <template v-if="!form">
        <q-btn color="primary" label="افزودن پلن" @click="newRow" />
        <q-table flat :rows="plans" :columns="planColumns" row-key="id">
          <template #body-cell-actions="p"><q-td :props="p"><q-btn flat label="ویرایش" color="primary" :disable="p.row.kind==='trial'" @click="editRow(p.row.id)" /><q-btn flat label="حذف" color="negative" :disable="p.row.kind==='trial' || session.busy" @click="remove(p.row.id)" /></q-td></template>
        </q-table>
        <q-form class="q-gutter-md" @submit="activatePlan">
          <q-select v-model="schoolId" outlined :options="schools" option-label="name" option-value="id" emit-value map-options label="مدرسه" />
          <q-select v-model="planId" outlined :options="plans.filter(p=>p.kind==='paid')" option-label="title" option-value="id" emit-value map-options label="پلن خریداری‌شده" />
          <q-btn type="submit" color="primary" label="فعال‌سازی پلن پس از تأیید خرید" :disable="session.busy || !schoolId || !planId" />
        </q-form>
      </template>
      <q-form v-else class="q-gutter-md" @submit="createPlan">
        <q-input v-model="planTitle" outlined label="نام پلن" required />
        <q-input v-model="planKey" outlined label="شناسه لاتین پلن" dir="ltr" :readonly="!!editing" required />
        <q-input v-model.number="maxClasses" outlined type="number" min="1" max="100000" label="سقف کلاس‌ها (خالی = نامحدود)" />
        <q-input v-model.number="maxStudents" outlined type="number" min="1" max="100000" label="سقف دانش‌آموز هر کلاس (خالی = نامحدود)" />
        <q-btn type="submit" label="ذخیره پلن" color="primary" :disable="session.busy" />
      </q-form>
    </template>
    <template v-if="section==='subjects'">
      <h2 class="text-h6">دروس پایه‌های تحصیلی</h2>
      <q-select :model-value="gradeId" outlined :options="grades" option-label="title" option-value="id" emit-value map-options label="پایه" :disable="session.busy || form" @update:model-value="selectGrade" />
      <template v-if="!form">
        <q-btn class="q-mt-md" color="primary" label="افزودن درس" :disable="!gradeId" @click="newRow" />
        <q-table flat :rows="subjects" :columns="subjectColumns" row-key="id">
          <template #body-cell-actions="p"><q-td :props="p"><q-btn flat label="ویرایش" color="primary" @click="editRow(p.row.id)" /><q-btn flat label="حذف" color="negative" :disable="session.busy" @click="remove(p.row.id)" /></q-td></template>
        </q-table>
      </template>
      <q-form v-else class="q-gutter-md q-mt-md" @submit="createSubject"><q-input v-model="subject" outlined label="نام درس" required maxlength="100" /><q-btn type="submit" color="primary" label="ذخیره درس" :disable="session.busy || !gradeId" /></q-form>
    </template>
  </q-card>
</template>
