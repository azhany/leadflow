<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { ApiError, request } from '../api'

type Fact = { question: string; approved_answer: string; language: string; category: string }
type Faq = Fact & { id: string; revision: number; version: number; status: string; active: boolean; draft: Fact | null }
const categories = [
  ['hours', 'Opening hours'], ['service-area', 'Service area'], ['policy', 'Business policy'],
  ['services', 'Services'], ['pricing', 'Pricing'], ['payment', 'Payment'], ['other', 'Other'],
]
const empty: Fact = { question: '', approved_answer: '', language: 'en', category: 'hours' }
const entries = ref<Faq[]>([])
const selected = ref<Faq | null>(null)
const form = ref<Fact>({ ...empty })
const newId = ref('')
const page = ref(1)
const more = ref(false)
const busy = ref(false)
const denied = ref(false)
const error = ref('')
const notice = ref('')
const endpoint = '/admin/api/faqs'
const original = computed(() => selected.value?.draft ?? selected.value ?? empty)
const dirty = computed(() => (Object.keys(empty) as (keyof Fact)[]).some(key => form.value[key] !== original.value[key]))

async function load(next = page.value): Promise<void> {
  busy.value = true
  error.value = ''
  try {
    const response = await request<{ data: Faq[]; next_page_url: string | null }>(`${endpoint}?page=${next}`)
    denied.value = false
    entries.value = response.data
    page.value = next
    more.value = Boolean(response.next_page_url)
  } catch (failure) {
    denied.value = failure instanceof ApiError && failure.status === 403
    error.value = denied.value
      ? 'Administrator access is required.' : 'Could not load FAQs.'
  } finally {
    busy.value = false
  }
}

function edit(faq: Faq | null): void {
  selected.value = faq
  if (!faq) newId.value = crypto.randomUUID()
  const content = faq?.draft ?? faq ?? empty
  form.value = {
    question: content.question,
    approved_answer: content.approved_answer,
    category: content.category ?? 'other',
    language: content.language,
  }
  notice.value = ''
  error.value = ''
}

async function apply(action: 'draft' | 'publish' | 'withdraw'): Promise<void> {
  if (busy.value || (action === 'publish' && dirty.value)) return
  newId.value ||= crypto.randomUUID()
  const id = selected.value?.id ?? newId.value
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    const faq = await request<Faq>(`${endpoint}/${id}/${action}`, {
      method: action === 'draft' ? 'PUT' : 'POST',
      body: JSON.stringify({ revision: selected.value?.revision ?? 0, ...(action === 'draft' ? form.value : {}) }),
    })
    edit(faq)
    await load()
    notice.value = { draft: 'Draft saved.', publish: 'FAQ published.', withdraw: 'FAQ withdrawn.' }[action]
  } catch (failure) {
    error.value = failure instanceof ApiError && failure.status === 409
      ? 'This FAQ changed. Reload the list and reopen the FAQ to review the latest version.'
      : 'Could not save this change. Check that the question, answer and category are valid.'
  } finally {
    busy.value = false
  }
}

onMounted(() => { void load() })
</script>

<template>
  <section aria-labelledby="faq-heading">
    <div class="section-heading">
      <h2 id="faq-heading">Approved business facts</h2>
      <button v-if="!denied" :disabled="busy" @click="edit(null)">New FAQ</button>
    </div>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="notice" role="status">{{ notice }}</p>
    <div v-if="!denied" class="detail-grid">
      <div class="panel">
        <ul v-if="entries.length" class="handoff-list">
          <li v-for="faq in entries" :key="faq.id">
            <button type="button" class="link-button" :disabled="busy" @click="edit(faq)">{{ faq.question }}</button>
            <span class="muted"> · {{ faq.active ? 'Published' : faq.status }}<template v-if="faq.draft"> · Draft saved</template></span>
          </li>
        </ul>
        <p v-else-if="!busy">No FAQs found.</p>
        <div class="actions">
          <button type="button" :disabled="busy" @click="load()">Reload list</button>
          <button v-if="page > 1" type="button" :disabled="busy" @click="load(page - 1)">Previous</button>
          <button v-if="more" type="button" :disabled="busy" @click="load(page + 1)">Next</button>
        </div>
      </div>
      <div class="panel">
        <form class="stack" @submit.prevent="apply('draft')">
          <h3>{{ selected ? 'Edit FAQ draft' : 'New FAQ draft' }}</h3>
          <label>Category
            <select v-model="form.category">
              <option v-for="[value, label] in categories" :key="value" :value="value">{{ label }}</option>
            </select>
          </label>
          <label>Language
            <select v-model="form.language">
              <option value="en">English</option>
              <option value="ms">Bahasa Melayu</option>
            </select>
          </label>
          <label>Customer question <input v-model.trim="form.question" required maxlength="500"></label>
          <label>Proposed answer <textarea v-model.trim="form.approved_answer" required maxlength="4000" rows="5"></textarea></label>
          <button :disabled="busy">Save draft</button>
        </form>
        <template v-if="selected?.draft">
          <h4>Saved draft preview</h4>
          <p>{{ selected.draft.question }}</p>
          <p class="message-body">{{ selected.draft.approved_answer }}</p>
          <button type="button" :disabled="busy || dirty" @click="apply('publish')">Approve and publish</button>
        </template>
        <template v-if="selected?.active">
          <h4>Published answer · v{{ selected.version }}</h4>
          <p class="message-body">{{ selected.approved_answer }}</p>
          <button type="button" class="secondary" :disabled="busy" @click="apply('withdraw')">Withdraw published answer</button>
        </template>
      </div>
    </div>
  </section>
</template>
