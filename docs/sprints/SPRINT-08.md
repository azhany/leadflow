# SPRINT-08 — Usable Single-Business Micro-MVP
**Status:** IN REVIEW · **Stories:** STORY-037–041

## Sequence
FAQ draft/approval (037), business facts (038), unified inbox (039), onboarding/metrics (040), docs/release evidence (041).

## Exit
An admin publishes approved facts, sales can inspect both bot-active and handed-off threads, complete demo from business setup to final human message runs with CI/staging evidence. No real messaging providers or SaaS billing.


## Review evidence

- STORY-037 and STORY-038 add role-gated FAQ editing and approval. The live answer stays available during draft review. Publish and withdraw bump the FAQ evidence version. Existing policy still sends unsupported service-area and discount requests to sales.
- STORY-039 adds the cursor-paginated conversation list and shows terminal delivery failures alongside ownership. Sales uses the existing transcript and claim actions.
- STORY-040 adds an admin setup action for missing fixture facts and reports acknowledged deliveries, handoffs and terminal delivery failures.
- STORY-041 updates the release walkthrough and extends the browser suite. The earlier Sprint 07 commit has a passing [browser CI job](https://github.com/azhany/leadflow/actions/runs/49287908576/job/151647383749). The Composer scan now targets the checked-in lockfile.

`php artisan test` passed 132 tests with 673 assertions, including 23 focused editorial, inbox and demo tests with 156 assertions. Pint and PHPStan passed. Vue lint, type-check and build passed. Contract and data fixtures validated, and the Python evaluation suite passed 19 tests.

The expanded browser suite is registered in the existing CI job. Local execution reached the HTTP listener restriction after seeding. Sprint 08 remains in review until its browser and staging smoke are verified. Docker and staging execution evidence are pending. The locked Composer audit could not reach Packagist from the workspace. [Staging browser configuration](../DEPLOYMENT.md#staged-browser-smoke)
