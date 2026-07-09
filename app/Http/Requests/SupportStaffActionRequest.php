<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SupportStaffActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['toggle_availability', 'update', 'remove'])],
            'ivr_number' => ['nullable', 'string', 'max:30'],
            'department' => ['nullable', 'string', 'max:255'],
            'max_open_tickets' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
