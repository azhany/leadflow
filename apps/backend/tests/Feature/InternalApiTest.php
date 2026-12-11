<?php

use App\Models\AgentDecision;
use App\Models\FaqEntry;
use App\Models\InboundEvent;
use App\Models\OutboundMessage;
use App\Models\SalesHandoff;
use App\Services\FaqFixtureImporter;
use Illuminate\Support\Facades\Config;

const INTERNAL_TEST_TOKEN = 'internal-test-token-not-secret';

function internalWebhook(object $test, string $providerEventId, string $text = 'Are you open on Saturdays?', string $customerRef = '+60-12-0000001'): InboundEvent
{
    $payload = [
        'schema_version' => 'webhook-event/v1',
        'provider_event_id' => $providerEventId,
        'provider_message_id' => 'msg-'.$providerEventId,
        'channel' => 'simulated_whatsapp',
        'received_at' => now()->toIso8601String(),
        'conversation' => ['customer_ref' => $customerRef],
        'message' => ['text' => $text, 'language' => 'en'],
    ];

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $timestamp = (string) time();
    $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, 'test-webhook-secret-not-a-real-secret');

    $test->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => $signature,
        'HTTP_X_Webhook_Timestamp' => $timestamp,
    ], $json)->assertStatus(202);

    return InboundEvent::query()->where('provider_event_id', $providerEventId)->sole();
}

function internalHeaders(): array
{
    return [
        'Authorization' => 'Bearer '.INTERNAL_TEST_TOKEN,
        'X-Service-Id' => 'leadflow-worker',
        'Accept' => 'application/json',
    ];
}

beforeEach(function () {
    Config::set('services.simulated_webhook.secret', 'test-webhook-secret-not-a-real-secret');
    Config::set('messaging.internal_service_token', INTERNAL_TEST_TOKEN);
    app(FaqFixtureImporter::class)->import(repo_path('testdata/faq-fixture.json'));
});

it('rejects unauthenticated internal calls (AC-04)', function () {
    $event = internalWebhook($this, 'evt-int-0001');

    $this->getJson('/api/internal/v1/events/'.$event->getKey().'/context')->assertStatus(401);
    $this->postJson('/api/internal/v1/faq/search', ['event_id' => $event->getKey(), 'query' => 'hours'])->assertStatus(401);
    $this->postJson('/api/internal/v1/conversations/'.$event->conversation_id.'/actions', [
        'source_event_id' => $event->provider_event_id,
        'action' => 'CREATE_HANDOFF',
    ])->assertStatus(401);
});

it('returns bounded conversation context for an authorised worker', function () {
    $event = internalWebhook($this, 'evt-int-0002');

    $this->withHeaders(internalHeaders())
        ->getJson('/api/internal/v1/events/'.$event->getKey().'/context')
        ->assertOk()
        ->assertJsonPath('conversation.version', $event->conversation->version ?? 1)
        ->assertJsonPath('conversation.status', 'OPEN')
        ->assertJsonPath('conversation.owner', 'BOT')
        ->assertJsonCount(1, 'history');
});

it('faq search returns only active approved candidates scoped to the event business (FAQ-002, FAQ-004)', function () {
    $event = internalWebhook($this, 'evt-int-0003');

    FaqEntry::query()->where('status', 'approved')->update(['active' => false]);

    $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/faq/search', ['event_id' => $event->getKey(), 'query' => 'open saturday'])
        ->assertOk()
        ->assertJsonCount(0, 'candidates')
        ->assertJsonPath('evidence.sufficient', false)
        ->assertJsonPath('evidence.reason', 'no_candidates');

    app(FaqFixtureImporter::class)->import(repo_path('testdata/faq-fixture.json'));

    $response = $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/faq/search', ['event_id' => $event->getKey(), 'query' => 'Are you open on Saturdays?'])
        ->assertOk()
        ->assertJsonPath('schema_version', 'faq-search/v1')
        ->assertJsonPath('business_id', $event->business_id)
        ->assertJsonPath('evidence.sufficient', true);

    $best = $response->json('candidates.0');
    expect($best['faq_key'])->toBe('hours-saturday')
        ->and($best['matched_by'])->toBe('full_text')
        ->and($best['version'])->toBeGreaterThanOrEqual(1)
        ->and($best['answer'])->toBe('We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.');
});

it('faq search rejects a business id that does not match the event (AC-01)', function () {
    $event = internalWebhook($this, 'evt-int-0003b');

    $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/faq/search', [
            'event_id' => $event->getKey(),
            'business_id' => 'biz-other-tenant',
            'query' => 'open saturday',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error', 'business_mismatch');
});

it('faq search fails closed on unsupported retrieval modes', function () {
    $event = internalWebhook($this, 'evt-int-0003c');

    $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/faq/search', [
            'event_id' => $event->getKey(),
            'query' => 'open saturday',
            'mode' => 'vector',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error', 'mode_not_supported');
});

it('commits a proposed FAQ reply and replays idempotently', function () {
    $event = internalWebhook($this, 'evt-int-0004');
    $conversation = $event->conversation;

    $proposal = [
        'source_event_id' => $event->provider_event_id,
        'expected_conversation_version' => $conversation->version,
        'action' => 'SEND_FAQ_REPLY',
        'faq_key' => 'hours-saturday',
        'model' => 'deterministic',
        'policy_version' => 'deterministic-policy/v1',
        'score' => 1.0,
    ];

    $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/conversations/'.$conversation->getKey().'/actions', $proposal)
        ->assertOk()
        ->assertJsonPath('result', 'committed')
        ->assertJsonPath('action', 'SEND_FAQ_REPLY');

    $reply = OutboundMessage::query()->sole();
    expect($reply->body)->toBe('We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.');

    $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/conversations/'.$conversation->getKey().'/actions', $proposal)
        ->assertOk()
        ->assertJsonPath('result', 'already_completed');

    expect(OutboundMessage::query()->count())->toBe(1);
});

it('commits a proposed handoff and transfers ownership atomically', function () {
    $event = internalWebhook($this, 'evt-int-0005', 'Can you book me for this Saturday?');
    $conversation = $event->conversation;

    $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/conversations/'.$conversation->getKey().'/actions', [
            'source_event_id' => $event->provider_event_id,
            'expected_conversation_version' => $conversation->version,
            'action' => 'CREATE_HANDOFF',
            'reason' => 'BOOKING_REQUEST',
            'summary' => 'Customer wants a Saturday cleaning appointment.',
            'suggested_next_action' => 'Sales to confirm available slots.',
            'model' => 'deterministic',
        ])
        ->assertOk()
        ->assertJsonPath('result', 'committed')
        ->assertJsonPath('action', 'CREATE_HANDOFF');

    $conversation->refresh();
    expect($conversation->status->value)->toBe('SALES_OWNED')
        ->and($conversation->owner->value)->toBe('SALES')
        ->and(SalesHandoff::query()->sole()->reason)->toBe('BOOKING_REQUEST');
});

it('rejects a stale expected conversation version with 409 and no side effects', function () {
    $event = internalWebhook($this, 'evt-int-0006');
    $conversation = $event->conversation;

    $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/conversations/'.$conversation->getKey().'/actions', [
            'source_event_id' => $event->provider_event_id,
            'expected_conversation_version' => $conversation->version + 99,
            'action' => 'SEND_FAQ_REPLY',
            'faq_key' => 'hours-saturday',
        ])
        ->assertStatus(409)
        ->assertJsonPath('result', 'stale_version')
        ->assertJsonPath('current_version', $conversation->version);

    expect(OutboundMessage::query()->count())->toBe(0);
});

it('ignores proposals for sales-owned conversations', function () {
    $event = internalWebhook($this, 'evt-int-0007', 'Can you book me for this Saturday?');
    $conversation = $event->conversation;

    $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/conversations/'.$conversation->getKey().'/actions', [
            'source_event_id' => $event->provider_event_id,
            'action' => 'CREATE_HANDOFF',
            'reason' => 'BOOKING_REQUEST',
        ])->assertOk();

    $event2 = internalWebhook($this, 'evt-int-0008', 'Are you open on Saturdays?', $conversation->customer_ref);

    $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/conversations/'.$conversation->getKey().'/actions', [
            'source_event_id' => $event2->provider_event_id,
            'action' => 'SEND_FAQ_REPLY',
            'faq_key' => 'hours-saturday',
        ])
        ->assertOk()
        ->assertJsonPath('result', 'ignored_sales_owned');

    expect(OutboundMessage::query()->count())->toBe(0);
});

it('fails closed when the proposed FAQ is no longer approved', function () {
    $event = internalWebhook($this, 'evt-int-0009');
    $conversation = $event->conversation;

    FaqEntry::query()->where('faq_key', 'hours-saturday')->update(['status' => 'revoked']);

    $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/conversations/'.$conversation->getKey().'/actions', [
            'source_event_id' => $event->provider_event_id,
            'expected_conversation_version' => $conversation->version,
            'action' => 'SEND_FAQ_REPLY',
            'faq_key' => 'hours-saturday',
        ])
        ->assertOk()
        ->assertJsonPath('result', 'committed')
        ->assertJsonPath('action', 'CREATE_HANDOFF');

    expect(OutboundMessage::query()->count())->toBe(0)
        ->and(SalesHandoff::query()->sole()->reason)->toBe('UNSUPPORTED_QUESTION');
});

it('rejects an event/conversation mismatch', function () {
    $eventA = internalWebhook($this, 'evt-int-0010', 'Are you open on Saturdays?', '+60-12-0000001');
    $eventB = internalWebhook($this, 'evt-int-0011', 'Are you open on Saturdays?', '+60-12-9999999');

    $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/conversations/'.$eventA->conversation_id.'/actions', [
            'source_event_id' => $eventB->provider_event_id,
            'action' => 'SEND_FAQ_REPLY',
            'faq_key' => 'hours-saturday',
        ])
        ->assertStatus(422);
});

it('persists decision metadata from the worker proposal (DEC-016)', function () {
    $event = internalWebhook($this, 'evt-int-0010');

    $this->withHeaders(internalHeaders())
        ->postJson('/api/internal/v1/conversations/'.$event->conversation_id.'/actions', [
            'source_event_id' => $event->provider_event_id,
            'action' => 'SEND_FAQ_REPLY',
            'faq_key' => 'hours-saturday',
            'expected_conversation_version' => $event->conversation->version ?? 1,
            'model' => 'typesafe/jev-1.14',
            'provider' => 'TypeSafe',
            'policy_version' => 'deterministic-policy/v1',
            'score' => 0.93,
            'decision' => [
                'requested_model' => 'typesafe/jev-1.14',
                'returned_model' => 'typesafe/jev-1.14-20261014',
                'provider' => 'TypeSafe',
                'request_id' => 'gen-dec-test-001',
                'schema_version' => 'decisions-schema/v1',
                'latency_ms' => 120,
                'input_tokens' => 182,
                'output_tokens' => 0,
                'cost' => 0.0000076,
                'answers' => ['intent' => ['type' => 'choice', 'choice' => 'FAQ_QUERY']],
            ],
        ])
        ->assertOk();

    $decision = AgentDecision::query()->where('inbound_event_id', $event->getKey())->sole();

    expect($decision->requested_model)->toBe('typesafe/jev-1.14')
        ->and($decision->returned_model)->toBe('typesafe/jev-1.14-20261014')
        ->and($decision->request_id)->toBe('gen-dec-test-001')
        ->and($decision->schema_version)->toBe('decisions-schema/v1')
        ->and($decision->latency_ms)->toBe(120)
        ->and($decision->usage['input_tokens'] ?? null)->toBe(182)
        ->and((float) ($decision->usage['cost'] ?? 0))->toBeGreaterThan(0)
        ->and($decision->answers['intent']['choice'] ?? null)->toBe('FAQ_QUERY');
});
