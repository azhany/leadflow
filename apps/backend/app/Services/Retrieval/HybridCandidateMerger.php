<?php

namespace App\Services\Retrieval;

/**
 * Hybrid candidate merge (STORY-022).
 *
 * Ranked candidate lists from multiple sources (full-text, vector, future
 * re-rankers) are fused with Reciprocal Rank Fusion (RRF, k configurable,
 * standard 60): each candidate accumulates 1/(k + rank) per source list in
 * which it appears. Fusion decides ORDERING only — the evidence score stays
 * the driver-independent normalized overlap from the retrieval layer, so
 * the calibrated evidence threshold keeps its meaning under hybrid ranking.
 *
 * Deduplication is by FAQ id (first source wins for metadata); ordering
 * ties break deterministically by faq_key. Inactive/unapproved/out-of-
 * business candidates never reach the merger: retrievers apply the business/
 * approval/version filters before fusion (AC-02).
 *
 * Score-scale contract: every source must express candidates on the same
 * normalized 0..1 evidence scale, because fusion keeps each candidate's own
 * score for the calibrated evidence policy. The STORY-021 vector retriever
 * must normalize its similarity accordingly.
 */
class HybridCandidateMerger
{
    /**
     * @param  list<list<FaqCandidateResult>>  $rankedLists  one ranked list per source
     * @return list<FaqCandidateResult> merged candidates, matched_by = 'hybrid'
     */
    public function merge(array $rankedLists, int $rrfK = 60, ?int $limit = null): array
    {
        $byId = [];
        $rrfScores = [];

        foreach ($rankedLists as $list) {
            foreach ($list as $rank => $candidate) {
                $id = $candidate->faqId;

                if (! isset($byId[$id])) {
                    $byId[$id] = $candidate;
                }

                $rrfScores[$id] = ($rrfScores[$id] ?? 0.0) + 1.0 / ($rrfK + $rank + 1);
            }
        }

        $merged = array_values($byId);

        usort($merged, function (FaqCandidateResult $a, FaqCandidateResult $b) use ($rrfScores): int {
            $byRrf = $rrfScores[$b->faqId] <=> $rrfScores[$a->faqId];
            if ($byRrf !== 0) {
                return $byRrf;
            }

            // Deterministic tie-breaker: stable across sources and runs.
            return strcmp($a->faqKey, $b->faqKey);
        });

        $fused = array_map(
            fn (FaqCandidateResult $c) => new FaqCandidateResult(
                faqId: $c->faqId,
                faqKey: $c->faqKey,
                slug: $c->slug,
                version: $c->version,
                language: $c->language,
                question: $c->question,
                answer: $c->answer,
                score: $c->score,
                matchedBy: 'hybrid',
            ),
            $merged
        );

        if ($limit !== null) {
            $fused = array_slice($fused, 0, max(1, $limit));
        }

        return $fused;
    }
}
