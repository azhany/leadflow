<?php

$readSecret = static function (?string $direct, ?string $file): ?string {
    if (is_string($direct) && $direct !== '') {
        return $direct;
    }
    if (is_string($file) && $file !== '' && is_readable($file)) {
        $value = trim((string) file_get_contents($file));

        return $value === '' ? null : $value;
    }

    return null;
};

return [

    'internal_service_token' => $readSecret(env('INTERNAL_SERVICE_TOKEN'), env('INTERNAL_SERVICE_TOKEN_FILE') ?: '/run/secrets/internal_service_token'),

    'rabbitmq' => [
        'host' => env('RABBITMQ_HOST', '127.0.0.1'),
        'port' => (int) env('RABBITMQ_PORT', 5672),
        'username' => env('RABBITMQ_PUBLISHER', env('RABBITMQ_USERNAME', 'lead_agent_publisher')),
        'password' => $readSecret(env('RABBITMQ_PUBLISHER_PASSWORD'), env('RABBITMQ_PASSWORD_FILE')),
        'vhost' => env('RABBITMQ_VHOST', '/'),
        'exchange' => env('RABBITMQ_EXCHANGE', 'leadflow.events'),
        'queue' => env('RABBITMQ_QUEUE', 'lead.inbound'),
        'routing_key' => env('RABBITMQ_ROUTING_KEY', 'lead.inbound'),
        'dlx' => env('RABBITMQ_DLX', 'leadflow.dlx'),
        'dead_routing_key' => 'lead.dead',
        'retry_30s_queue' => 'lead.retry.30s',
        'retry_2m_queue' => 'lead.retry.2m',
        'dead_queue' => 'lead.dead',
        'retry_30s_ttl_ms' => 30_000,
        'retry_2m_ttl_ms' => 120_000,
        'max_redeliveries' => 2,
        'connect_timeout' => (float) env('RABBITMQ_CONNECT_TIMEOUT', 3.0),
        'read_write_timeout' => (float) env('RABBITMQ_READ_WRITE_TIMEOUT', 5.0),
    ],

    'simulated_channel_available' => (bool) env('SIMULATED_CHANNEL_AVAILABLE', true),

    'outbox' => [
        'batch_size' => (int) env('OUTBOX_BATCH_SIZE', 20),
        'max_attempts' => (int) env('OUTBOX_MAX_ATTEMPTS', 8),
        'lease_seconds' => (int) env('OUTBOX_LEASE_SECONDS', 30),
        'backoff_base_seconds' => (int) env('OUTBOX_BACKOFF_BASE_SECONDS', 2),
        'backoff_cap_seconds' => (int) env('OUTBOX_BACKOFF_CAP_SECONDS', 300),
    ],

];
