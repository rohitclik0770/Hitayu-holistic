<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return user_can('settings.integrations');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:120'],
            'hsn_code' => ['nullable', 'string', 'max:40'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'product_type' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:active,draft,deleted'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'description' => ['nullable', 'string'],
            'variants' => ['nullable', 'array'],
            'variants.*.id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'variants.*.name' => ['nullable', 'string', 'max:255'],
            'variants.*.sku' => ['nullable', 'string', 'max:120'],
            'variants.*.hsn_code' => ['nullable', 'string', 'max:40'],
            'variants.*.price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'variants.*.tax_included' => ['nullable', 'boolean'],
            'variants.*.weight' => ['nullable', 'numeric', 'min:0'],
            'variants.*.remove' => ['nullable', 'boolean'],
        ];
    }
}
