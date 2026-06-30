<?php

namespace App\Http\Requests;

use App\Models\ProductVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RecordIvrCallActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'call_intent' => ['required', Rule::in(['order_enquiry', 'complaint', 'place_order'])],
            'action' => ['required', Rule::in(['order_enquiry', 'complaint', 'pay_now', 'partial_payment', 'pay_later', 'follow_up', 'cancel'])],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'lead_type' => ['required', Rule::in(['inquiry', 'product_buying'])],
            'product_id' => ['nullable', 'required_if:lead_type,product_buying', 'integer', 'exists:products,id'],
            'product_variant_id' => ['nullable', 'required_if:lead_type,product_buying', 'integer', 'exists:product_variants,id'],
            'product_name' => ['nullable', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:100'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'amount' => ['nullable', 'numeric', 'min:1'],
            'address1' => ['nullable', 'string', 'max:255'],
            'address2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:20'],
            'followup_at' => ['nullable', 'date'],
            'remarks' => ['required', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('product_id') || ! $this->filled('product_variant_id')) {
                return;
            }

            $variantBelongsToProduct = ProductVariant::query()
                ->whereKey($this->integer('product_variant_id'))
                ->where('product_id', $this->integer('product_id'))
                ->exists();

            if (! $variantBelongsToProduct) {
                $validator->errors()->add('product_variant_id', 'The selected variant does not belong to the selected product.');
            }
        });
    }
}
