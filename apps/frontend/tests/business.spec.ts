import { expect, test } from '@playwright/test'

test('administrator sets up sample facts and publishes a reviewed policy (CHAT-018, CHAT-024, CHAT-025)', async ({ page }) => {
  test.skip(Boolean(process.env.LEADFLOW_CHAT_SMOKE_URL), 'The staged smoke leaves approved facts untouched.')
  const email = process.env.DEMO_ADMIN_EMAIL
  const password = process.env.DEMO_ADMIN_PASSWORD
  if (!email || !password) throw new Error('Set credentials for the synthetic administrator.')

  await page.goto('/admin/business')
  await page.getByLabel('Email').fill(email)
  await page.getByLabel('Password').fill(password)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page.getByRole('heading', { name: 'Seri Bersih' })).toBeVisible()
  await page.getByRole('button', { name: 'Load sample FAQs' }).click()
  await expect(page.getByRole('status')).toHaveText('Added 0 sample FAQs.')
  await page.getByRole('link', { name: 'Manage FAQs', exact: true }).first().click()
  await page.getByRole('button', { name: 'New FAQ' }).click()
  const question = 'Do customers need to provide cleaning detergents?'
  const answer = 'Our team brings its own cleaning detergents.'
  await page.getByLabel('Category').selectOption('policy')
  await page.getByLabel('Customer question').fill(question)
  await page.getByLabel('Proposed answer').fill(answer)
  await page.getByRole('button', { name: 'Save draft' }).click()
  await expect(page.getByRole('heading', { name: 'Saved draft preview' })).toBeVisible()
  await expect(page.getByRole('heading', { name: /Published answer/ })).toHaveCount(0)
  await page.getByRole('button', { name: 'Approve and publish' }).click()
  await expect(page.getByRole('status')).toHaveText('FAQ published.')
  await expect(page.getByRole('heading', { name: /Published answer/ })).toBeVisible()

  await page.getByRole('link', { name: 'Demo business', exact: true }).click()
  await expect(page.getByText(answer)).toBeVisible()
})
