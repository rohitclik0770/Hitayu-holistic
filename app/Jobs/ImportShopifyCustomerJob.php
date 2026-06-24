<?php

namespace App\Jobs;

use App\Models\WebhookLog;
use App\Services\ShopifyAdminCustomerSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ImportShopifyCustomerJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $webhookLogId) {}

    public function handle(ShopifyAdminCustomerSyncService $service): void
    {
        $service->importWebhook(WebhookLog::findOrFail($this->webhookLogId));
    }
}
