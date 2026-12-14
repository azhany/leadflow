<?php

namespace App\Console\Commands;

use App\Services\Messaging\OutboxPublisher;
use App\Services\Messaging\SimulatedDeliveryDispatcher;
use Illuminate\Console\Command;

class OutboxPublishCommand extends Command
{
    protected $signature = 'outbox:publish {--work : Keep looping and drain the outbox} {--interval=1 : Seconds between batches in work mode} {--limit= : Max rows per batch}';

    protected $description = 'Publish pending outbox events to RabbitMQ (publisher-confirm, leased claims)';

    public function handle(OutboxPublisher $publisher, SimulatedDeliveryDispatcher $deliveries): int
    {
        $limit = $this->option('limit') !== null ? (int) $this->option('limit') : null;

        if (! $this->option('work')) {
            return $this->drain($publisher, $limit, single: true);
        }

        $stopping = false;

        if (function_exists('pcntl_signal')) {
            $handler = static function () use (&$stopping): void {
                $stopping = true;
            };
            pcntl_signal(SIGTERM, $handler);
            pcntl_signal(SIGINT, $handler);
        }

        while (true) {
            $deliveries->dispatchBatch();
            $this->drain($publisher, $limit, single: false);
            if (function_exists('pcntl_signal_dispatch')) {
                pcntl_signal_dispatch();
            }
            if ($stopping) {
                break;
            }
            sleep((int) $this->option('interval'));
        }

        $this->info('Outbox publisher stopped gracefully.');

        return self::SUCCESS;
    }

    private function drain(OutboxPublisher $publisher, ?int $limit, bool $single): int
    {
        $stats = $publisher->publishBatch($limit);

        $this->line(sprintf(
            'outbox: claimed=%d published=%d rescheduled=%d failed=%d',
            $stats['claimed'],
            $stats['published'],
            $stats['rescheduled'],
            $stats['failed'],
        ));

        return $stats['failed'] > 0 && $single ? self::FAILURE : self::SUCCESS;
    }
}
