<?php

it('defines the expected queue topology contract', function () {
    $config = config('messaging.rabbitmq');

    expect($config['queue'])->toBe('lead.inbound')
        ->and($config['routing_key'])->toBe('lead.inbound')
        ->and($config['dlx'])->toBe('leadflow.dlx')
        ->and($config['retry_30s_queue'])->toBe('lead.retry.30s')
        ->and($config['retry_2m_queue'])->toBe('lead.retry.2m')
        ->and($config['dead_queue'])->toBe('lead.dead')
        ->and($config['retry_30s_ttl_ms'])->toBe(30_000)
        ->and($config['retry_2m_ttl_ms'])->toBe(120_000)
        ->and($config['max_redeliveries'])->toBe(2);
});
