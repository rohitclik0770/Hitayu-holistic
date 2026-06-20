<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LeadActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['convert', 'payment_link', 'pay_later', 'partial_payment', 'follow_up', 'reminder', 'complete_followup', 'reject', 'cancel', 'reassign', 'note'])],
            'assigned_to' => ['nullable', 'required_if:action,reassign', 'integer', 'exists:users,id'],
            'followup_at' => ['nullable', 'required_if:action,follow_up,reminder', 'date'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['required', 'string', 'max:2000'],
        ];
    }
}
