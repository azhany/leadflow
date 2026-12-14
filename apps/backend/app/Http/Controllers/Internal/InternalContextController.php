<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\CustomerSession;
use App\Models\InboundEvent;
use App\Models\Message;
use App\Services\Retrieval\FaqSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class InternalContextController extends Controller
{
    public function context(Request $request, string $eventId): JsonResponse
    {
        $event = $this->findEvent($eventId);

        if ($event === null) {
            return response()->json(['error' => 'event_not_found'], 404);
        }

        $conversation = Conversation::query()->findOrFail($event->conversation_id);

        $historyQuery = Message::query()->where('conversation_id', $conversation->getKey());
        if ($event->channel === CustomerSession::CHANNEL) {
            $position = (clone $historyQuery)->where('direction', 'inbound')
                ->where('source_event_id', $event->provider_event_id)->value('chat_position');
            $historyQuery->where('chat_position', '<=', $position ?? 0)->orderByDesc('chat_position');
        } else {
            $historyQuery->orderByDesc('received_at')->orderByDesc('id');
        }

        $historyRows = $historyQuery->limit(20)
            ->get()
            ->reverse()
            ->values();

        $history = [];
        foreach ($historyRows as $m) {
            $history[] = [
                'direction' => $m->direction,
                'body' => $m->body,
                'received_at' => Carbon::parse((string) $m->received_at)->toIso8601String(),
                'source_event_id' => $m->source_event_id,
            ];
        }

        return response()->json([
            'schema_version' => 'internal-context/v1',
            'event' => [
                'event_id' => $event->getKey(),
                'provider_event_id' => $event->provider_event_id,
                'business_id' => $event->business_id,
                'channel' => $event->channel,
                'status' => $event->status,
                'trace_id' => $event->trace_id,
                'received_at' => Carbon::parse((string) $event->received_at)->toIso8601String(),
            ],
            'conversation' => [
                'id' => $conversation->getKey(),
                'business_id' => $conversation->business_id,
                'customer_ref' => $conversation->customer_ref,
                'status' => $conversation->status->value,
                'owner' => $conversation->owner->value,
                'version' => $conversation->version,
            ],
            'history' => $history,
        ]);
    }

    /**
     * Evidence-gated FAQ retrieval (STORY-020). The business scope is
     * derived from the inbound event server-side; a client-supplied
     * business_id is only accepted as a cross-check, never as authority.
     */
    public function faqSearch(Request $request, FaqSearchService $retrieval): JsonResponse
    {
        $validated = $request->validate([
            'event_id' => ['required', 'string', 'max:64'],
            'business_id' => ['nullable', 'string', 'max:64'],
            'query' => ['required', 'string', 'min:1', 'max:1000'],
            'language' => ['nullable', 'string', 'in:en,ms,mixed,unknown'],
            'mode' => ['nullable', 'string', 'in:full_text,vector,hybrid'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        $event = $this->findEvent($validated['event_id']);

        if ($event === null) {
            return response()->json(['error' => 'event_not_found'], 404);
        }

        if (($validated['business_id'] ?? null) !== null && $validated['business_id'] !== $event->business_id) {
            return response()->json(['error' => 'business_mismatch'], 422);
        }

        $mode = $validated['mode'] ?? 'full_text';

        // Vector-alone retrieval requires the STORY-021 vector retriever;
        // fail closed instead of silently pretending to be vector search.
        // Hybrid degrades to full-text with diagnostics (STORY-022 AC-03).
        if (! $retrieval->supportsMode($mode)) {
            return response()->json(['error' => 'mode_not_supported', 'mode' => $mode], 422);
        }

        // 'mixed'/'unknown' mean no single-language filter; relevance and the
        // evidence threshold decide (FAQ-005 stays fail-closed below it).
        $language = in_array($validated['language'] ?? null, ['en', 'ms'], true)
            ? $validated['language']
            : null;

        $outcome = $retrieval->search(
            businessId: (string) $event->business_id,
            query: $validated['query'],
            language: $language,
            limit: isset($validated['limit']) ? (int) $validated['limit'] : null,
            mode: $mode,
        );

        return response()->json($outcome->toArray());
    }

    private function findEvent(string $eventId): ?InboundEvent
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $eventId) === 1) {
            return InboundEvent::query()->where('id', $eventId)->first();
        }

        return InboundEvent::query()->where('provider_event_id', $eventId)->first();
    }
}
