<?php

namespace App\Services\Retrieval;

use App\Models\FaqEntry;
use App\Services\Routing\DeterministicRoutingPolicy;

/**
 * Driver-independent lexical baseline (STORY-020): normalized token overlap
 * between the query and each FAQ's question + approved answer, using the
 * same bilingual normalization as the deterministic routing policy so
 * retrieval scores and policy scores stay consistent.
 *
 * Candidates with zero lexical evidence are excluded; the evidence policy
 * in FaqSearchService decides sufficiency.
 */
class LexicalFaqRetriever implements FaqRetriever
{
    public function mode(): string
    {
        return 'full_text';
    }

    public function retrieve(string $businessId, string $query, ?string $language, int $limit): array
    {
        $faqs = FaqEntry::query()->activeApproved($businessId, $language)->get();

        $tokens = self::queryTokens($query);

        $scored = [];
        foreach ($faqs as $faq) {
            $score = $tokens === [] ? 0.0 : self::overlapScore($tokens, $faq);
            if ($score <= 0.0) {
                continue;
            }

            $scored[] = new FaqCandidateResult(
                faqId: (string) $faq->getKey(),
                faqKey: $faq->faq_key,
                slug: $faq->slug,
                version: $faq->version,
                language: $faq->language,
                question: $faq->question,
                answer: $faq->approved_answer,
                score: round($score, 4),
                matchedBy: 'full_text',
            );
        }

        return self::rank($scored, $limit);
    }

    /**
     * Normalized query tokens shared with the routing policy.
     *
     * @return list<string>
     */
    public static function queryTokens(string $query): array
    {
        return DeterministicRoutingPolicy::normalise($query);
    }

    /**
     * Fraction of query tokens present in the FAQ question + approved answer.
     *
     * @param  list<string>  $tokens
     */
    public static function overlapScore(array $tokens, FaqEntry $faq): float
    {
        $corpus = array_unique(array_merge(
            DeterministicRoutingPolicy::normalise((string) $faq->question),
            DeterministicRoutingPolicy::normalise((string) $faq->approved_answer),
        ));

        $shared = count(array_intersect($tokens, $corpus));

        return $tokens === [] ? 0.0 : $shared / count($tokens);
    }

    /**
     * Deterministic ranking: score desc, then faq_key asc as stable
     * tie-breaker.
     *
     * @param  list<FaqCandidateResult>  $candidates
     * @return list<FaqCandidateResult>
     */
    public static function rank(array $candidates, int $limit): array
    {
        usort($candidates, function (FaqCandidateResult $a, FaqCandidateResult $b): int {
            $byScore = $b->score <=> $a->score;
            if ($byScore !== 0) {
                return $byScore;
            }

            return strcmp($a->faqKey, $b->faqKey);
        });

        return array_slice($candidates, 0, max(1, $limit));
    }
}
