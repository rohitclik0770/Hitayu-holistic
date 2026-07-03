<?php

namespace App\Services;

use App\Models\EcommerceChannel;
use App\Models\Warehouse;
use Illuminate\Support\Arr;
use RuntimeException;
use Throwable;

class ShopifyWarehouseSyncService
{
    public function __construct(private readonly ShopifyAdminRestClient $client) {}

    /**
     * @return array{synced: int, channels: int}
     */
    public function sync(?int $channelId = null): array
    {
        $channels = EcommerceChannel::query()
            ->where('provider', 'shopify')
            ->where('is_active', true)
            ->when($channelId, fn ($query, int $channelId) => $query->whereKey($channelId))
            ->whereNotNull('store_domain')
            ->orderBy('name')
            ->get();

        $synced = 0;

        foreach ($channels as $channel) {
            try {
                $response = $this->client->getForDomain((string) $channel->store_domain, 'locations.json');
            } catch (Throwable $exception) {
                throw new RuntimeException(sprintf(
                    'Shopify channel "%s" (%s) could not be synced. Check that this channel uses the same store as SHOPIFY_ADMIN_ACCESS_TOKEN, or deactivate/update the channel store domain. Shopify said: %s',
                    $channel->displayName(),
                    (string) $channel->store_domain,
                    $exception->getMessage()
                ), 0, $exception);
            }

            foreach ($this->arrayList(Arr::get($response['body'], 'locations', [])) as $location) {
                $this->upsertWarehouse($channel, $location);
                $synced++;
            }
        }

        return ['synced' => $synced, 'channels' => $channels->count()];
    }

    /**
     * @param  array<string, mixed>  $location
     */
    private function upsertWarehouse(EcommerceChannel $channel, array $location): Warehouse
    {
        $locationId = $this->stringValue(Arr::get($location, 'id'));
        $name = $this->stringValue(Arr::get($location, 'name'), 'Shopify Location '.$locationId);
        $address = implode(', ', array_filter([
            $this->stringValue(Arr::get($location, 'address1')),
            $this->stringValue(Arr::get($location, 'address2')),
            $this->stringValue(Arr::get($location, 'city')),
            $this->stringValue(Arr::get($location, 'province')),
        ]));

        return Warehouse::query()->updateOrCreate(
            [
                'shopify_location_id' => $locationId,
                'channel_id' => $channel->id,
            ],
            [
                'name' => $name !== '' ? $name : 'Shopify Location '.$locationId,
                'code' => $this->warehouseCode($channel, $locationId),
                'pickup_location' => $address !== '' ? $address : null,
                'pincode' => $this->nullableString(Arr::get($location, 'zip')),
                'source' => 'shopify',
                'is_active' => (bool) Arr::get($location, 'active', true),
                'raw_payload' => $location,
            ]
        );
    }

    private function warehouseCode(EcommerceChannel $channel, string $locationId): string
    {
        $channelCode = $channel->code ?: 'shopify';

        return strtoupper(substr(preg_replace('/[^A-Za-z0-9]+/', '-', $channelCode) ?: 'SHOPIFY', 0, 32).'-LOC-'.$locationId);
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
                $items[] = $item;
            }
        }

        return $items;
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
