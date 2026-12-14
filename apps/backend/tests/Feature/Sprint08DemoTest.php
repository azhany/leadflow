<?php

use App\Models\Conversation;
use App\Models\FaqEntry;
use App\Models\InboundEvent;
use App\Models\SimulatedDelivery;
use App\Models\User;
use App\Services\ActionCommitService;
use App\Services\FaqFixtureImporter;
use App\Services\Messaging\SimulatedDeliveryDispatcher;
use Illuminate\Support\Str;

function sprint08Chat(object $test, string $text): array
{
    $session = $test->postJson('/api/demo/sessions')->assertCreated()->json();
    $request = $test->postJson('/api/demo/sessions/'.$session['session_id'].'/messages', [
        'client_message_id' => (string) Str::uuid(), 'text' => $text,
    ], ['Authorization' => 'Bearer '.$session['token']])->assertAccepted();
    $event = InboundEvent::findOrFail($request->json('event_id'));
    app(ActionCommitService::class)->process($event);

    return [$event->conversation_id, $session['token']];
}

it('pages bot and sales threads, showing failed receipts and intact history (CHAT-019, CHAT-021, CHAT-024)', function () {
    app(FaqFixtureImporter::class)->import(repo_path('testdata/faq-fixture.json'));
    [$botId, $token] = sprint08Chat($this, 'Are you open on Saturdays?');
    [$salesId] = sprint08Chat($this, 'Can you book me for Saturday?');
    Conversation::create([
        'business_id' => 'other-demo', 'customer_ref' => 'isolated-demo',
        'channel' => 'simulated_web_chat', 'status' => 'OPEN', 'owner' => 'BOT', 'version' => 1,
    ]);
    SimulatedDelivery::sole()->forceFill(['status' => 'failed'])->save();

    $path = '/sales/api/conversations';
    $this->getJson($path, ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    $this->actingAs(User::factory()->create(['role' => 'viewer']))->getJson($path)->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'sales']));
    $this->getJson($path.'?before=bad')->assertUnprocessable();
    $this->getJson($path.'?status=OPEN')->assertOk()->assertJsonCount(1, 'conversations')
        ->assertJsonPath('conversations.0.id', $botId)->assertJsonPath('conversations.0.failed_deliveries', 1);
    $first = $this->getJson($path.'?limit=1')->assertOk()->assertJsonPath('conversations.0.id', $salesId)
        ->assertJsonPath('conversations.0.owner', 'SALES')->json('next_cursor');
    $this->getJson($path.'?limit=1&before='.$first)->assertOk()->assertJsonPath('conversations.0.id', $botId)
        ->assertJsonPath('next_cursor', null);
    $this->getJson($path.'/'.$botId)->assertOk()->assertJsonPath('transcript.0.body', 'Are you open on Saturdays?')
        ->assertJsonPath('deliveries.0.status', 'failed');
});

it('seeds missing sample facts and counts actual receipts, handoffs and failures (CHAT-002, CHAT-012, CHAT-025)', function () {
    $business = '/admin/api/demo-business';
    $this->actingAs(User::factory()->create(['role' => 'sales']))->postJson($business.'/sample-facts')->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $this->postJson($business.'/sample-facts')->assertOk()->assertJsonPath('created', 7);
    $fixture = FaqEntry::where('faq_key', 'hours-saturday')->sole();
    $this->postJson('/admin/api/faqs/'.$fixture->id.'/withdraw', ['revision' => $fixture->revision])->assertOk();
    $this->postJson($business.'/sample-facts')->assertOk()->assertJsonPath('created', 0);
    expect($fixture->refresh()->status)->toBe('revoked');

    sprint08Chat($this, 'Which payment methods do you accept?');
    sprint08Chat($this, 'Do you cover postcode 12345?');
    $this->getJson($business)->assertOk()->assertJsonPath('outcomes.delivered_replies', 0)
        ->assertJsonPath('outcomes.handoffs', 1)->assertJsonPath('approved_facts', 4)
        ->assertJsonMissing(['id' => $fixture->id]);
    app(SimulatedDeliveryDispatcher::class)->dispatchBatch();
    sprint08Chat($this, 'Which payment methods do you accept?');
    SimulatedDelivery::where('status', 'pending')->sole()->forceFill(['status' => 'failed'])->save();
    $this->getJson($business)->assertOk()->assertJsonPath('outcomes.delivered_replies', 1)
        ->assertJsonPath('outcomes.handoffs', 1)->assertJsonPath('outcomes.failed_deliveries', 1);
});
