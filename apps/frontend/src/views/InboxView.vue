<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { ApiError, listHandoffs } from '../api'
import type { HandoffSummary } from '../types'

const handoffs = ref<HandoffSummary[]>([])
const loading = ref(true)
const error = ref('')
const statusFilter = ref('open')

const filteredLabel = computed(() =>
  statusFilter.value ? `${statusFilter.value} handoffs` : 'all handoffs',
)

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    handoffs.value = await listHandoffs(statusFilter.value)
  } catch (err) {
    error.value = err instanceof ApiError && err.status === 401
      ? 'Your session expired. Sign in again.'
      : 'Could not load handoffs. Please retry.'
  } finally {
    loading.value = false
  }
}

function reasonLabel(reason: string): string {
  return reason.replaceAll('_', ' ').toLowerCase()
}

function formatDate(value: string | null): string {
  if (!value) return '—'
  return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(
    new Date(value),
  )
}

onMounted(load)
</script>

<template>
  <section aria-labelledby="inbox-heading">
    <div class="section-heading">
      <div>
        <h2 id="inbox-heading">Handoffs</h2>
        <p class="muted">Showing {{ filteredLabel }} · {{ handoffs.length }} item(s)</p>
      </div>
      <label class="inline-field">
        Status
        <select v-model="statusFilter" @change="load">
          <option value="open">Open</option>
          <option value="claimed">Claimed</option>
          <option value="closed">Closed</option>
          <option value="">All</option>
        </select>
      </label>
    </div>

    <p v-if="loading" role="status">Loading handoffs…</p>
    <p v-else-if="error" class="error" role="alert">{{ error }}</p>
    <p v-else-if="handoffs.length === 0" class="empty-state">
      No handoffs match this filter. New sales handoffs appear here automatically.
    </p>

    <ul v-else class="handoff-list">
      <li v-for="handoff in handoffs" :key="handoff.id" class="handoff-card">
        <div class="card-topline">
          <span class="pill">{{ reasonLabel(handoff.reason) }}</span>
          <span class="pill" :class="`status-${handoff.status}`">{{ handoff.status }}</span>
        </div>
        <h3>{{ handoff.customer_ref }}</h3>
        <p class="summary">{{ handoff.summary }}</p>
        <dl class="meta-grid">
          <div>
            <dt>Created</dt>
            <dd><time :datetime="handoff.created_at ?? undefined">{{ formatDate(handoff.created_at) }}</time></dd>
          </div>
          <div>
            <dt>Conversation</dt>
            <dd>{{ handoff.conversation_status }} · {{ handoff.ownership }}</dd>
          </div>
          <div>
            <dt>Owner</dt>
            <dd>{{ handoff.claimed_by ?? 'Unclaimed' }}</dd>
          </div>
        </dl>
        <router-link class="button-link" :to="`/conversations/${handoff.conversation_id}`">
          Open conversation
        </router-link>
      </li>
    </ul>
  </section>
</template>
