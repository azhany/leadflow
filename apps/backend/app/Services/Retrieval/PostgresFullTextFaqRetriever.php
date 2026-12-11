<?php

namespace App\Services\Retrieval;

use App\Models\FaqEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL full-text retriever (STORY-020). A generated tsvector column
 * (question + approved answer + category, GIN-indexed) gates candidates via
 * `websearch_to_tsquery`, which safely parses untrusted query text.
 *
 * The evidence score itself stays the driver-independent normalized overlap
 * from LexicalFaqRetriever, so the calibrated threshold means the same thing
 * on every driver. If full-text search yields no candidates (e.g. stemming
 * or bilingual token mismatches) the lexical baseline is used as a
 * fail-safe; the evidence threshold still gates the answer either way.
 */
class PostgresFullTextFaqRetriever implements FaqRetriever
{
    public function __construct(private readonly LexicalFaqRetriever $lexical) {}

    public function mode(): string
    {
        return 'full_text';
    }

    public function retrieve(string $businessId, string $query, ?string $language, int $limit): array
    {
        if (! $this->available()) {
            return $this->lexical->retrieve($businessId, $query, $language, $limit);
        }

        $ftsConfig = (string) config('faq.fts_config', 'english');

        $matched = FaqEntry::query()
            ->activeApproved($businessId, $language)
            ->whereRaw('search_vector @@ websearch_to_tsquery(?, ?)', [$ftsConfig, $query])
            ->get();

        if ($matched->isEmpty()) {
            // Fail-safe: FTS quirks must not silently zero out recall. The
            // lexical scan is cheap at FAQ-corpus sizes and the evidence
            // threshold remains the only gate to an auto-reply.
            return $this->lexical->retrieve($businessId, $query, $language, $limit);
        }

        $tokens = LexicalFaqRetriever::queryTokens($query);

        $scored = [];
        foreach ($matched as $faq) {
            $score = $tokens === [] ? 0.0 : LexicalFaqRetriever::overlapScore($tokens, $faq);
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

        if ($scored === []) {
            return $this->lexical->retrieve($businessId, $query, $language, $limit);
        }

        return LexicalFaqRetriever::rank($scored, $limit);
    }

    private function available(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql'
            && Schema::hasColumn('faq_entries', 'search_vector');
    }
}
