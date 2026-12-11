<?php

namespace App\Http\Controllers;

use App\Services\Observability\MetricsService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prometheus scrape endpoint. Optional bearer token; when no token is
 * configured keep the port on a private/loopback interface.
 */
class MetricsController extends Controller
{
    public function __invoke(Request $request, MetricsService $metrics): Response
    {
        $token = config('metrics.token');

        if (is_string($token) && $token !== '') {
            $provided = (string) ($request->bearerToken() ?? '');

            if ($provided === '' || ! hash_equals($token, $provided)) {
                return response('unauthorized', 401, ['Content-Type' => 'text/plain; charset=utf-8']);
            }
        }

        return response($metrics->render(), 200, [
            'Content-Type' => 'text/plain; version=0.0.4; charset=utf-8',
        ]);
    }
}
