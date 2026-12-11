# apps/frontend — Vue 3 + TypeScript sales UI

Minimal authenticated admin surface for sales representatives and demo visibility: handoff inbox, conversation detail (transcript, summary, suggested next action, ownership), claim/close with optimistic concurrency. No customer login, CRM or booking calendar.

Prerequisites: Node >= 18 with npm.

```sh
npm install
npm run dev        # Vite on :5173, proxies /sales and /health to :8000
npm run lint
npm run type-check
npm run build
```

The API is same-origin: Vite proxies `/sales` during development; the production nginx image proxies `/sales`, `/api`, `/health` to the `backend` service. Authentication is a Laravel session cookie + CSRF token from `GET /sales/api/session`; there are no `VITE_*` server credentials.

Customer text is rendered with Vue text interpolation only. Never use `v-html` for messages, summaries or model output. The demo sales account is seeded by `SalesUserSeeder` (`sales@leadflow.test` + a synthetic local password).
