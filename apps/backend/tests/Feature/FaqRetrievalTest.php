<?php

use App\Models\Conversation;
use App\Models\FaqEntry;
use App\Models\InboundEvent;
use App\Models\OutboundMessage;
use App\Models\SalesHandoff;
use App\Services\ActionCommitService;
use App\Services\ActionProposal;
use App\Services\FaqFixtureImporter;
use App\Services\Retrieval\FaqSearchOutcome;
use App\Services\Retrieval\FaqSearchService;
use Illuminate\Support\Facades\Config;

const RETRIEVAL_FIXTURE = '/home/azhany/www/leadflow/testdata/faq-fixture.json';

function retrievalSearch(string $query, ?string $language = null, ?int $limit = null): FaqSearchOutcome
{
    return app(FaqSearchService::class)->search('biz-seri-bersih-demo', $query, $language, $limit);
}

beforeEach(function () {
    Config::set('services.simulated_webhook.secret', 'test-webhook-secret-not-a-real-secret');
    app(FaqFixtureImporter::class)->import(RETRIEVAL_FIXTURE);
});

// AC-01 / FAQ-001: exact match returns the candidate with canonical text.
it('returns the exact approved FAQ with canonical answer text (FAQ-001, AC-03)', function () {
    $outcome = retrievalSearch('Are you open on Saturdays?');

    expect($outcome->evidence->sufficient)->toBeTrue()
        ->and($outcome->candidates)->not->toBeEmpty();

    $best = $outcome->candidates[0];
    expect($best->faqKey)->toBe('hours-saturday')
        ->and($best->answer)->toBe('We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.')
        ->and($best->version)->toBe(1)
        ->and($best->matchedBy)->toBe('full_text');
});

// FAQ-002: inactive FAQ never surfaces.
it('excludes inactive FAQs from retrieval (FAQ-002)', function () {
    $outcome = retrievalSearch('Are you open on Sundays?');

    foreach ($outcome->candidates as $candidate) {
        expect($candidate->faqKey)->not->toBe('inactive-old-hours');
    }
});

// FAQ-003 + FAQ-011: the deliberately out-of-coverage draft postcode FAQ is
// never a candidate.
it('excludes unapproved drafts even when they textually match (FAQ-003, FAQ-011, ROUTE-003)', function () {
    $outcome = retrievalSearch('Do you cover postcode 63000?');

    expect($outcome->candidates)->toBe([])
        ->and($outcome->evidence->sufficient)->toBeFalse()
        ->and($outcome->evidence->reason)->toBe('no_candidates');
});

// FAQ-004: no cross-business leakage.
it('never returns another business FAQ (FAQ-004)', function () {
    FaqEntry::create([
        'business_id' => 'biz-other-tenant',
        'faq_key' => 'hours-saturday',
        'slug' => 'other-hours',
        'language' => 'en',
        'question' => 'Are you open on Saturdays?',
        'approved_answer' => 'Other tenant hours answer.',
        'status' => 'approved',
        'active' => true,
        'version' => 1,
        'approved_at' => now(),
    ]);

    $outcome = retrievalSearch('Are you open on Saturdays?');

    foreach ($outcome->candidates as $candidate) {
        expect($candidate->answer)->not->toBe('Other tenant hours answer.');
    }
});

// FAQ-005: requested language unavailable -> insufficient evidence, never a
// silent unapproved translation.
it('fails closed when the requested language has no approved FAQ (FAQ-005)', function () {
    $outcome = retrievalSearch('Which payment methods do you accept?', 'ms');

    expect($outcome->candidates)->toBe([])
        ->and($outcome->evidence->sufficient)->toBeFalse();
});

// FAQ-006: tied or conflicting top candidates hand off.
it('hands off when two candidates tie without sufficient distinction (FAQ-006)', function () {
    FaqEntry::create([
        'business_id' => 'biz-seri-bersih-demo',
        'faq_key' => 'hours-saturday-duplicate',
        'slug' => 'opening-hours-duplicate',
        'language' => 'en',
        'question' => 'Are you open on Saturdays?',
        'approved_answer' => 'We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.',
        'status' => 'approved',
        'active' => true,
        'version' => 1,
        'approved_at' => now(),
    ]);

    $outcome = retrievalSearch('Are you open on Saturdays?');

    expect($outcome->evidence->sufficient)->toBeFalse()
        ->and($outcome->evidence->ambiguous)->toBeTrue()
        ->and($outcome->evidence->reason)->toBe('duplicate_content_ambiguous');
});

it('hands off when distinct answers score within the tie margin (FAQ-006)', function () {
    // Two different answers that both match the query strongly enough to tie.
    FaqEntry::create([
        'business_id' => 'biz-seri-bersih-demo',
        'faq_key' => 'hours-sunday',
        'slug' => 'opening-hours-sunday',
        'language' => 'en',
        'question' => 'Are you open on Saturdays?',
        'approved_answer' => 'We are open on Saturdays and Sundays for cleaning enquiries.',
        'status' => 'approved',
        'active' => true,
        'version' => 1,
        'approved_at' => now(),
    ]);

    $outcome = retrievalSearch('Are you open on Saturdays?', null, 10);

    $top = array_slice($outcome->candidates, 0, 2);
    expect($top)->toHaveCount(2);

    if (abs($top[0]->score - $top[1]->score) <= 0.05 && $top[1]->score >= $outcome->evidence->threshold) {
        expect($outcome->evidence->sufficient)->toBeFalse()
            ->and($outcome->evidence->ambiguous)->toBeTrue();
    } else {
        // Scores were distinguishable; a sufficient single answer is allowed.
        expect($outcome->evidence->sufficient)->toBeTrue();
    }
});

// FAQ-007: empty corpus -> no invented answers.
it('reports no candidates for an empty corpus (FAQ-007)', function () {
    FaqEntry::query()->delete();

    $outcome = retrievalSearch('Are you open on Saturdays?');

    expect($outcome->candidates)->toBe([])
        ->and($outcome->evidence->sufficient)->toBeFalse()
        ->and($outcome->evidence->reason)->toBe('no_candidates');
});

// AC-01 current-version semantics: an edited FAQ surfaces its new version and
// new approved text (embedding staleness is covered by STORY-021/FAQ-008).
it('surfaces the current version after a content edit (AC-01, FAQ-008 baseline)', function () {
    $faq = FaqEntry::query()->where('faq_key', 'hours-saturday')->sole();
    $faq->update(['approved_answer' => 'Updated hours: 9 AM to 6 PM.', 'version' => $faq->version + 1]);

    $outcome = retrievalSearch('Are you open on Saturdays?');

    $best = collect($outcome->candidates)->firstWhere('faqKey', 'hours-saturday');
    expect($best)->not->toBeNull()
        ->and($best->version)->toBe(2)
        ->and($best->answer)->toBe('Updated hours: 9 AM to 6 PM.');
});

// Threshold configurability: below-threshold evidence fails closed.
it('fails closed below the configured evidence threshold', function () {
    // Two of six query tokens ("fix", "cars") have no approved evidence;
    // best score is 4/6 ≈ 0.67. Raising the threshold above it proves the
    // gate is configuration, not luck.
    Config::set('faq.evidence_threshold', 0.9);

    $outcome = retrievalSearch('Do you clean apartments and landed homes and also fix cars?');

    expect($outcome->evidence->sufficient)->toBeFalse()
        ->and($outcome->evidence->reason)->toBe('below_threshold');
});

// ROUTE-012: mixed-language query still retrieves without a language filter.
it('retrieves without a language filter for mixed queries (ROUTE-012)', function () {
    $outcome = retrievalSearch('Open Saturday tak?');

    expect($outcome->evidence->sufficient)->toBeTrue()
        ->and(collect($outcome->candidates)->pluck('faqKey'))->toContain('hours-saturday-ms');
});

// FAQ-012: the same supported question retrieves deterministically.
it('retrieves deterministically for a repeated question (FAQ-012)', function () {
    $first = retrievalSearch('Do you accept bank transfer or QR?');
    $second = retrievalSearch('Do you accept bank transfer or QR?');

    $toArray = fn ($outcome) => array_map(fn ($c) => $c->toArray(), $outcome->candidates);

    expect($toArray($first))->toEqual($toArray($second))
        ->and($first->candidates[0]->faqKey)->toBe('payment-methods');
});

// AC-04 / FAQ-009: FAQ edited or deactivated between retrieval and commit is
// rejected or revalidated — never replied from stale evidence.
it('rejects a reply whose FAQ version changed since retrieval (FAQ-009, AC-04)', function () {
    $event = makeRetrievalEvent('evt-retr-0001');
    $faq = FaqEntry::query()->where('faq_key', 'hours-saturday')->sole();

    $service = app(ActionCommitService::class);

    // Stale version evidence: the worker retrieved v1, the FAQ is now v2.
    $faq->update(['approved_answer' => 'Edited mid-flight.', 'version' => $faq->version + 1]);

    $proposal = new ActionProposal(
        action: ActionProposal::SEND_FAQ_REPLY,
        faqKey: 'hours-saturday',
        faqId: (string) $faq->getKey(),
        faqVersion: 1,
        expectedConversationVersion: $event->conversation->version,
    );

    $result = $service->commitProposal($event, $proposal);

    expect($result->status)->toBe('committed')
        ->and(OutboundMessage::query()->count())->toBe(0)
        ->and(SalesHandoff::query()->sole()->reason)->toBe('UNSUPPORTED_QUESTION');
});

it('rejects a reply whose FAQ was deactivated since retrieval (FAQ-009)', function () {
    $event = makeRetrievalEvent('evt-retr-0002');
    $faq = FaqEntry::query()->where('faq_key', 'hours-saturday')->sole();

    $proposal = new ActionProposal(
        action: ActionProposal::SEND_FAQ_REPLY,
        faqKey: 'hours-saturday',
        faqId: (string) $faq->getKey(),
        faqVersion: $faq->version,
        expectedConversationVersion: $event->conversation->version,
    );

    $faq->update(['active' => false]);

    $result = app(ActionCommitService::class)->commitProposal($event, $proposal);

    expect($result->status)->toBe('committed')
        ->and(OutboundMessage::query()->count())->toBe(0)
        ->and(SalesHandoff::query()->sole()->reason)->toBe('UNSUPPORTED_QUESTION');
});

it('commits the canonical answer when evidence is current (AC-03)', function () {
    $event = makeRetrievalEvent('evt-retr-0003');
    $faq = FaqEntry::query()->where('faq_key', 'hours-saturday')->sole();

    $proposal = new ActionProposal(
        action: ActionProposal::SEND_FAQ_REPLY,
        faqKey: 'hours-saturday',
        faqId: (string) $faq->getKey(),
        faqVersion: $faq->version,
        expectedConversationVersion: $event->conversation->version,
    );

    $result = app(ActionCommitService::class)->commitProposal($event, $proposal);

    $reply = OutboundMessage::query()->sole();
    expect($result->status)->toBe('committed')
        ->and($reply->body)->toBe($faq->approved_answer)
        ->and($reply->metadata['faq_version'])->toBe($faq->version);
});

function makeRetrievalEvent(string $providerEventId): InboundEvent
{
    $conversation = Conversation::create([
        'business_id' => 'biz-seri-bersih-demo',
        'customer_ref' => '+60-12-9999999',
        'status' => 'OPEN',
        'owner' => 'BOT',
        'version' => 1,
    ]);

    $event = InboundEvent::create([
        'business_id' => 'biz-seri-bersih-demo',
        'provider_event_id' => $providerEventId,
        'provider_message_id' => 'msg-'.$providerEventId,
        'conversation_id' => $conversation->getKey(),
        'channel' => 'simulated_whatsapp',
        'payload_hash' => hash('sha256', $providerEventId),
        'status' => 'received',
        'trace_id' => 'trace-'.$providerEventId,
        'received_at' => now(),
    ]);

    $conversation->messages()->create([
        'direction' => 'inbound',
        'body' => 'Are you open on Saturdays?',
        'source_event_id' => $providerEventId,
        'channel' => 'simulated_whatsapp',
        'received_at' => now(),
    ]);

    return $event;
}
