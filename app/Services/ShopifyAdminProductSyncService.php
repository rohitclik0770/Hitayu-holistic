<?php

namespace App\Services;

use Illuminate\Support\Arr;

class ShopifyAdminProductSyncService
{
    public function __construct(
        private readonly ShopifyAdminRestClient $client,
        private readonly ShopifyProductImportService $importService,
    ) {}

    /**
     * @return array{imported: int, next_page_info: string|null}
     */
    public function syncPage(?string $pageInfo = null): array
    {
        $pageSize = max(1, min((int) config('services.shopify.sync_page_size', 50), 250));
        $query = ['limit' => $pageSize];

        if ($pageInfo !== null) {
            $query['page_info'] = $pageInfo;
        }

        $response = $this->client->get('products.json', $query);
        $imported = 0;
        $inventoryItemIds = [];

        foreach ($this->arrayList(Arr::get($response['body'], 'products', [])) as $productPayload) {
            $this->importService->importPayload($productPayload);
            $inventoryItemIds = array_merge($inventoryItemIds, $this->inventoryItemIds($productPayload));
            $imported++;
        }

        $this->syncInventoryLevels($inventoryItemIds);

        return [
            'imported' => $imported,
            'next_page_info' => $response['next_page_info'],
        ];
    }

    /**
     * @return array{imported: int, pages: int}
     */
    public function syncAll(?string $pageInfo = null): array
    {
        $imported = 0;
        $pages = 0;

        do {
            $result = $this->syncPage($pageInfo);
            $imported += $result['imported'];
            $pages++;
            $pageInfo = $result['next_page_info'];
        } while ($pageInfo !== null);

        return ['imported' => $imported, 'pages' => $pages];
    }

    /**
     * @param  list<string>  $inventoryItemIds
     */
    private function syncInventoryLevels(array $inventoryItemIds): void
    {
        $inventoryItemIds = array_values(array_unique(array_filter($inventoryItemIds)));

        foreach (array_chunk($inventoryItemIds, 50) as $chunk) {
            $response = $this->client->get('inventory_levels.json', [
                'inventory_item_ids' => implode(',', $chunk),
            ]);

            foreach ($this->arrayList(Arr::get($response['body'], 'inventory_levels', [])) as $inventoryLevelPayload) {
                $this->importService->importInventoryPayload($inventoryLevelPayload);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $productPayload
     * @return list<string>
     */
    private function inventoryItemIds(array $productPayload): array
    {
        $ids = [];

        foreach ($this->arrayList(Arr::get($productPayload, 'variants', [])) as $variantPayload) {
            $inventoryItemId = Arr::get($variantPayload, 'inventory_item_id');

            if (is_scalar($inventoryItemId) && trim((string) $inventoryItemId) !== '') {
                $ids[] = trim((string) $inventoryItemId);
            }
        }

        return $ids;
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
}
