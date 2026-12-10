<script setup lang="ts">
import { ref } from 'vue';
import { api } from '@/stores/session';
import { ApiError } from '@yadolia/runtime-config';
const props = defineProps<{children:{id:string;display_name:string}[]}>();
type Skill = {skill_version_id:string;subject_id:string;title:string;state:string;accuracy_bp:number;observations:number};
const selected = ref('');
const records = ref<Skill[]>([]);
const loaded = ref(false);
const busy = ref(false);
const error = ref('');
async function load() {
  if (!selected.value || busy.value) return;
  busy.value=true; error.value=''; records.value=[];loaded.value=false;
  try {records.value=(await api<{skills:Skill[]}>('children/'+selected.value+'/skill-report')).skills; loaded.value=true;}
  catch(e) {error.value=e instanceof ApiError?e.message:'ارتباط با سامانه برقرار نشد.';}
  finally {busy.value=false;}
}
</script>
<template>
  <q-card flat bordered class="q-mt-md q-pa-md">
    <h2 class="text-h6 q-mt-none">گزارش یادگیری فرزند — ۳۰ روز اخیر</h2>
    <q-select v-model="selected" outlined :options="props.children" option-value="id" option-label="display_name" map-options emit-value label="فرزند" @update:model-value="records=[];loaded=false" />
    <q-btn color="primary" label="مشاهده" :disable="!selected" :loading="busy" class="q-mt-sm" @click="load" />
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner>
    <p v-if="loaded && !records.length">هنوز داده آموزشی برای نمایش وجود ندارد.</p>
    <q-list separator>
      <q-item v-for="r in records" :key="r.subject_id+'/'+r.skill_version_id">
        <q-item-section>
          <q-item-label>{{ r.title }}</q-item-label>
          <q-item-label caption>{{ r.state==='insufficient_data' ? 'اطلاعات ناکافی' : 'صحت پاسخ: '+r.accuracy_bp/100+'٪' }} — {{ r.observations }} پاسخ معتبر</q-item-label>
        </q-item-section>
      </q-item>
    </q-list>
  </q-card>
</template>
