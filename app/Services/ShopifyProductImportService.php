<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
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
                'error_message' => 'Shopify product and inventory sync is disabled.',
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
     * @param  array<string, mixed>  $payload
     */
    public function importInventoryPayload(array $payload, ?WebhookLog $webhookLog = null): ?ProductVariant
    {
        if (! app(IntegrationSettingsService::class)->enabled('shopify', 'product_inventory_sync_enabled', true)) {
            $webhookLog?->update([
                'status' => 'skipped',
                'processed_at' => now(),
                'error_message' => 'Shopify product and inventory sync is disabled.',
            ]);

            return null;
        }

        $inventoryItemId = $this->nullableString(Arr::get($payload, 'inventory_item_id'));

        if ($inventoryItemId === null) {
            $webhookLog?->update(['status' => 'skipped', 'processed_at' => now()]);

            return null;
        }

        $variant = ProductVariant::query()
            ->with(['channel', 'product.channel'])
            ->where(function ($query) use ($inventoryItemId): void {
                $query->where('meta->inventory_item_id', $inventoryItemId)
                    ->orWhere('meta->inventory_item_id', (int) $inventoryItemId);
            })
            ->when($webhookLog?->channel_id, fn ($query, int $channelId) => $query->where('channel_id', $channelId))
            ->orderByRaw('channel_id IS NULL')
            ->first();

        if (! $variant instanceof ProductVariant) {
            $webhookLog?->update(['status' => 'skipped', 'processed_at' => now()]);

            return null;
        }

        $meta = is_array($variant->meta) ? $variant->meta : [];
        $meta['inventory_item_id'] = $inventoryItemId;

        $meta['inventory_level'] = $payload;
        $variant->update(['meta' => $meta]);

        if (is_numeric(Arr::get($payload, 'available'))) {
            app(InventoryStockService::class)->setVariantStockFromWebhook(
                $variant->refresh(),
                (int) Arr::get($payload, 'available'),
                $webhookLog,
                $payload,
                $this->warehouseForInventoryPayload($payload, $webhookLog, $variant->refresh())
            );
        }

        $webhookLog?->update(['status' => 'processed', 'processed_at' => now()]);

        return $variant;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function warehouseForInventoryPayload(array $payload, ?WebhookLog $webhookLog, ProductVariant $variant): ?Warehouse
    {
        $locationId = $this->nullableString(Arr::get($payload, 'location_id'));

        if ($locationId === null) {
            return null;
        }

        $channel = $webhookLog?->channel ?: $variant->channel ?: $variant->product?->channel;
        $code = $channel?->id ? $this->warehouseCode((string) $channel->code, $locationId) : 'SHOPIFY-'.$locationId;

        $warehouse = Warehouse::query()
            ->where('shopify_location_id', $locationId)
            ->where('channel_id', $channel?->id)
            ->first();

        if ($warehouse instanceof Warehouse) {
            $warehouse->forceFill([
                'source' => 'shopify',
                'is_active' => true,
                'raw_payload' => $payload,
            ])->save();
        } else {
            $warehouse = Warehouse::query()->create([
                'shopify_location_id' => $locationId,
                'channel_id' => $channel?->id,
                'name' => 'Shopify Location '.$locationId,
                'code' => $code,
                'source' => 'shopify',
                'is_active' => true,
                'raw_payload' => $payload,
            ]);
        }

        $this->mergeUnassignedLocationDuplicate($variant, $warehouse, $locationId);

        return $warehouse;
    }

    private function mergeUnassignedLocationDuplicate(ProductVariant $variant, Warehouse $warehouse, string $locationId): void
    {
        if (! $warehouse->channel_id) {
            return;
        }

        $duplicates = Warehouse::query()
            ->where('shopify_location_id', $locationId)
            ->whereNull('channel_id')
            ->whereKeyNot($warehouse->id)
            ->get();

        foreach ($duplicates as $duplicate) {
            $duplicateStock = WarehouseStock::query()
                ->where('warehouse_id', $duplicate->id)
                ->where('product_variant_id', $variant->id)
                ->first();

            if ($duplicateStock instanceof WarehouseStock) {
                $targetExists = WarehouseStock::query()
                    ->where('warehouse_id', $warehouse->id)
                    ->where('product_variant_id', $variant->id)
                    ->exists();

                if ($targetExists) {
                    $duplicateStock->delete();
                } else {
                    $duplicateStock->forceFill(['warehouse_id' => $warehouse->id])->save();
                }
            }

            if (! $duplicate->stocks()->exists()) {
                $duplicate->delete();
            }
        }
    }

    private function warehouseCode(string $channelCode, string $locationId): string
    {
        return strtoupper(substr(preg_replace('/[^A-Za-z0-9]+/', '-', $channelCode) ?: 'SHOPIFY', 0, 32).'-LOC-'.$locationId);
    }

    /**
     * @param  array<string, mixed>  $node
     */
    public function importGraphqlProduct(array $node): Product
    {
        $payload = [
            'id' => $this->idFromGid($this->stringValue(Arr::get($node, 'id'))),
            'title' => $this->stringValue(Arr::get($node, 'title'), 'Shopify Product'),
            'status' => Arr::get($node, 'availableForSale') === false ? 'unavailable' : 'active',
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

        return Product::withTrashed()->updateOrCreate(
            ['shopify_product_id' => $this->shopifyId(Arr::get($payload, 'id')), 'channel_id' => $channelId],
            [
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
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function upsertVariant(Product $product, array $payload, ?int $channelId = null): ProductVariant
    {
        return ProductVariant::withTrashed()->updateOrCreate(
            ['shopify_variant_id' => $this->shopifyId(Arr::get($payload, 'id')), 'channel_id' => $channelId],
            [
                'product_id' => $product->id,
                'name' => $this->nullableString(Arr::get($payload, 'title')),
                'sku' => $this->nullableString(Arr::get($payload, 'sku')),
                'price' => $this->floatValue(Arr::get($payload, 'price.amount', Arr::get($payload, 'price'))),
                'weight' => $this->nullableFloat(Arr::get($payload, 'weight')),
                'meta' => $this->variantMeta($payload),
                'deleted_at' => null,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function variantMeta(array $payload): array
    {
        $meta = $payload;
        $quantity = Arr::get($payload, 'quantity_available', Arr::get($payload, 'quantityAvailable', Arr::get($payload, 'inventory_quantity')));

        if (is_numeric($quantity)) {
            $meta['quantity_available'] = (int) $quantity;
        }

        if (($inventoryItemId = $this->nullableString(Arr::get($payload, 'inventory_item_id'))) !== null) {
            $meta['inventory_item_id'] = $inventoryItemId;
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
            'graphql_payload' => $node,
        ];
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
