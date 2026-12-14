<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Services\SalesReplyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesReplyController extends Controller
{
    public function send(string $conversationId, Request $request, SalesReplyService $replies): JsonResponse
    {
        $data = $request->validate([
            'client_message_id' => ['required', 'uuid'],
            'expected_conversation_version' => ['required', 'integer', 'min:1'],
            'text' => ['required', 'string', 'max:4000', 'not_regex:/\x00/'],
        ]);

        return response()->json($replies->reply(
            $conversationId,
            $request->user(),
            (int) $data['expected_conversation_version'],
            $data['client_message_id'],
            $data['text'],
        ), 202);
    }

    public function retry(string $conversationId, string $messageId, Request $request, SalesReplyService $replies): JsonResponse
    {
        return response()->json($replies->retry($conversationId, $messageId, $request->user()), 202);
    }
}
