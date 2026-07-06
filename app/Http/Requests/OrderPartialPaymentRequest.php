<?php

namespace App\Http\Requests;

use App\Services\OrderCommercialRulesService;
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

            $message = app(OrderCommercialRulesService::class)->validatePartialAmount($order, (float) $this->input('amount'));

            if ($message !== null) {
                $validator->errors()->add('amount', $message);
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
