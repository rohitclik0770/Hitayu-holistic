<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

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

    public function customerOptions(StaffDataScopeService $staffDataScope): array
    {
        $visibleUserIds = $staffDataScope->visibleUserIds(Auth::user());

        return Customer::query()
            ->with(['addresses' => fn ($query) => $query->latest('id')])
            ->when(! $staffDataScope->canViewAll(Auth::user()), function (Builder $query) use ($visibleUserIds): void {
                $query->where(function (Builder $query) use ($visibleUserIds): void {
                    $query
                        ->whereHas('orders', fn (Builder $order): Builder => $order->whereIn('orders.assigned_to', $visibleUserIds))
                        ->orWhereHas('orders.ivrCalls', fn (Builder $call): Builder => $call->whereIn('ivr_calls.assigned_to', $visibleUserIds));
                });
            })
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'name', 'email', 'phone', 'alternate_phone'])
            ->map(fn (Customer $customer): array => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'alternate_phone' => $customer->alternate_phone,
                'address' => $customer->addresses->first() ? [
                    'address1' => $customer->addresses->first()->address1,
                    'address2' => $customer->addresses->first()->address2,
                    'city' => $customer->addresses->first()->city,
                    'state' => $customer->addresses->first()->state,
                    'pincode' => $customer->addresses->first()->pincode,
                ] : null,
            ])
            ->values()
            ->all();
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
