<?php

namespace App\Http\Requests;

use App\Services\ActionProposal;
use Illuminate\Foundation\Http\FormRequest;

class ActionCommitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'source_event_id' => ['required', 'string', 'max:64'],
            'expected_conversation_version' => ['nullable', 'integer', 'min:1'],
            'action' => ['required', 'string', 'in:'.ActionProposal::SEND_FAQ_REPLY.','.ActionProposal::CREATE_HANDOFF.','.ActionProposal::RECORD_IGNORED],
            'reason' => ['nullable', 'string', 'max:64'],
            'faq_key' => ['nullable', 'string', 'max:128'],
            'faq_entry_id' => ['nullable', 'string', 'max:64'],
            'faq_version' => ['nullable', 'integer', 'min:1'],
            'summary' => ['nullable', 'string', 'max:4000'],
            'suggested_next_action' => ['nullable', 'string', 'max:1000'],
            'model' => ['nullable', 'string', 'max:128'],
            'provider' => ['nullable', 'string', 'max:64'],
            'policy_version' => ['nullable', 'string', 'max:64'],
            'score' => ['nullable', 'numeric', 'between:0,1'],
            'answers' => ['nullable', 'array'],
            'decision' => ['nullable', 'array'],
            'decision.requested_model' => ['nullable', 'string', 'max:128'],
            'decision.returned_model' => ['nullable', 'string', 'max:128'],
            'decision.provider' => ['nullable', 'string', 'max:64'],
            'decision.request_id' => ['nullable', 'string', 'max:128'],
            'decision.schema_version' => ['nullable', 'string', 'max:64'],
            'decision.latency_ms' => ['nullable', 'integer', 'min:0'],
            'decision.input_tokens' => ['nullable', 'integer', 'min:0'],
            'decision.output_tokens' => ['nullable', 'integer', 'min:0'],
            'decision.cost' => ['nullable', 'numeric', 'min:0'],
            'decision.answers' => ['nullable', 'array'],
        ];
    }
}
