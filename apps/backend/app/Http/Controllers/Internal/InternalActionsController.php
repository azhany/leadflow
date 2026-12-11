<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActionCommitRequest;
use App\Models\InboundEvent;
use App\Services\ActionCommitResult;
use App\Services\ActionCommitService;
use App\Services\ActionProposal;
use Illuminate\Http\JsonResponse;

class InternalActionsController extends Controller
{
    public function commit(ActionCommitRequest $request, string $conversationId, ActionCommitService $service): JsonResponse
    {
        $data = $request->validated();

        $event = InboundEvent::query()
            ->where('provider_event_id', $data['source_event_id'])
            ->orWhere('id', $this->uuidOrNull($data['source_event_id']))
            ->first();

        if ($event === null) {
            return response()->json(['error' => 'event_not_found'], 404);
        }

        if ((string) $event->conversation_id !== $conversationId) {
            return response()->json(['error' => 'event_conversation_mismatch'], 422);
        }

        $proposal = new ActionProposal(
            action: $data['action'],
            reason: $data['reason'] ?? null,
            faqKey: $data['faq_key'] ?? null,
            faqId: $data['faq_entry_id'] ?? null,
            faqVersion: isset($data['faq_version']) ? (int) $data['faq_version'] : null,
            summary: $data['summary'] ?? null,
            suggestedNextAction: $data['suggested_next_action'] ?? null,
            expectedConversationVersion: isset($data['expected_conversation_version']) ? (int) $data['expected_conversation_version'] : null,
            model: $data['model'] ?? null,
            provider: $data['provider'] ?? null,
            policyVersion: $data['policy_version'] ?? null,
            score: isset($data['score']) ? (float) $data['score'] : 0.0,
            decisionReason: $data['reason'] ?? null,
            decision: isset($data['decision']) ? $data['decision'] : null,
        );

        $result = $service->commitProposal($event, $proposal);

        return match ($result->status) {
            ActionCommitResult::STALE_VERSION => response()->json([
                'result' => 'stale_version',
                'current_version' => $result->conversationVersion,
            ], 409),
            ActionCommitResult::IGNORED_SALES_OWNED => response()->json([
                'result' => 'ignored_sales_owned',
                'version' => $result->conversationVersion,
            ]),
            ActionCommitResult::ALREADY_COMPLETED => response()->json([
                'result' => 'already_completed',
                'action' => $result->action,
                'version' => $result->conversationVersion,
            ]),
            default => response()->json([
                'result' => 'committed',
                'action' => $result->action,
                'version' => $result->conversationVersion,
            ]),
        };
    }

    private function uuidOrNull(string $value): ?string
    {
        return preg_match('/^[0-9a-f-]{36}$/i', $value) === 1 ? $value : null;
    }
}
