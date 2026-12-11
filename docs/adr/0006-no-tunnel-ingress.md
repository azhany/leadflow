# ADR-0006: No Cloudflare Tunnel / cloudflared in Scope

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

Cloudflare Clef is a decision model available through OpenRouter. A previous discussion mistakenly interpreted the user's typo as an intention to use `cloudflared`/Cloudflare Tunnel.

## Decision

Do not include Cloudflare Tunnel, `cloudflared`, tunnel ingress or Cloudflare Access in the baseline architecture. Expose the simulated staging webhook through the deployment's normal HTTPS reverse proxy or platform ingress. Keep internal services private.

## Consequences

- Avoids an unrequested product dependency.
- Cloudflare Clef remains an AI model choice and is unrelated to tunnel infrastructure.
