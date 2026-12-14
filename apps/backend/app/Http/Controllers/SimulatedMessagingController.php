<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSimulatedWebhookRequest;
use App\Services\Messaging\InboundIngestionService;
use App\Support\TraceContext;
use Illuminate\Http\JsonResponse;

class SimulatedMessagingController extends Controller
{
    public function __invoke(StoreSimulatedWebhookRequest $request, InboundIngestionService $ingestion): JsonResponse
    {
        $data = $request->validated();
        $result = $ingestion->ingest(
            $data,
            hash('sha256', $request->getContent()),
            $data['trace_id'] ?? (string) $request->attributes->get('trace_id', TraceContext::newTraceId()),
        );

        return response()->json($result, isset($result['error']) ? 409 : 202);
    }
}
