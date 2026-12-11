<?php

namespace Tests\Fakes;

use App\Models\OutboxEvent;
use App\Services\Messaging\EventPublisher;
use RuntimeException;

class FakeEventPublisher implements EventPublisher
{
    /** @var array<int, OutboxEvent> */
    public array $published = [];

    /** @var list<string> */
    public array $errors = [];

    public function __construct(private readonly string $mode = 'ok') {}

    public function publish(OutboxEvent $event): void
    {
        if ($this->mode === 'fail') {
            throw new RuntimeException('simulated broker outage password=LEAK-CANARY');
        }

        $this->published[] = $event;
    }
}
