<?php

namespace App\Services\Messaging;

use App\Models\CustomerSession;
use App\Models\Message;
use App\Models\OutboundMessage;
use App\Models\SimulatedDelivery;
use Illuminate\Support\Str;

/**
 * The simulated channel and its receipt share Laravel's transaction. The
 * delivery row is the channel's durable receipt, keyed by the outbound ID.
 */
class SimulatedChannel
{
    public function deliver(SimulatedDelivery $delivery, OutboundMessage $outbound): bool
    {
        if (! config('messaging.simulated_channel_available')) {
            return false;
        }

        $delivery->forceFill([
            'status' => 'delivered',
            'receipt_id' => $delivery->receipt_id ?? (string) Str::uuid(),
            'delivered_at' => $delivery->delivered_at ?? now(),
            'failure_code' => null,
        ])->save();

        Message::create([
            'conversation_id' => $outbound->conversation_id,
            'direction' => 'outbound',
            'channel' => CustomerSession::CHANNEL,
            'body' => $outbound->body,
            'source_event_id' => $outbound->source_event_id,
            'received_at' => $delivery->delivered_at,
            'chat_position' => Message::nextChatPosition($outbound->conversation_id),
            'metadata' => [
                'receipt_id' => $delivery->receipt_id,
                'sender' => $outbound->type === 'human_reply' ? 'sales' : 'bot',
            ],
        ]);

        return true;
    }
}
