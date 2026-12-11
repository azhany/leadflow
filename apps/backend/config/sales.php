<?php

return [
    // Synthetic demo sales user (STORY-024). Staging/production must override
    // these values through the secret manager; the fallback is local-only.
    'demo_user' => [
        'email' => (string) env('DEMO_SALES_EMAIL', 'sales@leadflow.test'),
        'name' => (string) env('DEMO_SALES_NAME', 'Demo Sales Agent'),
        'password' => (string) env('DEMO_SALES_PASSWORD', 'local-demo-only-not-a-secret'),
    ],
];
