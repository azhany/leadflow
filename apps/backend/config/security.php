<?php

return [
    'webhook' => [
        // Reject signed requests older/newer than this window (ING-011).
        'replay_window_seconds' => (int) env('WEBHOOK_REPLAY_WINDOW_SECONDS', 300),
        'rate_limit_per_minute' => (int) env('WEBHOOK_RATE_LIMIT', 120),
        'max_body_bytes' => (int) env('WEBHOOK_MAX_BODY_BYTES', 65536),
    ],

    'internal' => [
        'rate_limit_per_minute' => (int) env('INTERNAL_RATE_LIMIT', 300),
        // Least privilege: only an explicitly allowed service identity may
        // call the internal API (SEC-009).
        'service_id' => (string) env('INTERNAL_SERVICE_ID', 'leadflow-worker'),
        'allowed_service_ids' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('INTERNAL_ALLOWED_SERVICE_IDS', 'leadflow-worker')),
        ))),
    ],
];
