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

        foreach ($this->arrayList(Arr::get($response['body'], 'products', [])) as $productPayload) {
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
