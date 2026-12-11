<script setup lang="ts">
import { ref } from 'vue'
import { login } from '../api'
import type { SessionResponse } from '../types'

const emit = defineEmits<{ authenticated: [SessionResponse] }>()

const email = ref('')
const password = ref('')
const loading = ref(false)
const error = ref('')

async function onSubmit(): Promise<void> {
  error.value = ''
  loading.value = true
  try {
    const session = await login(email.value.trim(), password.value)
    emit('authenticated', session)
  } catch (err) {
    error.value =
      err instanceof Error && err.message === 'rate_limited'
        ? 'Too many attempts. Wait a minute and try again.'
        : 'Sign-in failed. Check your sales credentials.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <section class="auth-card" aria-labelledby="signin-heading">
    <h2 id="signin-heading">Sign in</h2>
    <p class="muted">Use the seeded sales account for the demo environment.</p>

    <form class="stack" @submit.prevent="onSubmit">
      <label>
        Email
        <input v-model="email" type="email" autocomplete="username" required />
      </label>
      <label>
        Password
        <input v-model="password" type="password" autocomplete="current-password" required />
      </label>
      <button type="submit" :disabled="loading">
        {{ loading ? 'Signing in…' : 'Sign in' }}
      </button>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
    </form>
  </section>
</template>
