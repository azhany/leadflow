<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import {
  ApiError,
  claimHandoff,
  closeHandoff,
  getConversation,
} from '../api'
import type { ConversationDetail } from '../types'

const props = defineProps<{ id: string }>()
const router = useRouter()

const detail = ref<ConversationDetail | null>(null)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const notice = ref('')

const handoff = computed(() => detail.value?.handoff ?? null)
const conversation = computed(() => detail.value?.conversation ?? null)
const isClosed = computed(() => handoff.value?.status === 'closed' || conversation.value?.status === 'CLOSED')
const canClaim = computed(() => handoff.value?.status === 'open')
const canClose = computed(() => handoff.value !== null && !isClosed.value)

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    detail.value = await getConversation(props.id)
  } catch (err) {
    error.value = err instanceof ApiError && err.status === 404
      ? 'Conversation not found.'
      : 'Could not load the conversation.'
  } finally {
    loading.value = false
  }
}

async function onClaim(): Promise<void> {
  if (!detail.value?.handoff || !detail.value.conversation) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await claimHandoff(detail.value.handoff.id, detail.value.conversation.version)
    notice.value = 'Handoff claimed.'
    await load()
  } catch (err) {
    handleActionError(err)
  } finally {
    busy.value = false
  }
}

async function onClose(): Promise<void> {
  if (!detail.value?.handoff || !detail.value.conversation) return
  if (!window.confirm('Close this handoff and mark the conversation closed?')) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await closeHandoff(detail.value.handoff.id, detail.value.conversation.version)
    notice.value = 'Conversation closed.'
    await load()
  } catch (err) {
    handleActionError(err)
  } finally {
    busy.value = false
  }
}

function handleActionError(err: unknown): void {
  if (err instanceof ApiError && err.status === 409) {
    error.value =
      err.message === 'stale_version'
        ? 'Another sales action changed this conversation. Reloading the latest state.'
        : 'This handoff changed elsewhere. Reloading the latest state.'
    void load()
    return
  }
  error.value = 'The action failed. Please retry.'
}

function formatDate(value: string | null): string {
  if (!value) return '—'
  return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(
    new Date(value),
  )
}

function reasonLabel(reason: string | undefined): string {
  return (reason ?? '').replaceAll('_', ' ').toLowerCase()
}

onMounted(load)
</script>

<template>
  <section aria-labelledby="detail-heading">
    <button type="button" class="link-button back-link" @click="router.push('/handoffs')">
      ← Back to handoffs
    </button>

    <p v-if="loading" role="status">Loading conversation…</p>
    <p v-else-if="error && !detail" class="error" role="alert">{{ error }}</p>

    <template v-if="detail && conversation">
      <div class="section-heading">
        <div>
          <h2 id="detail-heading">{{ conversation.customer_ref }}</h2>
          <p class="muted">
            {{ conversation.channel }} · version {{ conversation.version }} ·
            updated {{ formatDate(conversation.updated_at) }}
          </p>
        </div>
        <div class="badge-row">
          <span class="ownership-badge">{{ conversation.owner }}</span>
          <span class="pill" :class="`status-${conversation.status.toLowerCase()}`">
            {{ conversation.status }}
          </span>
        </div>
      </div>

      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-if="notice" class="notice" role="status">{{ notice }}</p>

      <div class="detail-grid">
        <article class="panel" aria-labelledby="handoff-heading">
          <h3 id="handoff-heading">Handoff summary</h3>
          <template v-if="handoff">
            <p class="pill">{{ reasonLabel(handoff.reason) }} · {{ handoff.status }}</p>
            <p class="summary">{{ handoff.summary }}</p>
            <h4>Suggested next action</h4>
            <p>{{ handoff.suggested_next_action }}</p>
            <p class="muted">
              Created {{ formatDate(handoff.created_at) }} ·
              {{ handoff.claimed_by ? `Claimed by ${handoff.claimed_by}` : 'Unclaimed' }}
            </p>
            <div class="actions">
              <button type="button" :disabled="busy || !canClaim" @click="onClaim">
                Claim
              </button>
              <button type="button" class="secondary" :disabled="busy || !canClose" @click="onClose">
                Close conversation
              </button>
            </div>
          </template>
          <p v-else class="muted">No handoff is attached to this conversation.</p>
        </article>

        <article class="panel" aria-labelledby="transcript-heading">
          <h3 id="transcript-heading">Transcript</h3>
          <ol class="transcript">
            <li
              v-for="message in detail.transcript"
              :key="message.id"
              :class="['message', `message-${message.direction}`]"
            >
              <p class="message-meta">
                <span>{{ message.direction === 'inbound' ? 'Customer' : 'Business' }}</span>
                <time :datetime="message.received_at ?? undefined">{{ formatDate(message.received_at) }}</time>
              </p>
              <p class="message-body">{{ message.body }}</p>
            </li>
          </ol>
        </article>
      </div>
    </template>
  </section>
</template>
