<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalesLoginRequest;
use App\Models\AuditEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Session authentication for the sales inbox. The SPA obtains a CSRF token
 * from GET /sales/api/session and sends it as X-CSRF-TOKEN on mutating calls.
 */
class SalesAuthController extends Controller
{
    public function session(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'authenticated' => $user !== null,
            'user' => $user === null ? null : [
                'id' => $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ],
            'csrf_token' => $request->session()->token(),
        ]);
    }

    public function login(SalesLoginRequest $request): JsonResponse
    {
        $key = 'sales-login:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            AuditEvent::record('sales_inbox', null, 'sales.login.rate_limited', null, null, ['path' => 'sales/login']);

            return response()->json(['error' => 'rate_limited'], 429);
        }

        RateLimiter::hit($key, 60);

        $credentials = $request->validated();

        if (! Auth::attempt($credentials, false)) {
            AuditEvent::record('sales_inbox', null, 'sales.login.failed', null, null, ['path' => 'sales/login']);

            return response()->json(['error' => 'invalid_credentials'], 401);
        }

        $request->session()->regenerate();
        $user = Auth::user();

        AuditEvent::record('sales:'.($user?->getKey() ?? 'unknown'), null, 'sales.login.succeeded', null, null, [
            'role' => $user?->role,
        ]);

        return response()->json([
            'authenticated' => true,
            'user' => [
                'id' => $user?->getKey(),
                'name' => $user?->name,
                'role' => $user?->role,
            ],
            'csrf_token' => $request->session()->token(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user !== null) {
            AuditEvent::record('sales:'.$user->getKey(), null, 'sales.logout', null, null, null);
        }

        return response()->json(['authenticated' => false]);
    }
}
