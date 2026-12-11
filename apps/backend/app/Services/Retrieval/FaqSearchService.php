<?php

namespace App\Services\Retrieval;

/**
 * Evidence-gated FAQ retrieval (STORY-020) with hybrid fusion (STORY-022).
 *
 * Pipeline: retriever (business/language/approval/version filters) →
 * optional hybrid merge (RRF) → deterministic ranking → evidence-
 * sufficiency policy. The policy is the only place that decides whether
 * retrieved evidence may support an automatic reply:
 *
 *  - no candidates                        → insufficient (no_candidates)
 *  - best score below threshold           → insufficient (below_threshold)
 *  - tied top candidates (within margin)  → insufficient (tie_ambiguous)
 *  - duplicate approved content on top    → insufficient (duplicate_content_ambiguous)
 *
 * Anything insufficient routes to a sales handoff; retrieval never
 * fabricates or rewrites answer text. Hybrid mode degrades to full-text
 * with diagnostics when no vector retriever is configured (STORY-022
 * AC-03); fusion never weakens the evidence threshold.
 */
class FaqSearchService
{
    /** Modes the service can serve with the retrievers currently wired. */
    public function __construct(
        private readonly FaqRetriever $retriever,
        private readonly ?FaqRetriever $vectorRetriever = null,
        private readonly HybridCandidateMerger $merger = new HybridCandidateMerger,
    ) {}

    public function supportsMode(string $mode): bool
    {
        return match ($mode) {
            'full_text' => true,
            // Hybrid degrades to full-text when no vector retriever exists.
            'hybrid' => true,
            // Vector-alone requires the STORY-021 vector retriever.
            'vector' => $this->vectorRetriever !== null,
            default => false,
        };
    }

    public function search(string $businessId, string $query, ?string $language, ?int $limit = null, string $mode = 'full_text'): FaqSearchOutcome
    {
        $started = hrtime(true);

        $defaultLimit = (int) config('faq.default_limit', 5);
        $maxLimit = (int) config('faq.max_limit', 10);
        $limit = max(1, min($limit ?? $defaultLimit, $maxLimit));

        $diagnostics = [
            'requested_mode' => $mode,
            'vector_available' => $this->vectorRetriever !== null,
            'fused' => false,
            'notes' => [],
        ];

        if ($mode === 'hybrid' && $this->vectorRetriever !== null) {
            $fullText = $this->retriever->retrieve($businessId, $query, $language, $limit);
            $vector = $this->vectorRetriever->retrieve($businessId, $query, $language, $limit);
            $rrfK = (int) config('faq.hybrid.rrf_k', 60);
            $candidates = $this->merger->merge([$fullText, $vector], $rrfK, $limit);
            $effectiveMode = 'hybrid';
            $diagnostics['fused'] = true;
        } else {
            if ($mode === 'hybrid') {
                $diagnostics['notes'][] = 'vector_retriever_unavailable:degraded_to_full_text';
            }
            $candidates = $this->retriever->retrieve($businessId, $query, $language, $limit);
            $effectiveMode = $this->retriever->mode();
        }

        $evidence = $this->assess($candidates);

        $latencyMs = (int) ((hrtime(true) - $started) / 1_000_000);
        $diagnostics['effective_mode'] = $effectiveMode;

        return new FaqSearchOutcome(
            businessId: $businessId,
            mode: $effectiveMode,
            latencyMs: $latencyMs,
            candidates: $candidates,
            evidence: $evidence,
            diagnostics: $diagnostics,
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
