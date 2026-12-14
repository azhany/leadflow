<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { request } from '../api'

type Thread = { id: string; customer_ref: string; channel: string; status: string; owner: string; failed_deliveries: number }
const conversations = ref<Thread[]>([])
const status = ref('')
const cursor = ref<string | null>(null)
const loading = ref(false)
const error = ref('')

async function load(more = false): Promise<void> {
  loading.value = true
  error.value = ''
  const search = new URLSearchParams()
  if (status.value) search.set('status', status.value)
  if (more && cursor.value) search.set('before', cursor.value)
  try {
    const page = await request<{ conversations: Thread[]; next_cursor: string | null }>(`/sales/api/conversations?${search}`)
    conversations.value = more ? [...conversations.value, ...page.conversations] : page.conversations
    cursor.value = page.next_cursor
  } catch {
    error.value = 'Could not load conversations.'
  } finally {
    loading.value = false
  }
}

onMounted(() => { void load() })
</script>

<template>
  <section aria-labelledby="conversations-heading">
    <div class="section-heading">
      <h2 id="conversations-heading">All conversations</h2>
      <label class="inline-field">Status
        <select v-model="status" :disabled="loading" @change="load()">
          <option value="">All</option>
          <option value="OPEN">Bot active</option>
          <option value="SALES_OWNED">Sales owned</option>
          <option value="CLOSED">Closed</option>
        </select>
      </label>
      <button class="secondary" type="button" :disabled="loading" @click="load()">Refresh</button>
    </div>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="loading" role="status">Loading conversations…</p>
    <p v-else-if="!error && !conversations.length">No conversations match this status.</p>
    <ul class="handoff-list">
      <li v-for="thread in conversations" :key="thread.id" class="handoff-card">
        <div class="card-topline">
          <span class="pill">{{ thread.owner }} · {{ thread.status }}</span>
          <span v-if="thread.failed_deliveries" class="pill">{{ thread.failed_deliveries }} failed</span>
        </div>
        <h3>{{ thread.customer_ref }}</h3>
        <p>{{ thread.channel.replaceAll('_', ' ') }}</p>
        <router-link class="button-link" :to="`/conversations/${thread.id}`">Open conversation</router-link>
      </li>
    </ul>
    <button v-if="cursor" type="button" :disabled="loading" @click="load(true)">Load more</button>
  </section>
</template>
