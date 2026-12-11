<?php

namespace App\Services\Retrieval;

/**
 * Full result of one evidence-gated FAQ search: ranked candidates plus the
 * evidence assessment and run metadata.
 */
class FaqSearchOutcome
{
    /**
     * @param  list<FaqCandidateResult>  $candidates
     * @param  array<string, mixed>  $diagnostics  retrieval diagnostics (no customer text / PII)
     */
    public function __construct(
        public readonly string $businessId,
        public readonly string $mode,
        public readonly int $latencyMs,
        public readonly array $candidates,
        public readonly EvidenceAssessment $evidence,
        public readonly array $diagnostics = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema_version' => 'faq-search/v1',
            'business_id' => $this->businessId,
            'mode' => $this->mode,
            'latency_ms' => $this->latencyMs,
            'evidence' => $this->evidence->toArray(),
            'diagnostics' => $this->diagnostics,
            'candidates' => array_map(fn (FaqCandidateResult $c) => $c->toArray(), $this->candidates),
        ];
    }
}
