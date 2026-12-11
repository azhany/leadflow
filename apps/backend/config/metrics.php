<?php

return [
    // Optional bearer token for /metrics. When unset the endpoint is intended
    // for private/loopback network access only (see docs/OBSERVABILITY.md).
    'token' => (static function (): ?string {
        $direct = env('METRICS_TOKEN');
        if (is_string($direct) && $direct !== '') {
            return $direct;
        }

        $path = env('METRICS_TOKEN_FILE');
        if (is_string($path) && $path !== '' && is_readable($path)) {
            $value = trim((string) file_get_contents($path));

            return $value === '' ? null : $value;
        }

        return null;
    })(),
];
