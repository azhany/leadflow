---
name: cicd-deployment
description: Build GitHub Actions workflows, PR quality gates, immutable container images, staging deployment, smoke testing, rollback and optional blue/green release procedures. Use for pipeline and deployment work. Not for runtime feature coding or database domain behavior except migration/release compatibility.
---

# CI/CD and Deployment Skill

## Required workflow

PR: lint/format → unit tests → integration tests with Postgres/RabbitMQ and fake providers → evaluation fixture sanity → migration checks → secret/dependency/image scans → build verification.

`main`: build immutable images → publish with commit SHA/digest → deploy staging → run migrations → wait readiness → run smoke tests → publish deployment status.

Production-like blue/green is an optional extension for this assignment. Do not substitute it for the explicitly required staging deployment and smoke test.

## Workflow YAML versus shell scripts

YAML orchestrates triggers, job permissions, dependencies, environments, concurrency, artifacts and approvals. Shell scripts implement repeatable deploy/health/smoke/rollback actions. Keep scripts safe, parameterised and reusable locally.

Suggested scripts: `ci.sh`, `deploy-staging.sh`, `smoke-test.sh`, `rollback.sh`, optional `blue-green-switch.sh`.

Use `set -Eeuo pipefail`, validate arguments and environment guards, never echo secrets, avoid `eval`, and return non-zero on failures.

## Image and environment rules

- Use immutable tags/digests; never deploy `latest`.
- Keep staging and production credentials separate.
- Deploy the exact artifact that passed CI.
- Use least privilege and OIDC to the secret manager where supported.
- Pin actions to full SHA or verified lockfile.
- Use GitHub Environments for branch restrictions and approval gates where the repo plan supports them.
- Add workflow concurrency to prevent overlapping deploys to the same environment.

## Blue/green conditions

Deploy new slot inactive; validate readiness; run synthetic smoke; switch reverse-proxy upstream; monitor; retain old slot for rollback. Keep DB migrations backward-compatible (expand/contract). Ensure queue message schemas are versioned and old/new workers do not perform duplicate external side effects.

## Rollback

Restore previous image digests and proxy target. Do not blindly roll back destructive DB migrations; prefer forward-compatible schema and corrective migrations. Verify health, queue consumers, pending messages and synthetic FAQ/handoff flow.

## Evidence

Capture PR check, image digest, staging deploy run, smoke test result, deployment version and rollback rehearsal. State clearly whether blue/green was implemented or only designed.
