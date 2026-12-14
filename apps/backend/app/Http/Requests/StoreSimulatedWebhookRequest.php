<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreSimulatedWebhookRequest extends FormRequest
{
    public const MAX_BODY_BYTES = 65536;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (strlen($this->getContent()) > self::MAX_BODY_BYTES) {
            throw new HttpResponseException(
                response()->json(['error' => 'payload_too_large'], 413)
            );
        }
    }

    public function rules(): array
    {
        return [
            'schema_version' => ['required', 'string', 'in:webhook-event/v1'],
            'provider_event_id' => ['required', 'string', 'min:8', 'max:128', 'not_regex:/^webchat:/', 'regex:/^[A-Za-z0-9_.:-]+$/'],
            'provider_message_id' => ['required', 'string', 'min:1', 'max:128', 'not_regex:/^webchat:/', 'regex:/^[A-Za-z0-9_.:-]+$/'],
            'channel' => ['required', 'string', 'in:simulated_whatsapp,simulated_messenger,simulated_instagram'],
            'received_at' => ['required', 'date'],
            'trace_id' => ['sometimes', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9_.:-]+$/'],
            'conversation.customer_ref' => ['required', 'string', 'min:3', 'max:64', 'not_regex:/^webchat-/', 'regex:/^[A-Za-z0-9+_-]+$/'],
            'message.text' => ['required', 'string', 'min:1', 'max:4000'],
            'message.language' => ['sometimes', 'string', 'in:en,ms,mixed,unknown'],
            'message.content_type' => ['sometimes', 'string', 'in:text'],
        ];
    }
}
