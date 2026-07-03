<?php

namespace App\Services;

use App\Models\Warehouse;
use App\Models\WebhookLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class ShopifyLocationWebhookService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function sync(array $payload, WebhookLog $webhookLog): ?Warehouse
    {
        $locationId = $this->stringValue(Arr::get($payload, 'id'));

        if ($locationId === '') {
            $webhookLog->update(['status' => 'skipped', 'processed_at' => now(), 'error_message' => 'Shopify location payload did not include an id.']);

            return null;
        }

        $topic = (string) $webhookLog->topic;

        if (in_array($topic, ['locations/deactivate', 'locations/activate'], true)) {
            $warehouse = Warehouse::query()
                ->where('source', 'shopify')
                ->where('shopify_location_id', $locationId)
                ->when($webhookLog->channel_id, fn ($query, int $channelId) => $query->where('channel_id', $channelId))
                ->first();

            if (! $warehouse instanceof Warehouse) {
                $warehouse = $this->upsertWarehouse($payload, $webhookLog, $topic === 'locations/activate');
            } else {
                $warehouse->forceFill([
                    'is_active' => $topic === 'locations/activate',
                    'raw_payload' => $payload,
                ])->save();
            }

            $webhookLog->update(['status' => 'processed', 'processed_at' => now()]);

            return $warehouse;
        }

        $warehouse = $this->upsertWarehouse($payload, $webhookLog, (bool) Arr::get($payload, 'active', true));
        $webhookLog->update(['status' => 'processed', 'processed_at' => now()]);

        return $warehouse;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function upsertWarehouse(array $payload, WebhookLog $webhookLog, bool $active): Warehouse
    {
        $locationId = $this->stringValue(Arr::get($payload, 'id'));
        $name = $this->stringValue(Arr::get($payload, 'name'), 'Shopify Location '.$locationId);
        $address = implode(', ', array_filter([
            $this->stringValue(Arr::get($payload, 'address1')),
            $this->stringValue(Arr::get($payload, 'address2')),
            $this->stringValue(Arr::get($payload, 'city')),
            $this->stringValue(Arr::get($payload, 'province')),
        ]));

        return Warehouse::query()->updateOrCreate(
            [
                'shopify_location_id' => $locationId,
                'channel_id' => $webhookLog->channel_id,
            ],
            [
                'name' => $name !== '' ? $name : 'Shopify Location '.$locationId,
                'code' => $this->warehouseCode($webhookLog, $locationId),
                'pickup_location' => $address !== '' ? $address : null,
                'pincode' => $this->nullableString(Arr::get($payload, 'zip')),
                'source' => 'shopify',
                'is_active' => $active,
                'raw_payload' => $payload,
            ]
        );
    }

    private function warehouseCode(WebhookLog $webhookLog, string $locationId): string
    {
        $channelCode = $webhookLog->channel?->code ?: 'shopify';
        $base = strtoupper(substr(Str::slug($channelCode) ?: 'SHOPIFY', 0, 32));

        return $base.'-LOC-'.$locationId;
    }

    private function stringValue(mixed $value, string $default = ''): string
    {
        return is_scalar($value) ? trim((string) $value) : $default;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = $this->stringValue($value);

        return $value !== '' ? $value : null;
    }
}
