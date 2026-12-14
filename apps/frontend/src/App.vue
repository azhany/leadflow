<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { fetchSession, logout, setCsrfToken } from './api'
import type { SessionResponse } from './types'
import { useRoute } from 'vue-router'
import LoginView from './views/LoginView.vue'

const route = useRoute()
const session = ref<SessionResponse | null>(null)
const loading = ref(true)
const error = ref('')

async function loadSession(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    session.value = await fetchSession()
  } catch {
    error.value = 'Could not reach the inbox API. Check that the backend is running.'
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  if (route.name !== 'customer-chat') void loadSession()
})

function onAuthenticated(next: SessionResponse): void {
  setCsrfToken(next.csrf_token)
  session.value = next
}

async function onLogout(): Promise<void> {
  await logout()
  session.value = null
}
</script>

<template>
  <router-view v-if="route.name === 'customer-chat'" />
  <div v-else class="app-shell">
    <header class="app-header">
      <div>
        <p class="eyebrow">LeadFlow</p>
        <h1>Sales inbox</h1>
      </div>
      <div v-if="session?.authenticated" class="user-block">
        <span class="ownership-badge">{{ session.user?.role.toUpperCase() }}</span>
        <router-link to="/inbox">Conversations</router-link>
        <router-link to="/handoffs">Handoffs</router-link>
        <router-link v-if="session.user?.role === 'admin'" to="/admin/business">Demo business</router-link>
        <router-link v-if="session.user?.role === 'admin'" to="/admin/faqs">Manage FAQs</router-link>
        <span>{{ session.user?.name }}</span>
        <button type="button" class="link-button" @click="onLogout">Sign out</button>
      </div>
    </header>

    <main id="main-content">
      <p v-if="loading" role="status">Loading…</p>
      <p v-else-if="error" class="error" role="alert">{{ error }}</p>
      <LoginView v-else-if="!session?.authenticated" @authenticated="onAuthenticated" />
      <router-view v-else />
    </main>

    <footer class="app-footer">
      <span>Synthetic demo data only. Customer text is rendered as plain text.</span>
    </footer>
  </div>
</template>
