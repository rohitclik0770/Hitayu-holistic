<?php

namespace App\Services;

use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Models\WebhookLog;
use Illuminate\Support\Arr;

class ShopifyInventoryLevelWebhookService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function sync(array $payload, WebhookLog $webhookLog): ?ProductVariant
    {
        $inventoryItemId = $this->stringValue(Arr::get($payload, 'inventory_item_id'));

        if ($inventoryItemId === '' || ! is_numeric(Arr::get($payload, 'available'))) {
            $webhookLog->update([
                'status' => 'skipped',
                'processed_at' => now(),
                'error_message' => 'Shopify inventory payload did not include inventory_item_id and available stock.',
            ]);

            return null;
        }

        $variant = $this->variantForInventoryItem($inventoryItemId);

        if (! $variant instanceof ProductVariant) {
            $webhookLog->update([
                'status' => 'skipped',
                'processed_at' => now(),
                'error_message' => 'No product variant matched Shopify inventory item '.$inventoryItemId.'.',
            ]);

            return null;
        }

        $warehouse = $this->warehouse($payload, $webhookLog);

        app(InventoryStockService::class)->setVariantStockFromWebhook(
            $variant,
            (int) Arr::get($payload, 'available'),
            $webhookLog,
            $payload,
            $warehouse,
        );

        $this->writeInventoryLevelMeta($variant, $payload);

        $webhookLog->update(['status' => 'processed', 'processed_at' => now()]);

        return $variant->refresh();
    }

    private function variantForInventoryItem(string $inventoryItemId): ?ProductVariant
    {
        $variant = ProductVariant::query()
            ->where('meta->inventory_item_id', $inventoryItemId)
            ->first();

        if ($variant instanceof ProductVariant) {
            return $variant;
        }

        return ProductVariant::query()
            ->where('meta->inventory_item_id', (int) $inventoryItemId)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeInventoryLevelMeta(ProductVariant $variant, array $payload): void
    {
        $variant->refresh();
        $meta = is_array($variant->meta) ? $variant->meta : [];
        $meta['inventory_level'] = [
            'location_id' => Arr::get($payload, 'location_id'),
            'available' => Arr::get($payload, 'available'),
        ];

        $variant->forceFill(['meta' => $meta])->save();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function warehouse(array $payload, WebhookLog $webhookLog): ?Warehouse
    {
        $locationId = $this->stringValue(Arr::get($payload, 'location_id'));

        if ($locationId === '') {
            return null;
        }

        return Warehouse::query()->firstOrCreate(
            [
                'shopify_location_id' => $locationId,
                'channel_id' => $webhookLog->channel_id,
            ],
            [
                'name' => 'Shopify Location '.$locationId,
                'code' => 'SHOPIFY-LOC-'.$locationId,
                'source' => 'shopify',
                'is_active' => true,
                'raw_payload' => $payload,
            ],
        );
    }

    private function stringValue(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
