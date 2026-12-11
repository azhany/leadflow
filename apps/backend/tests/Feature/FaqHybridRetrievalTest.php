<?php

use App\Models\Conversation;
use App\Models\FaqEntry;
use App\Models\InboundEvent;
use App\Services\FaqFixtureImporter;
use App\Services\Retrieval\FaqCandidateResult;
use App\Services\Retrieval\FaqRetriever;
use App\Services\Retrieval\FaqSearchService;
use App\Services\Retrieval\HybridCandidateMerger;
use App\Services\Retrieval\LexicalFaqRetriever;
use Illuminate\Support\Facades\Config;

const HYBRID_FIXTURE = '/home/azhany/www/leadflow/testdata/faq-fixture.json';

/** A deterministic fake vector retriever for service-level tests. */
class FakeVectorRetriever implements FaqRetriever
{
    /** @param list<FaqCandidateResult> $candidates */
    public function __construct(private readonly array $candidates) {}

    public function mode(): string
    {
        return 'vector';
    }

    public function retrieve(string $businessId, string $query, ?string $language, int $limit): array
    {
        return array_slice($this->candidates, 0, $limit);
    }
}

function hybridCandidate(string $key, string $answer, float $score): FaqCandidateResult
{
    $faq = FaqEntry::query()->where('faq_key', $key)->first();

    return new FaqCandidateResult(
        faqId: $faq !== null ? (string) $faq->getKey() : 'missing-faq',
        faqKey: $key,
        slug: $faq?->slug ?? $key,
        version: $faq?->version ?? 1,
        language: $faq?->language ?? 'en',
        question: $faq?->question ?? "Question {$key}?",
        answer: $answer,
        score: $score,
        matchedBy: 'vector',
    );
}

beforeEach(function () {
    Config::set('services.simulated_webhook.secret', 'test-webhook-secret-not-a-real-secret');
    app(FaqFixtureImporter::class)->import(HYBRID_FIXTURE);
});

// STORY-022 AC-03: hybrid degrades to full-text with diagnostics when no
// vector retriever is wired (the current production configuration).
it('degrades hybrid mode to full-text with diagnostics (STORY-022 AC-03)', function () {
    $service = new FaqSearchService(new LexicalFaqRetriever, null, new HybridCandidateMerger);

    $outcome = $service->search('biz-seri-bersih-demo', 'Are you open on Saturdays?', null, 5, 'hybrid');

    expect($outcome->mode)->toBe('full_text')
        ->and($outcome->diagnostics['requested_mode'])->toBe('hybrid')
        ->and($outcome->diagnostics['effective_mode'])->toBe('full_text')
        ->and($outcome->diagnostics['vector_available'])->toBeFalse()
        ->and($outcome->diagnostics['fused'])->toBeFalse()
        ->and($outcome->diagnostics['notes'])->toContain('vector_retriever_unavailable:degraded_to_full_text')
        ->and($outcome->candidates[0]->faqKey)->toBe('hours-saturday');

    // Full-text-only behaviour remains identical to a full_text request.
    $plain = $service->search('biz-seri-bersih-demo', 'Are you open on Saturdays?', null, 5, 'full_text');
    expect($outcome->candidates)->toEqual($plain->candidates);
});

// STORY-022 AC-01/AC-02: with a vector retriever wired, candidates fuse,
// dedupe and keep canonical approved text; scope filters stay enforced.
it('fuses full-text and vector candidates under hybrid mode (STORY-022 AC-01)', function () {
    // Sources must express candidates on the same normalized evidence scale
    // (contract for the STORY-021 vector retriever); 0.6 keeps the fused
    // top pair outside the tie margin.
    $vectorOnly = hybridCandidate('pricing-standard', 'VECTOR-ONLY ANSWER', 0.6);
    $service = new FaqSearchService(
        new LexicalFaqRetriever,
        new FakeVectorRetriever([$vectorOnly]),
        new HybridCandidateMerger,
    );

    $outcome = $service->search('biz-seri-bersih-demo', 'Are you open on Saturdays?', null, 5, 'hybrid');

    expect($outcome->mode)->toBe('hybrid')
        ->and($outcome->diagnostics['fused'])->toBeTrue()
        ->and($outcome->diagnostics['vector_available'])->toBeTrue();

    $keys = array_map(fn ($c) => $c->faqKey, $outcome->candidates);
    expect($keys)->toContain('hours-saturday')
        ->and($keys)->toContain('pricing-standard');

    // Full-text candidate keeps its canonical approved answer verbatim.
    $hours = collect($outcome->candidates)->firstWhere('faqKey', 'hours-saturday');
    expect($hours->answer)->toBe('We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.');
});

it('keeps the evidence threshold meaningful under fusion', function () {
    // Best evidence here is 4/6 ≈ 0.67 (fix/cars unmatched); threshold 0.9
    // must still fail closed under hybrid mode.
    Config::set('faq.evidence_threshold', 0.9);

    $service = new FaqSearchService(new LexicalFaqRetriever, null, new HybridCandidateMerger);
    $outcome = $service->search(
        'biz-seri-bersih-demo',
        'Do you clean apartments and landed homes and also fix cars?',
        null,
        5,
        'hybrid'
    );

    expect($outcome->evidence->sufficient)->toBeFalse()
        ->and($outcome->evidence->reason)->toBe('below_threshold');
});

// The endpoint rejects vector-alone until STORY-021 and serves hybrid.
it('endpoint serves degraded hybrid and rejects vector-alone', function () {
    Config::set('messaging.internal_service_token', 'internal-test-token-not-secret');

    $event = InboundEvent::query()->first() ?? makeHybridEvent();

    $headers = ['Authorization' => 'Bearer internal-test-token-not-secret', 'Accept' => 'application/json'];

    $this->withHeaders($headers)
        ->postJson('/api/internal/v1/faq/search', [
            'event_id' => $event->getKey(),
            'query' => 'Are you open on Saturdays?',
            'mode' => 'hybrid',
        ])
        ->assertOk()
        ->assertJsonPath('diagnostics.requested_mode', 'hybrid')
        ->assertJsonPath('diagnostics.effective_mode', 'full_text')
        ->assertJsonPath('diagnostics.fused', false)
        ->assertJsonPath('evidence.sufficient', true);

    $this->withHeaders($headers)
        ->postJson('/api/internal/v1/faq/search', [
            'event_id' => $event->getKey(),
            'query' => 'Are you open on Saturdays?',
            'mode' => 'vector',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error', 'mode_not_supported');
});

function makeHybridEvent(): InboundEvent
{
    $conversation = Conversation::create([
        'business_id' => 'biz-seri-bersih-demo',
        'customer_ref' => '+60-12-8888888',
        'status' => 'OPEN',
        'owner' => 'BOT',
        'version' => 1,
    ]);

    return InboundEvent::create([
        'business_id' => 'biz-seri-bersih-demo',
        'provider_event_id' => 'evt-hybrid-0001',
        'provider_message_id' => 'msg-evt-hybrid-0001',
        'conversation_id' => $conversation->getKey(),
        'channel' => 'simulated_whatsapp',
        'payload_hash' => hash('sha256', 'evt-hybrid-0001'),
        'status' => 'received',
        'trace_id' => 'trace-evt-hybrid-0001',
        'received_at' => now(),
    ]);
}
