<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class OrderPartialPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $order = $this->route('order');

            if (! $order || ! $this->filled('amount')) {
                return;
            }

            if ((float) $this->input('amount') >= (float) $order->grand_total) {
                $validator->errors()->add('amount', 'Partial payment amount must be less than the order total.');
            }
        });
    }

    public function amount(): float
    {
        return (float) $this->validated('amount');
    }

    public function remarks(string $default): string
    {
        return $this->validated('remarks') ?: $default;
    }
}
