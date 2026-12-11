<?php

namespace App\Http\Middleware;

use App\Models\AuditEvent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Service-to-service authentication for /internal/v1 endpoints.
 * Static bearer token from INTERNAL_SERVICE_TOKEN(_FILE), compared timing-safe.
 * Fail closed: if no token is configured, every call is rejected.
 */
class InternalServiceAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('messaging.internal_service_token');

        if (! is_string($expected) || $expected === '') {
            return response()->json(['error' => 'internal_auth_not_configured'], 503);
        }

        $provided = $request->bearerToken() ?? '';

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            AuditEvent::record('internal_api', null, 'internal_auth.rejected', null, [
                'path' => $request->path(),
            ], null);

            return response()->json(['error' => 'unauthorized'], 401);
        }

        return $next($request);
    }
}
