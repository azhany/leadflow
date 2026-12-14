<?php

namespace App\Services;

use App\Enums\ConversationOwner;
use App\Enums\ConversationStatus;
use App\Models\AuditEvent;
use App\Models\Conversation;
use App\Models\CustomerSession;
use App\Models\OutboundMessage;
use App\Models\SimulatedDelivery;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SalesReplyService
{
    public function __construct(private readonly ConversationTransitionService $transitions) {}

    public function reply(string $conversationId, User $user, int $version, string $clientId, string $text): array
    {
        return DB::transaction(function () use ($conversationId, $user, $version, $clientId, $text) {
            $conversation = Conversation::query()->lockForUpdate()->findOrFail($conversationId);
            $key = 'sales:'.$conversationId.':'.$user->getKey().':'.strtolower($clientId);
            $existing = OutboundMessage::query()->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                abort_unless($existing->body === $text, 409, 'Message ID already used.');

                return ['result' => 'duplicate', 'message_id' => $existing->getKey()];
            }

            $this->authorizeClaim($conversation, $user);
            abort_unless($conversation->version === $version, 409, 'Conversation changed.');

            $message = OutboundMessage::create([
                'business_id' => $conversation->business_id,
                'conversation_id' => $conversationId,
                'source_event_id' => $key,
                'idempotency_key' => $key,
                'type' => 'human_reply',
                'body' => $text,
                'status' => 'committed',
            ]);

            $conversation = $this->transitions->applySalesAction(
                $conversation, 'sales:'.$user->getKey(), 'sales.reply_committed', ['outbound_message_id' => $message->getKey()],
            );
            SimulatedDelivery::queue($message, $conversation);

            return ['result' => 'committed', 'message_id' => $message->getKey()];
        }, 3);
    }

    public function retry(string $conversationId, string $messageId, User $user): array
    {
        return DB::transaction(function () use ($conversationId, $messageId, $user) {
            $conversation = Conversation::query()->lockForUpdate()->findOrFail($conversationId);
            $this->authorizeClaim($conversation, $user);

            $message = OutboundMessage::query()->where('conversation_id', $conversationId)
                ->where('type', 'human_reply')->findOrFail($messageId);
            $delivery = SimulatedDelivery::query()->lockForUpdate()->findOrFail($message->getKey());

            if ($delivery->status === 'failed') {
                $delivery->forceFill([
                    'status' => 'pending',
                    'attempts' => 0,
                    'next_attempt_at' => now(),
                    'failure_code' => null,
                ])->save();

                AuditEvent::record('sales:'.$user->getKey(), $conversationId, 'sales.reply_delivery_retried', null, null, [
                    'outbound_message_id' => $messageId,
                ]);
            }

            return ['status' => $delivery->status];
        }, 3);
    }

    private function authorizeClaim(Conversation $conversation, User $user): void
    {
        abort_unless($conversation->channel === CustomerSession::CHANNEL
            && $conversation->status === ConversationStatus::SalesOwned
            && $conversation->owner === ConversationOwner::Sales, 409, 'Conversation cannot receive a sales reply.');

        $claimed = $conversation->handoffs()->where('status', 'claimed')
            ->where('claimed_by_user_id', $user->getKey())->exists();
        abort_unless($claimed, 403, 'Claim the conversation before replying.');
    }
}
