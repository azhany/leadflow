<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue'
import { ApiError, request } from '../api'

type Session = { session_id: string; token: string; expires_at: string }
type Draft = { client_message_id: string; text: string }
type ChatMessage = { id: string; sender: 'customer' | 'bot' | 'sales'; text: string; client_message_id: string | null }
type Timeline = { messages: ChatMessage[]; cursor: number; status: 'OPEN' | 'SALES_OWNED' | 'CLOSED' }

const storageKey = 'leadflow.demo.chat'
const session = ref<Session | null>(null)
const pending = ref<Draft | null>(null)
const messages = ref<ChatMessage[]>([])
const text = ref('')
const error = ref('')
const connection = ref('')
const status = ref<Timeline['status']>('OPEN')
const busy = ref(false)
let cursor = 0
let timer: ReturnType<typeof setInterval>
let polling = false

function persist(): void {
  sessionStorage.setItem(storageKey, JSON.stringify({ session: session.value, pending: pending.value }))
}

async function start(): Promise<void> {
  busy.value = true
  error.value = ''
  try {
    session.value = await request<Session>('/api/demo/sessions', { method: 'POST', credentials: 'omit' })
    resetTimeline()
    persist()
  } catch {
    error.value = 'Could not start a chat. Please try again.'
  } finally {
    busy.value = false
  }
}

function resetTimeline(): void {
  pending.value = null
  messages.value = []
  connection.value = ''
  status.value = 'OPEN'
  cursor = 0
}

function endpoint(active: Session): string {
  return `/api/demo/sessions/${encodeURIComponent(active.session_id)}/messages`
}

function headers(active: Session): Record<string, string> {
  return { Authorization: `Bearer ${active.token}` }
}

async function poll(): Promise<void> {
  const active = session.value
  if (!active || polling) return
  polling = true
  try {
    const timeline = await request<Timeline>(`${endpoint(active)}?after=${cursor}`, { credentials: 'omit', headers: headers(active) })
    if (session.value?.session_id !== active.session_id) return
    messages.value.push(...timeline.messages)
    if (pending.value && timeline.messages.some(message => message.client_message_id === pending.value?.client_message_id)) {
      pending.value = null
      error.value = ''
      persist()
    }
    status.value = timeline.status
    cursor = timeline.cursor
    connection.value = ''
  } catch (failure) {
    if (session.value?.session_id !== active.session_id) return
    if (failure instanceof ApiError && failure.status === 401) {
      session.value = null
      resetTimeline()
      persist()
      error.value = 'This session expired. Start a new chat to continue.'
    } else {
      connection.value = 'Chat updates are temporarily unavailable. Retrying…'
    }
  } finally {
    polling = false
  }
}

async function send(): Promise<void> {
  const active = session.value
  if (!active || busy.value) return
  if (!pending.value) {
    const body = text.value.trim()
    if (!body) return
    pending.value = { client_message_id: crypto.randomUUID(), text: body }
    text.value = ''
    persist()
  }
  busy.value = true
  error.value = ''
  try {
    await request(endpoint(active), { method: 'POST', credentials: 'omit', headers: headers(active), body: JSON.stringify(pending.value) })
    await poll()
  } catch {
    if (pending.value) error.value = 'Your message could not be confirmed. Retry to send the same message.'
  } finally {
    busy.value = false
  }
}

onMounted(() => {
  try {
    const saved = JSON.parse(sessionStorage.getItem(storageKey) ?? 'null') as {
      session?: Session | null
      pending?: Draft | null
    } | null
    if (saved?.session && Date.parse(saved.session.expires_at) > Date.now()) {
      session.value = saved.session
      pending.value = saved.pending ?? null
    } else {
      sessionStorage.removeItem(storageKey)
    }
  } catch {
    sessionStorage.removeItem(storageKey)
  }
  void poll()
  timer = setInterval(() => { void poll() }, 2000)
})

onUnmounted(() => clearInterval(timer))
</script>

<template>
  <main class="customer-chat">
    <header>
      <p class="eyebrow">Seri Bersih · Demo</p>
      <h1>Chat with us</h1>
    </header>
    <p v-if="error" role="alert">{{ error }}</p>
    <button v-if="!session" type="button" :disabled="busy" @click="start">Start chat</button>
    <template v-else>
      <p v-if="status === 'SALES_OWNED'" role="status">Our sales team will follow up here.</p>
      <p v-if="status === 'CLOSED'" role="status">This conversation is closed.</p>
      <p v-if="connection" role="status">{{ connection }}</p>
      <ol class="chat-messages" role="log" aria-label="Messages">
        <li v-for="message in messages" :key="message.id" :class="message.sender">
          <strong>{{ { customer: 'You', bot: 'Assistant', sales: 'Sales' }[message.sender] }}</strong>
          <p>{{ message.text }}</p>
        </li>
        <li v-if="pending" class="customer">
          <strong>You · Pending</strong>
          <p>{{ pending.text }}</p>
        </li>
      </ol>
      <form @submit.prevent="send">
        <label for="chat-message">Message</label>
        <textarea id="chat-message" v-model="text" rows="3" maxlength="4000" :disabled="!!pending || busy || status === 'CLOSED'"></textarea>
        <button :disabled="busy || (!pending && (!text.trim() || status === 'CLOSED'))">{{ pending ? 'Retry message' : 'Send message' }}</button>
      </form>
    </template>
  </main>
</template>

<style scoped>
.customer-chat { max-width: 42rem; margin: 2rem auto; padding: 1rem; }
.chat-messages { list-style: none; padding: 0; display: grid; gap: .75rem; }
.chat-messages li { padding: .75rem 1rem; background: #eff2f6; border-radius: .75rem; max-width: 90%; justify-self: start; overflow-wrap: anywhere; }
.chat-messages .customer { justify-self: end; background: #deeee8; }
.chat-messages p { margin: .25rem 0 0; white-space: pre-wrap; }
form { display: grid; gap: .5rem; }
textarea { width: 100%; font: inherit; }
button { justify-self: start; }
</style>
