<?php

use App\Enums\ConversationOwner;
use App\Enums\ConversationStatus;
use App\Models\AgentDecision;
use App\Models\Conversation;
use App\Models\FaqEntry;
use App\Models\InboundEvent;
use App\Models\Message;
use App\Models\OutboundMessage;
use App\Models\SalesHandoff;
use App\Services\ActionCommitService;
use App\Services\FaqFixtureImporter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;

const SLICE_WEBHOOK_SECRET = 'test-webhook-secret-not-a-real-secret';

function sendSliceEvent(object $test, string $text, string $providerEventId, string $customerRef = '+60-12-0000001'): void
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
    $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, SLICE_WEBHOOK_SECRET);

    $test->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => $signature,
        'HTTP_X_Webhook_Timestamp' => $timestamp,
    ], $json)->assertStatus(202);
}

beforeEach(function () {
    Config::set('services.simulated_webhook.secret', SLICE_WEBHOOK_SECRET);
    app(FaqFixtureImporter::class)->import('/home/azhany/www/leadflow/testdata/faq-fixture.json');
});

it('answers a routine FAQ question with the canonical approved answer (E2E-001)', function () {
    sendSliceEvent($this, 'Are you open on Saturdays?', 'evt-slice-0001');
    Artisan::call('leads:process');

    $reply = OutboundMessage::query()->sole();

    expect($reply->body)->toBe('We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.')
        ->and($reply->faq_entry_id)->toBe(FaqEntry::query()->where('faq_key', 'hours-saturday')->sole()->getKey())
        ->and(InboundEvent::query()->sole()->status)->toBe('processed');

    $decision = AgentDecision::query()->sole();
    expect($decision->outcome)->toBe('AUTO_REPLY')
        ->and($decision->faq_key)->toBe('hours-saturday')
        ->and($decision->policy_version)->toBe('deterministic-policy/v1');
});

it('hands off a booking request with history, reason and next action (E2E-002, E2E-003)', function () {
    sendSliceEvent($this, 'Are you open on Saturdays?', 'evt-slice-0100');
    Artisan::call('leads:process');

    sendSliceEvent($this, 'Great, can you book me for this Saturday?', 'evt-slice-0101');
    Artisan::call('leads:process');

    $handoff = SalesHandoff::query()->sole();
    $conversation = Conversation::query()->sole();

    expect($handoff->reason)->toBe('BOOKING_REQUEST')
        ->and($handoff->summary)->toContain('can you book me for this Saturday?')
        ->and($handoff->suggested_next_action)->not->toBe('')
        ->and($conversation->status)->toBe(ConversationStatus::SalesOwned)
        ->and($conversation->owner)->toBe(ConversationOwner::Sales)
        ->and($conversation->version)->toBeGreaterThanOrEqual(3);

    $history = Message::query()->where('conversation_id', $conversation->getKey())->orderBy('received_at')->pluck('body')->all();
    expect($history)->toContain('Are you open on Saturdays?', 'Great, can you book me for this Saturday?');
});

it('hands off custom quote, human request, complaint and unsupported questions (E2E-004)', function (string $text, string $reason) {
    sendSliceEvent($this, $text, 'evt-slice-'.substr(md5($text), 0, 8));
    Artisan::call('leads:process');

    $handoff = SalesHandoff::query()->sole();
    expect($handoff->reason)->toBe($reason);
})->with([
    ['Can I get a discount for a group of 20?', 'CUSTOM_QUOTE'],
    ['Can a real person call me, please?', 'HUMAN_REQUEST'],
    ['I am unhappy with the previous cleaning service and want to complain.', 'COMPLAINT'],
    ['Do you cover postcode 63000?', 'UNSUPPORTED_QUESTION'],
]);

it('does not duplicate reply or handoff on replay (E2E-005)', function () {
    sendSliceEvent($this, 'Are you open on Saturdays?', 'evt-slice-0200');
    Artisan::call('leads:process');
    Artisan::call('leads:process');

    $event = InboundEvent::query()->sole();
    $service = app(ActionCommitService::class);
    $result = $service->process($event);

    expect($result->status)->toBe('already_completed')
        ->and(OutboundMessage::query()->count())->toBe(1)
        ->and(SalesHandoff::query()->count())->toBe(0);

    sendSliceEvent($this, 'Great, can you book me for this Saturday?', 'evt-slice-0201');
    Artisan::call('leads:process');
    Artisan::call('leads:process');

    $bookingEvent = InboundEvent::query()->where('provider_event_id', 'evt-slice-0201')->sole();
    $result = $service->process($bookingEvent);

    expect($result->status)->toBe('already_completed')
        ->and(SalesHandoff::query()->count())->toBe(1);
});

it('stores but never auto-replies to a sales-owned conversation (E2E-008)', function () {
    sendSliceEvent($this, 'Can you book me for this Saturday?', 'evt-slice-0300');
    Artisan::call('leads:process');

    sendSliceEvent($this, 'Are you open on Saturdays?', 'evt-slice-0301');
    Artisan::call('leads:process');

    $event = InboundEvent::query()->where('provider_event_id', 'evt-slice-0301')->sole();

    expect($event->status)->toBe('processed')
        ->and(OutboundMessage::query()->count())->toBe(0)
        ->and(Message::query()->where('direction', 'inbound')->count())->toBe(2);
});

it('mixed booking+FAQ message hands off without auto-reply first (ROUTE-010)', function () {
    sendSliceEvent($this, 'What time do you open, and can you reserve a 10 AM slot for me?', 'evt-slice-0400');
    Artisan::call('leads:process');

    expect(OutboundMessage::query()->count())->toBe(0)
        ->and(SalesHandoff::query()->sole()->reason)->toBe('BOOKING_REQUEST');
});
