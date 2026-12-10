<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';
type Title={id:string;title:string};
type Version=Title & {version:number;published_at:string|null};
type Node=Title & {kind:string;parent_id:string|null;skill_version_id:string|null};
const session=useSessionStore();
const systems=ref<Title[]>([]), versions=ref<Version[]>([]), nodes=ref<Node[]>([]);
const system=ref(''), version=ref(''), code=ref(''), systemTitle=ref(''), locale=ref('fa'), versionTitle=ref(''), nodeTitle=ref(''), kind=ref('grade'), parent=ref(''), stableCode=ref(''), expected=ref<number|null>(null), skillId=ref('');
const error=ref(''), message=ref('');
const types=[{label:'پایه',value:'grade'},{label:'رشته',value:'track'},{label:'درس',value:'subject'},{label:'فصل',value:'chapter'},{label:'مبحث',value:'topic'},{label:'مهارت',value:'skill'},{label:'زیرمهارت',value:'subskill'}];
const allowed:Record<string,string[]>={grade:[],track:['grade'],subject:['grade','track'],chapter:['subject'],topic:['chapter'],skill:['topic'],subskill:['skill']};
const isSkill=computed(()=>kind.value==='skill'||kind.value==='subskill');
const draft=computed(()=>versions.value.some(v=>v.id===version.value&&!v.published_at));
function path(n:Node):string {const p=nodes.value.find(x=>x.id===n.parent_id);return p?path(p)+' / '+n.title:n.title;}
const parents=computed(()=>nodes.value.filter(n=>allowed[kind.value]?.includes(n.kind)).map(n=>({id:n.id,title:path(n)})));
async function run(action:()=>Promise<void>){if(session.busy)return;session.busy=true;error.value='';message.value='';try{await action();}catch(e){error.value=e instanceof ApiError?e.message:'ارتباط با سامانه برقرار نشد.';}finally{session.busy=false;}}
async function load(){systems.value=await collectPages<Title>(api,'education-systems');}
let initialized=false;
watch(()=>session.busy,busy=>{if(!busy&&!session.busy&&!initialized){initialized=true;void run(load);}}, {immediate:true});
async function loadVersions(){versions.value=await collectPages<Version>(api,'education-systems/'+system.value+'/versions');}
function selectSystem(id:string){system.value=id;version.value='';versions.value=[];nodes.value=[];skillId.value='';if(id)void run(loadVersions);}
async function loadNodes(){nodes.value=await collectPages<Node>(api,'curriculum-versions/'+version.value+'/nodes');}
function selectVersion(id:string){version.value=id;nodes.value=[];parent.value='';skillId.value='';if(id)void run(loadNodes);}
function createSystem(){void run(async()=>{await api('education-systems','POST',{code:code.value,title:systemTitle.value,locale:locale.value});code.value='';systemTitle.value='';await load();message.value='نظام آموزشی ثبت شد.';});}
function createVersion(){void run(async()=>{const r=await api<{id:string}>('education-systems/'+system.value+'/versions','POST',{title:versionTitle.value});versionTitle.value='';await loadVersions();version.value=r.id;nodes.value=[];parent.value='';message.value='پیش‌نویس برنامه درسی ایجاد شد.';});}
function createNode(){void run(async()=>{
  if(isSkill.value&&!skillId.value){const s=await api<{id:string}>('education-systems/'+system.value+'/skills','POST',{stable_code:stableCode.value,title:nodeTitle.value,expected_time_ms:expected.value==null||String(expected.value)===''?null:Number(expected.value)*1000});skillId.value=s.id;}
  await api('curriculum-versions/'+version.value+'/nodes','POST',{kind:kind.value,title:nodeTitle.value,parent_id:parent.value||null,skill_version_id:isSkill.value?skillId.value:null,position:nodes.value.length});
  skillId.value='';nodeTitle.value='';stableCode.value='';expected.value=null;await loadNodes();message.value='گره آموزشی ثبت شد.';
});}
function publish(){if(!window.confirm('پس از انتشار این نسخه قابل تغییر نیست. منتشر شود؟'))return;void run(async()=>{await api('curriculum-versions/'+version.value+'/publish','POST');await loadVersions();message.value='نسخه برنامه درسی منتشر شد.';});}
</script>
<template>
  <q-card flat bordered class="q-pa-md q-mt-md">
    <h2 class="text-h6 q-mt-none">برنامه درسی و مهارت‌ها</h2>
    <p>ابتدا نظام و نسخه برنامه را تعریف کنید و ساختار را از پایه تا مهارت بسازید؛ تنها مهارت‌های منتشرشده در بازی قابل استفاده‌اند.</p>
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner><q-banner v-if="message" class="bg-green-1" role="status">{{ message }}</q-banner>
    <q-btn flat color="primary" label="تازه‌سازی" :disable="session.busy" @click="run(load)" />
    <q-form class="q-gutter-md" @submit="createSystem">
      <q-input v-model="systemTitle" outlined label="نام نظام آموزشی" required maxlength="120" /><q-input v-model="code" outlined dir="ltr" label="کد لاتین نظام" maxlength="80" required /><q-input v-model="locale" outlined label="زبان (fa)" dir="ltr" required />
      <q-btn type="submit" color="primary" label="ثبت نظام" :disable="session.busy" />
    </q-form>
    <q-separator class="q-my-md" />
    <q-select :model-value="system" outlined :options="systems" option-label="title" option-value="id" emit-value map-options label="نظام آموزشی" :disable="session.busy" @update:model-value="selectSystem" />
    <template v-if="system"><q-form class="q-gutter-md q-my-sm" @submit="createVersion"><q-input v-model="versionTitle" outlined label="عنوان نسخه جدید" required /><q-btn type="submit" color="primary" label="ساخت نسخه" :disable="session.busy" /></q-form>
    <q-select :model-value="version" outlined :options="versions.map(v=>({id:v.id,title:v.title+' — نسخه '+v.version+(v.published_at?' (منتشرشده)':' (پیش‌نویس)')}))" option-label="title" option-value="id" emit-value map-options label="نسخه برنامه درسی" :disable="session.busy" @update:model-value="selectVersion" /></template>
    <template v-if="version">
      <q-list separator class="q-mt-md"><q-item v-for="n in nodes" :key="n.id" class="q-px-none"><q-item-section>{{ path(n) }}<q-item-label caption>{{ types.find(t=>t.value===n.kind)?.label }}</q-item-label></q-item-section></q-item></q-list>
      <q-form v-if="draft" class="q-gutter-md q-mt-sm" @submit="createNode">
        <q-select v-model="kind" outlined :options="types" emit-value map-options label="نوع گره" :disable="session.busy || !!skillId" @update:model-value="parent=''" />
        <q-select v-if="kind!=='grade'" v-model="parent" outlined :options="parents" option-label="title" option-value="id" emit-value map-options label="والد" :disable="session.busy" />
        <q-input v-model="nodeTitle" outlined label="عنوان" maxlength="120" required :disable="!!skillId" />
        <template v-if="isSkill"><q-input v-model="stableCode" outlined dir="ltr" label="شناسه پایدار مهارت (لاتین)" maxlength="120" required :disable="!!skillId" /><q-input v-model.number="expected" outlined type="number" label="زمان مورد انتظار (ثانیه؛ اختیاری)" min="1" max="3600" :disable="!!skillId" /></template>
        <p v-if="skillId">مهارت ذخیره شده است؛ برای اتصال آن، ثبت گره را دوباره بزنید.</p>
        <q-btn color="primary" type="submit" label="افزودن گره" :disable="session.busy || (kind!=='grade'&&!parent)" />
      </q-form>
      <q-btn v-if="draft" color="positive" label="انتشار برنامه درسی" class="q-mt-md" :disable="session.busy || !nodes.some(n=>!!n.skill_version_id)" @click="publish" />
    </template>
  </q-card>
</template>
