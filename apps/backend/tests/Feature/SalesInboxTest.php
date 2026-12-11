<?php

use App\Models\AuditEvent;
use App\Models\Conversation;
use App\Models\InboundEvent;
use App\Models\Message;
use App\Models\SalesHandoff;
use App\Models\User;

function salesConversation(string $suffix = '0001'): array
{
    $conversation = Conversation::create([
        'business_id' => 'biz-seri-bersih-demo',
        'customer_ref' => '+60-12-77'.substr($suffix, -4),
        'channel' => 'simulated_whatsapp',
        'status' => 'SALES_OWNED',
        'owner' => 'SALES',
        'version' => 2,
    ]);

    $event = InboundEvent::create([
        'business_id' => $conversation->business_id,
        'provider_event_id' => 'evt-sales-'.$suffix,
        'provider_message_id' => 'msg-sales-'.$suffix,
        'conversation_id' => $conversation->getKey(),
        'channel' => 'simulated_whatsapp',
        'payload_hash' => hash('sha256', 'sales-'.$suffix),
        'status' => 'processed',
        'trace_id' => 'trace-sales-'.$suffix,
        'received_at' => now()->subMinutes(3),
    ]);

    Message::create([
        'conversation_id' => $conversation->getKey(),
        'direction' => 'inbound',
        'body' => 'Can I book a deep clean on Saturday?',
        'source_event_id' => $event->provider_event_id,
        'received_at' => now()->subMinutes(3),
    ]);

    $handoff = SalesHandoff::create([
        'business_id' => $conversation->business_id,
        'conversation_id' => $conversation->getKey(),
        'triggering_event_id' => $event->getKey(),
        'reason' => 'BOOKING_REQUEST',
        'summary' => 'Customer wants a Saturday deep clean booking.',
        'suggested_next_action' => 'Sales to confirm availability.',
        'status' => 'open',
    ]);

    return [$conversation, $handoff];
}

beforeEach(function () {
    $this->sales = User::factory()->create([
        'email' => 'sales@leadflow.test',
        'password' => 'password',
        'role' => 'sales',
    ]);
});

it('signs in a seeded sales user and returns a CSRF token (AC-01)', function () {
    $this->postJson('/sales/api/login', [
        'email' => 'sales@leadflow.test',
        'password' => 'password',
    ])->assertOk()
        ->assertJsonPath('authenticated', true)
        ->assertJsonPath('user.role', 'sales')
        ->assertJsonStructure(['csrf_token']);

    expect(AuditEvent::query()->where('action', 'sales.login.succeeded')->count())->toBe(1);
});

it('denies unauthenticated inbox access without leaking content (AC-04)', function () {
    [$conversation] = salesConversation('1001');

    $this->getJson('/sales/api/handoffs')->assertStatus(401)->assertJsonPath('error', 'unauthenticated');
    $this->getJson('/sales/api/conversations/'.$conversation->getKey())->assertStatus(401);

    expect(AuditEvent::query()->where('action', 'sales.auth.unauthenticated')->count())->toBe(2);
});

it('denies a non-sales user and audits the attempt (SEC-019)', function () {
    $viewer = User::factory()->create(['role' => 'viewer']);

    $this->actingAs($viewer)->getJson('/sales/api/handoffs')->assertStatus(403)->assertJsonPath('error', 'forbidden');

    expect(AuditEvent::query()->where('action', 'sales.auth.forbidden')->count())->toBe(1);
});

it('lists handoffs with reason, status and creation time (AC-01)', function () {
    [, $handoff] = salesConversation('1002');

    $this->actingAs($this->sales)
        ->getJson('/sales/api/handoffs?status=open')
        ->assertOk()
        ->assertJsonCount(1, 'handoffs')
        ->assertJsonPath('handoffs.0.id', $handoff->getKey())
        ->assertJsonPath('handoffs.0.reason', 'BOOKING_REQUEST')
        ->assertJsonPath('handoffs.0.status', 'open')
        ->assertJsonStructure(['handoffs' => [['created_at', 'summary', 'customer_ref']]]);
});

it('returns transcript, summary, next action and ownership in the detail view (AC-02)', function () {
    [$conversation, $handoff] = salesConversation('1003');

    $this->actingAs($this->sales)
        ->getJson('/sales/api/conversations/'.$conversation->getKey())
        ->assertOk()
        ->assertJsonPath('conversation.status', 'SALES_OWNED')
        ->assertJsonPath('conversation.owner', 'SALES')
        ->assertJsonPath('conversation.version', 2)
        ->assertJsonPath('handoff.id', $handoff->getKey())
        ->assertJsonPath('handoff.summary', 'Customer wants a Saturday deep clean booking.')
        ->assertJsonPath('handoff.suggested_next_action', 'Sales to confirm availability.')
        ->assertJsonCount(1, 'transcript')
        ->assertJsonPath('transcript.0.direction', 'inbound');
});

it('claims a handoff with a version bump and audit (AC-03)', function () {
    [$conversation, $handoff] = salesConversation('1004');

    $this->actingAs($this->sales)
        ->postJson('/sales/api/handoffs/'.$handoff->getKey().'/claim', [
            'expected_conversation_version' => 2,
        ])
        ->assertOk()
        ->assertJsonPath('result', 'committed')
        ->assertJsonPath('version', 3);

    expect($conversation->refresh()->version)->toBe(3)
        ->and($handoff->refresh()->status)->toBe('claimed')
        ->and((int) $handoff->claimed_by_user_id)->toBe((int) $this->sales->getKey())
        ->and(AuditEvent::query()->where('action', 'sales.handoff_claimed')->count())->toBe(1);

    // Repeating the same claim is idempotent and does not bump again.
    $this->actingAs($this->sales)
        ->postJson('/sales/api/handoffs/'.$handoff->getKey().'/claim', [
            'expected_conversation_version' => 3,
        ])
        ->assertOk()
        ->assertJsonPath('result', 'already_claimed');

    expect($conversation->refresh()->version)->toBe(3);
});

it('rejects a stale claim with 409 and no state change (AC-03)', function () {
    [$conversation, $handoff] = salesConversation('1005');

    $this->actingAs($this->sales)
        ->postJson('/sales/api/handoffs/'.$handoff->getKey().'/claim', [
            'expected_conversation_version' => 1,
        ])
        ->assertStatus(409)
        ->assertJsonPath('result', 'stale_version')
        ->assertJsonPath('current_version', 2);

    expect($conversation->refresh()->version)->toBe(2)
        ->and($handoff->refresh()->status)->toBe('open');
});

it('prevents a second sales user from claiming an already-claimed handoff', function () {
    [$conversation, $handoff] = salesConversation('1006');
    $other = User::factory()->create(['role' => 'sales', 'email' => 'other@leadflow.test']);

    $this->actingAs($other)
        ->postJson('/sales/api/handoffs/'.$handoff->getKey().'/claim', [
            'expected_conversation_version' => 2,
        ])->assertOk();

    $this->actingAs($this->sales)
        ->postJson('/sales/api/handoffs/'.$handoff->getKey().'/claim', [
            'expected_conversation_version' => 3,
        ])
        ->assertStatus(409)
        ->assertJsonPath('result', 'claimed_by_other');
});

it('closes a claimed handoff and records the transition audit (AC-03)', function () {
    [$conversation, $handoff] = salesConversation('1007');

    $this->actingAs($this->sales)
        ->postJson('/sales/api/handoffs/'.$handoff->getKey().'/close', [
            'expected_conversation_version' => 2,
        ])
        ->assertOk()
        ->assertJsonPath('result', 'committed')
        ->assertJsonPath('version', 3);

    expect($conversation->refresh()->status->value)->toBe('CLOSED')
        ->and($handoff->refresh()->status)->toBe('closed')
        ->and($handoff->closed_at)->not->toBeNull()
        ->and(AuditEvent::query()->where('action', 'conversation.transition')->count())->toBe(1)
        ->and(AuditEvent::query()->where('action', 'sales.handoff_closed')->count())->toBe(1);

    $this->actingAs($this->sales)
        ->postJson('/sales/api/handoffs/'.$handoff->getKey().'/close', [
            'expected_conversation_version' => 3,
        ])
        ->assertOk()
        ->assertJsonPath('result', 'already_closed');
});

it('returns customer text as literal JSON without changing content (SEC-005)', function () {
    [$conversation] = salesConversation('1008');
    Message::create([
        'conversation_id' => $conversation->getKey(),
        'direction' => 'inbound',
        'body' => '<script>alert("xss")</script>',
        'received_at' => now(),
    ]);

    $response = $this->actingAs($this->sales)
        ->getJson('/sales/api/conversations/'.$conversation->getKey())
        ->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/json')
        ->and($response->json('transcript.1.body'))->toBe('<script>alert("xss")</script>');
});
