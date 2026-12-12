<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { api } from '@/stores/session';
interface Book {
  id: number | string; title: string; official_code: string; edition: string;
  source_url: string; grade_title: string; subject_title: string;
  track_title: string | null; branch_title: string | null; stage_title: string | null;
  subject_id: number | string; track_id: number | string | null; published: boolean; source_metadata?: string | null;
}
interface Page { data: Book[]; current_page: number; last_page: number }
const books = ref<Book[]>([]);
const search = ref('');
const page = ref(1), lastPage = ref(1), busy = ref(false), error = ref('');
async function load(target = 1) {
  busy.value = true; error.value = ''; books.value = [];
  try {
    const result = await api<Page>('library?page=' + target);
    books.value = result.data; page.value = result.current_page; lastPage.value = result.last_page;
  } catch (e) { error.value = e instanceof Error ? e.message : 'دریافت کتابخانه ممکن نشد.'; }
  finally { busy.value = false; }
}
function sourceGrades(book: Book): string {
  if (!book.source_metadata) return '';
  try { return (JSON.parse(book.source_metadata).grades as string[]).map(Number).join('، '); }
  catch { return ''; }
}
onMounted(() => void load());
</script>
<template>
  <section aria-label="کتابخانه">
    <h2 class="text-h5"><q-icon name="local_library" /> کتابخانه</h2>
    <q-input v-model="search" outlined clearable label="جستجو در عنوان، پایه، رشته یا درس" class="q-mb-md" />
    <q-linear-progress v-if="busy" indeterminate />
    <q-banner v-if="error" class="bg-orange-1" role="alert">{{ error }}</q-banner>
    <p v-else-if="!busy && !books.length">هنوز کتابی برای این مقطع یا رشته منتشر نشده است.</p>
    <q-card v-for="book in books.filter(b => !search || [b.title, b.grade_title, b.track_title, b.subject_title, b.edition, sourceGrades(b)].join(' ').includes(search))" :key="[book.id, book.subject_id, book.track_id].join('-')" flat bordered class="q-pa-md q-mb-sm">
      <h3 class="text-h6 q-mt-none q-mb-sm">{{ book.title }}</h3>
      <p>{{ [book.stage_title, book.grade_title, book.branch_title, book.track_title, book.subject_title].filter(Boolean).join(' / ') }}</p>
      <p v-if="!book.subject_id && sourceGrades(book)">پایه‌های منبع: {{ sourceGrades(book) }} — در انتظار دسته‌بندی</p>
      <p>سال یا ویرایش: {{ book.edition }} — کد کتاب: {{ book.official_code }}</p>
      <q-badge v-if="!book.published" color="orange-9">پیش‌نویس</q-badge>
      <q-btn v-if="book.source_url.startsWith('https://')" outline color="primary" icon="menu_book" label="مشاهده کتاب در منبع" :href="book.source_url" target="_blank" rel="noopener noreferrer" />
    </q-card>
    <q-pagination v-if="lastPage > 1" :model-value="page" :max="lastPage" :disable="busy" @update:model-value="load" />
  </section>
</template>
