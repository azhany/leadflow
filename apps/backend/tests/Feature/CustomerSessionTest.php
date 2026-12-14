<?php

use App\Models\CustomerSession;
use App\Models\InboundEvent;
use App\Models\OutboxEvent;
use App\Services\ActionCommitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('issues a scoped expiring token and shares the inbound outbox (CHAT-001, CHAT-006)', function () {
    $session = $this->postJson('/api/demo/sessions')->assertCreated()->assertJsonStructure([
        'session_id', 'token', 'expires_at',
    ])->json();
    $saved = CustomerSession::findOrFail($session['session_id']);
    expect($saved->token_digest)->toBe(hash('sha256', $session['token']))
        ->and($saved->expires_at->isFuture())->toBeTrue();

    $path = '/api/demo/sessions/'.$session['session_id'].'/messages';
    $headers = ['Authorization' => 'Bearer '.$session['token']];
    $payload = ['client_message_id' => (string) Str::uuid(), 'text' => 'I want to book a cleaning'];
    $event = $this->postJson($path, $payload, $headers)->assertAccepted()->assertJsonPath('outcome', 'accepted')->json('event_id');
    $this->postJson($path, $payload, $headers)->assertAccepted()->assertExactJson(['outcome' => 'duplicate', 'event_id' => $event]);
    $this->postJson($path, array_replace($payload, ['text' => 'Different text']), $headers)->assertConflict();
    $this->assertDatabaseCount('inbound_events', 1);
    $this->assertDatabaseCount('messages', 1);
    expect(OutboxEvent::sole()->payload['conversation_id'])->toBe($saved->conversation_id);

    $service = app(ActionCommitService::class);
    $service->process(InboundEvent::findOrFail($event));
    $service->process(InboundEvent::findOrFail($event));
    $this->assertDatabaseCount('sales_handoffs', 1);
    $this->assertDatabaseCount('outbound_messages', 0);
});

it('denies cross-session, anonymous and expired credentials (CHAT-013, CHAT-014, CHAT-024)', function () {
    $first = $this->postJson('/api/demo/sessions')->json();
    $second = $this->postJson('/api/demo/sessions')->json();
    expect($first['token'])->not->toBe($second['token']);

    $path = '/api/demo/sessions/'.$second['session_id'].'/messages';
    $this->postJson($path, [], ['Authorization' => 'Bearer '.$first['token']])->assertUnauthorized();
    $this->postJson($path.'?token=invalid')->assertUnauthorized();
    $this->getJson('/sales/api/handoffs', ['Authorization' => 'Bearer '.$first['token']])->assertUnauthorized();
    $this->travel(25)->hours();
    $this->postJson($path, [], ['Authorization' => 'Bearer '.$second['token']])->assertUnauthorized();
    $this->assertDatabaseCount('inbound_events', 0);
});

it('rejects oversized input and limits session allocation (CHAT-014)', function () {
    $session = $this->postJson('/api/demo/sessions')->json();
    $path = '/api/demo/sessions/'.$session['session_id'].'/messages';
    $headers = ['Authorization' => 'Bearer '.$session['token']];
    $data = ['client_message_id' => (string) Str::uuid()];
    $this->postJson($path, $data + ['text' => str_repeat('a', 4001)], $headers)->assertUnprocessable();
    $this->postJson($path, $data + ['text' => str_repeat('a', 65536)], $headers)->assertStatus(413);
    $this->postJson($path.'?text=query', $data, $headers)->assertUnprocessable();
    for ($i = 0; $i < 9; $i++) {
        $this->postJson('/api/demo/sessions')->assertCreated();
    }
    $this->postJson('/api/demo/sessions')->assertTooManyRequests();
    $this->assertDatabaseCount('inbound_events', 0);
});

it('anchors worker context to the triggering chat message under queued follow-ups (CHAT-019, OWN-003)', function () {
    config([
        'messaging.internal_service_token' => 'synthetic-test-service-token',
        'security.internal.allowed_service_ids' => ['leadflow-worker'],
    ]);
    $session = $this->postJson('/api/demo/sessions')->assertCreated()->json();
    $path = '/api/demo/sessions/'.$session['session_id'].'/messages';
    $headers = ['Authorization' => 'Bearer '.$session['token']];
    $event = $this->postJson($path, [
        'client_message_id' => (string) Str::uuid(), 'text' => 'Are you open on Saturdays?',
    ], $headers)->assertAccepted()->json('event_id');
    $this->postJson($path, [
        'client_message_id' => (string) Str::uuid(), 'text' => 'Can you book me in?',
    ], $headers)->assertAccepted();

    $key = InboundEvent::findOrFail($event)->provider_event_id;
    $serviceHeaders = ['Authorization' => 'Bearer synthetic-test-service-token', 'X-Service-Id' => 'leadflow-worker'];
    $this->getJson('/api/internal/v1/events/'.$key.'/context', $serviceHeaders)
        ->assertOk()->assertJsonCount(1, 'history')->assertJsonPath('history.0.body', 'Are you open on Saturdays?');
    $this->postJson('/api/internal/v1/faq/search', [
        'event_id' => $key, 'query' => 'Are you open on Saturdays?',
    ], $serviceHeaders)->assertOk();
});
