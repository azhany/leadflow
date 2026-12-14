<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import {
  ApiError,
  claimHandoff,
  closeHandoff,
  getConversation,
  request,
} from '../api'
import type { ConversationDetail } from '../types'

const props = defineProps<{ id: string }>()
const router = useRouter()

const detail = ref<ConversationDetail | null>(null)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const reply = ref('')
const replyAttempt = ref<{ client_message_id: string; expected_conversation_version: number; text: string } | null>(null)
let refreshTimer: ReturnType<typeof setInterval>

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

async function sendReply(): Promise<void> {
  if (!conversation.value || !reply.value.trim() || busy.value) return
  replyAttempt.value ??= {
    client_message_id: crypto.randomUUID(),
    expected_conversation_version: conversation.value.version,
    text: reply.value.trim(),
  }
  busy.value = true
  error.value = ''
  try {
    await request(`/sales/api/conversations/${encodeURIComponent(props.id)}/messages`, {
      method: 'POST',
      body: JSON.stringify(replyAttempt.value),
    })
    replyAttempt.value = null
    reply.value = ''
    notice.value = 'Reply queued for delivery.'
    await load()
  } catch (err) {
    if (err instanceof ApiError && err.status === 409) {
      replyAttempt.value = null
      await load()
      error.value = 'The conversation changed. Review the latest messages before sending your reply.'
    } else {
      error.value = 'Could not confirm the reply. Retry to send the same message.'
    }
  } finally {
    busy.value = false
  }
}

async function retryDelivery(messageId: string): Promise<void> {
  busy.value = true
  try {
    await request(`/sales/api/conversations/${encodeURIComponent(props.id)}/messages/${encodeURIComponent(messageId)}/retry`, { method: 'POST' })
    await load()
  } catch {
    error.value = 'Could not retry delivery.'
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

onMounted(() => {
  void load()
  refreshTimer = setInterval(async () => {
    if (busy.value || loading.value || !detail.value) return
    try {
      const next = await getConversation(props.id)
      if (!busy.value && !loading.value && next.conversation.version >= detail.value.conversation.version) {
        detail.value = next
      }
    } catch {
      // Keep the last available conversation while polling reconnects.
    }
  }, 3000)
})
onUnmounted(() => clearInterval(refreshTimer))
</script>

<template>
  <section aria-labelledby="detail-heading">
    <button type="button" class="link-button back-link" @click="router.push('/inbox')">
      ← Back to conversations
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
          <ul v-if="detail.deliveries.some(delivery => delivery.status !== 'delivered')">
            <template v-for="delivery in detail.deliveries" :key="delivery.message_id">
              <li v-if="delivery.status !== 'delivered'">
                <strong>{{ delivery.status }}</strong> · {{ delivery.body }}
                <button
v-if="detail.can_reply && delivery.status === 'failed' && delivery.type === 'human_reply'"
                  type="button" :disabled="busy" @click="retryDelivery(delivery.message_id)">
Retry delivery
</button>
              </li>
            </template>
          </ul>
          <form v-if="detail.can_reply" @submit.prevent="sendReply">
            <label for="sales-reply">Reply to customer</label>
            <textarea id="sales-reply" v-model="reply" rows="3" maxlength="4000" :disabled="busy || !!replyAttempt"></textarea>
            <button :disabled="busy || !reply.trim()">{{ replyAttempt ? 'Retry reply' : 'Send reply' }}</button>
          </form>
        </article>
      </div>
    </template>
  </section>
</template>
