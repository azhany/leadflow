<?php

namespace App\Console\Commands;

use App\Models\AuditEvent;
use App\Models\Conversation;
use App\Models\FaqEntry;
use App\Models\InboundEvent;
use App\Models\Message;
use App\Models\OutboundMessage;
use App\Models\OutboxEvent;
use App\Models\SalesHandoff;
use App\Services\ActionCommitService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Synthetic post-deployment smoke test (STORY-028 AC-03/AC-04, E2E-010).
 * Verifies FAQ reply, booking handoff, duplicate replay and sales-owned
 * silence. Uses only synthetic data and cleans up its own records.
 */
class LeadflowSmokeCommand extends Command
{
    protected $signature = 'leadflow:smoke
        {--url= : Base URL of the running backend (defaults to APP_URL)}
        {--timeout=30 : Seconds to wait for asynchronous worker processing}
        {--inline : Process events through the deterministic inline path (no broker)}
        {--keep : Keep smoke-test records for inspection}';

    protected $description = 'Run the synthetic end-to-end deployment smoke test';

    public function handle(ActionCommitService $commit): int
    {
        $base = rtrim((string) ($this->option('url') ?: config('app.url')), '/');
        $token = Str::lower(Str::random(8));
        $customer = '+60-19-'.substr((string) random_int(1000000, 9999999), 0, 7);
        $faqEventId = 'evt-smoke-'.$token.'-faq';
        $bookingEventId = 'evt-smoke-'.$token.'-booking';
        $failures = [];
        $conversation = null;

        $this->line('smoke: checking readiness at '.$base);
        try {
            $ready = Http::timeout(5)->get($base.'/health/ready');
            if (! $ready->successful()) {
                $failures[] = 'readiness failed with HTTP '.$ready->status();
            }
        } catch (\Throwable $e) {
            $failures[] = 'readiness request failed';
        }

        $faqPayload = $this->webhookPayload($faqEventId, $customer, 'Are you open on Saturdays?');
        $bookingPayload = $this->webhookPayload($bookingEventId, $customer, 'Can I book a deep clean this Saturday?');
        $ownedEventId = 'evt-smoke-'.$token.'-owned';
        $ownedPayload = $this->webhookPayload($ownedEventId, $customer, 'Are you open on Sundays?');

        if ($failures === []) {
            try {
                $this->sendSigned($base, $faqPayload);
            } catch (\Throwable $e) {
                $failures[] = 'FAQ webhook was not accepted: '.$e->getMessage();
            }
            $faqEvent = null;
            if ($this->option('inline')) {
                $event = InboundEvent::query()->where('provider_event_id', $faqEventId)->first();
                if ($event !== null) {
                    $commit->process($event);
                }
            }
            $faqEvent = $this->waitForEvent($faqEventId);
            if ($faqEvent === null) {
                $failures[] = 'FAQ event was not ingested';
            } else {
                $reply = OutboundMessage::query()->where('source_event_id', $faqEventId)->first();
                if ($reply === null && $this->option('inline') === false) {
                    [$reply] = $this->waitFor(fn () => OutboundMessage::query()->where('source_event_id', $faqEventId)->first());
                }
                $approved = FaqEntry::query()
                    ->where('business_id', 'biz-seri-bersih-demo')
                    ->where('faq_key', 'hours-saturday')
                    ->where('status', 'approved')
                    ->where('active', true)
                    ->value('approved_answer');

                if ($reply === null) {
                    $failures[] = 'no approved FAQ reply was committed';
                } elseif (trim($reply->body) === '') {
                    $failures[] = 'FAQ reply body is empty';
                } elseif (! is_string($approved) || $reply->body !== $approved) {
                    $failures[] = 'FAQ reply did not match the approved answer verbatim';
                } else {
                    $this->info('smoke: FAQ reply committed with approved wording');
                }
            }
        }

        if ($failures === []) {
            try {
                $this->sendSigned($base, $bookingPayload);
            } catch (\Throwable $e) {
                $failures[] = 'booking webhook was not accepted: '.$e->getMessage();
            }
            if ($this->option('inline')) {
                $event = InboundEvent::query()->where('provider_event_id', $bookingEventId)->first();
                if ($event !== null) {
                    $commit->process($event);
                }
            }
            [$handoff, $conversation] = $this->waitFor(function () use ($customer) {
                $handoff = SalesHandoff::query()
                    ->whereHas('conversation', fn ($q) => $q->where('customer_ref', $customer))
                    ->latest('created_at')
                    ->first();

                return $handoff === null ? null : [$handoff, $handoff->conversation];
            });

            if ($handoff === null || $conversation === null) {
                $failures[] = 'booking follow-up did not create a handoff';
            } else {
                $conversation->refresh();
                if ($conversation->status->value !== 'SALES_OWNED' || $conversation->owner->value !== 'SALES') {
                    $failures[] = 'conversation was not transferred to sales';
                } elseif (trim((string) $handoff->summary) === '' || trim((string) $handoff->suggested_next_action) === '') {
                    $failures[] = 'handoff is missing summary or suggested next action';
                } else {
                    $this->info('smoke: booking handoff committed with context');
                }
            }
        }

        if ($failures === [] && $conversation !== null) {
            $replyBefore = OutboundMessage::query()->where('conversation_id', $conversation->getKey())->count();
            try {
                $this->sendSigned($base, $ownedPayload);
                usleep(1_500_000);
                $stored = InboundEvent::query()->where('provider_event_id', $ownedEventId)->exists();
                $replyAfter = OutboundMessage::query()->where('conversation_id', $conversation->getKey())->count();
                if (! $stored) {
                    $failures[] = 'sales-owned follow-up was not stored';
                } elseif ($replyAfter !== $replyBefore) {
                    $failures[] = 'sales-owned conversation received an automated reply';
                } else {
                    $this->info('smoke: sales-owned follow-up stored without an automated reply');
                }
            } catch (\Throwable $e) {
                $failures[] = 'sales-owned follow-up webhook was not accepted: '.$e->getMessage();
            }
        }

        if ($failures === []) {
            $replyCount = OutboundMessage::query()->where('source_event_id', $faqEventId)->count();
            $handoffCount = SalesHandoff::query()->count();

            try {
                // Exact same payload twice: same provider_event_id and hash.
                $this->sendSigned($base, $faqPayload);
                $this->sendSigned($base, $faqPayload);
            } catch (\Throwable $e) {
                $failures[] = 'duplicate replay was not accepted: '.$e->getMessage();
            }

            if (OutboundMessage::query()->where('source_event_id', $faqEventId)->count() !== $replyCount) {
                $failures[] = 'duplicate replay created a second outbound message';
            }
            if (SalesHandoff::query()->count() !== $handoffCount) {
                $failures[] = 'duplicate replay created a second handoff';
            }
            if ($failures === []) {
                $this->info('smoke: duplicate replay produced no second business effect');
            }
        }

        if ($failures === [] && ! $this->option('keep')) {
            $this->cleanup($customer);
        }

        if ($failures !== []) {
            foreach ($failures as $failure) {
                $this->error('smoke: '.$failure);
            }
            $this->error('SMOKE FAILED');

            return self::FAILURE;
        }

        $this->info('SMOKE PASSED (synthetic; fixture/deterministic mode unless a live provider is configured)');

        return self::SUCCESS;
    }

    /** @return array<string, mixed> */
    private function webhookPayload(string $eventId, string $customer, string $text): array
    {
        return [
            'schema_version' => 'webhook-event/v1',
            'provider_event_id' => $eventId,
            'provider_message_id' => 'msg-'.$eventId,
            'channel' => 'simulated_whatsapp',
            'received_at' => now()->toIso8601String(),
            'conversation' => ['customer_ref' => $customer],
            'message' => ['text' => $text, 'content_type' => 'text'],
        ];
    }

    /** @param array<string, mixed> $payload */
    private function sendSigned(string $base, array $payload): void
    {
        $secret = config('services.simulated_webhook.secret');
        if (! is_string($secret) || $secret === '') {
            throw new \RuntimeException('SIMULATED_WEBHOOK_SECRET(_FILE) is not configured.');
        }

        $timestamp = (string) time();
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, $secret);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'X-Webhook-Signature' => $signature,
            'X-Webhook-Timestamp' => $timestamp,
        ])->withBody($json, 'application/json')->post($base.'/api/webhooks/simulated-messaging');

        if (! $response->successful()) {
            throw new \RuntimeException('webhook rejected with HTTP '.$response->status());
        }
    }

    private function waitForEvent(string $providerEventId): ?InboundEvent
    {
        [$event] = $this->waitFor(fn () => InboundEvent::query()->where('provider_event_id', $providerEventId)->first());

        return $event;
    }

    /**
     * @return array{0: mixed, 1: mixed}
     */
    private function waitFor(callable $probe): array
    {
        $deadline = microtime(true) + max(1, (int) $this->option('timeout'));

        do {
            $result = $probe();
            if ($result !== null) {
                if (is_array($result)) {
                    return [$result[0] ?? null, $result[1] ?? null];
                }

                return [$result, null];
            }
            usleep(250_000);
        } while (microtime(true) < $deadline);

        return [null, null];
    }

    private function cleanup(string $customer): void
    {
        DB::transaction(function () use ($customer) {
            $conversations = Conversation::query()->where('customer_ref', $customer)->get();
            foreach ($conversations as $conversation) {
                $eventIds = InboundEvent::query()->where('conversation_id', $conversation->getKey())->pluck('id');
                OutboxEvent::query()->whereIn('aggregate_id', $eventIds)->delete();
                OutboundMessage::query()->where('conversation_id', $conversation->getKey())->delete();
                SalesHandoff::query()->where('conversation_id', $conversation->getKey())->delete();
                AuditEvent::query()->where('conversation_id', $conversation->getKey())->delete();
                InboundEvent::query()->where('conversation_id', $conversation->getKey())->delete();
                Message::query()->where('conversation_id', $conversation->getKey())->delete();
                $conversation->delete();
            }
        });
    }
}
