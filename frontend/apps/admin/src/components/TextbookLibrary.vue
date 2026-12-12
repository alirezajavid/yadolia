<script setup lang="ts">
import { onMounted, ref, computed } from 'vue';
import { useQuasar } from 'quasar';
import { api } from '@/stores/session';
interface Book { id: number; title: string; official_code: string; edition: string; grade_id: number; track_title: string | null; branch_title: string | null; published: boolean }
interface Grade { id: number; level: number; title: string }
interface Page { data: Book[]; current_page: number; last_page: number }
const $q = useQuasar();
const grades = ref<Grade[]>([]), books = ref<Book[]>([]);
const selected = ref<string | null>(null), search = ref(''), destination = ref<number | null>(null);
const moving = ref<Book | null>(null);
const page = ref(1), lastPage = ref(1), busy = ref(false), error = ref('');
const activeGrade = computed(() => grades.value.find(g => String(g.id) === selected.value));
const nodes = computed(() => [
  { id: 'primary', label: 'ابتدایی', children: grades.value.filter(g => g.level <= 6).map(g => ({ id: String(g.id), label: g.title })) },
  { id: 'middle', label: 'متوسطه اول', children: grades.value.filter(g => g.level >= 7 && g.level <= 9).map(g => ({ id: String(g.id), label: g.title })) },
  { id: 'upper', label: 'متوسطه دوم', children: grades.value.filter(g => g.level >= 10).map(g => ({ id: String(g.id), label: g.title })) },
]);
async function load(target = 1) {
  const grade = activeGrade.value;
  if (!grade) { books.value = []; return; }
  busy.value = true; error.value = '';
  try {
    const result = await api<Page>('library?grade_id=' + grade.id + '&page=' + target);
    if (activeGrade.value?.id !== grade.id) return;
    books.value = result.data; page.value = result.current_page; lastPage.value = result.last_page;
  } catch (e) { error.value = e instanceof Error ? e.message : 'دریافت کتابخانه ممکن نشد.'; }
  finally { busy.value = false; }
}
const visible = computed(() => {
  const map = new Map<number, Book & { tracks: string[] }>();
  for (const book of books.value) {
    if (!map.has(book.id)) map.set(book.id, { ...book, tracks: [] });
    const label = [book.branch_title, book.track_title].filter(Boolean).join(' / ');
    if (label) map.get(book.id)?.tracks.push(label);
  }
  return [...map.values()].filter(b => [b.title, b.edition, ...b.tracks].join(' ').includes(search.value || ''));
});
async function remove(book: Book) {
  const grade = activeGrade.value;
  if (!grade) return;
  $q.dialog({ title: 'حذف از پایه', message: 'کتاب «' + book.title + '» فقط از این پایه حذف شود؟', cancel: true, persistent: true }).onOk(() => {
    void (async () => {
      try { await api('library/' + book.id + '/grades/' + grade.id, 'DELETE'); await load(); }
      catch (e) { error.value = e instanceof Error ? e.message : 'حذف انجام نشد.'; }
    })();
  });
}
async function move() {
  if (!moving.value || !destination.value || !activeGrade.value) return;
  try {
    await api('library/' + moving.value.id + '/grades/' + activeGrade.value.id, 'PATCH', { grade_id: destination.value });
    moving.value = null; await load();
  } catch (e) { error.value = e instanceof Error ? e.message : 'انتقال انجام نشد.'; }
}
onMounted(async () => {
  try { grades.value = await api<Grade[]>('grades'); }
  catch (e) { error.value = e instanceof Error ? e.message : 'دریافت پایه‌ها ممکن نشد.'; }
});
</script>
<template>
  <section aria-label="مدیریت کتابخانه">
    <h2 class="text-h5"><q-icon name="local_library" /> مدیریت کتابخانه درسی</h2>
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner>
    <div class="row q-col-gutter-md">
      <div class="col-12 col-md-4">
        <q-card flat bordered class="q-pa-sm">
          <q-tree :nodes="nodes" node-key="id" v-model:selected="selected" default-expand-all @update:selected="load(1)" />
        </q-card>
      </div>
      <div class="col-12 col-md-8">
        <h3 class="text-h6">{{ activeGrade?.title || 'یک پایه را انتخاب کنید' }}</h3>
        <q-input v-model="search" outlined clearable label="جستجو در این صفحه" class="q-mb-md" />
        <q-linear-progress v-if="busy" indeterminate />
        <p v-if="activeGrade && !busy && !visible.length">کتابی یافت نشد.</p>
        <q-card v-for="book in visible" :key="book.id" flat bordered class="q-pa-md q-mb-sm">
          <h4 class="text-h6 q-ma-none">{{ book.title }}</h4>
          <p>سال تحصیلی: {{ book.edition }} — کد: {{ book.official_code }}</p>
          <p v-if="book.tracks.length">{{ [...new Set(book.tracks)].join('، ') }}</p>
          <q-badge v-else-if="(activeGrade?.level || 0) >= 10" color="orange-9">نیازمند تعیین رشته</q-badge>
          <q-badge v-if="!book.published" color="grey-8">پیش‌نویس</q-badge>
          <div class="row q-gutter-sm q-mt-sm">
            <q-btn flat icon="drive_file_move" label="انتقال به پایه" @click="moving = book; destination = null" />
            <q-btn flat icon="delete_outline" color="negative" label="حذف از پایه" @click="remove(book)" />
          </div>
        </q-card>
        <q-pagination v-if="lastPage > 1 && activeGrade" :model-value="page" :max="lastPage" :disable="busy" @update:model-value="load" />
      </div>
    </div>
    <q-dialog :model-value="!!moving" @update:model-value="v => { if (!v) moving = null }">
      <q-card style="min-width: min(320px, 90vw)">
        <q-card-section>انتقال کتاب {{ moving?.title }}</q-card-section>
        <q-card-section>
          <q-select v-model="destination" :options="grades.filter(g => g.id !== activeGrade?.id)" option-value="id" option-label="title" emit-value map-options outlined label="پایه مقصد" />
          <p class="q-mt-sm">در پایه جدید رشته باید دوباره بررسی شود.</p>
        </q-card-section>
        <q-card-actions align="right"><q-btn flat label="انصراف" v-close-popup /><q-btn color="primary" label="انتقال" :disable="!destination" @click="move" /></q-card-actions>
      </q-card>
    </q-dialog>
  </section>
</template>
