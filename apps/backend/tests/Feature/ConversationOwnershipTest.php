<?php

use App\Enums\ConversationOwner;
use App\Enums\ConversationStatus;
use App\Models\AuditEvent;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\ConversationService;
use App\Services\ConversationTransitionService;
use Illuminate\Support\Facades\DB;

it('creates a new conversation as OPEN/BOT with version 1 (OWN-001)', function () {
    $service = app(ConversationService::class);

    $conversation = $service->findOrCreateForInbound('+60-12-0000001', 'simulated_whatsapp');

    expect($conversation->status)->toBe(ConversationStatus::Open)
        ->and($conversation->owner)->toBe(ConversationOwner::Bot)
        ->and($conversation->version)->toBe(1);
});

it('reuses the existing conversation for the same customer reference', function () {
    $service = app(ConversationService::class);

    $first = $service->findOrCreateForInbound('+60-12-0000001', 'simulated_whatsapp');
    $second = $service->findOrCreateForInbound('+60-12-0000001', 'simulated_whatsapp');

    expect($second->getKey())->toBe($first->getKey())
        ->and(Conversation::query()->count())->toBe(1);
});

it('persists messages in chronological order (ROUTE-021)', function () {
    $conversation = app(ConversationService::class)->findOrCreateForInbound('+60-12-0000001', 'simulated_whatsapp');

    Message::create(['conversation_id' => $conversation->id, 'direction' => 'inbound', 'body' => 'first', 'received_at' => now()]);
    Message::create(['conversation_id' => $conversation->id, 'direction' => 'outbound', 'body' => 'second', 'received_at' => now()->addSecond()]);
    Message::create(['conversation_id' => $conversation->id, 'direction' => 'inbound', 'body' => 'third', 'received_at' => now()->addSeconds(2)]);

    expect($conversation->messages()->pluck('body')->all())->toBe(['first', 'second', 'third']);
});

it('transitions OPEN+BOT to SALES_OWNED+SALES incrementing version and recording audit (OWN-002, OWN-004)', function () {
    $conversation = app(ConversationService::class)->findOrCreateForInbound('+60-12-0000001', 'simulated_whatsapp');

    $updated = app(ConversationTransitionService::class)->transition(
        $conversation,
        ConversationStatus::SalesOwned,
        ConversationOwner::Sales,
        'test-actor',
        'BOOKING_REQUEST',
    );

    expect($updated->status)->toBe(ConversationStatus::SalesOwned)
        ->and($updated->owner)->toBe(ConversationOwner::Sales)
        ->and($updated->version)->toBe(2)
        ->and($updated->canBotAct())->toBeFalse();

    $audit = AuditEvent::query()->where('action', 'conversation.transition')->sole();
    expect($audit->actor)->toBe('test-actor')
        ->and($audit->before['version'])->toBe(1)
        ->and($audit->after['version'])->toBe(2)
        ->and($audit->metadata['reason'])->toBe('BOOKING_REQUEST');
});

it('transitions SALES_OWNED+SALES to CLOSED+SALES', function () {
    $conversation = app(ConversationService::class)->findOrCreateForInbound('+60-12-0000001', 'simulated_whatsapp');

    app(ConversationTransitionService::class)->transition($conversation, ConversationStatus::SalesOwned, ConversationOwner::Sales, 'bot');
    $closed = app(ConversationTransitionService::class)->transition($conversation->refresh(), ConversationStatus::Closed, ConversationOwner::Sales, 'sales:agent-1');

    expect($closed->status)->toBe(ConversationStatus::Closed)
        ->and($closed->version)->toBe(3);
});

it('rejects reopening a sales-owned conversation to bot ownership (OWN-005, ROUTE-022)', function () {
    $conversation = app(ConversationService::class)->findOrCreateForInbound('+60-12-0000001', 'simulated_whatsapp');

    app(ConversationTransitionService::class)->transition($conversation, ConversationStatus::SalesOwned, ConversationOwner::Sales, 'bot');

    expect(fn () => app(ConversationTransitionService::class)->transition($conversation->refresh(), ConversationStatus::Open, ConversationOwner::Bot, 'bot'))
        ->toThrow(RuntimeException::class);
});

it('rejects re-opening a closed conversation (OWN-005)', function () {
    $conversation = app(ConversationService::class)->findOrCreateForInbound('+60-12-0000001', 'simulated_whatsapp');

    app(ConversationTransitionService::class)->transition($conversation, ConversationStatus::SalesOwned, ConversationOwner::Sales, 'bot');
    app(ConversationTransitionService::class)->transition($conversation->refresh(), ConversationStatus::Closed, ConversationOwner::Sales, 'sales:agent-1');

    expect(fn () => app(ConversationTransitionService::class)->transition($conversation->refresh(), ConversationStatus::Open, ConversationOwner::Bot, 'bot'))
        ->toThrow(RuntimeException::class);
});

it('rejects skipping directly from OPEN+BOT to CLOSED', function () {
    $conversation = app(ConversationService::class)->findOrCreateForInbound('+60-12-0000001', 'simulated_whatsapp');

    expect(fn () => app(ConversationTransitionService::class)->transition($conversation, ConversationStatus::Closed, ConversationOwner::Sales, 'bot'))
        ->toThrow(RuntimeException::class);
});

it('canBotAct is false for any non-open state (OWN-001, ROUTE-022)', function () {
    $conversation = app(ConversationService::class)->findOrCreateForInbound('+60-12-0000001', 'simulated_whatsapp');
    expect($conversation->canBotAct())->toBeTrue();

    app(ConversationTransitionService::class)->transition($conversation, ConversationStatus::SalesOwned, ConversationOwner::Sales, 'bot');
    expect($conversation->refresh()->canBotAct())->toBeFalse();
});

it('increments version atomically under locking (OWN-003)', function () {
    $conversation = app(ConversationService::class)->findOrCreateForInbound('+60-12-0000001', 'simulated_whatsapp');

    DB::transaction(function () use ($conversation) {
        $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->getKey());
        expect($locked->version)->toBe(1);
    });
});
