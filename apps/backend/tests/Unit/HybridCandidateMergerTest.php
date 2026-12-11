<?php

use App\Services\Retrieval\FaqCandidateResult;
use App\Services\Retrieval\HybridCandidateMerger;

function candidate(string $id, string $key, float $score, string $answer = 'Approved answer text.'): FaqCandidateResult
{
    return new FaqCandidateResult(
        faqId: $id,
        faqKey: $key,
        slug: $key,
        version: 1,
        language: 'en',
        question: "Question {$key}?",
        answer: $answer,
        score: $score,
        matchedBy: 'full_text',
    );
}

it('fuses ranked lists with reciprocal-rank fusion (STORY-022 AC-01)', function () {
    $merger = new HybridCandidateMerger;

    // Full-text ranks: B, C. Vector ranks: A, B. RRF (k=60) favours the
    // candidate present in both lists (B), then single-list candidates by
    // their best rank.
    $fullText = [candidate('id-b', 'faq-b', 0.8), candidate('id-c', 'faq-c', 0.7)];
    $vector = [candidate('id-a', 'faq-a', 0.9), candidate('id-b', 'faq-b', 0.75)];

    $merged = $merger->merge([$fullText, $vector], 60);

    expect(array_map(fn (FaqCandidateResult $c) => $c->faqKey, $merged))
        ->toBe(['faq-b', 'faq-a', 'faq-c']);

    // Fusion decides ordering only: the evidence score is preserved.
    expect($merged[0]->score)->toBe(0.8)
        ->and($merged[0]->matchedBy)->toBe('hybrid');
});

it('deduplicates candidates by FAQ id before evidence evaluation (STORY-022 AC-02)', function () {
    $merger = new HybridCandidateMerger;

    $fullText = [candidate('id-a', 'faq-a', 0.9), candidate('id-b', 'faq-b', 0.8)];
    $vector = [candidate('id-a', 'faq-a', 0.6), candidate('id-c', 'faq-c', 0.5)];

    $merged = $merger->merge([$fullText, $vector], 60);

    $ids = array_map(fn (FaqCandidateResult $c) => $c->faqId, $merged);
    expect($ids)->toHaveCount(3)
        ->and(array_unique($ids))->toHaveCount(3);
});

it('breaks ordering ties deterministically by FAQ key', function () {
    $merger = new HybridCandidateMerger;

    // Mirrored ranks give both candidates identical RRF totals: a pure tie
    // resolved by the deterministic FAQ-key tie-breaker.
    $listOne = [candidate('id-x', 'zzz-faq', 0.5), candidate('id-y', 'aaa-faq', 0.5)];
    $listTwo = [candidate('id-y', 'aaa-faq', 0.5), candidate('id-x', 'zzz-faq', 0.5)];

    $merged = $merger->merge([$listOne, $listTwo], 60);

    expect(array_map(fn (FaqCandidateResult $c) => $c->faqKey, $merged))
        ->toBe(['aaa-faq', 'zzz-faq']);

    // Re-running the merge with reordered source lists yields the same
    // order (stability across runs and sources).
    $again = $merger->merge([$listTwo, $listOne], 60);
    expect(array_map(fn (FaqCandidateResult $c) => $c->faqKey, $again))
        ->toBe(['aaa-faq', 'zzz-faq']);
});

it('applies the limit after fusion', function () {
    $merger = new HybridCandidateMerger;

    $fullText = [candidate('id-a', 'faq-a', 0.9), candidate('id-b', 'faq-b', 0.8), candidate('id-c', 'faq-c', 0.7)];
    $vector = [candidate('id-d', 'faq-d', 0.95)];

    $merged = $merger->merge([$fullText, $vector], 60, 2);

    expect($merged)->toHaveCount(2);
});
