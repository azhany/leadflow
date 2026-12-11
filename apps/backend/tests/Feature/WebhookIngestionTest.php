<?php

use App\Models\Conversation;
use App\Models\InboundEvent;
use App\Models\Message;
use Illuminate\Support\Facades\Config;

const TEST_SECRET = 'test-webhook-secret-not-a-real-secret';

function signedPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'schema_version' => 'webhook-event/v1',
        'provider_event_id' => 'evt-test-0001-abcdefgh',
        'provider_message_id' => 'msg-test-0001-abcdefgh',
        'channel' => 'simulated_whatsapp',
        'received_at' => '2026-12-11T02:00:00Z',
        'trace_id' => 'trace-test-0001',
        'conversation' => [
            'customer_ref' => '+60-12-0000001',
        ],
        'message' => [
            'text' => 'Are you open on Saturdays?',
            'language' => 'en',
            'content_type' => 'text',
        ],
    ], $overrides);
}

beforeEach(function () {
    Config::set('services.simulated_webhook.secret', TEST_SECRET);
});

it('accepts a valid webhook and persists event, message and conversation (ING-001)', function () {
    $json = json_encode(signedPayload(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $timestamp = (string) time();

    $response = $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, TEST_SECRET),
        'HTTP_X_Webhook_Timestamp' => $timestamp,
    ], $json);

    $response->assertStatus(202)
        ->assertJsonPath('outcome', 'accepted');

    expect(InboundEvent::query()->count())->toBe(1)
        ->and(Message::query()->count())->toBe(1)
        ->and(Conversation::query()->count())->toBe(1)
        ->and(Message::query()->first()->body)->toBe('Are you open on Saturdays?');
});

it('acknowledges a duplicate replay without side effects (ING-002, E2E-005)', function () {
    $payload = signedPayload();
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $timestamp = (string) time();
    $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, TEST_SECRET);

    $server = [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => $signature,
        'HTTP_X_Webhook_Timestamp' => $timestamp,
    ];

    $first = $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], $server, $json);
    $second = $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], $server, $json);

    expect($first->status())->toBe(202)
        ->and($second->status())->toBe(202)
        ->and($second->json('outcome'))->toBe('duplicate')
        ->and(InboundEvent::query()->count())->toBe(1)
        ->and(Message::query()->count())->toBe(1)
        ->and(Conversation::query()->count())->toBe(1);
});

it('rejects the same event id carrying a different payload with 409 (ING-003)', function () {
    $first = signedPayload(['message' => ['text' => 'original']]);
    $conflict = signedPayload(['message' => ['text' => 'tampered']]);

    $jsonA = json_encode($first, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $jsonB = json_encode($conflict, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $ts = (string) time();
    $sigA = 'sha256='.hash_hmac('sha256', $ts.'.'.$jsonA, TEST_SECRET);
    $sigB = 'sha256='.hash_hmac('sha256', $ts.'.'.$jsonB, TEST_SECRET);

    $serverA = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_Webhook_Signature' => $sigA, 'HTTP_X_Webhook_Timestamp' => $ts];
    $serverB = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_Webhook_Signature' => $sigB, 'HTTP_X_Webhook_Timestamp' => $ts];

    $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], $serverA, $jsonA)->assertStatus(202);
    $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], $serverB, $jsonB)->assertStatus(409);

    expect(Message::query()->count())->toBe(1)
        ->and(Message::query()->first()->body)->toBe('original');
});

it('rejects requests without signature headers (ING-009)', function () {
    $json = json_encode(signedPayload());

    $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], ['CONTENT_TYPE' => 'application/json'], $json)
        ->assertStatus(401);

    expect(InboundEvent::query()->count())->toBe(0);
});

it('rejects an invalid signature (ING-010)', function () {
    $json = json_encode(signedPayload());
    $timestamp = (string) time();

    $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => 'sha256='.str_repeat('0', 64),
        'HTTP_X_Webhook_Timestamp' => $timestamp,
    ], $json)->assertStatus(401);

    expect(InboundEvent::query()->count())->toBe(0);
});

it('rejects a stale timestamp outside the replay window (ING-011)', function () {
    $json = json_encode(signedPayload());
    $stale = (string) (time() - 301);
    $signature = 'sha256='.hash_hmac('sha256', $stale.'.'.$json, TEST_SECRET);

    $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => $signature,
        'HTTP_X_Webhook_Timestamp' => $stale,
    ], $json)->assertStatus(401);

    expect(InboundEvent::query()->count())->toBe(0);
});

it('rejects structurally invalid JSON with a valid signature (ING-004)', function () {
    $json = '{not-json';
    $timestamp = (string) time();
    $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, TEST_SECRET);

    $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => $signature,
        'HTTP_X_Webhook_Timestamp' => $timestamp,
    ], $json)->assertStatus(422);
});

it('rejects schema-invalid payloads without side effects (ING-005)', function () {
    $json = json_encode(['schema_version' => 'webhook-event/v1']);
    $timestamp = (string) time();
    $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, TEST_SECRET);

    $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => $signature,
        'HTTP_X_Webhook_Timestamp' => $timestamp,
    ], $json)->assertStatus(422);

    expect(InboundEvent::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
});

it('rejects oversized bodies with 413 (ING-008)', function () {
    $json = ' '.str_repeat(' ', 65536);
    $timestamp = (string) time();

    $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, TEST_SECRET),
        'HTTP_X_Webhook_Timestamp' => $timestamp,
    ], $json)->assertStatus(413);
});

it('rejects message text longer than 4000 characters with 422 (ING-006)', function () {
    $json = json_encode(signedPayload(['message' => ['text' => str_repeat('a', 4001)]]));
    $timestamp = (string) time();
    $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, TEST_SECRET);

    $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => $signature,
        'HTTP_X_Webhook_Timestamp' => $timestamp,
    ], $json)->assertStatus(422);
});

it('preserves Malay text and emoji exactly (ING-013)', function () {
    $text = 'Salam, tuan ada servis cuci tingkap untuk rumah dua tingkat? 😊';
    $json = json_encode(signedPayload(['message' => ['text' => $text, 'language' => 'ms']]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $timestamp = (string) time();
    $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, TEST_SECRET);

    $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => $signature,
        'HTTP_X_Webhook_Timestamp' => $timestamp,
    ], $json)->assertStatus(202);

    expect(Message::query()->first()->body)->toBe($text);
});

it('rejects a new event id reusing an existing provider_message_id (ING-017)', function () {
    $first = signedPayload(['provider_event_id' => 'evt-test-0001-abcdefgh', 'provider_message_id' => 'msg-shared-0001-abcdefgh']);
    $second = signedPayload(['provider_event_id' => 'evt-test-0002-abcdefgh', 'provider_message_id' => 'msg-shared-0001-abcdefgh']);

    $ts = (string) time();

    foreach ([$first, $second] as $index => $payload) {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = 'sha256='.hash_hmac('sha256', $ts.'.'.$json, TEST_SECRET);
        $response = $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_Webhook_Signature' => $signature,
            'HTTP_X_Webhook_Timestamp' => $ts,
        ], $json);

        if ($index === 0) {
            $response->assertStatus(202);
        } else {
            $response->assertStatus(409)
                ->assertJsonPath('error', 'provider_message_id_conflict');
        }
    }

    expect(Message::query()->count())->toBe(1);
});

it('reuses the conversation across sequential events (ING-017)', function () {
    $first = signedPayload();
    $second = signedPayload(['provider_event_id' => 'evt-test-0002-abcdefgh', 'provider_message_id' => 'msg-test-0002-abcdefgh']);

    $ts = (string) time();

    foreach ([$first, $second] as $payload) {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = 'sha256='.hash_hmac('sha256', $ts.'.'.$json, TEST_SECRET);
        $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_Webhook_Signature' => $signature,
            'HTTP_X_Webhook_Timestamp' => $ts,
        ], $json)->assertStatus(202);
    }

    expect(Conversation::query()->count())->toBe(1)
        ->and(InboundEvent::query()->count())->toBe(2)
        ->and(Message::query()->count())->toBe(2);
});
