<?php

namespace App\Jobs;

use App\Models\WebhookLog;
use App\Services\ShopifyOrderImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ImportShopifyOrderJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $webhookLogId) {}

    public function handle(ShopifyOrderImportService $service): void
    {
        $service->import(WebhookLog::findOrFail($this->webhookLogId));
    }
}
