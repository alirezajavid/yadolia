<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError, collectPages } from '@yadolia/runtime-config';
import { api, useSessionStore } from '@/stores/session';
type Title={id:string;title:string};
type Version=Title & {version:number;published_at:string|null};
type Node=Title & {kind:string;parent_id:string|null;skill_version_id:string|null};
type ClassRow={id:string;name:string;state:string};
type Game=Version & {version_id:string;scope:string;subject_id:string;can_edit:number|boolean};
type Question={id:string;title:string;version:number;scope:string;published_at:string|null;expected_time_ms:number|null};
type Stage={source:string;title:string;question_version_ids:string[];question_count:number;min_accuracy:number;min_educational_score:number|null;successes_required:number;min_gap_seconds:number;require_all_mastered:boolean;teacher_approval:boolean;generator:{operation:string;a_min:number;a_max:number;b_min:number;b_max:number;remainder:string;allow_negative:boolean;difficulty:number;expected_time_ms:number|null;skill_version_id:string}};
const props=defineProps<{global?:boolean}>();
const session=useSessionStore();
const route=useRoute(), router=useRouter();
const form=computed(()=>route.path.endsWith('/new')||route.path.endsWith('/edit'));
const columns=[{name:'title',label:'عنوان بازی',field:'title',align:'right' as const},{name:'version',label:'نسخه',field:'version',align:'right' as const},{name:'published_at',label:'زمان انتشار',field:'published_at',align:'right' as const},{name:'actions',label:'عملیات',field:'id',align:'right' as const}];
function remove(g:Game){if(window.confirm('پیش‌نویس حذف شود؟'))void run(async()=>{await api('games/'+g.id+'/versions/'+g.version_id,'DELETE');await loadGames();});}
async function fill(){
  const g=games.value.find(g=>g.version_id===route.params.id && g.id===route.params.gameId);
  reviseGame.value='';created.value=null;title.value='';description.value='';subject.value='';classroom.value='';system.value='';curriculum.value='';stages.value=[newStage()];
  if (!g) return;
  useAsRevision(g);
  const d=await api<{description:string|null;subject_id:string;definition:{theme:string;assessment:{mode:string;speed_weight:number;adaptive?:{enabled:boolean}};reward?:{enabled:boolean};stages:(Omit<Stage,'source'|'generator'> & {generator:Stage['generator']|null})[]}}>('game-versions/'+g.version_id);
  description.value=d.description||''; theme.value=d.definition.theme; mode.value=d.definition.assessment.mode; speed.value=d.definition.assessment.speed_weight;adaptive.value=d.definition.assessment.adaptive?.enabled??true;reward.value=d.definition.reward?.enabled??true;
  for (const grade of grades.value) {const rows=await api<Title[]>('grades/'+grade.id+'/subjects');if(rows.some(r=>r.id===d.subject_id)){classroom.value=grade.id;subjects.value=rows;subject.value=d.subject_id;break;}}
  stages.value=d.definition.stages.map(s=>({...newStage(),...s,source:s.generator?'generator':'bank',generator:s.generator?{...newStage().generator,...s.generator}:newStage().generator}));
}
watch(()=>route.fullPath,()=>{void run(fill);});

const grades=ref<Title[]>([]);
const classes=ref<ClassRow[]>([]), subjects=ref<Title[]>([]), systems=ref<Title[]>([]), versions=ref<Version[]>([]), nodes=ref<Node[]>([]), games=ref<Game[]>([]);
const classroom=ref(''), subject=ref(''), system=ref(''), curriculum=ref(''), title=ref(''), description=ref(''), scope=ref(props.global?'global':'private'), theme=ref('simple'), mode=ref('explicit'), speed=ref(0), adaptive=ref(true), reward=ref(true), error=ref(''), message=ref(''), reviseGame=ref(''), created=ref<{id:string;version_id:string}|null>(null);
const newStage=():Stage=>({source:'generator',title:'مرحله '+(stages.value.length+1),question_version_ids:[],question_count:10,min_accuracy:90,min_educational_score:null,successes_required:3,min_gap_seconds:0,require_all_mastered:false,teacher_approval:false,generator:{operation:'multiply',a_min:2,a_max:9,b_min:2,b_max:9,remainder:'any',allow_negative:false,difficulty:2,expected_time_ms:10000,skill_version_id:''}});
const bank=ref<Question[]>([]);
const bankOptions=computed(()=>bank.value.filter(q=>q.published_at&&(scope.value==='private'||q.scope!=='private')&&(Number(speed.value)===0||q.expected_time_ms)).map(q=>({id:q.id,title:q.title+' — نسخه '+q.version})));
const stages=ref<Stage[]>([]);
stages.value.push(newStage());
const skills=computed(()=>nodes.value.filter(n=>n.skill_version_id).map(n=>({id:n.skill_version_id!,title:path(n)})));
function path(n:Node):string{const p=nodes.value.find(x=>x.id===n.parent_id);return p?path(p)+' / '+n.title:n.title;}
async function run(action:()=>Promise<void>){if(session.busy)return;session.busy=true;error.value='';message.value='';try{await action();}catch(e){error.value=e instanceof ApiError?e.message:'ارتباط با سامانه برقرار نشد.';}finally{session.busy=false;}}
async function loadGames(){games.value=await collectPages<Game>(api,'games');}
async function load(){systems.value=await collectPages<Title>(api,'education-systems');if(props.global){grades.value=await api('grades');}else{classes.value=(await collectPages<ClassRow>(api,'classrooms')).filter(c=>c.state==='active');}await loadGames();bank.value=await collectPages<Question>(api,'question-versions');await fill();}
let initialized=false;
watch(()=>session.busy,busy=>{if(!busy&&!session.busy&&!initialized){initialized=true;void run(load);}}, {immediate:true});
function chooseClass(id:string){classroom.value=id;subject.value='';subjects.value=[];if(id)void run(async()=>{subjects.value=await api(props.global?'grades/'+id+'/subjects':'classrooms/'+id+'/subjects');});}
function chooseSystem(id:string){system.value=id;curriculum.value='';versions.value=[];nodes.value=[];stages.value.forEach(s=>s.generator.skill_version_id='');if(id)void run(async()=>{versions.value=(await collectPages<Version>(api,'education-systems/'+id+'/versions')).filter(v=>v.published_at);});}
function chooseCurriculum(id:string){curriculum.value=id;nodes.value=[];stages.value.forEach(s=>s.generator.skill_version_id='');if(id)void run(async()=>{nodes.value=await collectPages<Node>(api,'curriculum-versions/'+id+'/nodes');});}
function save(){
  if(!subject.value||stages.value.some(s=>s.source==='generator'?!s.generator.skill_version_id:s.question_version_ids.length<Number(s.question_count))||(mode.value==='free_play'&&stages.value.length!==1)){error.value='درس، مهارت همه مراحل و تعداد مراحل را بررسی کنید.';return;}
  void run(async()=>{
    const definition={title:title.value,description:description.value,subject_id:subject.value,theme:theme.value,assessment:{mode:mode.value,accuracy_weight:100-Number(speed.value),speed_weight:Number(speed.value),purpose:'practice',adaptive:{enabled:adaptive.value,weak:60,consolidating:25,review:15},review_intervals:[1,3,7,14,30]},reward:{enabled:reward.value,stars:1,coins:5},stages:stages.value.map(({source,...s})=>({...s,question_version_ids:source==='bank'?s.question_version_ids:[],question_count:Number(s.question_count),min_accuracy:Number(s.min_accuracy),successes_required:Number(s.successes_required),min_gap_seconds:Number(s.min_gap_seconds),generator:source==='bank'?null:{...s.generator,a_min:Number(s.generator.a_min),a_max:Number(s.generator.a_max),b_min:Number(s.generator.b_min),b_max:Number(s.generator.b_max),difficulty:Number(s.generator.difficulty),expected_time_ms:s.generator.expected_time_ms==null||String(s.generator.expected_time_ms)===''?null:Number(s.generator.expected_time_ms)}}))};
    if(reviseGame.value){const result=await api<{id:string}>('games/'+reviseGame.value+'/versions','POST',definition);created.value={id:reviseGame.value,version_id:result.id};}else created.value=await api('games','POST',{...definition,scope:scope.value});
    message.value='پیش‌نویس بازی ذخیره شد؛ پس از بررسی آن را منتشر کنید.';await loadGames();
  });
}
function publish(){if(!created.value||!window.confirm('این نسخه بدون امکان تغییر منتشر شود؟'))return;void run(async()=>{const game=created.value!;await api('games/'+game.id+'/versions/'+game.version_id+'/publish','POST');created.value=null;reviseGame.value='';message.value='نسخه بازی منتشر شد.';await loadGames();});}
function useAsRevision(g:Game){reviseGame.value=g.id;scope.value=g.scope;created.value=null;title.value=g.title;message.value='تنظیمات جدید را وارد کنید؛ نسخه قبلی تغییر نمی‌کند. فقط بازی‌های ساخته‌شده توسط خود شما قابل ویرایش‌اند.';}
function publishDraft(g:Game){if(!window.confirm('نسخه '+g.version+' منتشر شود؟'))return;void run(async()=>{await api('games/'+g.id+'/versions/'+g.version_id+'/publish','POST');if(created.value?.version_id===g.version_id)created.value=null;await loadGames();message.value='بازی منتشر شد.';});}
</script>
<template>
 <q-card flat bordered class="q-pa-md q-mt-md">
  <div class="table-heading"><h2 class="text-h6 q-ma-none">بازی‌ساز آموزشی</h2><div class="table-actions"><q-btn v-if="!form" color="primary" icon="add" label="افزودن بازی" to="/games/new" /><q-btn flat round dense icon="refresh" aria-label="تازه‌سازی فهرست بازی‌ها" :disable="session.busy" @click="run(load)"><q-tooltip>تازه‌سازی</q-tooltip></q-btn><q-btn v-if="form" flat icon="arrow_back" label="بازگشت" to="/games" /></div></div>
  <p>با انتخاب سؤال از بانک یا تنظیم مولد ریاضی، بازی اختصاصی بسازید. مراحل تابع قوانین یادگیری هستند و پاسخ‌ صحیح در سرور محاسبه می‌شود.</p>
  <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner><q-banner v-if="message" class="bg-green-1" role="status">{{ message }}</q-banner>
  <q-form v-if="form" class="q-gutter-md" @submit="save">
    <q-input v-model="title" outlined label="عنوان بازی" maxlength="120" required /><q-input v-model="description" outlined type="textarea" label="توضیحات" maxlength="3000" />
    <q-select v-if="global" :model-value="classroom" outlined :options="grades" option-label="title" option-value="id" emit-value map-options label="پایه برای انتخاب درس" :disable="session.busy" @update:model-value="chooseClass" />
    <q-select v-else :model-value="classroom" outlined :options="classes" option-label="name" option-value="id" emit-value map-options label="کلاس برای انتخاب درس" :disable="session.busy" @update:model-value="chooseClass" />
    <q-select v-model="subject" outlined :options="subjects" option-label="title" option-value="id" emit-value map-options label="درس" :disable="session.busy" />
    <q-select :model-value="system" outlined :options="systems" option-label="title" option-value="id" emit-value map-options label="نظام آموزشی" :disable="session.busy" @update:model-value="chooseSystem" />
    <q-select :model-value="curriculum" outlined :options="versions" option-label="title" option-value="id" emit-value map-options label="نسخه منتشرشده برنامه درسی" :disable="session.busy" @update:model-value="chooseCurriculum" />
    <q-select v-if="!global && !reviseGame" v-model="scope" outlined :options="[{label:'خصوصی',value:'private'},{label:'مدرسه‌ای',value:'school'}]" emit-value map-options label="انتشار" />
    <q-select v-model="theme" outlined :options="[{label:'ساده',value:'simple'},{label:'فضا',value:'space'},{label:'جنگل',value:'forest'}]" emit-value map-options label="قالب" />
    <q-select v-model="mode" outlined :options="[{label:'آزمون آشکار',value:'explicit'},{label:'ارزیابی در جریان بازی',value:'embedded'},{label:'تمرین آزاد',value:'free_play'}]" emit-value map-options label="ارزیابی" />
    <q-input v-model.number="speed" outlined type="number" label="وزن سرعت (۰ تا ۹۹ درصد)" min="0" max="99" /><p>وزن صحت: {{ 100-Number(speed) }}٪</p>
    <q-checkbox v-model="adaptive" label="تمرین تطبیقی و مرور" /><q-checkbox v-model="reward" label="پاداش تکمیل مرحله" />
    <q-card v-for="(s,i) in stages" :key="i" flat bordered class="q-pa-md">
      <h3 class="text-subtitle1 q-mt-none">مرحله {{ i+1 }}</h3>
      <div class="q-gutter-y-sm">
        <q-input v-model="s.title" outlined label="عنوان مرحله" required maxlength="120" />
        <q-select v-model="s.source" outlined :options="[{label:'مولد ریاضی',value:'generator'},{label:'بانک سؤال منتشرشده',value:'bank'}]" emit-value map-options label="منبع سؤال" />
        <q-select v-if="s.source==='bank'" v-model="s.question_version_ids" outlined multiple use-chips :options="bankOptions" option-label="title" option-value="id" emit-value map-options label="سؤال‌های مرحله (از بانک)" />
        <template v-else>
        <q-select v-model="s.generator.skill_version_id" outlined :options="skills" option-label="title" option-value="id" emit-value map-options label="مهارت هدف" />
        <q-select v-model="s.generator.operation" outlined :options="[{label:'جمع',value:'add'},{label:'تفریق',value:'subtract'},{label:'ضرب',value:'multiply'},{label:'تقسیم',value:'divide'}]" emit-value map-options label="عملگر" />
        <div class="row q-col-gutter-sm"><q-input v-model.number="s.generator.a_min" class="col-6" outlined type="number" label="کمینه عدد اول" /><q-input v-model.number="s.generator.a_max" class="col-6" outlined type="number" label="بیشینه عدد اول" /><q-input v-model.number="s.generator.b_min" class="col-6" outlined type="number" label="کمینه عدد دوم" /><q-input v-model.number="s.generator.b_max" class="col-6" outlined type="number" label="بیشینه عدد دوم" /></div>
        <q-select v-if="s.generator.operation==='divide'" v-model="s.generator.remainder" outlined :options="[{label:'هر دو',value:'any'},{label:'بدون باقیمانده',value:'zero'},{label:'باقیمانده‌دار',value:'nonzero'}]" emit-value map-options label="باقیمانده" />
        <q-checkbox v-if="s.generator.operation==='subtract'" v-model="s.generator.allow_negative" label="پاسخ منفی مجاز" />
        <q-input v-model.number="s.generator.difficulty" outlined type="number" label="سختی (۱ تا ۵)" min="1" max="5" />
        <q-input v-model.number="s.generator.expected_time_ms" outlined type="number" label="زمان مورد انتظار (میلی‌ثانیه)" min="100" max="3600000" />
        </template>
        <q-input v-model.number="s.question_count" outlined type="number" label="تعداد سؤال" min="1" max="100" required />
        <q-input v-model.number="s.min_accuracy" outlined type="number" label="حداقل صحت (درصد)" min="1" max="100" required />
        <q-input v-model.number="s.successes_required" outlined type="number" label="تعداد موفقیت لازم" min="1" max="20" required />
        <q-input v-model.number="s.min_gap_seconds" outlined type="number" label="فاصله ارزیابی‌ها (ثانیه؛ یک روز = ۸۶۴۰۰)" min="0" max="2592000" required />
        <q-checkbox v-model="s.require_all_mastered" label="تسلط همه مهارت‌های مرحله الزامی" /><q-checkbox v-model="s.teacher_approval" label="تأیید معلم الزامی" />
        <q-btn v-if="stages.length>1" flat color="negative" label="برداشتن مرحله از پیش‌نویس" :disable="session.busy" @click="stages.splice(i,1)" />
      </div>
    </q-card>
    <q-btn outline color="primary" label="افزودن مرحله" :disable="session.busy || stages.length>=30 || mode==='free_play'" @click="stages.push(newStage())" />
    <q-btn type="submit" color="primary" :label="reviseGame?'ذخیره نسخه جدید':'ذخیره پیش‌نویس'" :disable="session.busy || !!created || !subject" />
    <q-btn v-if="reviseGame" flat label="لغو ساخت نسخه جدید" :disable="session.busy" @click="router.push('/games')" />
  </q-form>
  <q-banner v-if="created" class="bg-blue-1 q-mt-md">پیش‌نویس ذخیره شد.<q-btn color="primary" label="انتشار" :disable="session.busy" @click="publish" /><q-btn flat label="بعداً منتشر می‌کنم" @click="created=null" /></q-banner>
  <q-table v-if="!form" flat dense separator="cell" :rows="games" :columns="columns" row-key="version_id">
    <template #body-cell-actions="p"><q-td :props="p"><q-btn flat color="primary" label="ویرایش (نسخه جدید)" :to="'/games/'+p.row.id+'/versions/'+p.row.version_id+'/edit'" /><q-btn flat color="negative" label="حذف" :disable="!!p.row.published_at || session.busy" @click="remove(p.row)" /><q-btn v-if="!p.row.published_at" flat color="primary" label="انتشار" :disable="session.busy" @click="publishDraft(p.row)" /></q-td></template>
  </q-table>
 </q-card>
</template>
