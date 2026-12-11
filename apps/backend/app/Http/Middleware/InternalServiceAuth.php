<?php

namespace App\Http\Middleware;

use App\Models\AuditEvent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Service-to-service authentication for /internal/v1 endpoints.
 * Static bearer token from INTERNAL_SERVICE_TOKEN(_FILE), compared timing-safe,
 * plus a least-privilege service identity (X-Service-Id). Fail closed: if no
 * token is configured, every call is rejected.
 */
class InternalServiceAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('messaging.internal_service_token');

        if (! is_string($expected) || $expected === '') {
            return response()->json(['error' => 'internal_auth_not_configured'], 503);
        }

        $serviceId = (string) $request->header('X-Service-Id', '');
        $allowed = config('security.internal.allowed_service_ids', []);

        if ($serviceId === '' || ! in_array($serviceId, $allowed, true)) {
            $this->auditRejection($request, 'service_identity_rejected');

            return response()->json(['error' => 'unauthorized'], 401);
        }

        $provided = $request->bearerToken() ?? '';

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            $this->auditRejection($request, 'invalid_token');

            return response()->json(['error' => 'unauthorized'], 401);
        }

        return $next($request);
    }

    private function auditRejection(Request $request, string $reason): void
    {
        AuditEvent::record('internal_api', null, 'internal_auth.rejected', null, null, [
            'path' => $request->path(),
            'method' => $request->method(),
            'reason' => $reason,
            'service_id' => $request->header('X-Service-Id'),
            // Never store the provided token or authorization header.
        ]);
    }
}
