<script setup lang="ts">
import { useRouter } from 'vue-router';
import { useSessionStore } from '@/stores/session';
const session = useSessionStore();
const router = useRouter();
async function switchSchool() { await session.logout(); await router.replace('/login'); }
</script>
<template>
  <q-layout dir="rtl" view="hHh lpR fFf">
    <q-header class="bg-primary text-white">
      <q-toolbar><q-toolbar-title>{{ $t('appName') }}<span v-if="session.school"> — {{ session.school.branding?.display_name || session.school.name }}</span></q-toolbar-title><q-btn v-if="session.me?.school_id" flat icon="swap_horiz" label="تغییر مدرسه" :disable="session.busy" @click="switchSchool" /></q-toolbar>
    </q-header>
    <q-page-container><router-view /></q-page-container>
  </q-layout>
</template>
