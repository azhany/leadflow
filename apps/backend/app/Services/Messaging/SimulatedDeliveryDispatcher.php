<?php

namespace App\Services\Messaging;

use App\Enums\ConversationOwner;
use App\Enums\ConversationStatus;
use App\Models\Conversation;
use App\Models\FaqEntry;
use App\Models\OutboundMessage;
use App\Models\SimulatedDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SimulatedDeliveryDispatcher
{
    public function __construct(private readonly SimulatedChannel $channel) {}

    public function dispatchBatch(): void
    {
        $ids = SimulatedDelivery::query()->where('status', 'pending')
            ->where('next_attempt_at', '<=', now())->orderBy('next_attempt_at')
            ->orderBy('outbound_message_id')->limit(20)->pluck('outbound_message_id');

        foreach ($ids as $id) {
            $this->dispatch($id);
        }
    }

    public function dispatch(string $id): void
    {
        $result = DB::transaction(function () use ($id) {
            $outbound = OutboundMessage::query()->find($id);
            if ($outbound === null) {
                return null;
            }

            // The action commit, handoff and channel acknowledgement share this lock.
            $conversation = Conversation::query()->lockForUpdate()->find($outbound->conversation_id);
            $delivery = SimulatedDelivery::query()->lockForUpdate()->find($id);
            if ($conversation === null || $delivery === null || $delivery->status !== 'pending' || $delivery->next_attempt_at->isFuture()) {
                return null;
            }

            $delivery->attempts++;
            $failure = $this->rejection($outbound, $conversation, $delivery);
            if ($failure !== null) {
                $delivery->forceFill(['status' => 'suppressed', 'failure_code' => $failure])->save();

                return 'suppressed';
            }

            if ($this->channel->deliver($delivery, $outbound)) {
                return 'delivered';
            }

            $failed = $delivery->attempts >= 3;
            $delivery->forceFill([
                'status' => $failed ? 'failed' : 'pending',
                'next_attempt_at' => now()->addSeconds(2 ** $delivery->attempts),
                'failure_code' => 'channel_unavailable',
            ])->save();

            return $failed ? 'failed' : 'pending';
        }, 3);

        if ($result === 'failed') {
            Log::warning('Simulated message delivery exhausted retries', ['outbound_message_id' => $id]);
        }
    }

    private function rejection(OutboundMessage $outbound, Conversation $conversation, SimulatedDelivery $delivery): ?string
    {
        if ($conversation->version < $delivery->committed_version) {
            return 'stale_version';
        }

        if ($outbound->type === 'human_reply') {
            // A reply committed by sales can still arrive after sales closes the thread.
            return $conversation->owner === ConversationOwner::Sales ? null : 'wrong_owner';
        }

        if ($conversation->status !== ConversationStatus::Open || $conversation->owner !== ConversationOwner::Bot) {
            return 'ownership_changed';
        }

        $faq = FaqEntry::query()->activeApproved($conversation->business_id)->sharedLock()->find($outbound->faq_entry_id);

        return $faq !== null && $faq->version === ($outbound->metadata['faq_version'] ?? null)
            ? null
            : 'faq_evidence_changed';
    }
}
