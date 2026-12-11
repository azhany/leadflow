<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\FaqEntry;
use App\Models\InboundEvent;
use App\Models\Message;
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

        $historyRows = Message::query()
            ->where('conversation_id', $conversation->getKey())
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(20)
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

    public function faqSearch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_id' => ['required', 'string', 'max:64'],
            'query' => ['required', 'string', 'min:1', 'max:1000'],
            'language' => ['nullable', 'string', 'in:en,ms'],
        ]);

        $event = $this->findEvent($validated['event_id']);

        if ($event === null) {
            return response()->json(['error' => 'event_not_found'], 404);
        }

        $query = FaqEntry::query()->activeApproved($event->business_id, $validated['language'] ?? null);

        $faqs = $query->limit(100)->get()->map(fn (FaqEntry $faq) => [
            'id' => $faq->getKey(),
            'faq_key' => $faq->faq_key,
            'question' => $faq->question,
            'approved_answer' => $faq->approved_answer,
            'language' => $faq->language,
            'version' => $faq->version,
        ])->all();

        return response()->json([
            'schema_version' => 'faq-search/v1',
            'business_id' => $event->business_id,
            'candidates' => $faqs,
        ]);
    }

    private function findEvent(string $eventId): ?InboundEvent
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $eventId) === 1) {
            return InboundEvent::query()->where('id', $eventId)->first();
        }

        return InboundEvent::query()->where('provider_event_id', $eventId)->first();
    }
}
