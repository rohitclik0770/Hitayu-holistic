<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return user_can('inventory.purchase_return.add');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', 'integer', 'exists:vendors,id'],
            'mrn_id' => ['required', 'integer', 'exists:mrns,id'],
            'return_date' => ['required', 'date'],
            'remarks' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.mrn_item_id' => ['required', 'integer', 'exists:mrn_items,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ];
    }
}
