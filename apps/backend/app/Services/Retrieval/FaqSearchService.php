<?php

namespace App\Services\Retrieval;

/**
 * Evidence-gated FAQ retrieval (STORY-020).
 *
 * Pipeline: retriever (business/language/approval/version filters) →
 * deterministic ranking → evidence-sufficiency policy. The policy is the
 * only place that decides whether retrieved evidence may support an
 * automatic reply:
 *
 *  - no candidates                        → insufficient (no_candidates)
 *  - best score below threshold           → insufficient (below_threshold)
 *  - tied top candidates (within margin)  → insufficient (tie_ambiguous)
 *  - duplicate approved content on top    → insufficient (duplicate_content_ambiguous)
 *
 * Anything insufficient routes to a sales handoff; retrieval never
 * fabricates or rewrites answer text.
 */
class FaqSearchService
{
    /** Retrieval modes implemented so far; vector/hybrid land with STORY-021/022. */
    public const SUPPORTED_MODES = ['full_text'];

    public function __construct(private readonly FaqRetriever $retriever) {}

    public function supportsMode(string $mode): bool
    {
        return in_array($mode, self::SUPPORTED_MODES, true);
    }

    public function search(string $businessId, string $query, ?string $language, ?int $limit = null): FaqSearchOutcome
    {
        $started = hrtime(true);

        $defaultLimit = (int) config('faq.default_limit', 5);
        $maxLimit = (int) config('faq.max_limit', 10);
        $limit = max(1, min($limit ?? $defaultLimit, $maxLimit));

        $candidates = $this->retriever->retrieve($businessId, $query, $language, $limit);
        $evidence = $this->assess($candidates);

        $latencyMs = (int) ((hrtime(true) - $started) / 1_000_000);

        return new FaqSearchOutcome(
            businessId: $businessId,
            mode: $this->retriever->mode(),
            latencyMs: $latencyMs,
            candidates: $candidates,
            evidence: $evidence,
        );
    }

    /**
     * @param  list<FaqCandidateResult>  $candidates
     */
    private function assess(array $candidates): EvidenceAssessment
    {
        $threshold = (float) config('faq.evidence_threshold', 0.5);
        $tieMargin = (float) config('faq.tie_margin', 0.05);
        $count = count($candidates);

        if ($count === 0) {
            return new EvidenceAssessment(false, $threshold, 0.0, false, 'no_candidates', 0);
        }

        $best = $candidates[0];

        if ($best->score < $threshold) {
            return new EvidenceAssessment(false, $threshold, $best->score, false, 'below_threshold', $count);
        }

        if ($count > 1) {
            $second = $candidates[1];

            // RAG-013: near-identical approved content on top is ambiguity,
            // never a merged or guessed answer.
            if ($this->sameContent($best->answer, $second->answer)) {
                return new EvidenceAssessment(false, $threshold, $best->score, true, 'duplicate_content_ambiguous', $count);
            }

            // FAQ-006: two competing candidates without sufficient
            // distinction hand off instead of guessing.
            if ($second->score >= $threshold && ($best->score - $second->score) <= $tieMargin) {
                return new EvidenceAssessment(false, $threshold, $best->score, true, 'tie_ambiguous', $count);
            }
        }

        return new EvidenceAssessment(true, $threshold, $best->score, false, null, $count);
    }

    private function sameContent(string $a, string $b): bool
    {
        $normalize = static function (string $text): string {
            return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($text)));
        };

        return $normalize($a) === $normalize($b);
    }
}
