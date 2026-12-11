<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifySimulatedWebhookSignature
{
    private const REPLAY_WINDOW_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('services.simulated_webhook.secret');

        if (! is_string($secret) || $secret === '') {
            return response()->json([
                'error' => 'webhook_signing_not_configured',
            ], 500);
        }

        $signature = (string) $request->header('X-Webhook-Signature', '');
        $timestamp = (string) $request->header('X-Webhook-Timestamp', '');

        if ($signature === '' || $timestamp === '' || ! ctype_digit($timestamp)) {
            return response()->json(['error' => 'missing_signature_headers'], 401);
        }

        if (abs(time() - (int) $timestamp) > self::REPLAY_WINDOW_SECONDS) {
            return response()->json(['error' => 'stale_timestamp'], 401);
        }

        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        if (! hash_equals($expected, $signature)) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        return $next($request);
    }
}
