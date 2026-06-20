<?php

namespace App\Jobs;

use App\Services\ShopifyGraphqlClient;
use App\Services\ShopifyProductImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;

class SyncShopifyProductsPageJob implements ShouldQueue
{
    use Queueable;

    private const QUEUE = 'shopify-sync';

    public int $tries = 3;

    public function __construct(public ?string $cursor = null) {}

    public function handle(ShopifyGraphqlClient $client, ShopifyProductImportService $importService): void
    {
        $pageSize = max(1, min((int) config('services.shopify.sync_page_size', 50), 250));
        $payload = $client->query($this->query(), ['first' => $pageSize, 'after' => $this->cursor]);
        $products = Arr::get($payload, 'data.products', []);

        foreach ($this->arrayList(Arr::get($products, 'edges', [])) as $edge) {
            $node = Arr::get($edge, 'node');

            if (is_array($node)) {
                $importService->importGraphqlProduct($node);
            }
        }

        $pageInfo = is_array(Arr::get($products, 'pageInfo')) ? Arr::get($products, 'pageInfo') : [];

        if (Arr::get($pageInfo, 'hasNextPage') === true && is_string(Arr::get($pageInfo, 'endCursor'))) {
            self::dispatch(Arr::get($pageInfo, 'endCursor'))->onQueue(self::QUEUE);
        }
    }

    private function query(): string
    {
        return <<<'GRAPHQL'
query ProductsForCrmSync($first: Int!, $after: String) {
  products(first: $first, after: $after) {
    edges {
      cursor
      node {
        id
        title
        handle
        vendor
        productType
        tags
        description
        availableForSale
        featuredImage {
          url
        }
        variants(first: 50) {
          edges {
            node {
              id
              title
              sku
              availableForSale
              quantityAvailable
              price {
                amount
                currencyCode
              }
            }
          }
        }
      }
    }
    pageInfo {
      hasNextPage
      endCursor
    }
  }
}
GRAPHQL;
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
