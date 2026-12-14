# LeadFlow — Product Gap and Market Review
**Reviewed:** 2026-12-14. Based on repository `main` at `ab555a350d1d`. Code inspection only; not a deployed runtime test.

## Finding
**Automated FAQ reply logic exists.** Laravel `ActionCommitService::commitFaqReply()` selects the exact approved FAQ answer and saves an `outbound_messages` row with status `committed`. The Go worker, policy/retrieval logic and sales handoff also exist. The current Vue application offers a handoff list and conversation transcript with claim/close actions.

**Missing customer-facing product loop:** no interactive customer chat, no delivery adapter/receipt that brings a committed FAQ reply back to the customer, no sales message composer or human-response delivery, no operator FAQ editing screen. The current demonstration reads database records, not a delivered customer conversation. Therefore "no FAQ automation" is inaccurate; "not a complete two-way messaging product" is fair.

## Market comparison (feature-level, no claims about market size)
- [Intercom Fin](https://www.intercom.com/help/en/articles/7837535-fin-ai-agent-faqs): knowledge-backed customer replies and escalation; lesson: make answers visible in a continuous conversation.
- [Tidio Lyro](https://help.tidio.com/articles/lyro-main/): answers grounded in business knowledge and human takeover; lesson: preserve chat context.
- [respond.io](https://respond.io/help/ai-agents/getting-started-with-ai-agents): AI-assisted conversation handling and assignment; lesson: one team inbox.
- [Manychat](https://help.manychat.com/en/articles/17742296-manychat-inbox-overview): messaging automation and inbox; lesson: frictionless message entry.

**Product hypothesis (unvalidated):** smaller service businesses may value a straightforward, approved-FAQ bot that safely hands off to staff in the same thread. Validate with 3–5 businesses before expanding.

## P0 gaps
1. Secure synthetic lead session and interactive chat.
2. Durable idempotent outgoing delivery, status and receipt; committed ≠ delivered.
3. Authenticated staff reply in sales-owned conversations.
4. Ordered shared transcript and complete E2E smoke.
## P1 gaps
Admin FAQ draft/approve/publish workflow; unified all-conversations inbox; simple one-business setup and outcomes.

Out of scope: actual WhatsApp/Instagram, booking calendar, payment, billing, CRM, multi-tenancy, embeddings, new microservices.
