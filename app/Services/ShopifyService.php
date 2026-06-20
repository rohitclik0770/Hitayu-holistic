<?php

namespace App\Services;

use App\Models\WebhookLog;

class ShopifyService
{
    public function __construct(
        private readonly ShopifyOrderImportService $shopifyOrderImportService,
    ) {}

    public function importOrder(WebhookLog $webhookLog): void
    {
        $this->shopifyOrderImportService->import($webhookLog);
    }
}
