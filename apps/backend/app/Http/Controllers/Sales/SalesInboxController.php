<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\HandoffActionRequest;
use App\Services\SalesInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesInboxController extends Controller
{
    public function __construct(private readonly SalesInboxService $inbox) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:open,claimed,closed'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'handoffs' => $this->inbox->listHandoffs($validated),
        ]);
    }

    public function conversations(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'in:OPEN,SALES_OWNED,CLOSED'],
            'before' => ['sometimes', 'uuid'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json($this->inbox->listConversations(
            $data['status'] ?? null, $data['before'] ?? null, (int) ($data['limit'] ?? 25),
        ));
    }

    public function show(string $conversationId, Request $request): JsonResponse
    {
        $detail = $this->inbox->detail($conversationId, $request->user());

        if ($detail === null) {
            return response()->json(['error' => 'conversation_not_found'], 404);
        }

        return response()->json($detail);
    }

    public function claim(HandoffActionRequest $request, string $handoffId): JsonResponse
    {
        $result = $this->inbox->claim(
            $handoffId,
            (int) $request->validated('expected_conversation_version'),
            $request->user(),
        );

        return $this->respond($result);
    }

    public function close(HandoffActionRequest $request, string $handoffId): JsonResponse
    {
        $result = $this->inbox->close(
            $handoffId,
            (int) $request->validated('expected_conversation_version'),
            $request->user(),
        );

        return $this->respond($result);
    }

    /** @param array<string, mixed> $result */
    private function respond(array $result): JsonResponse
    {
        return match ($result['result']) {
            'not_found' => response()->json(['error' => 'handoff_not_found'], 404),
            'stale_version' => response()->json([
                'result' => 'stale_version',
                'current_version' => $result['current_version'] ?? null,
            ], 409),
            'claimed_by_other', 'handoff_closed', 'not_sales_owned' => response()->json([
                'result' => $result['result'],
                'current_version' => $result['current_version'] ?? null,
            ], 409),
            default => response()->json([
                'result' => $result['result'],
                'version' => $result['version'] ?? null,
            ]),
        };
    }
}
