<?php

namespace App\Services\Retrieval;

/**
 * Retrieval strategy boundary (STORY-020). Implementations must only ever
 * return active, approved, current-version FAQ records scoped to the given
 * business (and language when provided). Retrieval never fabricates answer
 * text: `answer` is the canonical approved content.
 */
interface FaqRetriever
{
    /** Retrieval mode identifier, e.g. 'full_text', 'vector', 'hybrid'. */
    public function mode(): string;

    /**
     * @return list<FaqCandidateResult> candidates ranked by score (desc),
     *                                  deterministic tie-break by faq_key
     */
    public function retrieve(string $businessId, string $query, ?string $language, int $limit): array;
}
