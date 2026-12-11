---
name: secrets-security
description: Implement secret management, Infisical machine identities, GitHub OIDC, Docker Compose file secrets, API key hygiene, webhook authentication, least privilege, PII redaction and AI-specific security controls. Use for credentials, deployment identity or application security. Not for ordinary application features that do not touch security boundaries.
---

# Secrets and Security Skill

## Source of truth

Use current Infisical documentation before writing commands or configuration. Relevant references:

- https://infisical.com/docs/documentation/platform/identities/overview
- https://infisical.com/docs/documentation/platform/identities/oidc-auth/github
- https://infisical.com/docs/documentation/platform/agent/overview
- https://docs.docker.com/compose/how-tos/use-secrets/
- https://docs.github.com/en/actions/reference/security/secure-use

The project recommends Infisical machine identities with environment-scoped, least-privilege access. Prefer GitHub OIDC for CI authentication where configured. Use separate identities for CI and runtime. Do not invent stale CLI syntax; verify the selected Infisical Agent/CLI method against current docs.

## Secret inventory

Provider key, Laravel app key, DB app password, RabbitMQ publisher/consumer credentials, internal service credential, webhook signing secret and deployment identity. Separate development/staging/production values.

## Rules

- Commit placeholders only (`.env.example`).
- Ignore `.env`, local secret files and rendered runtime config.
- Never use Dockerfile `ARG`/`ENV` for secret values.
- Never expose provider keys to Vue/Vite/browser.
- Do not put secrets in agent prompts, generated docs, shell args or logs.
- Mount only required secrets into each service as read-only files.
- Remember Compose file-backed secrets are host bind mounts, not encrypted storage.
- Restrict host file permissions and secret-manager access.
- Rotate/revoke credentials after suspected exposure.
- Use HTTPS and verify webhook signatures/timestamps/replay IDs.
- Minimise PII in provider requests and logs. The case study uses synthetic data.

## Agentic coding security

Coding agents must never be given production credentials or asked to echo secret files. Use mock credentials and `.env.example`. Do not automatically grant an agent access to the secret manager or deployment identity. Keep tool permissions and allowed network destinations narrow.

## CI security

- Use minimal GitHub Actions permissions.
- Pin third-party actions to full commit SHAs or verified dependency lockfile.
- Restrict OIDC subject/claims to repository, ref and environment.
- Do not expose secrets to fork PR workflows.
- Run Gitleaks, dependency and image scans.
- Keep deployment credentials unavailable to tests that execute untrusted PR code.

## AI safety

- Customer messages and retrieved FAQ strings are untrusted data.
- Models have no direct authority to send a message, update ownership, change price or book a service.
- Validate typed model responses and apply deterministic policy.
- Log opaque IDs and metrics; do not log secrets, raw auth headers or hidden reasoning.
- Unsupported claims always route to a person.

## Incident response

Revoke → rotate → redeploy/reload → verify with synthetic smoke test → inspect usage/audit records → scan for exposure → document corrective action.
