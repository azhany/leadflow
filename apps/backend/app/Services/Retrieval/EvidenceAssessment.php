<?php

namespace App\Services\Retrieval;

/**
 * Outcome of the evidence-sufficiency policy for one retrieval query.
 *
 * `sufficient` is the only state that may authorize an automatic reply;
 * below-threshold, tied/ambiguous and empty results all fail closed to a
 * sales handoff (STORY-020 AC-02).
 */
class EvidenceAssessment
{
    public function __construct(
        public readonly bool $sufficient,
        public readonly float $threshold,
        public readonly float $bestScore,
        public readonly bool $ambiguous,
        public readonly ?string $reason,
        public readonly int $candidatesConsidered,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'sufficient' => $this->sufficient,
            'threshold' => $this->threshold,
            'best_score' => $this->bestScore,
            'ambiguous' => $this->ambiguous,
            'reason' => $this->reason,
            'candidates_considered' => $this->candidatesConsidered,
        ];
    }
}
