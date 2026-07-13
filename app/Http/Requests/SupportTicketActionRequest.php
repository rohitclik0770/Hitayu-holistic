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
            'action' => ['required', Rule::in(['follow_up', 'reminder', 'complete_followup', 'reassign', 'status', 'resolve', 'close', 'note', 'update_customer'])],
            'assigned_to' => ['nullable', 'required_if:action,reassign', 'integer', 'exists:users,id'],
            'status' => ['nullable', 'required_if:action,status', Rule::in(array_keys(SupportTicket::STATUSES))],
            'followup_at' => ['nullable', 'required_if:action,follow_up,reminder', 'date'],
            'customer_name' => ['nullable', 'required_if:action,update_customer', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'remarks' => ['nullable', 'required_unless:action,update_customer', 'string', 'max:2000'],
        ];
    }
}
