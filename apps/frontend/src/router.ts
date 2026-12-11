import { createRouter, createWebHistory } from 'vue-router'
import InboxView from './views/InboxView.vue'
import DetailView from './views/DetailView.vue'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', redirect: '/handoffs' },
    { path: '/handoffs', name: 'inbox', component: InboxView },
    { path: '/conversations/:id', name: 'conversation', component: DetailView, props: true },
  ],
})
