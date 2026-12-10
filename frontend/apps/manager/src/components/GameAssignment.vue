<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';
type Classroom={id:string;name:string;state:string};
type Game={version_id:string;title:string;version:number;subject_id:string;published_at:string|null};
type Student={id:string;display_name:string;active:boolean};
type Assignment={id:string;title:string;classroom_id:string;due_at:string|null;mandatory:boolean};
const session=useSessionStore();
const classes=ref<Classroom[]>([]), games=ref<Game[]>([]), students=ref<Student[]>([]), assignments=ref<Assignment[]>([]);
const classroom=ref(''), subjectIds=ref<string[]>([]), game=ref(''), recipients=ref<string[]>([]), target=ref('all'), deadline=ref(''), limit=ref<number|null>(null), mandatory=ref(true), error=ref(''), message=ref('');
const available=computed(()=>games.value.filter(g=>g.published_at&&subjectIds.value.includes(g.subject_id)).map(g=>({id:g.version_id,title:g.title+' — نسخه '+g.version})));
async function run(action:()=>Promise<void>){if(session.busy)return;session.busy=true;error.value='';message.value='';try{await action();}catch(e){error.value=e instanceof ApiError?e.message:'ارتباط با سامانه برقرار نشد.';}finally{session.busy=false;}}
async function load(){[classes.value,games.value,assignments.value]=await Promise.all([collectPages<Classroom>(api,'classrooms'),collectPages<Game>(api,'games'),collectPages<Assignment>(api,'assignments')]);classes.value=classes.value.filter(c=>c.state==='active');if(classroom.value)await loadClass();}
let initialized=false;
watch(()=>session.busy,busy=>{if(!busy&&!session.busy&&!initialized){initialized=true;void run(load);}}, {immediate:true});
async function loadClass(){const [subjects,roster]=await Promise.all([api<{id:string}[]>('classrooms/'+classroom.value+'/subjects'),collectPages<Student>(api,'classrooms/'+classroom.value+'/students')]);subjectIds.value=subjects.map(s=>s.id);students.value=roster.filter(s=>s.active);}
function chooseClass(id:string){classroom.value=id;subjectIds.value=[];students.value=[];recipients.value=[];game.value='';if(id)void run(loadClass);}
function assign(){if(target.value==='selected'&&!recipients.value.length)return;void run(async()=>{
  await api('assignments','POST',{game_version_id:game.value,classroom_id:classroom.value,student_ids:target.value==='all'?null:recipients.value,due_at:deadline.value?new Date(deadline.value).toISOString():null,attempt_limit:limit.value==null||String(limit.value)===''?null:Number(limit.value),mandatory:mandatory.value});
  message.value='بازی تخصیص یافت؛ دانش‌آموزان مجاز آن را در پنل خود می‌بینند.';assignments.value=await collectPages<Assignment>(api,'assignments');game.value='';recipients.value=[];
});}
</script>
<template>
  <q-card flat bordered class="q-pa-md q-mt-md">
    <h2 class="text-h6 q-mt-none">تخصیص بازی‌های منتشرشده</h2>
    <p>پس از انتشار بازی، فهرست را تازه‌سازی کنید. فقط درس‌های مجاز کلاس قابل تخصیص هستند.</p>
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner><q-banner v-if="message" class="bg-green-1" role="status">{{ message }}</q-banner>
    <q-btn flat color="primary" label="تازه‌سازی فهرست بازی‌ها و کلاس‌ها" :disable="session.busy" @click="run(load)" />
    <q-form class="q-gutter-md" @submit="assign">
      <q-select :model-value="classroom" outlined :options="classes" option-label="name" option-value="id" emit-value map-options label="کلاس" :disable="session.busy" @update:model-value="chooseClass" />
      <q-select v-model="game" outlined :options="available" option-label="title" option-value="id" emit-value map-options label="بازی و نسخه" :disable="!classroom||session.busy" />
      <q-option-group v-model="target" :options="[{label:'تمام دانش‌آموزان فعلی کلاس',value:'all'},{label:'دانش‌آموزان منتخب',value:'selected'}]" />
      <q-select v-if="target==='selected'" v-model="recipients" outlined multiple use-chips :options="students" option-label="display_name" option-value="id" emit-value map-options label="دانش‌آموزان" />
      <q-input v-model="deadline" outlined type="datetime-local" label="مهلت (به وقت دستگاه شما؛ اختیاری)" stack-label />
      <q-input v-model.number="limit" outlined type="number" label="تعداد تلاش مجاز (خالی = نامحدود)" min="1" max="100" />
      <q-checkbox v-model="mandatory" label="تمرین اجباری" />
      <q-btn type="submit" color="primary" label="ثبت تخصیص" :disable="session.busy||!classroom||!game||(target==='selected'&&!recipients.length)||!students.length" />
    </q-form>
    <q-list separator class="q-mt-lg"><q-item v-for="a in assignments" :key="a.id" class="q-px-none"><q-item-section>{{ a.title }}<q-item-label caption>{{ classes.find(c=>c.id===a.classroom_id)?.name || 'کلاس بایگانی‌شده' }} — {{ a.mandatory?'اجباری':'اختیاری' }} — {{ a.due_at?new Date(a.due_at).toLocaleString('fa-IR'):'بدون مهلت' }}</q-item-label></q-item-section></q-item></q-list>
  </q-card>
</template>
