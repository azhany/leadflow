<?php

namespace App\Services\Messaging;

use App\Models\OutboxEvent;

interface EventPublisher
{
    /**
     * Publish one outbox event durably (publisher-confirm). Throws on failure;
     * never embeds credentials in the exception message.
     */
    public function publish(OutboxEvent $event): void;
}
