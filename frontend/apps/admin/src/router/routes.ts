import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    path: '/',
    component: () => import('@/layouts/MainLayout.vue'),
    children: [
      { path: '', component: () => import('@/pages/IndexPage.vue') },
      { path: 'library', component: () => import('@/pages/IndexPage.vue') },
      { path: 'login', component: () => import('@/pages/IndexPage.vue') },
      { path: 'schools', component: () => import('@/pages/IndexPage.vue') },
      { path: 'users', component: () => import('@/pages/IndexPage.vue') },
      { path: 'school-requests', component: () => import('@/pages/IndexPage.vue') },
      { path: 'plans', component: () => import('@/pages/IndexPage.vue') },
      { path: 'subjects', component: () => import('@/pages/IndexPage.vue') },
      { path: 'education-systems', component: () => import('@/pages/IndexPage.vue') },
      { path: 'skills', component: () => import('@/pages/IndexPage.vue') },
      { path: 'questions', component: () => import('@/pages/IndexPage.vue') },
      { path: 'games', component: () => import('@/pages/IndexPage.vue') },
      { path: 'account/profile', component: () => import('@/pages/IndexPage.vue') },
      { path: 'account/password', component: () => import('@/pages/IndexPage.vue') },
      { path: 'schools/new', component: () => import('@/pages/IndexPage.vue') },
      { path: 'schools/:id/edit', component: () => import('@/pages/IndexPage.vue') },
      { path: 'plans/new', component: () => import('@/pages/IndexPage.vue') },
      { path: 'plans/:id/edit', component: () => import('@/pages/IndexPage.vue') },
      { path: 'subjects/new', component: () => import('@/pages/IndexPage.vue') },
      { path: 'subjects/:id/edit', component: () => import('@/pages/IndexPage.vue') },
      { path: 'questions/new', component: () => import('@/pages/IndexPage.vue') },
      { path: 'questions/:questionId/versions/:id/edit', component: () => import('@/pages/IndexPage.vue') },
      { path: 'games/new', component: () => import('@/pages/IndexPage.vue') },
      { path: 'games/:gameId/versions/:id/edit', component: () => import('@/pages/IndexPage.vue') },
      { path: 'education-systems/:id/versions', component: () => import('@/pages/IndexPage.vue') },
      { path: 'education-systems/:id/versions/:version/nodes', component: () => import('@/pages/IndexPage.vue') },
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
