<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreIvrAgentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'executive_number' => ['nullable', 'string', 'max:30'],
            'priority' => ['required', 'integer', 'min:1', 'max:999'],
            'max_open_calls' => ['required', 'integer', 'min:1', 'max:1000'],
            'is_available' => ['nullable', 'boolean'],
        ];
    }
}
