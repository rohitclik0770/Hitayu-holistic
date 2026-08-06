<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStockAuditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return user_can(['inventory.stock_audit', 'inventory.manage']);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['array'],
            'items.*.counted_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
