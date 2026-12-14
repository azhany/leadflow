<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { request } from '../api'

type Business = {
  name: string
  approved_facts: number
  preview: { id: string; question: string; approved_answer: string; language: string }[]
  outcomes: { delivered_replies: number; handoffs: number; failed_deliveries: number }
}
const business = ref<Business | null>(null)
const busy = ref(false)
const error = ref('')
const notice = ref('')

async function load(seed = false): Promise<void> {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    if (seed) {
      const result = await request<{ created: number }>('/admin/api/demo-business/sample-facts', { method: 'POST' })
      notice.value = `Added ${result.created} sample FAQs.`
    }
    business.value = await request<Business>('/admin/api/demo-business')
  } catch {
    error.value = 'Could not load the demo business. Check your administrator access.'
  } finally {
    busy.value = false
  }
}

onMounted(() => { void load() })
</script>

<template>
  <section aria-labelledby="business-heading">
    <div class="section-heading">
      <div>
        <h2 id="business-heading">{{ business?.name ?? 'Demo business' }}</h2>
        <p>Fictional residential cleaning business</p>
      </div>
      <div class="actions">
        <button type="button" :disabled="busy" @click="load(true)">Load sample FAQs</button>
        <button type="button" class="secondary" :disabled="busy" @click="load()">Refresh</button>
      </div>
    </div>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="notice" role="status">{{ notice }}</p>
    <div v-if="business" class="detail-grid">
      <article class="panel">
        <h3>Outcomes</h3>
        <dl class="meta-grid">
          <div><dt>Delivered replies</dt><dd>{{ business.outcomes.delivered_replies }}</dd></div>
          <div><dt>Sales handoffs</dt><dd>{{ business.outcomes.handoffs }}</dd></div>
          <div><dt>Failed deliveries</dt><dd>{{ business.outcomes.failed_deliveries }}</dd></div>
        </dl>
      </article>
      <article class="panel">
        <h3>Approved FAQ preview</h3>
        <p>{{ business.approved_facts }} published facts</p>
        <dl>
          <template v-for="faq in business.preview" :key="faq.id">
            <dt>{{ faq.question }} · {{ faq.language }}</dt>
            <dd class="message-body">{{ faq.approved_answer }}</dd>
          </template>
        </dl>
        <router-link to="/admin/faqs">Manage FAQs</router-link>
      </article>
    </div>
  </section>
</template>
