<?php

namespace App\Jobs;

use App\Services\ShopifyAdminRestClient;
use App\Services\ShopifyProductImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;

class SyncShopifyProductsPageJob implements ShouldQueue
{
    use Queueable;

    private const QUEUE = 'shopify-sync';

    public int $tries = 3;

    public function __construct(public ?string $pageInfo = null) {}

    public function handle(ShopifyAdminRestClient $client, ShopifyProductImportService $importService): void
    {
        $pageSize = max(1, min((int) config('services.shopify.sync_page_size', 50), 250));
        $query = ['limit' => $pageSize];

        if ($this->pageInfo !== null) {
            $query['page_info'] = $this->pageInfo;
        }

        $response = $client->get('products.json', $query);

        foreach ($this->arrayList(Arr::get($response['body'], 'products', [])) as $productPayload) {
            $importService->importPayload($productPayload);
        }

        if ($response['next_page_info'] !== null) {
            self::dispatch($response['next_page_info'])->onQueue(self::QUEUE);
        }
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
