<?php

namespace App\Services\Retrieval;

/**
 * One retrieval candidate: an approved FAQ record with its normalized
 * evidence score. The answer text is the canonical approved content; it is
 * returned verbatim and never rewritten by retrieval.
 */
class FaqCandidateResult
{
    public function __construct(
        public readonly string $faqId,
        public readonly string $faqKey,
        public readonly string $slug,
        public readonly int $version,
        public readonly string $language,
        public readonly string $question,
        public readonly string $answer,
        public readonly float $score,
        public readonly string $matchedBy,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'faq_id' => $this->faqId,
            'faq_key' => $this->faqKey,
            'slug' => $this->slug,
            'version' => $this->version,
            'language' => $this->language,
            'question' => $this->question,
            'answer' => $this->answer,
            'score' => $this->score,
            'matched_by' => $this->matchedBy,
        ];
    }
}
