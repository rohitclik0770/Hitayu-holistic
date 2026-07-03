<?php

namespace App\Http\Requests;

use App\Models\Lead;
use App\Models\ProductVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'source' => ['required', Rule::in(array_keys(Lead::SOURCES))],
            'source_reference' => ['nullable', 'string', 'max:255'],
            'lead_type' => ['required', Rule::in(['inquiry', 'product_buying'])],
            'customer_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'product_id' => ['nullable', 'required_if:lead_type,product_buying', 'integer', 'exists:products,id'],
            'product_variant_id' => ['nullable', 'required_if:lead_type,product_buying', 'integer', 'exists:product_variants,id'],
            'product_name' => ['nullable', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:100'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'followup_at' => ['nullable', 'date'],
            'last_remark' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('product_id') || ! $this->filled('product_variant_id')) {
                return;
            }

            $variantBelongsToProduct = ProductVariant::query()
                ->with('product')
                ->whereKey($this->integer('product_variant_id'))
                ->where('product_id', $this->integer('product_id'))
                ->first();

            if (! $variantBelongsToProduct) {
                $validator->errors()->add('product_variant_id', 'The selected variant does not belong to the selected product.');

                return;
            }

            if (! $this->variantAvailableForSale($variantBelongsToProduct)) {
                $validator->errors()->add('product_variant_id', 'The selected product variant is not available for sale.');
            }
        });
    }

    private function variantAvailableForSale(ProductVariant $variant): bool
    {
        return $variant->product?->status === 'active'
            && (int) data_get($variant->meta, 'quantity_available', 0) > 0
            && ! in_array(data_get($variant->meta, 'available_for_sale', true), [false, 0, '0', 'false'], true);
    }
}
