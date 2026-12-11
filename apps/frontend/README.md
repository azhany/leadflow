# apps/frontend — Vue 3 + TypeScript sales UI

Minimal admin surface for sales representatives and demo visibility: handoff inbox, conversation detail (transcript, summary, suggested next action, ownership), claim/close actions. No customer login, CRM or booking calendar.

Prerequisites: Node >= 18 with npm.

Commands (once scaffolded): `npm install`, `npm run dev`, `npm run build`, `npm run type-check`.

Never ship server credentials in browser code or `VITE_*` variables. Render customer text as text.
