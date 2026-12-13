<script setup lang="ts">
import { ref } from 'vue';
import { useSessionStore } from '@/stores/session';
const session = useSessionStore();
const version = import.meta.env.QCLI_RELEASE_VERSION || '';
// QDrawer's side is a logical side. In RTL, Quasar renders side="left" on
// the physical right, so keep the logical side and the layout view aligned.
const drawer = ref(false);
const links = [
  { path: 'library', label: 'کتابخانه', icon: 'local_library' },
  { path: 'schools', label: 'مدارس', icon: 'school' },
  { path: 'users', label: 'کاربران و نقش‌ها', icon: 'manage_accounts' },
  { path: 'school-requests', label: 'درخواست‌های مدارس', icon: 'pending_actions' },
  { path: 'plans', label: 'پلن‌های اشتراک', icon: 'workspace_premium' },
  { path: 'subjects', label: 'دروس', icon: 'menu_book' },
  { path: 'education-systems', label: 'نظام‌های آموزشی', icon: 'account_balance' },
  { path: 'skills', label: 'مهارت‌های درسی', icon: 'psychology' },
  { path: 'questions', label: 'بانک سؤال', icon: 'quiz' },
  { path: 'games', label: 'بازی‌های آموزشی', icon: 'sports_esports' },
];
</script>
<template>
  <q-layout dir="rtl" view="hHh Lpr fFf">
    <q-header class="bg-primary text-white">
      <q-toolbar class="admin-toolbar">
        <q-btn v-if="session.me" flat round dense icon="menu" aria-label="منوی مدیریت" @click="drawer = !drawer" />
        <q-toolbar-title>{{ $t('appName') }}</q-toolbar-title>
        <q-btn v-if="session.me" class="admin-user-menu" flat round icon="account_circle" aria-label="حساب کاربری">
          <q-menu anchor="bottom left" self="top left" auto-close>
            <q-list style="min-width: 220px">
              <q-item-label header>{{ session.me.name }}</q-item-label>
              <q-item clickable to="/account/profile"><q-item-section avatar><q-icon name="person" /></q-item-section><q-item-section>پروفایل</q-item-section></q-item>
              <q-item clickable to="/account/password"><q-item-section avatar><q-icon name="lock_reset" /></q-item-section><q-item-section>تغییر رمز عبور</q-item-section></q-item>
              <q-separator />
              <q-item clickable :disable="session.busy" @click="session.logout"><q-item-section avatar><q-icon name="logout" /></q-item-section><q-item-section>خروج از سیستم</q-item-section></q-item>
            </q-list>
          </q-menu>
        </q-btn>
      </q-toolbar>
    </q-header>
    <q-drawer v-if="session.me" v-model="drawer" class="admin-drawer" side="left" show-if-above bordered :width="250">
      <q-list class="admin-drawer-content" padding>
        <q-item-label header>مدیریت سامانه</q-item-label>
        <q-item v-for="link in links" :key="link.path" clickable :to="'/'+link.path" :disable="session.busy">
          <q-item-section avatar>
            <q-icon :name="link.icon" aria-hidden="true" />
          </q-item-section>
          <q-item-section>{{ link.label }}</q-item-section>
        </q-item>
        <q-space />
        <div v-if="version" class="admin-version">نسخه {{ version }}</div>
      </q-list>
    </q-drawer>
    <q-page-container><router-view /></q-page-container>
  </q-layout>
</template>
<style scoped>
.admin-drawer { right: 0; left: auto; }
.admin-toolbar { position: relative; }
.admin-user-menu { position: absolute; left: 16px; }
.admin-drawer-content { display: flex; min-height: 100%; flex-direction: column; }
.admin-version { padding: 12px 16px; color: var(--q-grey-7); font-size: 11px; }
</style>
