<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\WebhookLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ShopifyProductImportService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function importPayload(array $payload, ?WebhookLog $webhookLog = null): ?Product
    {
        if (! app(IntegrationSettingsService::class)->enabled('shopify', 'product_inventory_sync_enabled', true)) {
            $webhookLog?->update([
                'status' => 'skipped',
                'processed_at' => now(),
                'error_message' => 'Shopify product sync is disabled.',
            ]);

            return null;
        }

        $channel = $webhookLog?->channel ?: app(EcommerceChannelService::class)->resolveForShopifyPayload($payload, $webhookLog?->headers);

        return DB::transaction(function () use ($payload, $webhookLog, $channel): ?Product {
            if ($webhookLog?->topic === 'products/delete') {
                $product = Product::where('shopify_product_id', $this->shopifyId(Arr::get($payload, 'id')))
                    ->when($channel, fn ($query) => $query->where('channel_id', $channel->id))
                    ->first();

                if ($product) {
                    $product->update(['status' => 'deleted']);
                    $product->delete();
                }

                $webhookLog->update(['status' => 'processed', 'processed_at' => now()]);

                return $product;
            }

            $product = $this->upsertProduct($payload, $channel?->id);

            foreach ($this->arrayList(Arr::get($payload, 'variants', [])) as $variantPayload) {
                $this->upsertVariant($product, $variantPayload, $channel?->id);
            }

            $webhookLog?->update(['status' => 'processed', 'processed_at' => now()]);
            app(ActivityLogService::class)->record('updated', $product, 'Shopify product imported.', [
                'webhook_log_id' => $webhookLog?->id,
            ]);

            return $product;
        });
    }

    /**
     * @param  array<string, mixed>  $node
     */
    public function importGraphqlProduct(array $node): Product
    {
        $payload = [
            'id' => $this->idFromGid($this->stringValue(Arr::get($node, 'id'))),
            'title' => $this->stringValue(Arr::get($node, 'title'), 'Shopify Product'),
            'status' => Arr::get($node, 'availableForSale') === false ? 'draft' : 'active',
            'handle' => $this->nullableString(Arr::get($node, 'handle')),
            'vendor' => $this->nullableString(Arr::get($node, 'vendor')),
            'product_type' => $this->nullableString(Arr::get($node, 'productType')),
            'tags' => Arr::get($node, 'tags', []),
            'description' => $this->nullableString(Arr::get($node, 'description')),
            'featured_image_url' => $this->nullableString(Arr::get($node, 'featuredImage.url')),
            'variants' => array_map(
                fn (array $edge): array => $this->graphqlVariantPayload($this->arrayValue(Arr::get($edge, 'node', []))),
                $this->arrayList(Arr::get($node, 'variants.edges', []))
            ),
        ];

        return $this->importPayload($payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function upsertProduct(array $payload, ?int $channelId = null): Product
    {
        $channelId ??= app(EcommerceChannelService::class)->resolveForShopifyPayload($payload)?->id;
        $identity = ['shopify_product_id' => $this->shopifyId(Arr::get($payload, 'id')), 'channel_id' => $channelId];
        $existingProduct = Product::withTrashed()->where($identity)->first();
        $values = [
            'name' => $this->stringValue(Arr::get($payload, 'title'), 'Shopify Product'),
            'sku' => $this->nullableString(Arr::get($payload, 'variants.0.sku')),
            'handle' => $this->nullableString(Arr::get($payload, 'handle')),
            'vendor' => $this->nullableString(Arr::get($payload, 'vendor')),
            'product_type' => $this->nullableString(Arr::get($payload, 'product_type')),
            'description' => $this->nullableString(Arr::get($payload, 'description')),
            'image_url' => $this->nullableString(Arr::get($payload, 'featured_image_url', Arr::get($payload, 'image.src'))),
            'tags' => $this->stringList(Arr::get($payload, 'tags', [])),
            'status' => strtolower($this->stringValue(Arr::get($payload, 'status'), 'active')),
            'deleted_at' => null,
        ];

        if (($hsnCode = $this->hsnCode($payload)) !== null) {
            $values['hsn_code'] = $hsnCode;
        }

        return Product::withTrashed()->updateOrCreate(
            $identity,
            $values
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function upsertVariant(Product $product, array $payload, ?int $channelId = null): ProductVariant
    {
        $variant = ProductVariant::withTrashed()->firstOrNew([
            'shopify_variant_id' => $this->shopifyId(Arr::get($payload, 'id')),
            'channel_id' => $channelId,
        ]);

        $variant->forceFill([
            'product_id' => $product->id,
            'name' => $this->nullableString(Arr::get($payload, 'title')),
            'sku' => $this->nullableString(Arr::get($payload, 'sku')),
            'hsn_code' => $this->hsnCode($payload) ?: $variant->hsn_code ?: $product->hsn_code,
            'price' => $this->floatValue(Arr::get($payload, 'price.amount', Arr::get($payload, 'price'))),
            'gst_rate' => $this->gstRate($payload) ?? $variant->gst_rate ?? $this->defaultGstRate(),
            'tax_included' => $this->taxIncluded($payload, $variant->tax_included),
            'weight' => $this->nullableFloat(Arr::get($payload, 'weight')),
            'meta' => $this->variantMeta($payload, is_array($variant->meta) ? $variant->meta : []),
            'deleted_at' => null,
        ])->save();

        return $variant;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function variantMeta(array $payload, array $existingMeta = []): array
    {
        $quantity = Arr::get($payload, 'quantity_available', Arr::get($payload, 'quantityAvailable', Arr::get($payload, 'inventory_quantity')));
        $available = data_get($existingMeta, 'quantity_available');

        if (! is_numeric($available) && is_numeric($quantity)) {
            $available = $quantity;
        }

        $meta = array_replace($payload, [
            'quantity_available' => (int) $available,
        ]);

        if (is_numeric($quantity)) {
            $meta['shopify_quantity_available'] = (int) $quantity;
        }

        if (($inventoryItemId = $this->nullableString(Arr::get($payload, 'inventory_item_id'))) !== null) {
            $meta['inventory_item_id'] = $inventoryItemId;
        }

        $hsnCode = $this->hsnCode($payload) ?: $this->nullableString(data_get($existingMeta, 'hsn_code'));

        if ($hsnCode !== null && trim($hsnCode) !== '') {
            $meta['hsn_code'] = $hsnCode;
            $meta['harmonized_system_code'] = $hsnCode;
        }

        return $meta;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function graphqlVariantPayload(array $node): array
    {
        return [
            'id' => $this->idFromGid($this->stringValue(Arr::get($node, 'id'))),
            'title' => $this->nullableString(Arr::get($node, 'title')),
            'sku' => $this->nullableString(Arr::get($node, 'sku')),
            'available_for_sale' => Arr::get($node, 'availableForSale'),
            'quantity_available' => Arr::get($node, 'quantityAvailable'),
            'price' => Arr::get($node, 'price'),
            'harmonized_system_code' => $this->nullableString(Arr::get($node, 'inventoryItem.harmonizedSystemCode')),
            'graphql_payload' => $node,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hsnCode(array $payload): ?string
    {
        foreach ([
            'hsn_code',
            'hsn',
            'harmonized_system_code',
            'inventory_item.harmonized_system_code',
            'inventory_item.country_harmonized_system_codes.0.harmonized_system_code',
            'inventoryItem.harmonizedSystemCode',
            'tax_code',
        ] as $path) {
            $value = $this->nullableString(Arr::get($payload, $path));

            if ($value !== null && trim($value) !== '') {
                return trim($value);
            }
        }

        foreach ($this->arrayList(Arr::get($payload, 'variants', [])) as $variant) {
            $value = $this->hsnCode($variant);

            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function gstRate(array $payload): ?float
    {
        foreach ([
            'gst_rate',
            'tax_percentage',
            'tax.rate',
            'tax_lines.0.rate',
        ] as $path) {
            $value = Arr::get($payload, $path);

            if (is_numeric($value)) {
                $rate = (float) $value;

                return $rate > 0 && $rate <= 1 ? round($rate * 100, 2) : round($rate, 2);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function taxIncluded(array $payload, ?bool $default = null): bool
    {
        $value = Arr::get($payload, 'tax_included', Arr::get($payload, 'taxes_included'));

        if (is_bool($value)) {
            return $value;
        }

        if (is_scalar($value) && trim((string) $value) !== '') {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        if ($default !== null) {
            return $default;
        }

        return app(IntegrationSettingsService::class)->value('product_catalog', 'default_tax_included', 'excluded') === 'included';
    }

    private function defaultGstRate(): ?float
    {
        $value = app(IntegrationSettingsService::class)->value('product_catalog', 'default_gst_rate', '0');

        return is_numeric($value) ? (float) $value : null;
    }

    private function shopifyId(mixed $value): string
    {
        $value = $this->stringValue($value);

        return $this->idFromGid($value) ?: $value;
    }

    private function idFromGid(string $gid): string
    {
        if ($gid === '') {
            return '';
        }

        $parts = explode('/', $gid);

        return (string) end($parts);
    }

    /**
     * @return array<string, mixed>
     */
    private function arrayValue(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $normalized = [];

        foreach ($value as $key => $item) {
            $normalized[(string) $key] = $item;
        }

        return $normalized;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function arrayList(mixed $value): array
    {
        if (! is_iterable($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (is_array($item)) {
                $items[] = $this->arrayValue($item);
            }
        }

        return $items;
    }

    private function stringValue(mixed $value, string $default = ''): string
    {
        if (is_scalar($value)) {
            return (string) $value;
        }

        return $default;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (is_scalar($value)) {
            return array_values(array_filter(array_map('trim', explode(',', (string) $value))));
        }

        if (! is_iterable($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (is_scalar($item)) {
                $items[] = (string) $item;
            }
        }

        return $items;
    }

    private function floatValue(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function nullableFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
