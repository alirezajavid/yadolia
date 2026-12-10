<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';
const props=defineProps<{global?:boolean}>();
type Title={id:string;title:string};
type Version=Title & {published_at:string|null;version:number};
type Node=Title & {parent_id:string|null;skill_version_id:string|null};
type Question=Version & {question_id:string;kind:string;scope:string;can_edit:number|boolean};
const session=useSessionStore();
const systems=ref<Title[]>([]), versions=ref<Version[]>([]), nodes=ref<Node[]>([]), questions=ref<Question[]>([]);
const system=ref(''), version=ref(''), skill=ref(''), title=ref(''), scope=ref(props.global?'global':'private'), kind=ref('multiple_choice'), explanation=ref(''), difficulty=ref(2), expected=ref<number|null>(null), trueValue=ref(true), blank=ref(''), options=ref(''), items=ref(''), correct=ref<number[]>([]), pairs=ref<Record<number,number>>({}), error=ref(''), message=ref('');
const pending=ref<{id:string;version_id:string}|null>(null);
const kinds=[{label:'چندگزینه‌ای',value:'multiple_choice'},{label:'درست یا نادرست',value:'true_false'},{label:'جای خالی',value:'fill_in_blank'},{label:'مرتب‌سازی',value:'sequencing'},{label:'اتصال',value:'matching'},{label:'دسته‌بندی',value:'classification'}];
const lines=(text:string)=>text.split('\n').map(s=>s.trim()).filter(Boolean);
const choices=computed(()=>lines(options.value).map((text,index)=>({id:'o'+index,text,index})));
const itemRows=computed(()=>lines(items.value).map((text,index)=>({id:'i'+index,text,index})));
const hasOptions=computed(()=>!['true_false','fill_in_blank'].includes(kind.value));
const hasItems=computed(()=>['matching','classification'].includes(kind.value));
function path(n:Node):string{const p=nodes.value.find(x=>x.id===n.parent_id);return p?path(p)+' / '+n.title:n.title;}
const skills=computed(()=>nodes.value.filter(n=>!!n.skill_version_id).map(n=>({id:n.skill_version_id!,title:path(n)})));
watch([options,items,kind],()=>{correct.value=[];pairs.value={};});
async function run(action:()=>Promise<void>){if(session.busy)return;session.busy=true;error.value='';message.value='';try{await action();}catch(e){error.value=e instanceof ApiError?e.message:'ارتباط با سامانه برقرار نشد.';}finally{session.busy=false;}}
async function loadQuestions(){questions.value=await collectPages<Question>(api,'question-versions');}
async function load(){systems.value=await collectPages<Title>(api,'education-systems');await loadQuestions();}
let initialized=false;
watch(()=>session.busy,busy=>{if(!busy&&!session.busy&&!initialized){initialized=true;void run(load);}}, {immediate:true});
function chooseSystem(id:string){system.value=id;version.value='';versions.value=[];nodes.value=[];skill.value='';if(id)void run(async()=>{versions.value=(await collectPages<Version>(api,'education-systems/'+id+'/versions')).filter(v=>v.published_at);});}
function chooseVersion(id:string){version.value=id;nodes.value=[];skill.value='';if(id)void run(async()=>{nodes.value=await collectPages<Node>(api,'curriculum-versions/'+id+'/nodes');});}
function save(){
  if(!skill.value||(hasOptions.value&&(choices.value.length<2||choices.value.length>10))||(kind.value==='multiple_choice'&&!correct.value.length)||(kind.value==='fill_in_blank'&&!blank.value.trim())||(hasItems.value&&(itemRows.value.length<2||itemRows.value.length>10||itemRows.value.some(i=>pairs.value[i.index]===undefined)))){error.value='مهارت، گزینه‌ها و پاسخ صحیح را بررسی کنید.';return;}
  const prompt={text:title.value,...(hasOptions.value?{options:choices.value.map(({id,text})=>({id,text}))}:{}),...(hasItems.value?{items:itemRows.value.map(({id,text})=>({id,text}))}:{})};
  const answer=kind.value==='true_false'?{value:trueValue.value}:kind.value==='fill_in_blank'?{text:blank.value}:kind.value==='multiple_choice'?{optionIds:correct.value.map(i=>'o'+i)}:kind.value==='sequencing'?{optionIds:choices.value.map(c=>c.id)}:{pairs:itemRows.value.map(i=>({itemId:i.id,optionId:'o'+pairs.value[i.index]}))};
  void run(async()=>{pending.value=await api('questions','POST',{kind:kind.value,scope:scope.value,prompt,answer_spec:answer,explanation:explanation.value,difficulty:Number(difficulty.value),expected_time_ms:expected.value==null||String(expected.value)===''?null:Number(expected.value),skills:[{skill_version_id:skill.value,weight_bp:10000}]});message.value='پیش‌نویس سؤال ذخیره شد.';await loadQuestions();});
}
function publish(id:string,versionId:string){if(!window.confirm('نسخه سؤال منتشر شود؟ پس از انتشار قابل تغییر نیست.'))return;void run(async()=>{await api('questions/'+id+'/versions/'+versionId+'/publish','POST');if(pending.value?.version_id===versionId)pending.value=null;await loadQuestions();message.value='سؤال منتشر شد.';});}
</script>
<template>
  <q-card flat bordered class="q-pa-md q-mt-md">
    <h2 class="text-h6 q-mt-none">بانک سؤال</h2>
    <p>سؤال آموزشی مستقل از بازی ذخیره و با نسخه منتشرشده قابل استفاده مجدد است.</p>
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner><q-banner v-if="message" class="bg-green-1" role="status">{{ message }}</q-banner>
    <q-btn flat color="primary" label="تازه‌سازی" :disable="session.busy" @click="run(load)" />
    <q-form class="q-gutter-md" @submit="save">
      <q-select v-model="kind" outlined :options="kinds" emit-value map-options label="نوع سؤال" />
      <q-select v-if="!global" v-model="scope" outlined :options="[{label:'خصوصی',value:'private'},{label:'مدرسه‌ای',value:'school'}]" emit-value map-options label="محدوده انتشار" />
      <q-select :model-value="system" outlined :options="systems" option-label="title" option-value="id" emit-value map-options label="نظام آموزشی" :disable="session.busy" @update:model-value="chooseSystem" />
      <q-select :model-value="version" outlined :options="versions" option-label="title" option-value="id" emit-value map-options label="نسخه منتشرشده" :disable="session.busy" @update:model-value="chooseVersion" />
      <q-select v-model="skill" outlined :options="skills" option-label="title" option-value="id" emit-value map-options label="مهارت" />
      <q-input v-model="title" outlined type="textarea" label="متن سؤال" maxlength="4000" required />
      <q-input v-if="hasOptions" v-model="options" outlined type="textarea" :label="kind==='sequencing'?'موارد به ترتیب صحیح (هر خط یک مورد)':'گزینه‌ها (هر خط یک گزینه، ۲ تا ۱۰)'" />
      <div v-if="kind==='multiple_choice'"><p>گزینه‌های صحیح را انتخاب کنید:</p><q-checkbox v-for="c in choices" :key="c.id" v-model="correct" :val="c.index" :label="c.text" class="full-width" /></div>
      <q-option-group v-if="kind==='true_false'" v-model="trueValue" :options="[{label:'درست',value:true},{label:'نادرست',value:false}]" />
      <q-input v-if="kind==='fill_in_blank'" v-model="blank" outlined label="پاسخ جای خالی" maxlength="500" />
      <template v-if="hasItems"><q-input v-model="items" outlined type="textarea" label="موارد (هر خط یک مورد، ۲ تا ۱۰)" /><q-select v-for="i in itemRows" :key="i.id" v-model="pairs[i.index]" outlined :options="choices" option-label="text" option-value="index" emit-value map-options :label="'پاسخ '+i.text" /></template>
      <q-input v-model="explanation" outlined type="textarea" label="توضیح آموزشی (اختیاری)" maxlength="4000" />
      <q-input v-model.number="difficulty" outlined type="number" label="سختی (۱ تا ۵)" min="1" max="5" required />
      <q-input v-model.number="expected" outlined type="number" label="زمان مورد انتظار (میلی‌ثانیه؛ اختیاری)" min="100" max="3600000" />
      <q-btn type="submit" color="primary" label="ذخیره پیش‌نویس سؤال" :disable="session.busy||!!pending||!skill" />
    </q-form>
    <q-banner v-if="pending" class="bg-blue-1 q-mt-md">پیش‌نویس ذخیره شد.<q-btn color="primary" label="انتشار" :disable="session.busy" @click="publish(pending.id,pending.version_id)" /><q-btn flat label="بعداً" @click="pending=null" /></q-banner>
    <q-list separator class="q-mt-lg"><q-item v-for="q in questions" :key="q.id" class="q-px-none"><q-item-section>{{ q.title }} — نسخه {{ q.version }}<q-item-label caption>{{ kinds.find(k=>k.value===q.kind)?.label }} — {{ q.published_at?'منتشرشده':'پیش‌نویس' }}</q-item-label><q-btn v-if="!q.published_at&&(global||Number(q.can_edit)===1)" flat label="انتشار سؤال" color="primary" :disable="session.busy" @click="publish(q.question_id,q.id)" /></q-item-section></q-item></q-list>
  </q-card>
</template>
