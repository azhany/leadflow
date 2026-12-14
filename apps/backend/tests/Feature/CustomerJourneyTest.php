<?php

use App\Models\Conversation;
use App\Models\InboundEvent;
use App\Models\OutboundMessage;
use App\Models\SalesHandoff;
use App\Models\SimulatedDelivery;
use App\Models\User;
use App\Services\ActionCommitService;
use App\Services\ActionProposal;
use App\Services\FaqFixtureImporter;
use App\Services\Messaging\SimulatedDeliveryDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(FaqFixtureImporter::class)->import(repo_path('testdata/faq-fixture.json'));
    $session = $this->postJson('/api/demo/sessions')->assertCreated()->json();
    $this->chatPath = '/api/demo/sessions/'.$session['session_id'].'/messages';
    $this->chatHeaders = ['Authorization' => 'Bearer '.$session['token']];
});

it('delivers the approved answer then hands off and delivers one human reply (CHAT-002, CHAT-003, CHAT-004, CHAT-005, CHAT-016, CHAT-019, CHAT-022, CHAT-023)', function () {
    $dispatcher = app(SimulatedDeliveryDispatcher::class);
    $customerMessage = ['client_message_id' => (string) Str::uuid(), 'text' => 'Are you open on Saturdays?'];
    $this->postJson($this->chatPath, $customerMessage, $this->chatHeaders)->assertAccepted();
    $this->artisan('leads:process')->assertSuccessful();

    $first = $this->getJson($this->chatPath, $this->chatHeaders)->assertOk()
        ->assertJsonCount(1, 'messages')->assertJsonPath('messages.0.sender', 'customer')->json('cursor');
    $dispatcher->dispatchBatch();
    $this->getJson($this->chatPath.'?after='.$first, $this->chatHeaders)->assertOk()
        ->assertJsonCount(1, 'messages')->assertJsonPath('messages.0.sender', 'bot')
        ->assertJsonPath('messages.0.text', 'We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.');

    $other = $this->postJson('/api/demo/sessions')->assertCreated()->json();
    $this->getJson($this->chatPath, ['Authorization' => 'Bearer '.$other['token']])->assertUnauthorized();

    $conversation = Conversation::where('channel', 'simulated_web_chat')->whereHas('messages')->sole();
    $salesPath = '/sales/api/conversations/'.$conversation->getKey().'/messages';
    $operator = User::factory()->create(['role' => 'sales']);
    $reply = ['client_message_id' => (string) Str::uuid(), 'expected_conversation_version' => $conversation->version, 'text' => 'Which slot works for you?'];
    $this->postJson($salesPath, $reply, $this->chatHeaders)->assertUnauthorized();
    $this->actingAs($operator)->postJson($salesPath, $reply)->assertConflict();

    $this->postJson($this->chatPath, ['client_message_id' => (string) Str::uuid(), 'text' => 'Can you book me for Saturday?'], $this->chatHeaders)->assertAccepted();
    $this->artisan('leads:process')->assertSuccessful();
    $handoff = SalesHandoff::sole();
    expect($handoff->reason)->toBe('BOOKING_REQUEST');
    $reply['expected_conversation_version'] = $conversation->refresh()->version;
    $this->postJson($salesPath, $reply)->assertForbidden();
    $this->postJson('/sales/api/handoffs/'.$handoff->getKey().'/claim', [
        'expected_conversation_version' => $conversation->version,
    ])->assertOk();
    $reply['expected_conversation_version'] = $conversation->refresh()->version;

    $this->postJson($salesPath, $reply)->assertAccepted()->assertJsonPath('result', 'committed');
    $this->postJson($salesPath, $reply)->assertAccepted()->assertJsonPath('result', 'duplicate');
    $this->postJson($salesPath, array_replace($reply, ['client_message_id' => (string) Str::uuid()]))->assertConflict();

    $this->getJson($this->chatPath, $this->chatHeaders)->assertJsonCount(3, 'messages')->assertJsonPath('status', 'SALES_OWNED');
    config(['messaging.simulated_channel_available' => false]);
    $dispatcher->dispatchBatch();
    $this->travel(3)->seconds();
    $dispatcher->dispatchBatch();
    $this->travel(5)->seconds();
    $dispatcher->dispatchBatch();
    $human = OutboundMessage::where('type', 'human_reply')->sole();
    $this->getJson('/sales/api/conversations/'.$conversation->getKey())->assertJsonFragment(['status' => 'failed', 'message_id' => $human->getKey()]);
    $this->postJson($salesPath.'/'.$human->getKey().'/retry')->assertAccepted()->assertJsonPath('status', 'pending');
    config(['messaging.simulated_channel_available' => true]);
    $dispatcher->dispatchBatch();
    $dispatcher->dispatchBatch();

    $timeline = $this->getJson($this->chatPath, $this->chatHeaders)->assertJsonCount(4, 'messages')
        ->assertJsonPath('messages.3.sender', 'sales')->assertJsonPath('messages.3.text', $reply['text']);
    $this->getJson($this->chatPath.'?after='.$timeline->json('cursor'), $this->chatHeaders)->assertJsonCount(0, 'messages');
    $this->postJson($this->chatPath, $customerMessage, $this->chatHeaders)->assertAccepted()->assertJsonPath('outcome', 'duplicate');
    $this->postJson($this->chatPath, ['client_message_id' => (string) Str::uuid(), 'text' => 'Thank you'], $this->chatHeaders)->assertAccepted();
    $this->artisan('leads:process')->assertSuccessful();
    $this->assertDatabaseCount('sales_handoffs', 1);
    $this->assertDatabaseCount('outbound_messages', 2);
    expect(SimulatedDelivery::where('status', 'delivered')->count())->toBe(2);

    $this->postJson('/sales/api/handoffs/'.$handoff->getKey().'/close', [
        'expected_conversation_version' => $conversation->refresh()->version,
    ])->assertOk();
    $this->postJson($this->chatPath, ['client_message_id' => (string) Str::uuid(), 'text' => 'Following up'], $this->chatHeaders)->assertAccepted();
    $this->artisan('leads:process')->assertSuccessful();
    $this->getJson($this->chatPath, $this->chatHeaders)->assertJsonPath('status', 'CLOSED')->assertJsonCount(6, 'messages');
    $this->assertDatabaseCount('outbound_messages', 2);
});

it('keeps the customer timeline free of synthetic answers after the worker reports a failure (CHAT-011)', function () {
    $this->postJson($this->chatPath, [
        'client_message_id' => (string) Str::uuid(), 'text' => 'Are you open Saturdays?',
    ], $this->chatHeaders)->assertAccepted();
    app(ActionCommitService::class)->commitProposal(InboundEvent::sole(), new ActionProposal(
        action: ActionProposal::CREATE_HANDOFF, reason: 'AI_PROVIDER_FAILURE',
    ));
    expect(SalesHandoff::sole()->summary)->toContain('Are you open Saturdays?');
    $this->getJson($this->chatPath, $this->chatHeaders)->assertJsonPath('status', 'SALES_OWNED')->assertJsonCount(1, 'messages');
    $this->assertDatabaseCount('simulated_deliveries', 0);
});

it('pages by visibility order when replies are dispatched out of order (CHAT-019)', function () {
    $first = 'Are you open on Saturdays?';
    $second = 'What payment methods do you accept?';
    $post = fn (string $text) => $this->postJson($this->chatPath, [
        'client_message_id' => (string) Str::uuid(), 'text' => $text,
    ], $this->chatHeaders)->assertAccepted()->json('event_id');
    $process = app(ActionCommitService::class);
    $eventOne = InboundEvent::findOrFail($post($first));
    $eventTwo = InboundEvent::findOrFail($post($second));
    $process->process($eventOne);
    $process->process($eventTwo);
    $outboundOne = OutboundMessage::where('source_event_id', $eventOne->provider_event_id)->sole();
    $outboundTwo = OutboundMessage::where('source_event_id', $eventTwo->provider_event_id)->sole();
    $cursor = $this->getJson($this->chatPath, $this->chatHeaders)->assertJsonCount(2, 'messages')->json('cursor');

    $dispatcher = app(SimulatedDeliveryDispatcher::class);
    $dispatcher->dispatch($outboundTwo->getKey());
    $nextCursor = $this->getJson($this->chatPath.'?after='.$cursor, $this->chatHeaders)->assertJsonCount(1, 'messages')
        ->assertJsonPath('messages.0.text', $outboundTwo->body)->json('cursor');
    $dispatcher->dispatch($outboundOne->getKey());
    $this->getJson($this->chatPath.'?after='.$nextCursor, $this->chatHeaders)->assertJsonCount(1, 'messages')
        ->assertJsonPath('messages.0.text', $outboundOne->body);
});
