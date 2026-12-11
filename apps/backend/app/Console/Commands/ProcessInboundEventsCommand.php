<?php

namespace App\Console\Commands;

use App\Models\InboundEvent;
use App\Services\ActionCommitService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Sprint-1 stand-in for the Go worker: synchronously processes pending inbound
 * events through the deterministic policy and the shared action-commit path.
 * In Sprint 2 this becomes a manual recovery tool behind the RabbitMQ flow.
 */
class ProcessInboundEventsCommand extends Command
{
    protected $signature = 'leads:process {--event= : Process a single provider_event_id} {--limit=50 : Max events per run}';

    protected $description = 'Process pending inbound events (deterministic baseline)';

    public function handle(ActionCommitService $service): int
    {
        $query = InboundEvent::query()
            ->where('status', 'received')
            ->orderBy('received_at')
            ->limit((int) $this->option('limit'));

        if ($this->option('event')) {
            $query->where('provider_event_id', $this->option('event'));
        }

        $events = $query->get();

        if ($events->isEmpty()) {
            $this->info('No pending inbound events.');

            return self::SUCCESS;
        }

        $failures = 0;
        $counts = ['committed' => 0, 'already_completed' => 0, 'ignored_sales_owned' => 0];

        foreach ($events as $event) {
            try {
                $result = $service->process($event);
                $counts[$result->status] = ($counts[$result->status] ?? 0) + 1;

                $this->line(sprintf(
                    '%s -> %s%s',
                    $event->provider_event_id,
                    $result->status,
                    $result->action ? ' ('.$result->action.($result->reason ? ', '.$result->reason : '').')' : '',
                ));
            } catch (Throwable $e) {
                $failures++;
                report($e);
                $this->error(sprintf('%s -> failed: %s', $event->provider_event_id, $e->getMessage()));
            }
        }

        $this->info(sprintf(
            'Processed: %d committed, %d already_completed, %d ignored, %d failed.',
            $counts['committed'] ?? 0,
            $counts['already_completed'] ?? 0,
            $counts['ignored_sales_owned'] ?? 0,
            $failures,
        ));

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
