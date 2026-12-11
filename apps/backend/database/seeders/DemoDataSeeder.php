<?php

namespace Database\Seeders;

use App\Models\Conversation;
use App\Models\InboundEvent;
use App\Models\Message;
use App\Models\SalesHandoff;
use Illuminate\Database\Seeder;

/**
 * Optional pre-seeded demo dataset (STORY-030) so the inbox has something to
 * show when the live broker/worker stack is unavailable. Everything here is
 * synthetic and clearly labelled through the customer reference.
 */
class DemoDataSeeder extends Seeder
{
    public const BUSINESS_ID = 'biz-seri-bersih-demo';

    public const CUSTOMER_REF = '+60-12-3456789';

    public function run(): void
    {
        $conversation = Conversation::query()->firstOrCreate(
            ['business_id' => self::BUSINESS_ID, 'customer_ref' => self::CUSTOMER_REF],
            ['channel' => 'simulated_whatsapp', 'status' => 'SALES_OWNED', 'owner' => 'SALES', 'version' => 2],
        );

        $event = InboundEvent::query()->firstOrCreate(
            ['provider_event_id' => 'evt-demo-handoff-0001'],
            [
                'business_id' => self::BUSINESS_ID,
                'provider_message_id' => 'msg-demo-handoff-0001',
                'conversation_id' => $conversation->getKey(),
                'channel' => 'simulated_whatsapp',
                'payload_hash' => hash('sha256', 'demo-handoff-fixture'),
                'status' => 'processed',
                'trace_id' => 'trace-demo-handoff-0001',
                'received_at' => now()->subMinutes(12),
                'processed_at' => now()->subMinutes(11),
            ],
        );

        $messages = [
            ['inbound', 'Hi, do you cover Cyberjaya?', 14, 'evt-demo-inbound-0001'],
            ['outbound', 'We are open Monday to Saturday, 9:00 AM to 5:00 PM. We are closed on Sundays.', 13, 'evt-demo-inbound-0001'],
            ['inbound', 'Can I book a deep clean for this Saturday morning?', 12, 'evt-demo-handoff-0001'],
        ];

        foreach ($messages as [$direction, $body, $minutesAgo, $sourceEvent]) {
            Message::query()->firstOrCreate(
                ['conversation_id' => $conversation->getKey(), 'source_event_id' => $sourceEvent, 'direction' => $direction],
                [
                    'body' => $body,
                    'channel' => 'simulated_whatsapp',
                    'received_at' => now()->subMinutes($minutesAgo),
                    'metadata' => ['demo' => true, 'synthetic' => true],
                ],
            );
        }

        SalesHandoff::query()->firstOrCreate(
            ['triggering_event_id' => $event->getKey()],
            [
                'business_id' => self::BUSINESS_ID,
                'conversation_id' => $conversation->getKey(),
                'reason' => 'BOOKING_REQUEST',
                'summary' => 'Synthetic demo customer asked to book a deep clean for Saturday morning and needs confirmation of availability.',
                'suggested_next_action' => 'Sales to contact the customer to confirm appointment details and availability.',
                'status' => 'open',
                'metadata' => ['demo' => true, 'synthetic' => true],
            ],
        );
    }
}
