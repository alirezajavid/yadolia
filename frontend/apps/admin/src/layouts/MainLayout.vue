<script setup lang="ts">
import { ref } from 'vue';
import { useSessionStore } from '@/stores/session';
const session = useSessionStore();
const drawer = ref(true);
const links: [string, string][] = [
  ['schools','مدارس'], ['school-requests','درخواست‌های مدارس'], ['plans','پلن‌های اشتراک'],
  ['subjects','دروس'], ['education-systems','نظام‌های آموزشی'], ['questions','بانک سؤال'],
  ['games','بازی‌های آموزشی'], ['account/password','تغییر رمز عبور'],
];
</script>
<template>
  <q-layout view="hHh lpR fFf">
    <q-header class="bg-primary text-white">
      <q-toolbar>
        <q-btn v-if="session.me" flat round dense icon="menu" aria-label="منوی مدیریت" @click="drawer = !drawer" />
        <q-toolbar-title>{{ $t('appName') }}</q-toolbar-title>
      </q-toolbar>
    </q-header>
    <q-drawer v-if="session.me" v-model="drawer" side="right" show-if-above bordered :width="250">
      <q-list padding>
        <q-item-label header>مدیریت سامانه</q-item-label>
        <q-item v-for="link in links" :key="link[0]" clickable :to="'/'+link[0]" :disable="session.busy">
          <q-item-section>{{ link[1] }}</q-item-section>
        </q-item>
      </q-list>
    </q-drawer>
    <q-page-container><router-view /></q-page-container>
  </q-layout>
</template>
