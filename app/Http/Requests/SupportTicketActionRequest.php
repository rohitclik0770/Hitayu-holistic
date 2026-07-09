<?php

namespace App\Http\Requests;

use App\Models\SupportTicket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SupportTicketActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['follow_up', 'reminder', 'complete_followup', 'reassign', 'status', 'resolve', 'close', 'note'])],
            'assigned_to' => ['nullable', 'required_if:action,reassign', 'integer', 'exists:users,id'],
            'status' => ['nullable', 'required_if:action,status', Rule::in(array_keys(SupportTicket::STATUSES))],
            'followup_at' => ['nullable', 'required_if:action,follow_up,reminder', 'date'],
            'remarks' => ['required', 'string', 'max:2000'],
        ];
    }
}
