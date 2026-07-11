<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;

class IvrCallPageOptionsService
{
    public function productCatalog(): array
    {
        $defaultGstRate = $this->defaultGstRate();
        $defaultTaxIncluded = $this->defaultTaxIncluded();

        return Product::query()
            ->with(['variants' => fn ($query) => $query->orderBy('name')->orderBy('id')])
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(function (Product $product) use ($defaultGstRate, $defaultTaxIncluded): array {
                $variants = $product->variants
                    ->filter(fn (ProductVariant $variant): bool => $this->variantAvailableForSale($variant))
                    ->map(fn (ProductVariant $variant): array => [
                        'id' => $variant->id,
                        'name' => $variant->name ?: 'Default variant',
                        'sku' => $variant->sku ?: $product->sku,
                        'price' => (float) $variant->price,
                        'quantity' => (int) data_get($variant->meta, 'quantity_available', 0),
                        'available' => true,
                        'gst_rate' => (float) ($variant->gst_rate ?? $product->gst_rate ?? $defaultGstRate),
                        'tax_included' => (bool) ($variant->tax_included ?? $product->tax_included ?? $defaultTaxIncluded),
                    ])
                    ->values()
                    ->all();

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'status' => $product->status,
                    'variants' => $variants,
                ];
            })
            ->filter(fn (array $product): bool => $product['variants'] !== [])
            ->values()
            ->all();
    }

    public function customerOptions(): array
    {
        return Customer::query()
            ->with(['addresses' => fn ($query) => $query->latest('id')])
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'name', 'email', 'phone', 'alternate_phone'])
            ->map(fn (Customer $customer): array => $this->customerOption($customer))
            ->values()
            ->all();
    }

    public function searchCustomers(string $term, int $limit = 20): array
    {
        $term = trim($term);
        $digits = preg_replace('/\D+/', '', $term) ?: '';

        if (mb_strlen($term) < 2 && mb_strlen($digits) < 2) {
            return [];
        }

        return Customer::query()
            ->with(['addresses' => fn ($query) => $query->latest('id')])
            ->where(function (Builder $query) use ($term, $digits): void {
                $query
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('alternate_phone', 'like', "%{$term}%")
                    ->orWhereHas('orders', fn (Builder $order): Builder => $order->where('order_number', 'like', "%{$term}%"));

                if ($digits !== '') {
                    $query
                        ->orWhere('phone', 'like', "%{$digits}%")
                        ->orWhere('alternate_phone', 'like', "%{$digits}%");
                }
            })
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'email', 'phone', 'alternate_phone'])
            ->map(fn (Customer $customer): array => $this->customerOption($customer))
            ->values()
            ->all();
    }

    private function customerOption(Customer $customer): array
    {
        $address = $customer->addresses->first();

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'alternate_phone' => $customer->alternate_phone,
            'address' => $address ? [
                'address1' => $address->address1,
                'address2' => $address->address2,
                'city' => $address->city,
                'state' => $address->state,
                'pincode' => $address->pincode,
            ] : null,
        ];
    }

    private function variantAvailableForSale(ProductVariant $variant): bool
    {
        return (int) data_get($variant->meta, 'quantity_available', 0) > 0
            && ! in_array(data_get($variant->meta, 'available_for_sale', true), [false, 0, '0', 'false'], true);
    }

    private function defaultGstRate(): float
    {
        return (float) app(IntegrationSettingsService::class)->value('product_catalog', 'default_gst_rate', '0');
    }

    private function defaultTaxIncluded(): bool
    {
        return app(IntegrationSettingsService::class)->value('product_catalog', 'default_tax_included', 'excluded') === 'included';
    }
}
