import { defineConfig } from '@playwright/test'

const smokeUrl = process.env.LEADFLOW_CHAT_SMOKE_URL

export default defineConfig({
  testDir: './tests',
  workers: 1,
  timeout: 90_000,
  expect: { timeout: 30_000 },
  use: { baseURL: smokeUrl ?? 'http://127.0.0.1:5173' },
  webServer: smokeUrl ? undefined : [
    {
      command: 'php artisan serve --host=127.0.0.1 --port=8000',
      cwd: '../backend',
      url: 'http://127.0.0.1:8000/health/ready',
    },
    {
      command: 'npm run dev -- --host 127.0.0.1 --strictPort',
      url: 'http://127.0.0.1:5173/demo/chat',
    },
  ],
})
