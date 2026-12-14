# LeadFlow MVP v2 — Product Test Matrix
**Status:** Sprint 07 browser acceptance passed in CI. The [Sprint 08 review](sprints/SPRINT-08.md) records editorial, inbox and demo verification. Sprint 08 browser and staging smoke are pending.

| ID | Scenario | Expected result |
|---|---|---|
| CHAT-001 | Create scoped synthetic session | Unique expiring opaque token, persisted session |
| CHAT-002 | Send Saturday opening-hours question | Exact approved FAQ reply reaches customer UI; receipt `delivered` |
| CHAT-003 | Ask to book after FAQ | Handoff with complete history; bot stops |
| CHAT-004 | Sales claims and replies | Exactly one human response delivered to same thread |
| CHAT-005 | Sales reply while BOT-owned | 403/409; no outbound |
| CHAT-006 | Duplicate inbound event | No duplicate reply or handoff |
| CHAT-007 | Duplicate outbound dispatch | Exactly one simulated receipt/message |
| CHAT-008 | Dispatch succeeded then worker crashed before ACK | Retry recovers same receipt |
| CHAT-009 | Simulated channel unavailable | Pending/retries then failed + alarm, never false delivered |
| CHAT-010 | Delayed bot FAQ dispatch after human takeover | Stale bot suppressed |
| CHAT-011 | AI timeout or invalid decision | Safe sales handoff, deterministic fallback summary |
| CHAT-012 | Unsupported postcode / discount | Sales handoff; no invented policy |
| CHAT-013 | Cross-customer token access | Access denied |
| CHAT-014 | Invalid/expired token, flood, oversized message | Rejected/rate limited |
| CHAT-015 | HTML and prompt injection | Escaped, cannot alter policy |
| CHAT-016 | Concurrent human replies using same version | Exactly one commits; other 409 |
| CHAT-017 | FAQ deactivated between decision and commit | No stale answer; safe escalation |
| CHAT-018 | FAQ updated, awaiting approval | Old approved remains authoritative until publish |
| CHAT-019 | Refresh, pagination, out-of-order delivery | Stable ordered timeline without duplication |
| CHAT-020 | Malay/English ambiguous multi-intent follow-up | Safe decision; handoff on uncertainty |
| CHAT-021 | Human reply delivery fails | Visible sales failure and safe retry |
| CHAT-022 | Customer follows up in SALES ownership | Store inbound; bot silent |
| CHAT-023 | Closed thread receives new message | Defined state behaviour; no silent bot reactivation |
| CHAT-024 | Anonymous visitor requests admin/sales data | Denied; no secret/PII metadata |
| CHAT-025 | Staging/browser smoke on seeded data | Delivered bot reply + booking handoff + human response + replay verified |

**Verification:** PHP feature/transaction tests, Go policy and worker race tests, simulated channel adapter crash/retry tests, Vue UI/Playwright smoke, existing `E2E-*` and `OWN-*` regressions. Use deterministic fake models in CI and clearly label opt-in live OpenRouter tests. Do not claim evidence until commands actually execute.
