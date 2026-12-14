import { createRouter, createWebHistory } from 'vue-router'
import InboxView from './views/InboxView.vue'
import DetailView from './views/DetailView.vue'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/demo/chat', name: 'customer-chat', component: () => import('./views/CustomerChatView.vue') },
    { path: '/', redirect: '/inbox' },
    { path: '/inbox', name: 'unified-inbox', component: () => import('./views/UnifiedInboxView.vue') },
    { path: '/admin/business', name: 'demo-business', component: () => import('./views/DemoBusinessView.vue') },
    { path: '/admin/faqs', name: 'faq-admin', component: () => import('./views/FaqAdminView.vue') },
    { path: '/handoffs', name: 'inbox', component: InboxView },
    { path: '/conversations/:id', name: 'conversation', component: DetailView, props: true },
  ],
})
