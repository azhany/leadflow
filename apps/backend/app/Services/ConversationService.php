<?php

namespace App\Services;

use App\Models\Conversation;

class ConversationService
{
    public const DEFAULT_BUSINESS_ID = 'biz-seri-bersih-demo';

    public function findOrCreateForInbound(string $customerRef, string $channel, string $businessId = self::DEFAULT_BUSINESS_ID): Conversation
    {
        return Conversation::query()->firstOrCreate(
            [
                'business_id' => $businessId,
                'customer_ref' => $customerRef,
            ],
            [
                'channel' => $channel,
                'status' => 'OPEN',
                'owner' => 'BOT',
                'version' => 1,
            ],
        );
    }
}
