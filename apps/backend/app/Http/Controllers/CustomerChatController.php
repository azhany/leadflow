<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\CustomerSession;
use App\Models\Message;
use App\Services\ConversationService;
use App\Services\Messaging\InboundIngestionService;
use App\Support\TraceContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CustomerChatController extends Controller
{
    public function start(ConversationService $conversations): JsonResponse
    {
        $token = bin2hex(random_bytes(32));
        $session = DB::transaction(function () use ($conversations, $token) {
            $conversation = $conversations->findOrCreateForInbound('webchat-'.Str::uuid(), CustomerSession::CHANNEL);

            return CustomerSession::create([
                'conversation_id' => $conversation->getKey(),
                'token_digest' => hash('sha256', $token),
                'expires_at' => now()->addDay(),
            ]);
        });

        return response()->json([
            'session_id' => $session->getKey(),
            'token' => $token,
            'expires_at' => $session->expires_at->toIso8601String(),
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function send(Request $request, InboundIngestionService $ingestion): JsonResponse
    {
        if (strlen($request->getContent()) > 65536) {
            return response()->json(['error' => 'payload_too_large'], 413);
        }

        if (! $request->isJson()) {
            return response()->json(['error' => 'unsupported_content_type'], 415);
        }

        $data = Validator::make($request->json()->all(), [
            'client_message_id' => ['required', 'uuid'],
            'text' => ['required', 'string', 'max:4000', 'not_regex:/\x00/'],
        ])->validate();

        /** @var CustomerSession $session */
        $session = $request->attributes->get(CustomerSession::class);
        $clientId = strtolower($data['client_message_id']);
        $eventId = 'webchat:'.substr(hash('sha256', $session->getKey().':'.$clientId), 0, 48);
        $result = $ingestion->ingest([
            'channel' => CustomerSession::CHANNEL,
            'received_at' => now()->toIso8601String(),
            'provider_event_id' => $eventId,
            'provider_message_id' => $eventId,
            'message' => ['text' => $data['text'], 'client_message_id' => $clientId],
        ], hash('sha256', $data['text']), (string) $request->attributes->get('trace_id', TraceContext::newTraceId()), $session);

        return response()->json($result, isset($result['error']) ? 409 : 202);
    }

    public function timeline(Request $request): JsonResponse
    {
        $after = (int) ($request->validate(['after' => ['sometimes', 'integer', 'min:0']])['after'] ?? 0);

        /** @var CustomerSession $session */
        $session = $request->attributes->get(CustomerSession::class);
        $conversation = Conversation::query()->findOrFail($session->conversation_id);
        $messages = Message::query()->where('conversation_id', $conversation->getKey())
            ->where('chat_position', '>', $after)->orderBy('chat_position')->limit(50)->get();

        return response()->json([
            'messages' => $messages->map(fn (Message $message) => [
                'id' => $message->getKey(),
                'sender' => $message->direction === 'inbound' ? 'customer' : ($message->metadata['sender'] ?? 'bot'),
                'text' => $message->body,
                'client_message_id' => $message->metadata['client_message_id'] ?? null,
            ])->all(),
            'cursor' => $messages->last()->chat_position ?? $after,
            'status' => $conversation->status->value,
        ])->header('Cache-Control', 'no-store');
    }
}
