<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HandoffActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'expected_conversation_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
