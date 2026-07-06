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

        foreach ($this->withInventoryItemHsns($this->arrayList(Arr::get($response['body'], 'products', []))) as $productPayload) {
            $this->importService->importPayload($productPayload);
            $imported++;
        }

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
     * @param  list<array<string, mixed>>  $products
     * @return list<array<string, mixed>>
     */
    private function withInventoryItemHsns(array $products): array
    {
        $inventoryItemIds = [];

        foreach ($products as $product) {
            foreach ($this->arrayList(Arr::get($product, 'variants', [])) as $variant) {
                $inventoryItemId = Arr::get($variant, 'inventory_item_id');

                if (is_scalar($inventoryItemId) && trim((string) $inventoryItemId) !== '') {
                    $inventoryItemIds[] = (string) $inventoryItemId;
                }
            }
        }

        $inventoryItemsById = $this->inventoryItemsById(array_values(array_unique($inventoryItemIds)));

        if ($inventoryItemsById === []) {
            return $products;
        }

        foreach ($products as $productIndex => $product) {
            foreach ($this->arrayList(Arr::get($product, 'variants', [])) as $variantIndex => $variant) {
                $inventoryItemId = Arr::get($variant, 'inventory_item_id');
                $inventoryItem = is_scalar($inventoryItemId) ? ($inventoryItemsById[(string) $inventoryItemId] ?? null) : null;
                $hsnCode = $inventoryItem !== null ? $this->hsnCode($inventoryItem) : '';

                if ($hsnCode === '') {
                    continue;
                }

                $products[$productIndex]['variants'][$variantIndex]['harmonized_system_code'] = $hsnCode;
                $products[$productIndex]['variants'][$variantIndex]['inventory_item'] = $inventoryItem;
                $products[$productIndex]['hsn_code'] ??= $hsnCode;
            }
        }

        return $products;
    }

    /**
     * @param  list<string>  $inventoryItemIds
     * @return array<string, array<string, mixed>>
     */
    private function inventoryItemsById(array $inventoryItemIds): array
    {
        $inventoryItemsById = [];

        foreach (array_chunk($inventoryItemIds, 50) as $ids) {
            $response = $this->client->get('inventory_items.json', ['ids' => implode(',', $ids)]);

            foreach ($this->arrayList(Arr::get($response['body'], 'inventory_items', [])) as $inventoryItem) {
                $id = Arr::get($inventoryItem, 'id');

                if (is_scalar($id)) {
                    $inventoryItemsById[(string) $id] = $inventoryItem;
                }
            }
        }

        return $inventoryItemsById;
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

    private function stringValue(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * @param  array<string, mixed>  $inventoryItem
     */
    private function hsnCode(array $inventoryItem): string
    {
        $hsnCode = $this->stringValue(Arr::get($inventoryItem, 'harmonized_system_code'));

        if ($hsnCode !== '') {
            return $hsnCode;
        }

        foreach ($this->arrayList(Arr::get($inventoryItem, 'country_harmonized_system_codes', [])) as $countryCode) {
            $hsnCode = $this->stringValue(Arr::get($countryCode, 'harmonized_system_code'));

            if ($hsnCode !== '') {
                return $hsnCode;
            }
        }

        return '';
    }
}
