<script setup lang="ts">
import { onMounted, ref, computed } from 'vue';
import { api } from '@/stores/session';
import { collectPages, ApiError } from '@yadolia/runtime-config';
type Classroom = {id:string;name:string};
type Skill = {skill_version_id:string;title:string;suggest_reteach:boolean;insufficient_students:number;need_practice_students:number;sufficient_students:number};
type Cell = {student_id:string;skill_version_id:string;state:string;accuracy_bp:number;speed_bp:number|null;observations:number};
type Report = {roster:{id:string;display_name:string}[];skills:Skill[];cells:Cell[]};
const classes = ref<Classroom[]>([]);
const subjects = ref<{id:string;title:string}[]>([]);
const classroom = ref('');
const subject = ref('');
const from = ref('');
const to = ref('');
const report = ref<Report|null>(null);
const loading = ref(false);
const error = ref('');
const cells = computed(() => new Map(report.value?.cells.map(c => [c.student_id + '/' + c.skill_version_id,c]) || []));
const labels: Record<string,string> = {insufficient_data:'اطلاعات ناکافی',accurate_speed_unknown:'دقیق؛ سرعت نامشخص',accurate_fast:'دقیق و سریع',accurate_slow:'دقیق ولی کند',fast_needs_accuracy:'سریع؛ نیازمند دقت',needs_practice:'نیازمند تمرین'};
const colors: Record<string,string> = {accurate_fast:'green-1',accurate_slow:'blue-1',accurate_speed_unknown:'blue-1',fast_needs_accuracy:'orange-1',needs_practice:'red-1',insufficient_data:'grey-2'};
async function run(action:()=>Promise<void>) {
  loading.value = true; error.value = '';
  try {await action();} catch(e) {error.value = e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.';}
  finally {loading.value = false;}
}
function refreshClasses() {void run(async()=>{classes.value=await collectPages<Classroom>(api,'classrooms');});}
onMounted(refreshClasses);
async function chooseClass(value: string) {
  classroom.value=value; subject.value=''; report.value=null; subjects.value=[];
  if(value) await run(async()=>{subjects.value=await api('classrooms/'+value+'/subjects');});
}
async function load() {
  report.value = null;
  await run(async()=> {
    const query=new URLSearchParams({subject_id:subject.value});
    if(from.value) query.set('from',from.value);
    if(to.value) query.set('to',to.value);
    report.value=await api('classrooms/'+classroom.value+'/skill-report?'+query.toString());
  });
}
function cell(student: string, skill: string) {return cells.value.get(student+'/'+skill);}
</script>
<template>
  <q-card flat bordered class="q-pa-md q-mt-md">
    <h2 class="text-h6 q-mt-none">نقشه عملکرد کلاس</h2>
    <p>وضعیت هر مهارت بر اساس پاسخ‌های معتبر، نه امتیاز بازی.</p>
    <q-btn flat color="primary" label="تازه‌سازی کلاس‌ها" :disable="loading" @click="refreshClasses" />
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner>
    <div class="row q-col-gutter-sm">
      <q-select class="col-12 col-sm-6" :model-value="classroom" :options="classes" option-label="name" option-value="id" emit-value map-options outlined label="کلاس" :disable="loading" @update:model-value="chooseClass" />
      <q-select class="col-12 col-sm-6" v-model="subject" :options="subjects" option-label="title" option-value="id" emit-value map-options outlined label="درس" :disable="loading || !classroom" @update:model-value="report=null" />
      <q-input class="col-6" v-model="from" type="date" outlined label="از تاریخ (میلادی)" stack-label />
      <q-input class="col-6" v-model="to" type="date" outlined label="تا تاریخ (میلادی)" stack-label />
    </div>
    <q-btn color="primary" label="نمایش گزارش" class="q-mt-md" :loading="loading" :disable="!classroom || !subject" @click="load" />
    <template v-if="report">
      <p v-if="!report.skills.length" class="q-mt-md">هنوز داده آموزشی کافی برای نمایش وجود ندارد.</p>
      <q-banner v-for="s in report.skills.filter(x=>x.suggest_reteach)" :key="s.skill_version_id" class="bg-orange-1 q-mt-sm">پیشنهاد تدریس مجدد: {{ s.title }} — {{ s.need_practice_students }} نفر از {{ s.sufficient_students }} دانش‌آموز دارای شواهد کافی نیاز به تمرین دارند.</q-banner>
      <div v-if="report.skills.length" class="q-mt-md scroll">
        <q-markup-table flat bordered>
          <thead><tr><th class="text-right">دانش‌آموز</th><th v-for="s in report.skills" :key="s.skill_version_id">{{ s.title }}</th></tr></thead>
          <tbody><tr v-for="r in report.roster" :key="r.id">
            <th class="text-right">{{ r.display_name }}</th>
            <td v-for="s in report.skills" :key="s.skill_version_id" :class="'bg-'+(colors[cell(r.id,s.skill_version_id)?.state || 'insufficient_data'] || 'grey-2')">
              {{ labels[cell(r.id,s.skill_version_id)?.state || 'insufficient_data'] }}
              <div v-if="cell(r.id,s.skill_version_id)" class="text-caption">{{ cell(r.id,s.skill_version_id)!.accuracy_bp / 100 }}٪ — {{ cell(r.id,s.skill_version_id)!.observations }} پاسخ</div>
            </td>
          </tr></tbody>
        </q-markup-table>
      </div>
    </template>
  </q-card>
</template>
