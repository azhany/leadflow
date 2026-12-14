<?php

use App\Enums\ConversationOwner;
use App\Enums\ConversationStatus;
use App\Models\Conversation;
use App\Models\FaqEntry;
use App\Models\OutboundMessage;
use App\Models\SimulatedDelivery;
use App\Services\ConversationTransitionService;
use App\Services\FaqFixtureImporter;
use App\Services\Messaging\SimulatedChannel;
use App\Services\Messaging\SimulatedDeliveryDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(FaqFixtureImporter::class)->import(repo_path('testdata/faq-fixture.json'));
    $session = $this->postJson('/api/demo/sessions')->assertCreated()->json();
    $this->postJson('/api/demo/sessions/'.$session['session_id'].'/messages', [
        'client_message_id' => (string) Str::uuid(), 'text' => 'Are you open on Saturdays?',
    ], ['Authorization' => 'Bearer '.$session['token']])->assertAccepted();
    $this->artisan('leads:process')->assertSuccessful();
});

it('acknowledges once and recovers after a lost acknowledgement (CHAT-007, CHAT-008)', function () {
    $delivery = SimulatedDelivery::sole();
    expect($delivery->status)->toBe('pending')->and($delivery->receipt_id)->toBeNull();
    $dispatcher = app(SimulatedDeliveryDispatcher::class);
    $dispatcher->dispatchBatch();
    $receipt = $delivery->refresh()->receipt_id;
    expect($receipt)->not->toBeNull()->and($delivery->status)->toBe('delivered');

    // A freshly resolved dispatcher sees the committed receipt after restart.
    app(SimulatedDeliveryDispatcher::class)->dispatch($delivery->getKey());
    expect($delivery->refresh()->receipt_id)->toBe($receipt)->and($delivery->attempts)->toBe(1);
});

it('backs off and records a terminal failure without a receipt (CHAT-009, CHAT-021)', function () {
    config(['messaging.simulated_channel_available' => false]);
    $dispatcher = app(SimulatedDeliveryDispatcher::class);
    $delivery = SimulatedDelivery::sole();
    $dispatcher->dispatchBatch();
    $dispatcher->dispatchBatch();
    expect($delivery->refresh()->attempts)->toBe(1)->and($delivery->status)->toBe('pending');

    $this->travel(3)->seconds();
    $dispatcher->dispatchBatch();
    $this->travel(5)->seconds();
    $dispatcher->dispatchBatch();
    expect($delivery->refresh()->attempts)->toBe(3)
        ->and($delivery->status)->toBe('failed')
        ->and($delivery->receipt_id)->toBeNull();
});

it('suppresses pending bot dispatch after sales takes over (CHAT-010)', function () {
    app(ConversationTransitionService::class)->transition(Conversation::sole(), ConversationStatus::SalesOwned, ConversationOwner::Sales, 'test');
    app(SimulatedDeliveryDispatcher::class)->dispatchBatch();
    $delivery = SimulatedDelivery::sole();
    expect($delivery->status)->toBe('suppressed')
        ->and($delivery->failure_code)->toBe('ownership_changed')
        ->and($delivery->receipt_id)->toBeNull();
});

it('suppresses replies backed by withdrawn FAQ evidence (CHAT-017)', function () {
    FaqEntry::query()->where('faq_key', 'hours-saturday')->firstOrFail()->update(['active' => false]);
    app(SimulatedDeliveryDispatcher::class)->dispatchBatch();
    expect(SimulatedDelivery::sole()->failure_code)->toBe('faq_evidence_changed');
});

it('rolls back the visible message and receipt if the delivery process dies before commit (CHAT-008)', function () {
    $channel = new class extends SimulatedChannel
    {
        public function deliver(SimulatedDelivery $delivery, OutboundMessage $outbound): bool
        {
            parent::deliver($delivery, $outbound);

            throw new RuntimeException('Simulated interruption before commit');
        }
    };
    $delivery = SimulatedDelivery::sole();
    expect(fn () => (new SimulatedDeliveryDispatcher($channel))->dispatch($delivery->getKey()))
        ->toThrow(RuntimeException::class, 'Simulated interruption before commit');

    expect($delivery->refresh()->receipt_id)->toBeNull()->and($delivery->status)->toBe('pending');
    $this->assertDatabaseCount('messages', 1);
    app(SimulatedDeliveryDispatcher::class)->dispatchBatch();
    $this->assertDatabaseCount('messages', 2);
    expect($delivery->refresh()->status)->toBe('delivered');
});
