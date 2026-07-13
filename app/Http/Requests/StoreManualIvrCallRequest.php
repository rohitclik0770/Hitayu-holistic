<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreManualIvrCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('customer_id') && ! $this->filled('customer_phone')) {
                $validator->errors()->add('customer_phone', 'Select a customer or enter a phone number for the manual call.');
            }

            if ($this->filled('customer_phone') && strlen(preg_replace('/\D+/', '', (string) $this->input('customer_phone'))) < 10) {
                $validator->errors()->add('customer_phone', 'Enter a valid customer phone number.');
            }
        });
    }
}
