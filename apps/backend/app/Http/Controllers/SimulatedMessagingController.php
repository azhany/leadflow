<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSimulatedWebhookRequest;
use App\Models\AuditEvent;
use App\Models\InboundEvent;
use App\Models\Message;
use App\Models\OutboxEvent;
use App\Services\ConversationService;
use App\Support\TraceContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SimulatedMessagingController extends Controller
{
    public function __construct(
        private readonly ConversationService $conversations,
    ) {}

    public function __invoke(StoreSimulatedWebhookRequest $request): JsonResponse
    {
        $data = $request->validated();
        $payloadHash = hash('sha256', $request->getContent());
        $receivedAt = Carbon::parse($data['received_at']);
        // Correlation survives webhook -> outbox -> broker -> worker (OBS-001).
        $traceId = $data['trace_id'] ?? (string) $request->attributes->get('trace_id', TraceContext::newTraceId());

        try {
            return DB::transaction(function () use ($data, $payloadHash, $receivedAt, $traceId) {
                $existing = InboundEvent::query()
                    ->where('provider_event_id', $data['provider_event_id'])
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if (hash_equals($existing->payload_hash, $payloadHash)) {
                        // Counter for OBS-005; no new business effect.
                        AuditEvent::record('webhook', (string) $existing->conversation_id, 'inbound_event.duplicate', null, null, [
                            'provider_event_id' => $data['provider_event_id'],
                            'trace_id' => $traceId,
                        ]);

                        return response()->json([
                            'outcome' => 'duplicate',
                            'event_id' => (string) $existing->getKey(),
                        ], 202);
                    }

                    AuditEvent::record(
                        'webhook',
                        (string) $existing->conversation_id,
                        'inbound_event.conflicting_reuse',
                        null,
                        null,
                        ['provider_event_id' => $data['provider_event_id']],
                    );

                    return response()->json(['error' => 'provider_event_id_conflict'], 409);
                }

                $conversation = $this->conversations->findOrCreateForInbound(
                    $data['conversation']['customer_ref'],
                    $data['channel'],
                );

                $event = InboundEvent::create([
                    'business_id' => $conversation->business_id,
                    'provider_event_id' => $data['provider_event_id'],
                    'provider_message_id' => $data['provider_message_id'],
                    'conversation_id' => $conversation->getKey(),
                    'channel' => $data['channel'],
                    'payload_hash' => $payloadHash,
                    'status' => 'received',
                    'trace_id' => $traceId,
                    'received_at' => $receivedAt,
                ]);

                Message::create([
                    'conversation_id' => $conversation->getKey(),
                    'direction' => 'inbound',
                    'body' => $data['message']['text'],
                    'channel' => $data['channel'],
                    'source_event_id' => $data['provider_event_id'],
                    'received_at' => $receivedAt,
                    'metadata' => array_filter([
                        'language' => $data['message']['language'] ?? null,
                        'trace_id' => $traceId,
                    ]),
                ]);

                OutboxEvent::create([
                    'aggregate_type' => 'inbound_event',
                    'aggregate_id' => $event->getKey(),
                    'event_type' => 'lead.inbound',
                    'schema_version' => 'lead-inbound/v1',
                    'payload' => [
                        'event_id' => $event->getKey(),
                        'provider_event_id' => $event->provider_event_id,
                        'provider_message_id' => $event->provider_message_id,
                        'conversation_id' => $conversation->getKey(),
                        'business_id' => $conversation->business_id,
                        'channel' => $event->channel,
                        'trace_id' => $event->trace_id,
                        'traceparent' => TraceContext::traceparent((string) $event->trace_id),
                        'received_at' => $receivedAt->toIso8601String(),
                    ],
                    'status' => 'pending',
                ]);

                return response()->json([
                    'outcome' => 'accepted',
                    'event_id' => (string) $event->getKey(),
                ], 202);
            });
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                $existing = InboundEvent::query()->where('provider_event_id', $data['provider_event_id'])->first();

                if ($existing !== null && hash_equals($existing->payload_hash, $payloadHash)) {
                    return response()->json([
                        'outcome' => 'duplicate',
                        'event_id' => (string) $existing->getKey(),
                    ], 202);
                }

                if ($existing !== null) {
                    return response()->json(['error' => 'provider_event_id_conflict'], 409);
                }

                $messageConflict = InboundEvent::query()->where('provider_message_id', $data['provider_message_id'])->first();

                if ($messageConflict !== null) {
                    AuditEvent::record(
                        'webhook',
                        (string) $messageConflict->conversation_id,
                        'inbound_event.provider_message_id_reuse',
                        null,
                        null,
                        ['provider_message_id' => $data['provider_message_id']],
                    );

                    return response()->json(['error' => 'provider_message_id_conflict'], 409);
                }

                return response()->json(['error' => 'unique_constraint_conflict'], 409);
            }

            throw $e;
        }
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;

        return in_array($sqlState, ['23000', '23505'], true);
    }
}
