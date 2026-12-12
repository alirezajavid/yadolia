import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/',
    component: () => import('@/layouts/MainLayout.vue'),
    children: [
      { path: '', component: () => import('@/pages/IndexPage.vue') },
      { path: 'library', component: () => import('@/pages/IndexPage.vue') },
      { path: 'login', component: () => import('@/pages/IndexPage.vue') },
      { path: 'activate', component: () => import('@/pages/IndexPage.vue') },
      { path: 'classrooms', component: () => import('@/pages/IndexPage.vue') },
      { path: 'students', component: () => import('@/pages/IndexPage.vue') },
      { path: 'questions', component: () => import('@/pages/IndexPage.vue') },
      { path: 'games', component: () => import('@/pages/IndexPage.vue') },
      { path: 'assignments', component: () => import('@/pages/IndexPage.vue') },
      { path: 'reports', component: () => import('@/pages/IndexPage.vue') },
    ],
  },

  // Always leave this as last one,
  // but you can also remove it
  {
    path: '/:catchAll(.*)*',
    component: () => import('@/pages/ErrorNotFound.vue'),
  },
];

export default routes;
