<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { setCssVar } from 'quasar';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';
type Title={id:string;title:string};
type ClassRow={id:string;name:string;grade_id:string;state:string;track_id?:number|null};
type Track={id:number;title:string};
type Offered={grade_id:number;track_id:number};
const tracks=ref<Track[]>([]), offeredTracks=ref<Offered[]>([]), trackId=ref<number|null>(null), offerId=ref<number|null>(null);
type Assignment={id:string;teacher_name:string;subject_title:string};
type Staff={id:string;name:string;role:string;active:boolean};
type Student={id:string;display_name:string;active:boolean};
type Branding={display_name:string;primary:string;secondary:string};
type School={name:string;branding:Branding|null;student_auth_mode:string};
type Subscription={subscription:{title:string;kind:string;max_classrooms:number|null;max_students_per_classroom:number|null}|null;active_classrooms:number};
const session=useSessionStore();
const years=ref<Title[]>([]), grades=ref<Title[]>([]), classes=ref<ClassRow[]>([]), staff=ref<Staff[]>([]), subjects=ref<Title[]>([]), students=ref<Student[]>([]);
const assignments=ref<Assignment[]>([]);
const subscription=ref<Subscription|null>(null);
const school=ref<School|null>(null);
const display=ref(''), primary=ref('#4d45ba'), secondary=ref('#26a69a'), authMode=ref('link_only');
const yearTitle=ref(''), starts=ref(''), ends=ref(''), className=ref(''), yearId=ref(''), gradeId=ref('');
const availableTracks=computed(()=>tracks.value.filter(t=>offeredTracks.value.some(o=>String(o.grade_id)===String(gradeId.value)&&o.track_id===t.id)));
watch(gradeId,()=>{trackId.value=null;offerId.value=null;});
const staffName=ref(''), staffRole=ref('teacher'), classId=ref(''), subjectId=ref(''), teacherId=ref(''), studentName=ref(''), parentId=ref(''), studentId=ref(''), consent=ref(false);
const invite=ref(''), inviteTitle=ref(''), error=ref(''), message=ref('');
const activeClasses=computed(()=>classes.value.filter(c=>c.state==='active'));
const teachers=computed(()=>staff.value.filter(s=>s.role==='teacher' && s.active));
const parents=computed(()=>staff.value.filter(s=>s.role==='parent' && s.active));
const authModes=[{label:'فقط لینک مستقیم',value:'link_only'},{label:'فقط نام کاربری و رمز عبور',value:'password_only'},{label:'هر دو روش',value:'both'}];
async function run(action:()=>Promise<void>) {
  if(session.busy) return; session.busy=true; error.value=''; message.value='';
  try {await action();} catch(e) {error.value=e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.';} finally {session.busy=false;}
}
async function load() {
  [years.value,grades.value,classes.value,staff.value,subscription.value,school.value]=await Promise.all([
    collectPages<Title>(api,'academic-years'),api<Title[]>('grades'),collectPages<ClassRow>(api,'classrooms'),collectPages<Staff>(api,'staff'),api<Subscription>('subscription'),api<School>('school')
  ]);
  const structure=await api<{tracks:Track[]}>('education-structure'); tracks.value=structure.tracks; offeredTracks.value=await api<Offered[]>('school/grade-tracks');
  display.value=school.value.branding?.display_name || school.value.name;
  primary.value=school.value.branding?.primary || '#4d45ba'; secondary.value=school.value.branding?.secondary || '#26a69a'; authMode.value=school.value.student_auth_mode;
  if(classId.value) await loadClass(classId.value);
}
let initialized=false;
watch(()=>session.busy,busy=>{if(!busy && !session.busy && !initialized) {initialized=true; void run(load);}}, {immediate:true});
async function loadClass(id:string) {
  const c=classes.value.find(x=>x.id===id);
  if(!c) return;
  [students.value,subjects.value,assignments.value]=await Promise.all([collectPages<Student>(api,'classrooms/'+id+'/students'),api<Title[]>('grades/'+c.grade_id+'/subjects'+(c.track_id?'?track_id='+c.track_id:'')),collectPages<Assignment>(api,'classrooms/'+id+'/teacher-assignments')]);
}
function selectClass(id:string) {
  classId.value=id; subjectId.value=''; students.value=[]; subjects.value=[]; assignments.value=[]; studentId.value=''; consent.value=false;
  if(id) void run(()=>loadClass(id));
}
function createYear() {void run(async()=>{ await api('academic-years','POST',{title:yearTitle.value,starts_on:starts.value,ends_on:ends.value}); yearTitle.value=''; starts.value=''; ends.value=''; message.value='سال تحصیلی ثبت شد.'; years.value=await collectPages<Title>(api,'academic-years'); });}
function offerTrack() {void run(async()=>{await api('school/grade-tracks','POST',{grade_id:gradeId.value,track_id:offerId.value});offeredTracks.value=await api<Offered[]>('school/grade-tracks');offerId.value=null;});}
function createClass() {void run(async()=>{ await api('classrooms','POST',{name:className.value,academic_year_id:yearId.value,grade_id:gradeId.value,track_id:trackId.value}); className.value=''; message.value='کلاس ثبت شد.'; [classes.value,subscription.value]=await Promise.all([collectPages<ClassRow>(api,'classrooms'),api<Subscription>('subscription')]); session.rows=classes.value; });}
function inviteStaff() {void run(async()=>{const r=await api<{invitation_token:string}>('staff','POST',{name:staffName.value,role:staffRole.value}); invite.value=r.invitation_token; inviteTitle.value='کد دعوت '+staffName.value; staffName.value=''; staff.value=await collectPages<Staff>(api,'staff'); message.value='حساب ایجاد شد.'; });}
function assign() {void run(async()=>{ await api('classrooms/'+classId.value+'/teacher-assignments','POST',{teacher_membership_id:teacherId.value,subject_id:subjectId.value}); message.value='معلم به درس این کلاس تخصیص یافت.'; assignments.value=await collectPages<Assignment>(api,'classrooms/'+classId.value+'/teacher-assignments'); });}
function endAssignment(a:Assignment) {if(!window.confirm('تخصیص '+a.teacher_name+' به '+a.subject_title+' پایان یابد؟'))return;void run(async()=>{await api('classrooms/'+classId.value+'/teacher-assignments/'+a.id,'DELETE');assignments.value=await collectPages<Assignment>(api,'classrooms/'+classId.value+'/teacher-assignments');message.value='تخصیص پایان یافت.';});}
function endEnrollment(s:Student) {if(!window.confirm('ثبت‌نام '+s.display_name+' در این کلاس پایان یابد؟ سابقه آموزشی باقی می‌ماند.'))return;void run(async()=>{await api('classrooms/'+classId.value+'/students/'+s.id,'DELETE');students.value=await collectPages<Student>(api,'classrooms/'+classId.value+'/students');studentId.value='';message.value='ثبت‌نام پایان یافت.';});}
function archiveClass() {if(!window.confirm('این کلاس بایگانی شود؟ سابقه آموزشی حذف نمی‌شود.'))return;void run(async()=>{await api('classrooms/'+classId.value+'/archive','POST');classId.value='';students.value=[];subjects.value=[];assignments.value=[];[classes.value,subscription.value]=await Promise.all([collectPages<ClassRow>(api,'classrooms'),api<Subscription>('subscription')]);session.rows=classes.value;message.value='کلاس بایگانی شد.';});}
function createStudent() {void run(async()=>{const r=await api<{invitation_token:string}>('classrooms/'+classId.value+'/students','POST',{display_name:studentName.value}); invite.value=r.invitation_token; inviteTitle.value='کد فعال‌سازی رمزی '+studentName.value; studentName.value=''; students.value=await collectPages<Student>(api,'classrooms/'+classId.value+'/students'); message.value='دانش‌آموز ثبت شد.'; });}
function issue(s:Student) {if(!window.confirm('با صدور لینک جدید، لینک قبلی دانش‌آموز باطل خواهد شد. ادامه می‌دهید؟'))return; void run(async()=>{const r=await api<{token:string;url?:string;expires_at:string}>('classrooms/'+classId.value+'/students/'+s.id+'/access-link','POST'); invite.value=r.url || r.token; inviteTitle.value='لینک خصوصی '+s.display_name+' — اعتبار تا '+new Date(r.expires_at).toLocaleDateString('fa-IR'); });}
function revoke(s:Student) {if(!window.confirm('لینک مستقیم دانش‌آموز باطل شود؟'))return; void run(async()=>{await api('classrooms/'+classId.value+'/students/'+s.id+'/access-link','DELETE');message.value='لینک باطل شد.';});}
function verifyParent() {void run(async()=>{await api('parents/'+parentId.value+'/children/'+studentId.value,'POST',{consent_verified:consent.value}); consent.value=false; message.value='رابطه والد و دانش‌آموز تأیید شد.';});}
function saveBranding() {void run(async()=>{const brand=await api<Branding>('school/branding','PATCH',{display_name:display.value,primary:primary.value,secondary:secondary.value}); if(session.school)session.school.branding=brand;setCssVar('primary',brand.primary);setCssVar('secondary',brand.secondary);message.value='هویت بصری مدرسه ذخیره شد.';});}
function saveMode() {if(!window.confirm('روش ورود دانش‌آموزان تغییر کند؟'))return;void run(async()=>{await api('school/student-auth-mode','PATCH',{mode:authMode.value});if(school.value)school.value.student_auth_mode=authMode.value;message.value='روش ورود ذخیره شد.';});}
async function copyInvite() {try {await navigator.clipboard.writeText(invite.value);message.value='کپی شد.';}catch{error.value='مقدار را از کادر انتخاب و کپی کنید.';}}
</script>
<template>
  <div class="q-gutter-y-md">
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner>
    <q-banner v-if="message" class="bg-green-1" role="status">{{ message }}</q-banner>
    <q-banner v-if="invite" class="bg-blue-1">
      {{ inviteTitle }} — فقط به صاحب حساب تحویل دهید. کد فعال‌سازی ۲۴ ساعت اعتبار دارد؛ زمان انقضای لینک در عنوان نمایش داده می‌شود.
      <q-input :model-value="invite" readonly outlined dir="ltr" class="q-mt-sm" />
      <q-btn flat label="کپی" @click="copyInvite" /><q-btn flat label="تحویل گرفتم" @click="invite=''" />
    </q-banner>
    <q-btn outline color="primary" label="تازه‌سازی" :disable="session.busy" @click="run(load)" />
    <q-card v-if="subscription?.subscription" flat bordered class="q-pa-md">
      <h2 class="text-h6 q-mt-none">اشتراک مدرسه — {{ subscription.subscription.title }}</h2>
      <p>{{ subscription.active_classrooms }} کلاس فعال از {{ subscription.subscription.max_classrooms ?? 'نامحدود' }}؛ سقف دانش‌آموز هر کلاس: {{ subscription.subscription.max_students_per_classroom ?? 'نامحدود' }}</p>
    </q-card>
    <q-card flat bordered class="q-pa-md">
      <h2 class="text-h6 q-mt-none">هویت بصری و روش ورود</h2>
      <q-form class="q-gutter-md" @submit="saveBranding">
        <q-input v-model="display" outlined label="نام نمایشی مدرسه" maxlength="120" required />
        <label class="row items-center q-gutter-sm"><span>رنگ اصلی</span><input v-model="primary" type="color" /></label>
        <label class="row items-center q-gutter-sm"><span>رنگ مکمل</span><input v-model="secondary" type="color" /></label>
        <q-btn type="submit" color="primary" label="ذخیره هویت بصری" :disable="session.busy || !school" />
      </q-form>
      <q-separator class="q-my-md" />
      <q-select v-model="authMode" :disable="session.busy" outlined emit-value map-options :options="authModes" label="روش ورود دانش‌آموزان" />
      <q-btn color="primary" label="ذخیره روش ورود" class="q-mt-sm" :disable="session.busy || !school" @click="saveMode" />
    </q-card>
    <q-card flat bordered class="q-pa-md">
      <h2 class="text-h6 q-mt-none">سال تحصیلی و کلاس</h2>
      <q-form class="q-gutter-md" @submit="createYear">
        <q-input v-model="yearTitle" outlined label="عنوان سال تحصیلی (مثلاً ۱۴۰۵–۱۴۰۶)" maxlength="80" required />
        <q-input v-model="starts" outlined type="date" label="شروع (میلادی)" stack-label required />
        <q-input v-model="ends" outlined type="date" label="پایان (میلادی)" stack-label required />
        <q-btn color="primary" type="submit" label="ایجاد سال تحصیلی" :disable="session.busy" />
      </q-form>
      <q-separator class="q-my-md" />
      <q-form class="q-gutter-md" @submit="createClass">
        <q-input v-model="className" outlined label="نام کلاس" maxlength="100" required />
        <q-select v-model="yearId" outlined :options="years" option-label="title" option-value="id" emit-value map-options label="سال تحصیلی" />
        <q-select v-model="gradeId" outlined :options="grades" option-label="title" option-value="id" emit-value map-options label="پایه" />
        <template v-if="gradeId">
          <q-select v-model="offerId" outlined :options="tracks" option-label="title" option-value="id" emit-value map-options label="افزودن رشته به پایه مدرسه" />
          <q-btn outline color="primary" label="فعال‌سازی رشته" :disable="session.busy || !offerId" @click="offerTrack" />
          <q-select v-if="availableTracks.length" v-model="trackId" outlined :options="availableTracks" option-label="title" option-value="id" emit-value map-options label="رشته کلاس" />
        </template>
        <q-btn color="primary" type="submit" label="ایجاد کلاس" :disable="session.busy || !yearId || !gradeId" />
      </q-form>
    </q-card>
    <q-card flat bordered class="q-pa-md">
      <h2 class="text-h6 q-mt-none">همکاران و والدین</h2>
      <q-form class="q-gutter-md" @submit="inviteStaff">
        <q-input v-model="staffName" outlined label="نام و نام خانوادگی" required maxlength="120" />
        <q-select v-model="staffRole" outlined :options="[{label:'معلم',value:'teacher'},{label:'والد',value:'parent'}]" emit-value map-options label="نقش" />
        <q-btn color="primary" type="submit" label="ایجاد حساب و کد دعوت" :disable="session.busy || !!invite" />
      </q-form>
      <q-list separator class="q-mt-md"><q-item v-for="s in staff" :key="s.id+'/'+s.role"><q-item-section>{{ s.name }} — {{ s.role==='teacher'?'معلم':'والد' }}</q-item-section></q-item></q-list>
    </q-card>
    <q-card flat bordered class="q-pa-md">
      <h2 class="text-h6 q-mt-none">مدیریت هر کلاس</h2>
      <q-select :model-value="classId" outlined :options="activeClasses" option-label="name" option-value="id" emit-value map-options label="کلاس" :disable="session.busy" @update:model-value="selectClass" />
      <template v-if="classId">
        <q-btn flat color="negative" label="بایگانی کلاس" :disable="session.busy || !!invite" class="q-mt-sm" @click="archiveClass" />
        <h3 class="text-subtitle1">تخصیص معلم به درس</h3>
        <p>برای هر درس و هر کلاس می‌توانید معلم مربوط را جداگانه انتخاب کنید؛ هر معلم می‌تواند چند تخصیص داشته باشد.</p>
        <q-form class="q-gutter-md" @submit="assign">
          <q-select v-model="teacherId" outlined :options="teachers" option-label="name" option-value="id" emit-value map-options label="معلم" />
          <q-select v-model="subjectId" outlined :options="subjects" option-label="title" option-value="id" emit-value map-options label="درس پایه" />
          <q-btn color="primary" type="submit" label="ثبت تخصیص" :disable="session.busy || !teacherId || !subjectId" />
        </q-form>
        <q-list separator class="q-mt-md"><q-item v-for="a in assignments" :key="a.id" class="q-px-none"><q-item-section>{{ a.subject_title }} — {{ a.teacher_name }}<q-btn flat color="negative" label="پایان تخصیص" :disable="session.busy" @click="endAssignment(a)" /></q-item-section></q-item></q-list>
        <q-separator class="q-my-md" />
        <h3 class="text-subtitle1">دانش‌آموزان</h3>
        <q-form class="q-gutter-md" @submit="createStudent">
          <q-input v-model="studentName" outlined label="نام دانش‌آموز" maxlength="120" required />
          <q-btn color="primary" type="submit" label="ثبت دانش‌آموز" :disable="session.busy || !!invite" />
        </q-form>
        <q-list separator class="q-mt-md"><q-item v-for="s in students" :key="s.id" class="q-px-none"><q-item-section>
          <q-item-label>{{ s.display_name }}</q-item-label>
          <div class="q-gutter-sm q-mt-xs"><q-btn v-if="school?.student_auth_mode!=='password_only'" outline color="primary" label="صدور لینک" :disable="session.busy || !!invite" @click="issue(s)" /><q-btn flat color="negative" label="ابطال لینک" :disable="session.busy || !!invite" @click="revoke(s)" /><q-btn flat color="negative" label="پایان ثبت‌نام" :disable="session.busy || !!invite" @click="endEnrollment(s)" /></div>
        </q-item-section></q-item></q-list>
        <q-separator class="q-my-md" />
        <h3 class="text-subtitle1">تأیید دسترسی والد</h3>
        <q-form class="q-gutter-md" @submit="verifyParent">
          <q-select v-model="parentId" outlined :options="parents" option-label="name" option-value="id" emit-value map-options label="والد" />
          <q-select v-model="studentId" outlined :options="students" option-label="display_name" option-value="id" emit-value map-options label="دانش‌آموز" />
          <q-checkbox v-model="consent" label="رابطه و رضایت والد بررسی و تأیید شده است." />
          <q-btn type="submit" color="primary" label="تأیید رابطه" :disable="session.busy || !parentId || !studentId || !consent" />
        </q-form>
      </template>
    </q-card>
  </div>
</template>
