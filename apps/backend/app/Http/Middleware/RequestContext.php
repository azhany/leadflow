<?php

namespace App\Http\Middleware;

use App\Support\TraceContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds a trace identifier to every request, shares it with structured logs
 * and returns it as a response header (OBS-001). Never logs query strings or
 * request bodies.
 */
class RequestContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $started = hrtime(true);
        $traceId = TraceContext::fromRequest($request);
        $request->attributes->set('trace_id', $traceId);

        try {
            Log::shareContext([
                'trace_id' => $traceId,
                'service' => 'leadflow-backend',
            ]);
        } catch (\Throwable) {
            // Telemetry must never break request handling (OBS-008).
        }

        $response = $next($request);
        $response->headers->set('X-Trace-Id', $traceId);

        try {
            Log::info('request.completed', [
                'method' => $request->method(),
                'path' => $request->path(),
                'status' => $response->getStatusCode(),
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ]);
        } catch (\Throwable) {
            // Best-effort only.
        }

        return $response;
    }
}
