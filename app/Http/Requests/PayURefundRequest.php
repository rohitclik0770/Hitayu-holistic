<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PayURefundRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1'],
            'confirmation' => ['required', 'string', 'max:40'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function amount(): float
    {
        return round((float) $this->input('amount'), 2);
    }

    public function confirmation(): string
    {
        return trim((string) $this->input('confirmation'));
    }

    public function remarks(?string $fallback = null): string
    {
        $remarks = trim((string) $this->input('remarks'));

        return $remarks !== '' ? $remarks : ($fallback ?? 'PayU refund requested from CRM.');
    }
}
