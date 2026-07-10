<?php

namespace App\Http\Requests;

use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\OrderCommercialRulesService;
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
            'action' => ['required', Rule::in(['pay_now', 'partial_payment', 'pay_later', 'follow_up', 'cancel', 'cancel_follow_up'])],
            'followup_action_id' => ['nullable', 'integer', 'exists:ivr_call_actions,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'customer_alternate_phone' => ['nullable', 'string', 'max:30'],
            'order_mode' => ['nullable', Rule::in(['existing', 'new'])],
            'order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'lead_type' => ['required', Rule::in(['inquiry', 'product_buying'])],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'product_name' => ['nullable', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:100'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'product_items' => ['nullable', 'array'],
            'product_items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'product_items.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'product_items.*.product_name' => ['nullable', 'string', 'max:255'],
            'product_items.*.sku' => ['nullable', 'string', 'max:100'],
            'product_items.*.quantity' => ['nullable', 'integer', 'min:1'],
            'product_items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'product_items.*.discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'amount' => ['nullable', 'numeric'],
            'address1' => ['nullable', 'string', 'max:255'],
            'address2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:20'],
            'followup_at' => ['nullable', 'required_if:action,follow_up', 'date'],
            'remarks' => ['required', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('lead_type') === 'product_buying' && ! $this->hasValidProductItem()) {
                $validator->errors()->add('product_items', 'Add at least one product for a product buying lead.');
            }

            if ($this->input('action') === 'partial_payment' && (! $this->filled('amount') || (float) $this->input('amount') <= 0)) {
                $validator->errors()->add('amount', 'Enter the partial payment amount.');
            }

            if ($this->input('action') === 'partial_payment' && $this->filled('amount') && $this->resolvedOrder()) {
                $message = app(OrderCommercialRulesService::class)->validatePartialAmount($this->resolvedOrder(), (float) $this->input('amount'));

                if ($message !== null) {
                    $validator->errors()->add('amount', $message);
                }
            }

            if (in_array($this->input('action'), ['pay_now', 'partial_payment'], true) && ! $this->filled('customer_phone') && ! $this->filled('customer_email')) {
                $validator->errors()->add('customer_phone', 'Phone or email is required to send a payment link.');
            }

            if ($this->createsOrderForDelivery()) {
                foreach ([
                    'customer_name' => 'Customer name is required before creating an IVR order.',
                    'customer_phone' => 'Customer phone is required before creating an IVR order.',
                    'address1' => 'Delivery address is required before creating an IVR order.',
                    'city' => 'Delivery city is required before creating an IVR order.',
                    'state' => 'Delivery state is required before creating an IVR order.',
                    'pincode' => 'Delivery PIN code is required before creating an IVR order.',
                ] as $field => $message) {
                    if (! $this->filled($field)) {
                        $validator->errors()->add($field, $message);
                    }
                }

                if ($this->filled('customer_phone') && strlen(preg_replace('/\D+/', '', (string) $this->input('customer_phone'))) < 10) {
                    $validator->errors()->add('customer_phone', 'Enter a valid customer phone number.');
                }

                if ($this->filled('customer_alternate_phone') && strlen(preg_replace('/\D+/', '', (string) $this->input('customer_alternate_phone'))) < 10) {
                    $validator->errors()->add('customer_alternate_phone', 'Enter a valid alternate phone number.');
                }

                if ($this->filled('pincode') && ! preg_match('/^\d{6}$/', preg_replace('/\D+/', '', (string) $this->input('pincode')) ?: '')) {
                    $validator->errors()->add('pincode', 'Enter a valid 6-digit delivery PIN code.');
                }
            }

            $items = $this->normalizedProductItems();

            foreach ($items as $index => $item) {
                if (empty($item['product_id']) || empty($item['product_variant_id'])) {
                    continue;
                }

                $variantBelongsToProduct = ProductVariant::query()
                    ->with('product')
                    ->whereKey((int) $item['product_variant_id'])
                    ->where('product_id', (int) $item['product_id'])
                    ->first();

                if (! $variantBelongsToProduct) {
                    $validator->errors()->add("product_items.{$index}.product_variant_id", 'The selected variant does not belong to the selected product.');

                    continue;
                }

                if (! $this->variantAvailableForSale($variantBelongsToProduct)) {
                    $validator->errors()->add("product_items.{$index}.product_variant_id", 'The selected product variant is not available for sale.');
                }
            }
        });
    }

    private function resolvedOrder(): ?Order
    {
        $call = $this->route('ivrCall');

        if (($this->input('order_mode') ?? 'existing') === 'new') {
            return null;
        }

        if ($this->filled('order_id')) {
            return Order::query()->where('customer_id', $call?->customer_id)->find($this->input('order_id')) ?: $call?->order;
        }

        return $call?->order;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalizedProductItems(): array
    {
        $items = $this->input('product_items', []);

        if (! is_array($items) || $items === []) {
            $items = [[
                'product_id' => $this->input('product_id'),
                'product_variant_id' => $this->input('product_variant_id'),
                'product_name' => $this->input('product_name'),
                'sku' => $this->input('sku'),
                'quantity' => $this->input('quantity'),
                'unit_price' => $this->input('unit_price'),
            ]];
        }

        return array_values(array_filter($items, fn (mixed $item): bool => is_array($item) && (
            filled($item['product_id'] ?? null)
            || filled($item['product_variant_id'] ?? null)
            || filled($item['product_name'] ?? null)
        )));
    }

    private function hasValidProductItem(): bool
    {
        foreach ($this->normalizedProductItems() as $item) {
            if (filled($item['product_id'] ?? null) && filled($item['product_variant_id'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private function createsOrderForDelivery(): bool
    {
        return in_array($this->input('action'), ['pay_now', 'partial_payment', 'pay_later'], true);
    }

    private function variantAvailableForSale(ProductVariant $variant): bool
    {
        return $variant->product?->status === 'active'
            && (int) data_get($variant->meta, 'quantity_available', 0) > 0
            && ! in_array(data_get($variant->meta, 'available_for_sale', true), [false, 0, '0', 'false'], true);
    }
}
