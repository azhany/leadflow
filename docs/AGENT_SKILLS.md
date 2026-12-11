# Agent Skills: Local and Upstream Recommendations

## 1. Project-local skills included

The project vendors focused skills under `.agents/skills/`. These are the repository's task playbooks and should be read alongside `AGENTS.md`.

| Local skill | Use it for | Priority |
|---|---|---|
| `openrouter-decisions` | Jev/Clef decisions endpoint, typed questions, response validation, thresholds | Essential |
| `go-agent-runtime` | Go worker structure, contexts, bounded concurrency, provider clients | Essential |
| `laravel-control-plane` | Webhooks, domain models, ownership, internal APIs and transactions | Essential |
| `reliable-messaging` | RabbitMQ, outbox, delivery semantics, retries and idempotency | Essential |
| `secrets-security` | Infisical, workload identity, runtime secrets, webhook and AI security | Essential |
| `cicd-deployment` | GitHub Actions, immutable images, staging, smoke tests and rollback | Essential |
| `testing-observability` | Automated tests, failure injection, traces, logs and metrics | Essential |
| `rag-evaluation` | Embeddings, pgvector, hybrid retrieval and evaluation | Recommended; activate when implementing vector retrieval |

## 2. Upstream skills worth installing

These vendor-maintained skills help avoid stale or invented API details. Check their current content and version before relying on them.

### OpenRouter — Decisions API

The official OpenRouter skills repository includes `openrouter-decisions` and `openrouter-models`.

```bash
gh skill install OpenRouterTeam/skills openrouter-decisions
gh skill install OpenRouterTeam/skills openrouter-models
```

- `openrouter-decisions`: typed decisions, Jev/System One, question design, model discovery and decision thresholds.
- `openrouter-models`: live model IDs, pricing, context, modality and provider availability.

Repository: https://github.com/OpenRouterTeam/skills  
Documentation: https://openrouter.ai/skills/

### Infisical — secrets and workload identity

Infisical's AI skills repository includes `infisical-setup` for CLI/SDK, Docker, CI/CD and machine identity setup. Their Docs MCP is the preferred option when the coding agent supports MCP because it can fetch current documentation.

```bash
npx skills add Infisical/ai-skills
```

MCP endpoint: `https://infisical.com/docs/mcp`  
Repository: https://github.com/Infisical/ai-skills

Use `infisical-setup` when configuring the CLI/SDK or machine identity; use `infisical-agent` only if choosing the Infisical Agent to render secrets into files. Do not blindly copy examples from stale skills: verify them against current vendor documentation.

## 3. Additional skills to consider

The local skills cover the essential project-specific practices. Depending on the coding agent and its installed catalogue, add or enable authoritative skills for:

- Laravel current-version conventions, migrations, queues and feature testing.
- Go standard-library HTTP services, concurrency, profiling and race testing.
- PostgreSQL migrations, transaction isolation, indexing and pgvector.
- RabbitMQ topology, publisher confirms, consumer acknowledgements and dead-letter handling.
- GitHub Actions security, OIDC, environment protection and supply-chain security.
- Docker Compose hardening and container image build practices.
- OpenTelemetry instrumentation and semantic conventions.

Prefer official/vendor-maintained documentation or skills for changing APIs. Avoid installing a large generic “agent framework” skill unless the project actually adopts that framework.

## 4. Skill usage rules

1. Load a skill only when the task matches its frontmatter description.
2. Read the skill plus current official docs for version-sensitive commands and APIs.
3. If a skill conflicts with this repository's `AGENTS.md` or an accepted ADR, pause and surface the conflict rather than silently overriding the architecture.
4. Update skills when APIs change; record the verification date for vendor-specific examples.
5. Do not give coding agents production secrets or broad access to secret-management accounts.
