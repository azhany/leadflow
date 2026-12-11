<?php

namespace App\Services\Messaging;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Wire\AMQPTable;

/**
 * Idempotent declaration of the leadflow broker topology. Safe to call on every
 * publisher/deploy: redeclares with identical arguments.
 *
 * Ladder: lead.inbound --(transient failure, nack)--> worker republishes to
 * lead.retry.30s (TTL 30s, dead-letters back to lead.inbound) -> again to
 * lead.retry.2m (TTL 120s, back to lead.inbound) -> lead.dead. Poison or
 * permanently failing messages never cycle: each step is bounded by the
 * worker's redelivery counter (x-death).
 */
class RabbitMqTopology
{
    /**
     * @return array<int, string> names of declared entities
     */
    public function declare(AMQPChannel $channel): array
    {
        $c = config('messaging.rabbitmq');

        $channel->exchange_declare($c['exchange'], 'topic', false, true, false);
        $channel->exchange_declare($c['dlx'], 'topic', false, true, false);

        // Main consumer queue: unprocessable messages go to the dead-letter exchange.
        $channel->queue_declare($c['queue'], false, true, false, false, false, new AMQPTable([
            'x-dead-letter-exchange' => $c['dlx'],
            'x-dead-letter-routing-key' => $c['dead_routing_key'],
        ]));
        $channel->queue_bind($c['queue'], $c['exchange'], $c['routing_key']);

        // Retry tier 1: parked 30s, then dead-lettered back to the main queue.
        $channel->queue_declare($c['retry_30s_queue'], false, true, false, false, false, new AMQPTable([
            'x-message-ttl' => (int) $c['retry_30s_ttl_ms'],
            'x-dead-letter-exchange' => $c['dlx'],
            'x-dead-letter-routing-key' => $c['routing_key'],
        ]));
        $channel->queue_bind($c['retry_30s_queue'], $c['dlx'], 'retry.30s');

        // Retry tier 2: parked 120s, then dead-lettered back to the main queue.
        $channel->queue_declare($c['retry_2m_queue'], false, true, false, false, false, new AMQPTable([
            'x-message-ttl' => (int) $c['retry_2m_ttl_ms'],
            'x-dead-letter-exchange' => $c['dlx'],
            'x-dead-letter-routing-key' => $c['routing_key'],
        ]));
        $channel->queue_bind($c['retry_2m_queue'], $c['dlx'], 'retry.2m');

        // Dead-letter queue: terminal, operator-visible.
        $channel->queue_declare($c['dead_queue'], false, true, false, false, false);
        $channel->queue_bind($c['dead_queue'], $c['dlx'], $c['dead_routing_key']);

        // Allow retry queues to dead-letter back into the main queue.
        $channel->queue_bind($c['queue'], $c['dlx'], $c['routing_key']);

        return [
            $c['exchange'],
            $c['dlx'],
            $c['queue'],
            $c['retry_30s_queue'],
            $c['retry_2m_queue'],
            $c['dead_queue'],
        ];
    }

    public function connect(): AMQPStreamConnection
    {
        $c = config('messaging.rabbitmq');

        if (empty($c['password'])) {
            throw new \RuntimeException('RabbitMQ password is not configured (RABBITMQ_PUBLISHER_PASSWORD or RABBITMQ_PASSWORD_FILE).');
        }

        return new AMQPStreamConnection(
            host: $c['host'],
            port: $c['port'],
            user: $c['username'],
            password: $c['password'],
            vhost: $c['vhost'],
            connection_timeout: $c['connect_timeout'],
            read_write_timeout: $c['read_write_timeout'],
        );
    }
}
