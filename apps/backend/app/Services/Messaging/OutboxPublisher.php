<?php

namespace App\Services\Messaging;

use App\Models\OutboxEvent;
use Throwable;

/**
 * Claims pending outbox rows with a recoverable lease and publishes them
 * with broker confirms. At-least-once by design: consumers must be idempotent.
 */
class OutboxPublisher
{
    public function __construct(private readonly EventPublisher $publisher) {}

    /**
     * @return array{claimed: int, published: int, failed: int, rescheduled: int}
     */
    public function publishBatch(?int $limit = null): array
    {
        $config = config('messaging.outbox');
        $limit ??= $config['batch_size'];
        $leaseSeconds = $config['lease_seconds'];

        $candidateIds = OutboxEvent::query()
            ->where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('claimed_at')->orWhere('claimed_at', '<', now()->subSeconds($leaseSeconds)))
            ->orderBy('created_at')
            ->limit($limit)
            ->pluck('id');

        $stats = ['claimed' => 0, 'published' => 0, 'failed' => 0, 'rescheduled' => 0];
        $claimant = gethostname().':'.getmypid();

        foreach ($candidateIds as $id) {
            $claimed = OutboxEvent::query()
                ->where('id', $id)
                ->where('status', 'pending')
                ->where(fn ($q) => $q->whereNull('claimed_at')->orWhere('claimed_at', '<', now()->subSeconds($leaseSeconds)))
                ->update(['claimed_by' => $claimant, 'claimed_at' => now()]);

            if ($claimed !== 1) {
                continue; // Another worker claimed it first.
            }

            $stats['claimed']++;
            $event = OutboxEvent::query()->findOrFail($id);

            try {
                $this->publisher->publish($event);

                $event->forceFill([
                    'status' => 'published',
                    'published_at' => now(),
                    'claimed_by' => null,
                    'claimed_at' => null,
                    'last_error' => null,
                ])->save();
                $stats['published']++;
            } catch (Throwable $e) {
                $finalStatus = $this->handleFailure($event, $e, $config);
                $stats[$finalStatus === 'failed' ? 'failed' : 'rescheduled']++;
            }
        }

        return $stats;
    }

    private function handleFailure(OutboxEvent $event, Throwable $e, array $config): string
    {
        $attempts = $event->attempts + 1;
        $maxAttempts = (int) $config['max_attempts'];
        $base = (int) $config['backoff_base_seconds'];
        $cap = (int) $config['backoff_cap_seconds'];
        $delay = min($cap, $base * (2 ** min($attempts, 10)));

        $message = preg_replace('/[^\x20-\x7E]/', '', $e->getMessage()) ?? 'publish error';
        $message = preg_replace('/(password|pass|token|secret|key)\s*[=:]\s*[^\s,;]+/i', '$1=[redacted]', $message) ?? $message;
        $message = mb_substr($message, 0, 500);

        $event->forceFill([
            'attempts' => $attempts,
            'next_attempt_at' => $attempts >= $maxAttempts ? null : now()->addSeconds($delay),
            'status' => $attempts >= $maxAttempts ? 'failed' : 'pending',
            'claimed_by' => null,
            'claimed_at' => null,
            'last_error' => $message,
        ])->save();

        return $attempts >= $maxAttempts ? 'failed' : 'pending';
    }
}
