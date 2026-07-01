<?php

namespace App\Jobs;

use App\Services\ShopifyAdminProductSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncShopifyProductsPageJob implements ShouldQueue
{
    use Queueable;

    private const QUEUE = 'shopify-sync';

    public int $tries = 3;

    public function __construct(public ?string $pageInfo = null) {}

    public function handle(ShopifyAdminProductSyncService $syncService): void
    {
        $result = $syncService->syncPage($this->pageInfo);

        if ($result['next_page_info'] !== null) {
            self::dispatch($result['next_page_info'])->onQueue(self::QUEUE);
        }
    }
}
