<?php

namespace App\Http\Middleware;

use App\Models\AuditEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sales-only authorization for the inbox API (STORY-024 AC-04, SEC-019).
 * Unauthenticated and non-sales callers receive a JSON error without any
 * conversation content; the rejection is audited with no PII.
 */
class EnsureSalesUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user === null) {
            AuditEvent::record('sales_inbox', null, 'sales.auth.unauthenticated', null, null, [
                'path' => $request->path(),
                'method' => $request->method(),
            ]);

            return response()->json(['error' => 'unauthenticated'], 401);
        }

        if (! $user->isSales()) {
            AuditEvent::record('sales_inbox', null, 'sales.auth.forbidden', null, null, [
                'path' => $request->path(),
                'user_id' => $user->getKey(),
            ]);

            return response()->json(['error' => 'forbidden'], 403);
        }

        return $next($request);
    }
}
