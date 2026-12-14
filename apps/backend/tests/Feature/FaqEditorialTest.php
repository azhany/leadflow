<?php

use App\Models\FaqEntry;
use App\Models\InboundEvent;
use App\Models\User;
use App\Services\ActionCommitService;
use App\Services\ActionProposal;
use App\Services\FaqFixtureImporter;
use App\Services\Messaging\SimulatedDeliveryDispatcher;
use Illuminate\Support\Str;

it('restricts drafts to session-authenticated administrators (CHAT-018, CHAT-024)', function () {
    $path = '/admin/api/faqs';
    $this->getJson($path)->assertUnauthorized();
    $this->actingAs(User::factory()->create(['role' => 'sales']))->getJson($path)->assertForbidden();
    $this->putJson($path.'/'.Str::uuid().'/draft', [])->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'admin']))->getJson($path)->assertOk();
});

it('creates retry-safe drafts and keeps the published answer until review (CHAT-018)', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $draftPath = '/admin/api/faqs/'.Str::uuid().'/draft';
    $payload = [
        'revision' => 0, 'category' => 'hours', 'language' => 'en',
        'question' => 'Are you open on Saturdays?', 'approved_answer' => 'We open Saturday from 9 AM to noon.',
    ];
    $draft = $this->putJson($draftPath, $payload)->assertOk()->assertJsonPath('status', 'draft')->json();
    $this->putJson($draftPath, $payload)->assertOk()->assertJsonPath('id', $draft['id']);
    $this->assertDatabaseCount('faq_entries', 1);
    expect(FaqEntry::activeApproved('biz-seri-bersih-demo')->exists())->toBeFalse();

    $path = '/admin/api/faqs/'.$draft['id'];
    $published = $this->postJson($path.'/publish', ['revision' => $draft['revision']])->assertOk()->json();
    $payload['revision'] = $published['revision'];
    $payload['approved_answer'] = 'We open on Saturday at 10 AM.';
    $new = $this->putJson($path.'/draft', $payload)->assertOk()->json();
    $this->postJson($path.'/publish', ['revision' => $published['revision']])->assertConflict();
    expect(FaqEntry::activeApproved('biz-seri-bersih-demo')->sole()->approved_answer)->toBe($published['approved_answer']);
    $this->postJson($path.'/publish', ['revision' => $new['revision']])->assertOk()
        ->assertJsonPath('approved_answer', $payload['approved_answer'])->assertJsonPath('version', $published['version'] + 1);
    $this->assertDatabaseHas('audit_events', ['action' => 'faq.published']);
});

it('sends a researched but subsequently withdrawn FAQ to sales (CHAT-017)', function () {
    app(FaqFixtureImporter::class)->import(repo_path('testdata/faq-fixture.json'));
    $faq = FaqEntry::where('faq_key', 'hours-saturday')->sole();
    $session = $this->postJson('/api/demo/sessions')->assertCreated()->json();
    $event = $this->postJson('/api/demo/sessions/'.$session['session_id'].'/messages', [
        'client_message_id' => (string) Str::uuid(), 'text' => 'Are you open on Saturdays?',
    ], ['Authorization' => 'Bearer '.$session['token']])->assertAccepted()->json('event_id');
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $this->postJson('/admin/api/faqs/'.$faq->id.'/withdraw', ['revision' => $faq->revision])->assertOk();

    app(ActionCommitService::class)->commitProposal(InboundEvent::findOrFail($event), new ActionProposal(
        action: ActionProposal::SEND_FAQ_REPLY, faqKey: $faq->faq_key, faqId: $faq->id, faqVersion: $faq->version,
    ));
    $this->assertDatabaseCount('outbound_messages', 0);
    $this->assertDatabaseHas('sales_handoffs', ['reason' => 'UNSUPPORTED_QUESTION']);
});

it('uses the republished hours verbatim and still hands unsupported coverage to sales (CHAT-012, CHAT-018)', function () {
    app(FaqFixtureImporter::class)->import(repo_path('testdata/faq-fixture.json'));
    $faq = FaqEntry::where('faq_key', 'hours-saturday')->sole();
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $draft = $this->putJson('/admin/api/faqs/'.$faq->id.'/draft', [
        'revision' => $faq->revision, 'category' => 'hours', 'language' => 'en',
        'question' => $faq->question, 'approved_answer' => 'Saturday opening hours are 10 AM to 2 PM.',
    ])->assertOk()->json();
    $this->postJson('/admin/api/faqs/'.$faq->id.'/publish', ['revision' => $draft['revision']])->assertOk();

    $session = $this->postJson('/api/demo/sessions')->assertCreated()->json();
    $path = '/api/demo/sessions/'.$session['session_id'].'/messages';
    $headers = ['Authorization' => 'Bearer '.$session['token']];
    $send = fn (string $text) => $this->postJson($path, [
        'client_message_id' => (string) Str::uuid(), 'text' => $text,
    ], $headers)->assertAccepted()->json('event_id');

    $actions = app(ActionCommitService::class);
    $actions->process(InboundEvent::findOrFail($send($faq->question)));
    app(SimulatedDeliveryDispatcher::class)->dispatchBatch();
    $this->getJson($path, $headers)->assertOk()->assertJsonPath('messages.1.text', 'Saturday opening hours are 10 AM to 2 PM.');

    $actions->process(InboundEvent::findOrFail($send('Do you cover postcode 12345?')));
    $this->assertDatabaseCount('outbound_messages', 1);
    $this->assertDatabaseHas('sales_handoffs', ['reason' => 'UNSUPPORTED_QUESTION']);
});
