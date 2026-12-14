import { execFileSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'
import { expect, test, type Page } from '@playwright/test'

const staging = Boolean(process.env.LEADFLOW_CHAT_SMOKE_URL)
const backend = fileURLToPath(new URL('../../backend/', import.meta.url))
const approvedAnswer = 'We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.'

function runLocalPipeline(eventId: string, mode = 'normal'): void {
  if (staging) return
  execFileSync('php', ['tests/browser-chat-pipeline.php', eventId, mode], { cwd: backend, stdio: 'inherit' })
}

async function startChat(page: Page): Promise<void> {
  await page.goto('/demo/chat')
  await page.getByRole('button', { name: 'Start chat' }).click()
  await expect(page.getByLabel('Message', { exact: true })).toBeEnabled()
}

async function send(page: Page, text: string) {
  const accepted = page.waitForResponse(response =>
    response.url().includes('/api/demo/sessions/') && response.request().method() === 'POST',
  )
  await page.getByLabel('Message', { exact: true }).fill(text)
  await page.getByRole('button', { name: 'Send message' }).click()
  const response = await accepted
  expect(response.status()).toBe(202)
  return response
}

async function signIn(page: Page): Promise<void> {
  const email = process.env.DEMO_SALES_EMAIL
  const password = process.env.DEMO_SALES_PASSWORD
  if (!email || !password) throw new Error('Set credentials for a synthetic sales account.')
  await page.goto('/handoffs')
  await page.getByLabel('Email').fill(email)
  await page.getByLabel('Password').fill(password)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page.getByRole('heading', { name: 'Handoffs', exact: true })).toBeVisible()
}

test('approved FAQ, booking handoff and one delivered sales reply (CHAT-002, CHAT-003, CHAT-004, CHAT-025)', async ({ page, browser }) => {
  await startChat(page)
  const faq = await send(page, 'Are you open on Saturdays?')
  runLocalPipeline((await faq.json()).event_id)
  await expect(page.getByText(approvedAnswer, { exact: true })).toBeVisible()

  const replay = await page.request.post(faq.url(), {
    headers: { Authorization: (await faq.request().headerValue('authorization')) ?? '' },
    data: faq.request().postDataJSON(),
  })
  expect(replay.status()).toBe(202)
  expect((await replay.json()).outcome).toBe('duplicate')

  const bookingText = `Can you book me for Saturday? Ref ${Date.now()}`
  const booking = await send(page, bookingText)
  runLocalPipeline((await booking.json()).event_id)
  await expect(page.getByText('Our sales team will follow up here.')).toBeVisible()

  const salesContext = await browser.newContext()
  try {
    const sales = await salesContext.newPage()
    await signIn(sales)
    const inbox = await sales.request.get('/sales/api/handoffs?limit=100')
    const payload = await inbox.json()
    const uniqueRef = bookingText.split('Ref ')[1]
    const handoffs = payload.handoffs.filter((item: { summary: string }) => item.summary.includes(uniqueRef))
    // Summarization can omit the reference on staging. Validate the exact
    // transcript using the new handoff's triggering context there.
    if (staging && !handoffs.length) {
      for (const candidate of payload.handoffs.filter((item: { reason: string }) => item.reason === 'BOOKING_REQUEST')) {
        const detail = await sales.request.get(`/sales/api/conversations/${candidate.conversation_id}`)
        if ((await detail.json()).transcript.some((item: { body: string }) => item.body === bookingText)) {
          handoffs.push(candidate)
          break
        }
      }
    }
    expect(handoffs).toHaveLength(1)
    await sales.goto(`/conversations/${handoffs[0].conversation_id}`)
    await expect(sales.getByText(bookingText, { exact: true })).toBeVisible()
    await sales.getByRole('button', { name: 'Claim', exact: true }).click()
    const reply = 'We can help with your booking. What time works for you?'
    await sales.getByLabel('Reply to customer').fill(reply)
    const queued = sales.waitForResponse(response => response.url().endsWith('/messages') && response.request().method() === 'POST')
    await sales.getByRole('button', { name: 'Send reply' }).click()
    expect((await queued).status()).toBe(202)
    runLocalPipeline('-', 'dispatch')
    await expect(page.getByText(reply, { exact: true })).toBeVisible()
    await page.reload()
    await expect(page.getByText(approvedAnswer, { exact: true })).toHaveCount(1)
    await expect(page.getByText(reply, { exact: true })).toHaveCount(1)
    await sales.getByRole('link', { name: 'Conversations', exact: true }).click()
    await expect(sales.getByRole('heading', { name: 'All conversations' })).toBeVisible()
    await sales.getByLabel('Status').selectOption('SALES_OWNED')
    await expect(sales.locator(`a[href="/conversations/${handoffs[0].conversation_id}"]`)).toBeVisible()
  } finally {
    await salesContext.close()
  }
})

test('decision-provider failure hands off without a bot answer (CHAT-011)', async ({ page }) => {
  test.skip(staging, 'Failure injection belongs to the deterministic local fixture.')
  await startChat(page)
  const message = 'Are you open on Saturdays?'
  const response = await send(page, message)
  runLocalPipeline((await response.json()).event_id, 'failure')
  await expect(page.getByText('Our sales team will follow up here.')).toBeVisible()
  await expect(page.getByRole('log').getByRole('listitem')).toHaveCount(1)
  await expect(page.getByText(message, { exact: true })).toBeVisible()
  await expect(page.getByText(approvedAnswer, { exact: true })).toHaveCount(0)
})
