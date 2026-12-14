<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useQuasar } from 'quasar';
import { api } from '@/stores/session';

type Grade = { id: number; level: number; title: string; stage_id: number | null };
type Subject = { id: number; title: string; grade_id: number };
type Track = { id: number; title: string; stage_id: number; branch_title: string; group_title: string };
type Placement = {
  grade_id: number;
  subject_id: number;
  track_id: number | null;
  grade_title?: string;
  subject_title?: string;
  track_title?: string | null;
};
type Book = {
  id: number;
  title: string;
  official_code: string;
  edition: string;
  source_url: string;
  storage_path: string | null;
  study_url: string;
  published: boolean;
  grade_id: number;
  grade_title: string;
  subject_id: number;
  subject_title: string;
  track_id: number | null;
  track_title: string | null;
  branch_title: string | null;
  group_title: string | null;
};
type BookDetail = Omit<Book, 'grade_id' | 'grade_title' | 'subject_id' | 'subject_title' | 'track_id' | 'track_title' | 'branch_title' | 'group_title'> & { placements: Placement[] };
type Page = { data: Book[]; current_page: number; last_page: number };
type PlacementInput = { grade_id: number | null; subject_id: number | null; track_ids: number[] };

const $q = useQuasar();
const grades = ref<Grade[]>([]);
const tracks = ref<Track[]>([]);
const subjects = reactive<Record<string, Subject[]>>({});
const books = ref<Book[]>([]);
const selected = ref<string | null>(null);
const search = ref<string | null>('');
const page = ref(1);
const lastPage = ref(1);
const busy = ref(false);
const error = ref('');
const message = ref('');
const form = ref(false);
const editingId = ref<number | null>(null);
const placements = ref<PlacementInput[]>([]);
const fields = reactive({
  title: '',
  official_code: '',
  edition: '',
  source_url: '',
  storage_path: '',
  published: false,
});

const activeGrade = computed(() => grades.value.find((grade) => String(grade.id) === selected.value));
const nodes = computed(() => [
  { id: 'primary', label: 'ابتدایی', children: grades.value.filter((grade) => grade.level <= 6).map((grade) => ({ id: String(grade.id), label: grade.title })) },
  { id: 'middle', label: 'متوسطه اول', children: grades.value.filter((grade) => grade.level >= 7 && grade.level <= 9).map((grade) => ({ id: String(grade.id), label: grade.title })) },
  { id: 'upper', label: 'متوسطه دوم', children: grades.value.filter((grade) => grade.level >= 10).map((grade) => ({ id: String(grade.id), label: grade.title })) },
]);
const visible = computed(() => {
  const grouped = new Map<number, Book & { subjects: string[]; tracks: string[]; grades: string[] }>();
  for (const book of books.value) {
    const current = grouped.get(book.id);
    const item = current || { ...book, subjects: [], tracks: [], grades: [] };
    if (book.subject_title && !item.subjects.includes(book.subject_title)) item.subjects.push(book.subject_title);
    const track = [book.branch_title, book.group_title, book.track_title].filter(Boolean).join(' / ');
    if (track && !item.tracks.includes(track)) item.tracks.push(track);
    if (book.grade_title && !item.grades.includes(book.grade_title)) item.grades.push(book.grade_title);
    grouped.set(book.id, item);
  }
  return [...grouped.values()];
});

async function run(action: () => Promise<void>) {
  busy.value = true;
  error.value = '';
  try { await action(); } catch (cause) { error.value = cause instanceof Error ? cause.message : 'عملیات کتابخانه انجام نشد.'; } finally { busy.value = false; }
}

async function loadSubjects(gradeId: number | null) {
  if (!gradeId) return;
  const key = String(gradeId);
  if (!subjects[key]) subjects[key] = await api<Subject[]>('grades/' + gradeId + '/subjects');
}

async function loadStructure() {
  const [gradeRows, structure] = await Promise.all([
    api<Grade[]>('grades'),
    api<{ tracks: Track[] }>('education-structure'),
  ]);
  grades.value = gradeRows;
  tracks.value = structure.tracks;
  const firstGrade = grades.value[0];
  if (!selected.value && firstGrade) selected.value = String(firstGrade.id);
  await Promise.all(grades.value.map((grade) => loadSubjects(grade.id)));
}

async function load(target = 1) {
  if (!activeGrade.value) { books.value = []; return; }
  const query = new URLSearchParams({ grade_id: String(activeGrade.value.id), page: String(target) });
  const searchTerm = search.value?.trim() ?? '';
  if (searchTerm) query.set('search', searchTerm);
  const result = await api<Page>('library?' + query.toString());
  books.value = result.data;
  page.value = result.current_page;
  lastPage.value = result.last_page;
}

function selectGrade(id: string | null) {
  selected.value = id;
  void run(() => load(1));
}

function resetForm() {
  editingId.value = null;
  fields.title = '';
  fields.official_code = '';
  fields.edition = '';
  fields.source_url = '';
  fields.storage_path = '';
  fields.published = false;
  const firstPlacement = { grade_id: activeGrade.value?.id || grades.value[0]?.id || null, subject_id: null, track_ids: [] as number[] };
  placements.value = [firstPlacement];
  if (firstPlacement.grade_id) void loadSubjects(firstPlacement.grade_id);
}

function newBook() {
  resetForm();
  form.value = true;
}

async function editBook(id: number) {
  await run(async () => {
    const book = await api<BookDetail>('library/' + id);
    editingId.value = book.id;
    fields.title = book.title;
    fields.official_code = book.official_code;
    fields.edition = book.edition;
    fields.source_url = book.source_url;
    fields.storage_path = book.storage_path || '';
    fields.published = Boolean(book.published);
    const firstPlacement = book.placements[0];
    placements.value = firstPlacement ? [{
      grade_id: firstPlacement.grade_id,
      subject_id: firstPlacement.subject_id,
      track_ids: book.placements.flatMap((placement) => placement.track_id == null ? [] : [placement.track_id]),
    }] : [];
    await Promise.all(placements.value.map((placement) => loadSubjects(placement.grade_id)));
    form.value = true;
  });
}

async function setPlacementGrade(placement: PlacementInput, value: number | null) {
  placement.grade_id = value == null ? null : Number(value);
  placement.subject_id = null;
  placement.track_ids = [];
  await loadSubjects(placement.grade_id);
}

function subjectOptions(placement: PlacementInput) {
  return placement.grade_id ? subjects[String(placement.grade_id)] || [] : [];
}

function trackOptions(placement: PlacementInput) {
  const grade = grades.value.find((item) => item.id === placement.grade_id);
  return grade?.stage_id == null ? [] : tracks.value.filter((track) => track.stage_id === grade.stage_id);
}

function trackLabel(track: Track) {
  return [track.branch_title, track.group_title, track.title].filter(Boolean).join(' / ');
}

async function openBook(book: Book) {
  if (!book.storage_path) {
    window.open(book.source_url, '_blank', 'noopener,noreferrer');

    return;
  }

  const tab = window.open('', '_blank');
  if (!tab) {
    error.value = 'بازکردن تب جدید توسط مرورگر مسدود شده است.';

    return;
  }
  tab.opener = null;
  tab.document.title = 'در حال بارگذاری کتاب…';
  tab.document.body.textContent = 'در حال بارگذاری کتاب…';

  try {
    const response = await fetch(book.study_url, {
      cache: 'no-store',
      headers: { Accept: 'application/pdf' },
    });
    if (!response.ok) {
      throw new Error(response.status === 403 ? 'نشست ادمین برای مطالعه کتاب معتبر نیست.' : 'فایل PDF در دسترس نیست.');
    }
    const pdfUrl = URL.createObjectURL(await response.blob());
    tab.location.href = pdfUrl;
    window.setTimeout(() => URL.revokeObjectURL(pdfUrl), 60_000);
  } catch (cause) {
    tab.close();
    error.value = cause instanceof Error ? cause.message : 'فایل PDF باز نشد.';
  }
}

async function save() {
  await run(async () => {
    const normalized = placements.value
      .filter((placement) => placement.grade_id && placement.subject_id)
      .map((placement) => ({ subject_id: Number(placement.subject_id), track_ids: placement.track_ids || [] }));
    if (!normalized.length) throw new Error('حداقل یک درس برای کتاب انتخاب کنید.');
    const payload = {
      title: fields.title.trim(),
      official_code: fields.official_code.trim(),
      edition: fields.edition.trim(),
      source_url: fields.source_url.trim(),
      storage_path: fields.storage_path.trim() || null,
      published: fields.published,
      placements: normalized,
    };
    await api(editingId.value ? 'library/' + editingId.value : 'library', editingId.value ? 'PATCH' : 'POST', payload);
    message.value = editingId.value ? 'کتاب و طبقه‌بندی آن ذخیره شد.' : 'کتاب اضافه شد.';
    form.value = false;
    await load(page.value);
  });
}

function removeFromGrade(book: Book & { grades: string[] }) {
  const grade = activeGrade.value;
  if (!grade) return;
  $q.dialog({ title: 'حذف تخصیص پایه', message: 'کتاب «' + book.title + '» فقط از پایهٔ ' + grade.title + ' حذف شود؟', cancel: true, persistent: true }).onOk(() => {
    void run(async () => {
      await api('library/' + book.id + '/grades/' + grade.id, 'DELETE');
      await load(page.value);
    });
  });
}

function deleteBook(book: Book) {
  $q.dialog({ title: 'حذف کامل کتاب', message: 'کتاب «' + book.title + '» و همهٔ تخصیص‌های درسی آن حذف شود؟', cancel: true, persistent: true }).onOk(() => {
    void run(async () => {
      await api('library/' + book.id, 'DELETE');
      message.value = 'کتاب حذف شد.';
      await load(page.value);
    });
  });
}

onMounted(() => {
  void run(async () => {
    await loadStructure();
    await load(1);
  });
});
</script>

<template>
  <section aria-label="مدیریت کتابخانه">
    <div v-if="!form" class="table-heading">
      <h2 class="text-h5 q-ma-none"><q-icon name="local_library" /> مدیریت کتاب‌های درسی</h2>
      <div class="table-actions">
        <q-btn color="primary" icon="add" label="افزودن کتاب" @click="newBook" />
        <q-btn flat round dense icon="refresh" aria-label="تازه‌سازی کتابخانه" :disable="busy" @click="run(() => load(page))"><q-tooltip>تازه‌سازی</q-tooltip></q-btn>
      </div>
    </div>
    <q-banner v-if="error" class="bg-orange-1 q-mb-md" role="alert">{{ error }}</q-banner>
    <q-banner v-if="message" class="bg-green-1 q-mb-md" role="status">{{ message }}</q-banner>

    <template v-if="!form">
      <div class="row q-col-gutter-md">
        <div class="col-12 col-md-4">
          <q-card flat bordered class="q-pa-sm">
            <q-tree :nodes="nodes" node-key="id" v-model:selected="selected" default-expand-all @update:selected="selectGrade" />
          </q-card>
        </div>
        <div class="col-12 col-md-8">
          <div class="row items-center q-col-gutter-sm q-mb-md">
            <div class="col"><q-input v-model="search" outlined clearable label="جست‌وجو در عنوان، کد یا درس" @keyup.enter="load(1)" /></div>
            <div class="col-auto"><q-btn color="primary" icon="search" aria-label="جست‌وجو" @click="load(1)" /></div>
          </div>
          <h3 class="text-h6">{{ activeGrade?.title || 'یک پایه را انتخاب کنید' }}</h3>
          <q-linear-progress v-if="busy" indeterminate />
          <p v-if="activeGrade && !busy && !visible.length">کتابی یافت نشد.</p>
          <q-card v-for="book in visible" :key="book.id" flat bordered class="q-pa-md q-mb-sm">
            <div class="row items-start justify-between q-col-gutter-sm">
              <div class="col">
                <h4 class="text-h6 q-ma-none">{{ book.title }}</h4>
                <p class="q-my-sm">سال تحصیلی: {{ book.edition }} — کد رسمی: <span dir="ltr">{{ book.official_code }}</span></p>
                <p v-if="book.subjects.length" class="q-my-sm">درس‌ها: {{ book.subjects.join('، ') }}</p>
                <p v-if="book.tracks.length" class="q-my-sm">رشته‌ها: {{ book.tracks.join('، ') }}</p>
                <q-badge v-if="!book.published" color="grey-8">پیش‌نویس</q-badge>
              </div>
              <div class="row q-gutter-xs">
                <q-btn flat color="primary" icon="open_in_new" label="مطالعه" @click="openBook(book)" />
                <q-btn flat color="primary" icon="edit" label="ویرایش" @click="editBook(book.id)" />
                <q-btn flat color="negative" icon="delete_forever" label="حذف کامل" @click="deleteBook(book)" />
                <q-btn flat color="negative" icon="remove_circle_outline" label="حذف از این پایه" @click="removeFromGrade(book)" />
              </div>
            </div>
          </q-card>
          <q-pagination v-if="lastPage > 1 && activeGrade" v-model="page" :max="lastPage" :disable="busy" @update:model-value="load" />
        </div>
      </div>
    </template>

    <q-card v-else flat bordered class="q-pa-md">
      <div class="row items-center justify-between q-mb-md">
        <h3 class="text-h6 q-ma-none">{{ editingId ? 'ویرایش کتاب درسی' : 'افزودن کتاب درسی' }}</h3>
        <q-btn flat icon="arrow_back" label="بازگشت" @click="form = false" />
      </div>
      <q-form class="admin-form q-gutter-lg" @submit="save">
        <div class="form-grid">
          <q-input v-model="fields.title" outlined label="عنوان کتاب" required maxlength="200" />
          <q-input v-model="fields.official_code" outlined label="کد رسمی کتاب" dir="ltr" required maxlength="80" />
          <q-input v-model="fields.edition" outlined label="سال تحصیلی (مثال: 1405-1406)" dir="ltr" required maxlength="30" />
          <q-toggle v-model="fields.published" label="قابل نمایش برای کاربران" />
          <q-input v-model="fields.source_url" class="form-span" outlined label="نشانی رسمی PDF" dir="ltr" type="url" required />
          <q-input v-model="fields.storage_path" class="form-span" outlined label="مسیر PDF محلی (اختیاری)" dir="ltr" hint="نمونه: docs/book/grade-01/book.pdf" />
        </div>
        <q-separator />
        <div class="row items-center justify-between">
          <div><h4 class="text-subtitle1 q-ma-none">تخصیص درسی</h4><p class="text-caption q-ma-none">هر کتاب فقط به یک درس از یک پایه متصل می‌شود و می‌تواند در چند رشته ارائه شود.</p></div>
        </div>
        <q-card v-for="(placement, index) in placements" :key="index" flat bordered class="q-pa-md">
          <div class="row q-col-gutter-md items-end">
            <div class="col-12 col-md-3">
              <q-select v-model="placement.grade_id" outlined :options="grades" option-label="title" option-value="id" emit-value map-options label="پایه" @update:model-value="setPlacementGrade(placement, $event)" />
            </div>
            <div class="col-12 col-md-4">
              <q-select v-model="placement.subject_id" outlined :options="subjectOptions(placement)" option-label="title" option-value="id" emit-value map-options label="درس" :disable="!placement.grade_id" />
            </div>
            <div v-if="(grades.find((grade) => grade.id === placement.grade_id)?.level || 0) >= 10" class="col-12 col-md-4">
              <q-select v-model="placement.track_ids" outlined multiple use-chips :options="trackOptions(placement)" :option-label="trackLabel" option-value="id" emit-value map-options label="رشته‌ها" :disable="!placement.subject_id" />
            </div>
          </div>
        </q-card>
        <div class="form-actions">
          <q-btn type="submit" color="primary" icon="save" label="ذخیره کتاب" :disable="busy" />
          <q-btn flat label="انصراف" @click="form = false" />
        </div>
      </q-form>
    </q-card>
  </section>
</template>
