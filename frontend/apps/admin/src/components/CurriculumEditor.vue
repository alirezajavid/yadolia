<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';
type Title={id:string;title:string;code?:string;locale?:string};
type Version=Title & {version:number;published_at:string|null};
type Node=Title & {kind:string;parent_id:string|null;skill_version_id:string|null};
const session=useSessionStore();
const versionForm=ref(false), editVersion=ref(''), nodeForm=ref(false), editNode=ref('');
const route=useRoute(), router=useRouter();
const form=computed(()=>route.path.endsWith('/new') || route.path.endsWith('/edit'));
const editing=computed(()=>route.path.endsWith('/edit') && typeof route.params.id==='string' ? route.params.id : '');
const columns=[{name:'title',label:'نام',field:'title',align:'right' as const},{name:'code',label:'شناسه',field:'code',align:'right' as const},{name:'actions',label:'عملیات',field:'id',align:'right' as const}];
function fill(){const row=systems.value.find(r=>r.id===editing.value);systemTitle.value=row?.title||'';code.value=row?.code||'';locale.value=row?.locale||'fa';}
function remove(id:string){if(window.confirm('نظام آموزشی حذف شود؟'))void run(async()=>{await api('education-systems/'+id,'DELETE');await load();});}
watch(()=>route.fullPath,()=>void run(sync));
async function sync(){fill();system.value=typeof route.params.id==='string' && route.path.includes('/versions')?route.params.id:'';version.value='';versions.value=[];nodes.value=[];versionForm.value=false;nodeForm.value=false;if(system.value){await loadVersions();if(typeof route.params.version==='string'){version.value=route.params.version;await loadNodes();}}}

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
async function load(){systems.value=await collectPages<Title>(api,'education-systems');await sync();}
let initialized=false;
watch(()=>session.busy,busy=>{if(!busy&&!session.busy&&!initialized){initialized=true;void run(load);}}, {immediate:true});
async function loadVersions(){versions.value=await collectPages<Version>(api,'education-systems/'+system.value+'/versions');}
function selectSystem(id:string){void router.push('/education-systems/'+id+'/versions');}
async function loadNodes(){nodes.value=await collectPages<Node>(api,'curriculum-versions/'+version.value+'/nodes');}
function selectVersion(id:string){void router.push('/education-systems/'+system.value+'/versions/'+id+'/nodes');}
function createSystem(){void run(async()=>{await api(editing.value?'education-systems/'+editing.value:'education-systems',editing.value?'PATCH':'POST',{code:code.value,title:systemTitle.value,locale:locale.value});await router.push('/education-systems');code.value='';systemTitle.value='';await load();message.value='نظام آموزشی ثبت شد.';});}
function createVersion(){void run(async()=>{await api('education-systems/'+system.value+'/versions'+(editVersion.value?'/'+editVersion.value:''),editVersion.value?'PATCH':'POST',{title:versionTitle.value});versionTitle.value='';versionForm.value=false;editVersion.value='';await loadVersions();message.value='نسخه برنامه درسی ذخیره شد.';});}
function deleteVersion(id:string){if(window.confirm('پیش‌نویس خالی حذف شود؟'))void run(async()=>{await api('education-systems/'+system.value+'/versions/'+id,'DELETE');await loadVersions();});}
function deleteNode(id:string){if(window.confirm('گره حذف شود؟'))void run(async()=>{await api('curriculum-versions/'+version.value+'/nodes/'+id,'DELETE');await loadNodes();});}
function createNode(){void run(async()=>{
  if(editNode.value){await api('curriculum-versions/'+version.value+'/nodes/'+editNode.value,'PATCH',{title:nodeTitle.value});editNode.value='';nodeForm.value=false;await loadNodes();return;}

  if(isSkill.value&&!skillId.value){const s=await api<{id:string}>('education-systems/'+system.value+'/skills','POST',{stable_code:stableCode.value,title:nodeTitle.value,expected_time_ms:expected.value==null||String(expected.value)===''?null:Number(expected.value)*1000});skillId.value=s.id;}
  await api('curriculum-versions/'+version.value+'/nodes','POST',{kind:kind.value,title:nodeTitle.value,parent_id:parent.value||null,skill_version_id:isSkill.value?skillId.value:null,position:nodes.value.length});
  skillId.value='';nodeForm.value=false;nodeTitle.value='';stableCode.value='';expected.value=null;await loadNodes();message.value='گره آموزشی ثبت شد.';
});}
function publish(){if(!window.confirm('پس از انتشار این نسخه قابل تغییر نیست. منتشر شود؟'))return;void run(async()=>{await api('curriculum-versions/'+version.value+'/publish','POST');await loadVersions();message.value='نسخه برنامه درسی منتشر شد.';});}
</script>
<template>
  <q-card flat bordered class="q-pa-md q-mt-md">
    <h2 class="text-h6 q-mt-none">برنامه درسی و مهارت‌ها</h2>
    <p>ابتدا نظام و نسخه برنامه را تعریف کنید و ساختار را از پایه تا مهارت بسازید؛ تنها مهارت‌های منتشرشده در بازی قابل استفاده‌اند.</p>
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner><q-banner v-if="message" class="bg-green-1" role="status">{{ message }}</q-banner>
    <q-btn flat color="primary" label="تازه‌سازی" :disable="session.busy" @click="run(load)" />
    <template v-if="!form && !system">
      <q-btn color="primary" label="افزودن نظام آموزشی" to="/education-systems/new" />
      <q-table flat :columns="columns" :rows="systems" row-key="id">
        <template #body-cell-actions="p"><q-td :props="p"><q-btn flat label="ویرایش" color="primary" :to="'/education-systems/'+p.row.id+'/edit'" /><q-btn flat label="حذف" color="negative" :disable="session.busy" @click="remove(p.row.id)" /><q-btn flat label="نسخه‌ها" @click="selectSystem(p.row.id)" /></q-td></template>
      </q-table>
    </template>
    <q-form v-else-if="form" class="q-gutter-md" @submit="createSystem">
      <q-btn flat label="بازگشت" to="/education-systems" />
      <q-input v-model="systemTitle" outlined label="نام نظام آموزشی" required maxlength="120" /><q-input v-model="code" outlined dir="ltr" label="کد لاتین نظام" :readonly="!!editing" maxlength="80" required /><q-input v-model="locale" outlined label="زبان (fa)" dir="ltr" required />
      <q-btn type="submit" color="primary" label="ثبت نظام" :disable="session.busy" />
    </q-form>
    <template v-if="system && !form">
      <q-btn flat label="بازگشت به نظام‌ها" to="/education-systems" />
      <template v-if="!version">
        <h3 class="text-h6">نسخه‌های برنامه درسی</h3>
        <q-btn color="primary" label="افزودن نسخه" @click="versionForm=true;editVersion='';versionTitle=''" />
        <q-form v-if="versionForm" class="q-gutter-md q-my-sm" @submit="createVersion"><q-input v-model="versionTitle" outlined label="عنوان نسخه" required /><q-btn type="submit" color="primary" label="ذخیره" :disable="session.busy" /><q-btn flat label="لغو" @click="versionForm=false" /></q-form>
        <q-table flat :rows="versions" row-key="id" :columns="[{name:'title',label:'عنوان',field:'title',align:'right'},{name:'version',label:'نسخه',field:'version',align:'right'},{name:'actions',label:'عملیات',field:'id',align:'right'}]">
          <template #body-cell-actions="p"><q-td :props="p"><q-btn flat label="گره‌ها" @click="selectVersion(p.row.id)" /><q-btn flat color="primary" label="ویرایش" :disable="!!p.row.published_at" @click="versionForm=true;editVersion=p.row.id;versionTitle=p.row.title" /><q-btn flat color="negative" label="حذف" :disable="!!p.row.published_at" @click="deleteVersion(p.row.id)" /></q-td></template>
        </q-table>
      </template>
      <template v-if="version">
      <q-btn flat label="بازگشت به نسخه‌ها" :to="'/education-systems/'+system+'/versions'" />
      <h3 class="text-h6">گره‌های آموزشی</h3>
      <q-btn color="primary" label="افزودن گره" :disable="!draft" @click="nodeForm=true;editNode='';nodeTitle=''" />
      <q-table flat :rows="nodes" :columns="[{name:'title',label:'عنوان',field:'title',align:'right'},{name:'kind',label:'نوع',field:'kind',align:'right'},{name:'actions',label:'عملیات',field:'id',align:'right'}]" row-key="id">
        <template #body-cell-title="p"><q-td :props="p">{{ path(p.row) }}</q-td></template>
        <template #body-cell-actions="p"><q-td :props="p"><q-btn flat color="primary" label="ویرایش" :disable="!draft" @click="nodeForm=true;editNode=p.row.id;nodeTitle=p.row.title" /><q-btn flat color="negative" label="حذف" :disable="!draft" @click="deleteNode(p.row.id)" /></q-td></template>
      </q-table>
      <q-form v-if="draft && nodeForm" class="q-gutter-md q-mt-sm" @submit="createNode">
        <q-select v-if="!editNode" v-model="kind" outlined :options="types" emit-value map-options label="نوع گره" :disable="session.busy || !!skillId" @update:model-value="parent=''" />
        <q-select v-if="!editNode && kind!=='grade'" v-model="parent" outlined :options="parents" option-label="title" option-value="id" emit-value map-options label="والد" :disable="session.busy" />
        <q-input v-model="nodeTitle" outlined label="عنوان" maxlength="120" required :disable="!!skillId" />
        <template v-if="isSkill && !editNode"><q-input v-model="stableCode" outlined dir="ltr" label="شناسه پایدار مهارت (لاتین)" maxlength="120" required :disable="!!skillId" /><q-input v-model.number="expected" outlined type="number" label="زمان مورد انتظار (ثانیه؛ اختیاری)" min="1" max="3600" :disable="!!skillId" /></template>
        <p v-if="skillId">مهارت ذخیره شده است؛ برای اتصال آن، ثبت گره را دوباره بزنید.</p>
        <q-btn color="primary" type="submit" label="ذخیره گره" :disable="session.busy || (!editNode && kind!=='grade'&&!parent)" />
      <q-btn flat label="لغو" @click="nodeForm=false" /></q-form>
      <q-btn v-if="draft" color="positive" label="انتشار برنامه درسی" class="q-mt-md" :disable="session.busy || !nodes.some(n=>!!n.skill_version_id)" @click="publish" />
    </template>
    </template>
  </q-card>
</template>
