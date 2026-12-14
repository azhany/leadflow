<?php

namespace App\Services\Messaging;

use App\Models\AuditEvent;
use App\Models\Conversation;
use App\Models\CustomerSession;
use App\Models\InboundEvent;
use App\Models\Message;
use App\Models\OutboxEvent;
use App\Services\ConversationService;
use App\Support\TraceContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InboundIngestionService
{
    public function __construct(
        private readonly ConversationService $conversations,
    ) {}

    /** @return array{outcome?: string, event_id?: string, error?: string} */
    public function ingest(array $data, string $payloadHash, string $traceId, ?CustomerSession $session = null): array
    {
        $receivedAt = Carbon::parse($data['received_at']);

        try {
            return DB::transaction(function () use ($data, $payloadHash, $receivedAt, $traceId, $session) {
                $existing = InboundEvent::query()
                    ->where('provider_event_id', $data['provider_event_id'])
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if ($this->matches($existing, $payloadHash, $session)) {
                        // Counter for OBS-005; no new business effect.
                        AuditEvent::record('webhook', (string) $existing->conversation_id, 'inbound_event.duplicate', null, null, [
                            'provider_event_id' => $data['provider_event_id'],
                            'trace_id' => $traceId,
                        ]);

                        return [
                            'outcome' => 'duplicate',
                            'event_id' => (string) $existing->getKey(),
                        ];
                    }

                    AuditEvent::record(
                        'webhook',
                        (string) $existing->conversation_id,
                        'inbound_event.conflicting_reuse',
                        null,
                        null,
                        ['provider_event_id' => $data['provider_event_id']],
                    );

                    return ['error' => 'provider_event_id_conflict'];
                }

                $conversation = $session === null ? $this->conversations->findOrCreateForInbound(
                    $data['conversation']['customer_ref'],
                    $data['channel'],
                ) : Conversation::query()->lockForUpdate()->findOrFail($session->conversation_id);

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
                    'chat_position' => $session === null ? null : Message::nextChatPosition((string) $conversation->getKey()),
                    'body' => $data['message']['text'],
                    'channel' => $data['channel'],
                    'source_event_id' => $data['provider_event_id'],
                    'received_at' => $receivedAt,
                    'metadata' => array_filter([
                        'client_message_id' => $data['message']['client_message_id'] ?? null,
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

                return [
                    'outcome' => 'accepted',
                    'event_id' => (string) $event->getKey(),
                ];
            });
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                $existing = InboundEvent::query()->where('provider_event_id', $data['provider_event_id'])->first();

                if ($existing !== null && $this->matches($existing, $payloadHash, $session)) {
                    return [
                        'outcome' => 'duplicate',
                        'event_id' => (string) $existing->getKey(),
                    ];
                }

                if ($existing !== null) {
                    return ['error' => 'provider_event_id_conflict'];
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

                    return ['error' => 'provider_message_id_conflict'];
                }

                return ['error' => 'unique_constraint_conflict'];
            }

            throw $e;
        }
    }

    private function matches(InboundEvent $event, string $hash, ?CustomerSession $session): bool
    {
        return ($session === null || $event->conversation_id === $session->conversation_id)
            && hash_equals($event->payload_hash, $hash);
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;

        return in_array($sqlState, ['23000', '23505'], true);
    }
}
