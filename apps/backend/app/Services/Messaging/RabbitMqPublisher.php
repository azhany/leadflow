<?php

namespace App\Services\Messaging;

use App\Models\OutboxEvent;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use RuntimeException;
use Throwable;

class RabbitMqPublisher implements EventPublisher
{
    public function __construct(private readonly RabbitMqTopology $topology) {}

    public function publish(OutboxEvent $event): void
    {
        $config = config('messaging.rabbitmq');

        if (empty($config['password'])) {
            throw new RuntimeException('RabbitMQ publisher password is not configured (RABBITMQ_PUBLISHER_PASSWORD or RABBITMQ_PASSWORD_FILE).');
        }

        $connection = null;

        try {
            $connection = new AMQPStreamConnection(
                host: $config['host'],
                port: $config['port'],
                user: $config['username'],
                password: $config['password'],
                vhost: $config['vhost'],
                connection_timeout: $config['connect_timeout'],
                read_write_timeout: $config['read_write_timeout'],
            );

            $channel = $connection->channel();
            $channel->confirm_select();
            $this->topology->declare($channel);

            $envelope = [
                'schema_version' => $event->schema_version,
                'event_id' => $event->getKey(),
                'event_type' => $event->event_type,
                'aggregate_type' => $event->aggregate_type,
                'aggregate_id' => $event->aggregate_id,
                'occurred_at' => $event->created_at?->toIso8601String(),
                'trace_id' => $event->payload['trace_id'] ?? null,
                'data' => $event->payload,
            ];

            $message = new AMQPMessage(
                json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                [
                    'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                    'content_type' => 'application/json',
                    'priority' => 5,
                    'message_id' => (string) $event->getKey(),
                    'timestamp' => time(),
                ],
            );

            $message->set('application_headers', new AMQPTable([
                'schema_version' => $event->schema_version,
                'trace_id' => $event->payload['trace_id'] ?? null,
                'traceparent' => $event->payload['traceparent'] ?? null,
                'event_id' => $event->payload['event_id'] ?? null,
                'conversation_id' => $event->payload['conversation_id'] ?? null,
            ]));

            $channel->basic_publish($message, $config['exchange'], $config['routing_key'], false, false);
            $channel->wait_for_pending_acks($config['read_write_timeout']);

            $channel->close();
        } catch (Throwable $e) {
            throw new RuntimeException('rabbitmq publish failed for outbox event '.$event->getKey().': '.$this->sanitise($e->getMessage()));
        } finally {
            try {
                $connection?->close();
            } catch (Throwable) {
                // Connection already broken; nothing useful to do during cleanup.
            }
        }
    }

    private function sanitise(string $message): string
    {
        $message = preg_replace('/(password|pass|token|secret|key)\s*[=:]\s*[^\s,;]+/i', '$1=[redacted]', $message) ?? $message;

        return mb_substr($message, 0, 500);
    }
}
