<script setup lang="ts">
import { ref } from 'vue';
import { useSessionStore } from '@/stores/session';
const session = useSessionStore();
// QDrawer's side is a logical side. In RTL, Quasar renders side="left" on
// the physical right, so keep the logical side and the layout view aligned.
const drawer = ref(false);
const links = [
  { path: 'schools', label: 'مدارس', icon: 'school' },
  { path: 'users', label: 'کاربران و نقش‌ها', icon: 'manage_accounts' },
  { path: 'school-requests', label: 'درخواست‌های مدارس', icon: 'pending_actions' },
  { path: 'plans', label: 'پلن‌های اشتراک', icon: 'workspace_premium' },
  { path: 'subjects', label: 'دروس', icon: 'menu_book' },
  { path: 'education-systems', label: 'نظام‌های آموزشی', icon: 'account_balance' },
  { path: 'questions', label: 'بانک سؤال', icon: 'quiz' },
  { path: 'games', label: 'بازی‌های آموزشی', icon: 'sports_esports' },
  { path: 'account/password', label: 'تغییر رمز عبور', icon: 'lock_reset' },
];
</script>
<template>
  <q-layout dir="rtl" view="hHh Lpr fFf">
    <q-header class="bg-primary text-white">
      <q-toolbar>
        <q-btn v-if="session.me" flat round dense icon="menu" aria-label="منوی مدیریت" @click="drawer = !drawer" />
        <q-toolbar-title>{{ $t('appName') }}</q-toolbar-title>
      </q-toolbar>
    </q-header>
    <q-drawer v-if="session.me" v-model="drawer" class="admin-drawer" side="left" show-if-above bordered :width="250">
      <q-list padding>
        <q-item-label header>مدیریت سامانه</q-item-label>
        <q-item v-for="link in links" :key="link.path" clickable :to="'/'+link.path" :disable="session.busy">
          <q-item-section avatar>
            <q-icon :name="link.icon" aria-hidden="true" />
          </q-item-section>
          <q-item-section>{{ link.label }}</q-item-section>
        </q-item>
      </q-list>
    </q-drawer>
    <q-page-container><router-view /></q-page-container>
  </q-layout>
</template>
<style scoped>
.admin-drawer { right: 0; left: auto; }
</style>
