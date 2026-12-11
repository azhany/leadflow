<?php

use App\Models\AuditEvent;
use App\Models\Conversation;
use App\Models\InboundEvent;
use App\Models\OutboxEvent;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;

const SECURITY_WEBHOOK_SECRET = 'security-test-webhook-not-a-real-secret';
const SECURITY_INTERNAL_TOKEN = 'security-test-internal-not-a-real-secret';

function securityPayload(string $eventId): array
{
    return [
        'schema_version' => 'webhook-event/v1',
        'provider_event_id' => $eventId,
        'provider_message_id' => 'msg-'.$eventId,
        'channel' => 'simulated_whatsapp',
        'received_at' => now()->toIso8601String(),
        'conversation' => ['customer_ref' => '+60-12-5550001'],
        'message' => ['text' => 'Are you open on Saturdays?', 'language' => 'en'],
    ];
}

function postSignedWebhook(object $test, string $eventId, array $serverOverrides = [], ?string $body = null, ?string $timestamp = null, ?string $secret = null)
{
    $json = $body ?? (string) json_encode(securityPayload($eventId), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $timestamp ??= (string) time();
    $secret ??= SECURITY_WEBHOOK_SECRET;
    $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, $secret);

    return $test->call('POST', '/api/webhooks/simulated-messaging', [], [], [], array_merge([
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_Webhook_Signature' => $signature,
        'HTTP_X_Webhook_Timestamp' => $timestamp,
    ], $serverOverrides), $json);
}

beforeEach(function () {
    Config::set('services.simulated_webhook.secret', SECURITY_WEBHOOK_SECRET);
    Config::set('messaging.internal_service_token', SECURITY_INTERNAL_TOKEN);
    Config::set('security.internal.allowed_service_ids', ['leadflow-worker']);
});

it('rejects non-JSON content types before signature processing (ING-009)', function () {
    postSignedWebhook($this, 'evt-sec-ctype-0001', ['CONTENT_TYPE' => 'text/plain'])
        ->assertStatus(415)
        ->assertJsonPath('error', 'unsupported_content_type');

    expect(InboundEvent::query()->count())->toBe(0)
        ->and(AuditEvent::query()->where('action', 'inbound_event.rejected')->count())->toBe(1);
});

it('records redacted rejection metadata for a bad signature (ING-010, SEC-004)', function () {
    $json = (string) json_encode(securityPayload('evt-sec-badsig-0001'));
    $ts = (string) time();

    $this->call('POST', '/api/webhooks/simulated-messaging', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_Webhook_Signature' => 'sha256='.str_repeat('a', 64),
        'HTTP_X_Webhook_Timestamp' => $ts,
    ], $json)->assertStatus(401);

    $audit = AuditEvent::query()->where('action', 'inbound_event.rejected')->sole();
    expect($audit->metadata['reason'])->toBe('invalid_signature')
        ->and($audit->metadata)->not->toHaveKey('body')
        ->and($audit->metadata)->not->toHaveKey('signature');
});

it('rejects a missing replay window timestamp and keeps no event (ING-011)', function () {
    postSignedWebhook($this, 'evt-sec-stale-0001', [], null, (string) (time() - 400))
        ->assertStatus(401)
        ->assertJsonPath('error', 'stale_timestamp');

    expect(InboundEvent::query()->count())->toBe(0);
});

it('enforces the configured webhook rate limit (ING-015)', function () {
    Config::set('security.webhook.rate_limit_per_minute', 2);
    RateLimiter::clear('webhook:127.0.0.1');

    postSignedWebhook($this, 'evt-sec-rate-0001')->assertStatus(202);
    postSignedWebhook($this, 'evt-sec-rate-0002')->assertStatus(202);
    postSignedWebhook($this, 'evt-sec-rate-0003')->assertStatus(429);

    expect(InboundEvent::query()->count())->toBe(2);
});

it('requires the internal service identity as well as the bearer token (SEC-008/009)', function () {
    $event = InboundEvent::query()->create([
        'business_id' => 'biz-seri-bersih-demo',
        'provider_event_id' => 'evt-sec-internal-0001',
        'provider_message_id' => 'msg-sec-internal-0001',
        'conversation_id' => Conversation::create([
            'business_id' => 'biz-seri-bersih-demo',
            'customer_ref' => '+60-12-5550002',
            'channel' => 'simulated_whatsapp',
            'status' => 'OPEN',
            'owner' => 'BOT',
            'version' => 1,
        ])->getKey(),
        'channel' => 'simulated_whatsapp',
        'payload_hash' => hash('sha256', 'internal'),
        'status' => 'received',
        'received_at' => now(),
    ]);

    $this->getJson('/api/internal/v1/events/'.$event->getKey().'/context', [
        'Authorization' => 'Bearer '.SECURITY_INTERNAL_TOKEN,
    ])->assertStatus(401);

    $this->getJson('/api/internal/v1/events/'.$event->getKey().'/context', [
        'Authorization' => 'Bearer '.SECURITY_INTERNAL_TOKEN,
        'X-Service-Id' => 'unlisted-service',
    ])->assertStatus(401);

    $this->getJson('/api/internal/v1/events/'.$event->getKey().'/context', [
        'Authorization' => 'Bearer wrong-token',
        'X-Service-Id' => 'leadflow-worker',
    ])->assertStatus(401);

    $this->getJson('/api/internal/v1/events/'.$event->getKey().'/context', [
        'Authorization' => 'Bearer '.SECURITY_INTERNAL_TOKEN,
        'X-Service-Id' => 'leadflow-worker',
    ])->assertOk();

    $rejections = AuditEvent::query()->where('action', 'internal_auth.rejected')->get();
    expect($rejections)->toHaveCount(3)
        ->and($rejections->pluck('metadata.reason')->all())->toBe([
            'service_identity_rejected',
            'service_identity_rejected',
            'invalid_token',
        ]);
});

it('sets baseline security headers (SEC-001..019 baseline)', function () {
    $this->getJson('/health/live')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
});

it('propagates a trace id from the webhook into the outbox and response (OBS-001)', function () {
    postSignedWebhook($this, 'evt-obs-trace-0001', ['HTTP_X_TRACE_ID' => 'trace-explicit-0001'])
        ->assertStatus(202)
        ->assertHeader('X-Trace-Id', 'trace-explicit-0001');

    $event = InboundEvent::query()->where('provider_event_id', 'evt-obs-trace-0001')->sole();
    $outbox = OutboxEvent::query()->sole();

    expect($event->trace_id)->toBe('trace-explicit-0001')
        ->and($outbox->payload['trace_id'])->toBe('trace-explicit-0001')
        ->and($outbox->payload['traceparent'])->toStartWith('00-')
        ->and($outbox->payload['traceparent'])->toContain(substr(sha1('trace-explicit-0001'), 0, 32));
});

it('generates a trace id when the caller omits one (OBS-001)', function () {
    postSignedWebhook($this, 'evt-obs-trace-0002')->assertStatus(202);

    $event = InboundEvent::query()->where('provider_event_id', 'evt-obs-trace-0002')->sole();
    expect($event->trace_id)->toMatch('/^[a-f0-9]{32}$/');
});

it('exposes webhook, outbox and handoff metrics for Prometheus (OBS-004/005/006)', function () {
    postSignedWebhook($this, 'evt-obs-metrics-0001')->assertStatus(202);
    postSignedWebhook($this, 'evt-obs-metrics-0001')->assertStatus(202);

    $response = $this->get('/metrics')->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/plain')
        ->and($response->getContent())->toContain('leadflow_webhook_events_total{outcome="accepted"} 1')
        ->and($response->getContent())->toContain('leadflow_webhook_events_total{outcome="duplicate"} 1')
        ->and($response->getContent())->toContain('leadflow_duplicate_prevented_total 1')
        ->and($response->getContent())->toContain('leadflow_outbox_pending 1')
        ->and($response->getContent())->toContain('leadflow_handoffs_open 0')
        ->and($response->getContent())->toContain('leadflow_decision_latency_ms{quantile="0.5"}');
});

it('does not expose metrics when a metrics token is configured', function () {
    Config::set('metrics.token', 'metrics-test-token-not-a-real-secret');

    $this->get('/metrics')->assertStatus(401);
    $this->withHeader('Authorization', 'Bearer metrics-test-token-not-a-real-secret')
        ->get('/metrics')
        ->assertOk();
});
