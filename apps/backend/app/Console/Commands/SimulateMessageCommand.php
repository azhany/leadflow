<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SimulateMessageCommand extends Command
{
    protected $signature = 'leads:simulate
        {text? : Message text (defaults to a sample FAQ question)}
        {--customer=+60-12-0000001 : Synthetic customer reference}
        {--channel=simulated_whatsapp : simulated_whatsapp|simulated_messenger|simulated_instagram}
        {--url= : Base URL of the running app (defaults to APP_URL)}';

    protected $description = 'Send a signed synthetic inbound message to the simulated webhook';

    public function handle(): int
    {
        $text = $this->argument('text') ?? 'Are you open on Saturdays?';
        $channel = (string) $this->option('channel');

        $allowed = ['simulated_whatsapp', 'simulated_messenger', 'simulated_instagram'];
        if (! in_array($channel, $allowed, true)) {
            $this->error('channel must be one of: '.implode(', ', $allowed));

            return self::FAILURE;
        }

        $secret = config('services.simulated_webhook.secret');
        if (! is_string($secret) || $secret === '') {
            $this->error('SIMULATED_WEBHOOK_SECRET(_FILE) is not configured; refusing to send an unsigned event.');

            return self::FAILURE;
        }

        $timestamp = (string) time();
        $payload = [
            'schema_version' => 'webhook-event/v1',
            'provider_event_id' => 'evt-'.Str::lower((string) Str::uuid()),
            'provider_message_id' => 'msg-'.Str::lower((string) Str::uuid()),
            'channel' => $channel,
            'received_at' => now()->toIso8601String(),
            'trace_id' => 'trace-'.Str::lower(Str::random(16)),
            'conversation' => [
                'customer_ref' => (string) $this->option('customer'),
            ],
            'message' => [
                'text' => $text,
                'content_type' => 'text',
            ],
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$json, $secret);
        $base = rtrim((string) ($this->option('url') ?: config('app.url')), '/');

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'X-Webhook-Signature' => $signature,
            'X-Webhook-Timestamp' => $timestamp,
        ])->withBody($json, 'application/json')->post($base.'/api/webhooks/simulated-messaging');

        $this->line('HTTP '.$response->status());
        $this->line($response->body());

        return $response->successful() ? self::SUCCESS : self::FAILURE;
    }
}
