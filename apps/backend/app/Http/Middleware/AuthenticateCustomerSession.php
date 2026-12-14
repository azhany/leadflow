<?php

namespace App\Http\Middleware;

use App\Models\CustomerSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateCustomerSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken() ?? '';
        $session = preg_match('/\A[a-f0-9]{64}\z/', $token)
            ? CustomerSession::query()->whereKey($request->route('sessionId'))
                ->where('token_digest', hash('sha256', $token))
                ->where('expires_at', '>', now())->first()
            : null;

        if ($session === null) {
            return response()->json(['error' => 'invalid_customer_session'], 401);
        }

        $request->attributes->set(CustomerSession::class, $session);

        return $next($request);
    }
}
