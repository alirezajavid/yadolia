<script setup lang="ts">
import { ref, watch } from 'vue';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';
type Classroom={id:string;name:string;state:string};
type Student={id:string;display_name:string;active:boolean};
const session=useSessionStore();
const classes=ref<Classroom[]>([]), students=ref<Student[]>([]);
const classroom=ref(''), name=ref(''), secret=ref(''), secretTitle=ref(''), message=ref(''), error=ref('');
const authMode=ref('');
async function run(action:()=>Promise<void>){if(session.busy)return;session.busy=true;error.value='';message.value='';try{await action();}catch(e){error.value=e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.';}finally{session.busy=false;}}
async function load(){classes.value=(await collectPages<Classroom>(api,'classrooms')).filter(c=>c.state==='active');authMode.value=(await api<{student_auth_mode:string}>('school')).student_auth_mode;}
let initialized=false;
watch(()=>session.busy,busy=>{if(!busy&&!session.busy&&!initialized){initialized=true;void run(load);}}, {immediate:true});
async function loadStudents(){students.value=await collectPages<Student>(api,'classrooms/'+classroom.value+'/students');}
function selectClass(id:string){classroom.value=id;students.value=[];if(id)void run(loadStudents);}
function createStudent(){void run(async()=>{const r=await api<{invitation_token:string}>('classrooms/'+classroom.value+'/students','POST',{display_name:name.value});secret.value=r.invitation_token;secretTitle.value='کد فعال‌سازی '+name.value+' (۲۴ ساعت)';name.value='';message.value='دانش‌آموز ثبت شد.';await loadStudents();});}
function issue(s:Student){if(!window.confirm('لینک قبلی باطل می‌شود. ادامه می‌دهید؟'))return;void run(async()=>{const r=await api<{token:string;url?:string;expires_at:string}>('classrooms/'+classroom.value+'/students/'+s.id+'/access-link','POST');secret.value=r.url||r.token;secretTitle.value='لینک '+s.display_name+' — تا '+new Date(r.expires_at).toLocaleDateString('fa-IR');});}
function revoke(s:Student){if(!window.confirm('لینک مستقیم دانش‌آموز باطل شود؟'))return;void run(async()=>{await api('classrooms/'+classroom.value+'/students/'+s.id+'/access-link','DELETE');message.value='لینک باطل شد.';});}
async function copy(){try{await navigator.clipboard.writeText(secret.value);message.value='کپی شد.';}catch{error.value='مقدار را از کادر انتخاب و کپی کنید.';}}
</script>
<template>
  <q-card flat bordered class="q-pa-md q-mt-md">
    <h2 class="text-h6 q-mt-none">دانش‌آموزان کلاس‌های من</h2>
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner>
    <q-banner v-if="message" class="bg-green-1" role="status">{{ message }}</q-banner>
    <q-banner v-if="secret" class="bg-blue-1 q-mb-md">{{ secretTitle }} — فقط خصوصی تحویل دهید.<q-input :model-value="secret" readonly outlined dir="ltr" /><q-btn flat label="کپی" @click="copy" /><q-btn flat label="تحویل گرفتم" @click="secret=''" /></q-banner>
    <q-btn flat color="primary" label="تازه‌سازی کلاس‌ها" :disable="session.busy" @click="run(load)" />
    <q-select :model-value="classroom" outlined :options="classes" option-label="name" option-value="id" emit-value map-options label="کلاس" :disable="session.busy" @update:model-value="selectClass" />
    <template v-if="classroom">
      <q-form class="q-gutter-md q-mt-sm" @submit="createStudent"><q-input v-model="name" outlined label="نام دانش‌آموز" maxlength="120" required /><q-btn type="submit" color="primary" label="ثبت دانش‌آموز" :disable="session.busy || !!secret" /></q-form>
      <q-list separator class="q-mt-md"><q-item v-for="s in students" :key="s.id" class="q-px-none"><q-item-section><q-item-label>{{ s.display_name }}</q-item-label><div class="q-gutter-sm q-mt-xs"><q-btn v-if="authMode!=='password_only'" outline color="primary" label="صدور لینک" :disable="session.busy || !!secret" @click="issue(s)" /><q-btn flat color="negative" label="ابطال لینک" :disable="session.busy || !!secret" @click="revoke(s)" /></div></q-item-section></q-item></q-list>
    </template>
  </q-card>
</template>
