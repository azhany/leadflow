# ADR-0005: Infisical + Per-Service Runtime Secret Files + Staging-First CI/CD

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

The application has several provider, database, broker, webhook and deployment credentials. The assessment requires a deployed test environment and safe handling of secrets.

## Decision

Use Infisical as the recommended central secret manager with environment separation and machine identities. Prefer GitHub OIDC for CI authentication to Infisical where configured. Render only required runtime values into protected files and grant them to individual Docker Compose services as file-backed secrets. Deploy immutable images to staging after PR/main checks, run smoke tests, and preserve a rollback path. Blue/green is an optional extension.

## Consequences

- Requires operating/configuring a secret manager and workload identity.
- Compose secret files are not an encrypted vault; host filesystem and secret provisioning still require protection.
- No provider credentials are embedded in application images or browser bundles.
- Blue/green requires backward-compatible database migrations and queue payload compatibility.

## Alternatives considered

- GitHub Environment secrets only: acceptable for a minimal demo, but less centralized runtime secret lifecycle.
- HashiCorp Vault: capable alternative, but adds operational overhead for this bounded case.
