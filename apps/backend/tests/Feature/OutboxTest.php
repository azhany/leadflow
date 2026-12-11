<?php

use App\Models\InboundEvent;
use App\Models\Message;
use App\Models\OutboxEvent;
use App\Services\Messaging\OutboxPublisher;
use Illuminate\Support\Facades\Config;
use Tests\Fakes\FakeEventPublisher;

const OUTBOX_WEBHOOK_SECRET = 'test-webhook-secret-not-a-real-secret';

function outboxWebhook(object $test, string $providerEventId): void
{
    $payload = [
        'schema_version' => 'webhook-event/v1',
        'provider_event_id' => $providerEventId,
        'provider_message_id' => 'msg-'.$providerEventId,
        'channel' => 'simulated_whatsapp',
        'received_at' => now()->toIso8601String(),
        'conversation' => ['customer_ref' => '+60-12-0000001'],
        'message' => ['text' => 'Are you open on Saturdays?', 'language' => 'en'],
    ];

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $timestamp = (string) time();
    $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, OUTBOX_WEBHOOK_SECRET);

    $test->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => $signature,
        'HTTP_X_Webhook_Timestamp' => $timestamp,
    ], $json)->assertStatus(202);
}

beforeEach(function () {
    Config::set('services.simulated_webhook.secret', OUTBOX_WEBHOOK_SECRET);
});

it('commits inbound event, message and outbox row in one transaction (MQ-001, MQ-002)', function () {
    outboxWebhook($this, 'evt-outbox-0001');

    expect(InboundEvent::query()->count())->toBe(1)
        ->and(Message::query()->count())->toBe(1);

    $outbox = OutboxEvent::query()->sole();
    expect($outbox->status)->toBe('pending')
        ->and($outbox->event_type)->toBe('lead.inbound')
        ->and($outbox->schema_version)->toBe('lead-inbound/v1')
        ->and($outbox->payload['provider_event_id'])->toBe('evt-outbox-0001')
        ->and($outbox->aggregate_id)->toBe(InboundEvent::query()->sole()->getKey());
});

it('publishes pending events and marks them published (MQ-004)', function () {
    outboxWebhook($this, 'evt-outbox-0002');

    $fake = new FakeEventPublisher;
    $publisher = new OutboxPublisher($fake);
    $stats = $publisher->publishBatch();

    expect($stats['claimed'])->toBe(1)
        ->and($stats['published'])->toBe(1)
        ->and($fake->published)->toHaveCount(1);

    $outbox = OutboxEvent::query()->sole();
    expect($outbox->status)->toBe('published')
        ->and($outbox->published_at)->not->toBeNull()
        ->and($outbox->claimed_at)->toBeNull();
});

it('keeps events pending when the broker is unavailable and retries with backoff (MQ-003, MQ-005)', function () {
    outboxWebhook($this, 'evt-outbox-0003');

    $fake = new FakeEventPublisher('fail');
    $publisher = new OutboxPublisher($fake);

    $first = $publisher->publishBatch();
    expect($first['rescheduled'])->toBe(1);

    $outbox = OutboxEvent::query()->sole();
    expect($outbox->status)->toBe('pending')
        ->and($outbox->attempts)->toBe(1)
        ->and($outbox->next_attempt_at?->isFuture())->toBeTrue()
        ->and($outbox->last_error)->not->toContain('LEAK-CANARY');
});

it('moves an event to failed after exhausting max attempts', function () {
    config()->set('messaging.outbox.max_attempts', 2);
    config()->set('messaging.outbox.backoff_base_seconds', 0);
    config()->set('messaging.outbox.backoff_cap_seconds', 0);

    outboxWebhook($this, 'evt-outbox-0004');

    $fake = new FakeEventPublisher('fail');
    $publisher = new OutboxPublisher($fake);

    $publisher->publishBatch();
    $publisher->publishBatch();

    $outbox = OutboxEvent::query()->sole();
    expect($outbox->status)->toBe('failed')
        ->and($outbox->attempts)->toBe(2);
});

it('does not republish an already published row on a later run (MQ-003)', function () {
    outboxWebhook($this, 'evt-outbox-0005');

    $fake = new FakeEventPublisher;
    $publisher = new OutboxPublisher($fake);

    $publisher->publishBatch();
    $second = $publisher->publishBatch();

    expect($second['claimed'])->toBe(0)
        ->and($fake->published)->toHaveCount(1);
});

it('respects a claimed lease held by another worker (AC-04)', function () {
    outboxWebhook($this, 'evt-outbox-0006');

    OutboxEvent::query()->update([
        'claimed_by' => 'other-host:1234',
        'claimed_at' => now(),
    ]);

    $fake = new FakeEventPublisher;
    $publisher = new OutboxPublisher($fake);
    $stats = $publisher->publishBatch();

    expect($stats['claimed'])->toBe(0)
        ->and($fake->published)->toHaveCount(0);
});

it('reclaims a row whose lease expired (AC-04)', function () {
    config()->set('messaging.outbox.lease_seconds', 30);

    outboxWebhook($this, 'evt-outbox-0007');

    OutboxEvent::query()->update([
        'claimed_by' => 'dead-host:1234',
        'claimed_at' => now()->subSeconds(3600),
    ]);

    $fake = new FakeEventPublisher;
    $publisher = new OutboxPublisher($fake);
    $stats = $publisher->publishBatch();

    expect($stats['claimed'])->toBe(1)
        ->and($stats['published'])->toBe(1);
});
