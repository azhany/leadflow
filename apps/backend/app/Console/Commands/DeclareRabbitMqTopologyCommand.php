<?php

namespace App\Console\Commands;

use App\Services\Messaging\RabbitMqTopology;
use Illuminate\Console\Command;
use Throwable;

class DeclareRabbitMqTopologyCommand extends Command
{
    protected $signature = 'rabbitmq:topology';

    protected $description = 'Idempotently declare leadflow exchanges, queues and bindings';

    public function handle(RabbitMqTopology $topology): int
    {
        try {
            $connection = $topology->connect();
        } catch (Throwable $e) {
            $this->error('Cannot connect to RabbitMQ: '.$e->getMessage());

            return self::FAILURE;
        }

        $declared = $topology->declare($connection->channel());
        $connection->close();

        foreach ($declared as $name) {
            $this->info('declared: '.$name);
        }

        return self::SUCCESS;
    }
}
