<?php

namespace App\Services;

use App\Enums\ConversationStatus;
use App\Models\AuditEvent;
use App\Models\Conversation;
use App\Models\CustomerSession;
use App\Models\Message;
use App\Models\SalesHandoff;
use App\Models\SimulatedDelivery;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sales inbox application service (STORY-024). Authorisation is enforced by
 * middleware; every claim/close is transactional, version-checked and audited.
 */
class SalesInboxService
{
    public function __construct(private readonly ConversationTransitionService $transitions) {}

    /**
     * @param  array{status?: string|null, limit?: int|null}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function listHandoffs(array $filters = []): array
    {
        $query = SalesHandoff::query()
            ->with(['conversation', 'claimedBy'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (in_array($filters['status'] ?? null, ['open', 'claimed', 'closed'], true)) {
            $query->where('status', $filters['status']);
        }

        $limit = max(1, min((int) ($filters['limit'] ?? 50), 100));

        return $query->limit($limit)->get()->map(function (SalesHandoff $handoff): array {
            return [
                'id' => (string) $handoff->getKey(),
                'conversation_id' => (string) $handoff->conversation_id,
                'reason' => (string) $handoff->reason,
                'status' => (string) $handoff->status,
                'created_at' => $this->iso($handoff->created_at),
                'claimed_at' => $this->iso($handoff->claimed_at),
                'claimed_by' => $handoff->claimedBy?->name,
                'customer_ref' => (string) $handoff->conversation->customer_ref,
                'conversation_status' => $handoff->conversation->status->value,
                'ownership' => $handoff->conversation->owner->value,
                'summary' => (string) $handoff->summary,
            ];
        })->all();
    }

    public function listConversations(?string $status, ?string $before, int $limit): array
    {
        $query = Conversation::query()->where('business_id', ConversationService::DEFAULT_BUSINESS_ID)
            ->withCount(['simulatedDeliveries as failed_deliveries' => fn ($q) => $q->where('simulated_deliveries.status', 'failed')])
            ->orderByDesc('id');

        if ($status !== null) {
            $query->where('status', $status);
        }
        if ($before !== null) {
            $query->where('id', '<', $before);
        }

        $rows = $query->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $page = $rows->take($limit);

        return [
            'conversations' => $page->map(fn (Conversation $conversation) => [
                'id' => $conversation->id,
                'customer_ref' => $conversation->customer_ref,
                'channel' => $conversation->channel,
                'status' => $conversation->status->value,
                'owner' => $conversation->owner->value,
                'failed_deliveries' => (int) $conversation->getAttribute('failed_deliveries'),
            ])->all(),
            'next_cursor' => $hasMore ? $page->last()->id : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detail(string $conversationId, ?User $user = null): ?array
    {
        $conversation = Conversation::query()->find($conversationId);

        if ($conversation === null) {
            return null;
        }

        $handoff = SalesHandoff::query()
            ->with('claimedBy')
            ->where('conversation_id', $conversation->getKey())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        $history = Message::query()->where('conversation_id', $conversation->getKey());
        if ($conversation->channel === CustomerSession::CHANNEL) {
            $history->orderBy('chat_position');
        }
        $messages = $history->orderBy('received_at')->orderBy('id')
            ->get()
            ->map(function (Message $message): array {
                return [
                    'id' => (string) $message->getKey(),
                    'direction' => (string) $message->direction,
                    'body' => (string) $message->body,
                    'received_at' => $this->iso($message->received_at),
                    'source_event_id' => $message->source_event_id,
                ];
            })->all();

        return [
            'conversation' => [
                'id' => (string) $conversation->getKey(),
                'customer_ref' => (string) $conversation->customer_ref,
                'channel' => (string) $conversation->channel,
                'status' => $conversation->status->value,
                'owner' => $conversation->owner->value,
                'version' => $conversation->version,
                'updated_at' => $this->iso($conversation->updated_at),
            ],
            'handoff' => $handoff === null ? null : [
                'id' => (string) $handoff->getKey(),
                'reason' => (string) $handoff->reason,
                'status' => (string) $handoff->status,
                'summary' => (string) $handoff->summary,
                'suggested_next_action' => (string) $handoff->suggested_next_action,
                'created_at' => $this->iso($handoff->created_at),
                'claimed_by' => $handoff->claimedBy?->name,
                'claimed_at' => $this->iso($handoff->claimed_at),
                'closed_at' => $this->iso($handoff->closed_at),
            ],
            'can_reply' => $user !== null && $handoff !== null && $handoff->status === 'claimed'
                && $conversation->status === ConversationStatus::SalesOwned
                && $conversation->channel === CustomerSession::CHANNEL
                && (int) $handoff->claimed_by_user_id === (int) $user->getKey(),
            'transcript' => $messages,
            'deliveries' => SimulatedDelivery::query()
                ->whereHas('outboundMessage', fn ($query) => $query->where('conversation_id', $conversationId))
                ->with('outboundMessage')->orderByDesc('next_attempt_at')->limit(100)->get()
                ->map(fn (SimulatedDelivery $delivery) => [
                    'message_id' => $delivery->getKey(),
                    'type' => $delivery->outboundMessage?->type,
                    'status' => $delivery->status,
                    'body' => $delivery->outboundMessage?->body,
                ])->all(),
        ];
    }

    /**
     * @return array{result: string, version?: int, current_version?: int, handoff?: array<string, mixed>}
     */
    public function claim(string $handoffId, int $expectedConversationVersion, User $user): array
    {
        return DB::transaction(function () use ($handoffId, $expectedConversationVersion, $user) {
            $handoff = SalesHandoff::query()->lockForUpdate()->find($handoffId);

            if ($handoff === null) {
                return ['result' => 'not_found'];
            }

            $conversation = Conversation::query()->lockForUpdate()->findOrFail($handoff->conversation_id);

            if ($conversation->version !== $expectedConversationVersion) {
                AuditEvent::record('sales:'.$user->getKey(), (string) $conversation->getKey(), 'sales.claim_stale', [
                    'version' => $conversation->version,
                ], null, ['expected_version' => $expectedConversationVersion, 'handoff_id' => (string) $handoff->getKey()]);

                return ['result' => 'stale_version', 'current_version' => $conversation->version];
            }

            if ($handoff->status === 'closed') {
                return ['result' => 'handoff_closed', 'current_version' => $conversation->version];
            }

            if ($handoff->status === 'claimed') {
                if ((int) $handoff->claimed_by_user_id === (int) $user->getKey()) {
                    return ['result' => 'already_claimed', 'version' => $conversation->version];
                }

                return ['result' => 'claimed_by_other', 'current_version' => $conversation->version];
            }

            $handoff->forceFill([
                'status' => 'claimed',
                'claimed_by_user_id' => $user->getKey(),
                'claimed_at' => now(),
            ])->save();

            $conversation = $this->transitions->applySalesAction(
                $conversation,
                'sales:'.$user->getKey(),
                'sales.handoff_claimed',
                ['handoff_id' => (string) $handoff->getKey(), 'reason' => (string) $handoff->reason],
            );

            return ['result' => 'committed', 'version' => $conversation->version];
        });
    }

    /**
     * @return array{result: string, version?: int, current_version?: int}
     */
    public function close(string $handoffId, int $expectedConversationVersion, User $user): array
    {
        return DB::transaction(function () use ($handoffId, $expectedConversationVersion, $user) {
            $handoff = SalesHandoff::query()->lockForUpdate()->find($handoffId);

            if ($handoff === null) {
                return ['result' => 'not_found'];
            }

            $conversation = Conversation::query()->lockForUpdate()->findOrFail($handoff->conversation_id);

            if ($conversation->version !== $expectedConversationVersion) {
                AuditEvent::record('sales:'.$user->getKey(), (string) $conversation->getKey(), 'sales.close_stale', [
                    'version' => $conversation->version,
                ], null, ['expected_version' => $expectedConversationVersion, 'handoff_id' => (string) $handoff->getKey()]);

                return ['result' => 'stale_version', 'current_version' => $conversation->version];
            }

            if ($handoff->status === 'closed' || $conversation->status === ConversationStatus::Closed) {
                return ['result' => 'already_closed', 'version' => $conversation->version];
            }

            if ($conversation->status !== ConversationStatus::SalesOwned) {
                return ['result' => 'not_sales_owned', 'current_version' => $conversation->version];
            }

            if ($handoff->claimed_by_user_id === null) {
                $handoff->claimed_by_user_id = $user->getKey();
                $handoff->claimed_at = now();
            }

            $handoff->forceFill(['status' => 'closed', 'closed_at' => now()])->save();

            $conversation = $this->transitions->applyToLocked(
                $conversation,
                ConversationStatus::Closed,
                $conversation->owner,
                'sales:'.$user->getKey(),
                'sales_closed_handoff',
            );

            AuditEvent::record('sales:'.$user->getKey(), (string) $conversation->getKey(), 'sales.handoff_closed', null, [
                'handoff_id' => (string) $handoff->getKey(),
                'version' => $conversation->version,
            ], ['suggested_next_action' => (string) $handoff->suggested_next_action]);

            return ['result' => 'committed', 'version' => $conversation->version];
        });
    }

    private function iso(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::ATOM);
        }

        return $value === null ? null : (string) $value;
    }
}
