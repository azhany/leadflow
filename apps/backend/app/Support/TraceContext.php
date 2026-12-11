<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Minimal W3C trace-context propagation for Laravel -> broker -> worker.
 * Full OpenTelemetry SDK wiring is optional; the stable correlation fields are
 * trace_id/event_id/conversation_id, which is what operational debugging needs.
 */
class TraceContext
{
    public static function fromRequest(Request $request): string
    {
        $header = (string) $request->header('traceparent', '');
        if (preg_match('/^[0-9a-f]{2}-([0-9a-f]{32})-[0-9a-f]{16}-[0-9a-f]{2}$/i', $header, $m) === 1) {
            return strtolower($m[1]);
        }

        $direct = (string) $request->header('X-Trace-Id', '');
        if (preg_match('/^[A-Za-z0-9_.:-]{8,64}$/', $direct) === 1) {
            return $direct;
        }

        return self::newTraceId();
    }

    public static function newTraceId(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function traceparent(string $traceId): string
    {
        if (preg_match('/^[0-9a-f]{32}$/i', $traceId) !== 1) {
            $traceId = substr(sha1($traceId), 0, 32);
        }

        return '00-'.strtolower($traceId).'-'.bin2hex(random_bytes(8)).'-01';
    }

    public static function isHexTraceId(string $traceId): bool
    {
        return preg_match('/^[0-9a-f]{32}$/i', $traceId) === 1;
    }
}
