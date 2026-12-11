<?php

namespace App\Http\Middleware;

use App\Models\AuditEvent;
use App\Support\TraceContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifySimulatedWebhookSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('services.simulated_webhook.secret');

        if (! is_string($secret) || $secret === '') {
            return response()->json([
                'error' => 'webhook_signing_not_configured',
            ], 500);
        }

        $contentType = strtolower((string) $request->header('Content-Type', ''));
        if (! str_starts_with($contentType, 'application/json')) {
            return $this->reject($request, 'unsupported_content_type', 415);
        }

        $maxBytes = (int) config('security.webhook.max_body_bytes', 65536);
        if (strlen($request->getContent()) > $maxBytes) {
            return $this->reject($request, 'payload_too_large', 413);
        }

        if ($request->getContent() === '') {
            return $this->reject($request, 'empty_body', 400);
        }

        $signature = (string) $request->header('X-Webhook-Signature', '');
        $timestamp = (string) $request->header('X-Webhook-Timestamp', '');

        if ($signature === '' || $timestamp === '' || ! ctype_digit($timestamp)) {
            return $this->reject($request, 'missing_signature_headers', 401);
        }

        $window = (int) config('security.webhook.replay_window_seconds', 300);
        if (abs(time() - (int) $timestamp) > $window) {
            return $this->reject($request, 'stale_timestamp', 401);
        }

        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        if (! hash_equals($expected, $signature)) {
            return $this->reject($request, 'invalid_signature', 401);
        }

        return $next($request);
    }

    private function reject(Request $request, string $reason, int $status): Response
    {
        // Redacted security metadata only: no body, signature or customer text.
        AuditEvent::record('webhook', null, 'inbound_event.rejected', null, null, [
            'reason' => $reason,
            'content_type' => substr((string) $request->header('Content-Type', ''), 0, 80),
            'trace_id' => TraceContext::fromRequest($request),
        ]);

        return response()->json(['error' => $reason], $status);
    }
}
