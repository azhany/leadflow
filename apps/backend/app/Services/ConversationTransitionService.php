<?php

namespace App\Services;

use App\Enums\ConversationOwner;
use App\Enums\ConversationStatus;
use App\Models\AuditEvent;
use App\Models\Conversation;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ConversationTransitionService
{
    /**
     * @return array<string, list<array{0: ConversationStatus, 1: ConversationOwner}>>
     */
    private const ALLOWED = [
        'OPEN+BOT' => [
            [ConversationStatus::SalesOwned, ConversationOwner::Sales],
        ],
        'SALES_OWNED+SALES' => [
            [ConversationStatus::Closed, ConversationOwner::Sales],
        ],
        'CLOSED+SALES' => [],
    ];

    public function transition(Conversation $conversation, ConversationStatus $toStatus, ConversationOwner $toOwner, string $actor, ?string $reason = null): Conversation
    {
        return DB::transaction(function () use ($conversation, $toStatus, $toOwner, $actor, $reason) {
            /** @var Conversation $locked */
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->getKey());

            return $this->applyToLocked($locked, $toStatus, $toOwner, $actor, $reason);
        });
    }

    /**
     * Apply a transition to an already row-locked conversation inside the caller's transaction.
     */
    public function applyToLocked(Conversation $locked, ConversationStatus $toStatus, ConversationOwner $toOwner, string $actor, ?string $reason = null): Conversation
    {
        $key = $locked->status->value.'+'.$locked->owner->value;
        $allowed = self::ALLOWED[$key] ?? [];

        foreach ($allowed as [$allowedStatus, $allowedOwner]) {
            if ($allowedStatus === $toStatus && $allowedOwner === $toOwner) {
                $before = [
                    'status' => $locked->status->value,
                    'owner' => $locked->owner->value,
                    'version' => $locked->version,
                ];

                $locked->status = $toStatus;
                $locked->owner = $toOwner;
                $locked->version = $locked->version + 1;
                $locked->save();

                AuditEvent::record(
                    $actor,
                    (string) $locked->getKey(),
                    'conversation.transition',
                    $before,
                    [
                        'status' => $locked->status->value,
                        'owner' => $locked->owner->value,
                        'version' => $locked->version,
                    ],
                    $reason ? ['reason' => $reason] : null,
                );

                return $locked->refresh();
            }
        }

        throw new RuntimeException(sprintf(
            'Illegal conversation transition: %s -> %s+%s',
            $key,
            $toStatus->value,
            $toOwner->value,
        ));
    }
}
