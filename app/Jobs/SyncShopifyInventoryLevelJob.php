<?php

namespace App\Jobs;

use App\Models\WebhookLog;
use App\Services\ShopifyInventoryLevelWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncShopifyInventoryLevelJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $webhookLogId) {}

    public function handle(ShopifyInventoryLevelWebhookService $service): void
    {
        $webhookLog = WebhookLog::findOrFail($this->webhookLogId);
        $payload = is_array($webhookLog->payload) ? $webhookLog->payload : [];

        $service->sync($payload, $webhookLog);
    }
}
