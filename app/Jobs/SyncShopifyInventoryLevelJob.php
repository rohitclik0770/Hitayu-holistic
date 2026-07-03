<?php

namespace App\Jobs;

use App\Models\WebhookLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncShopifyInventoryLevelJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $webhookLogId) {}

    public function handle(): void
    {
        $webhookLog = WebhookLog::findOrFail($this->webhookLogId);

        $webhookLog->update([
            'status' => 'skipped',
            'processed_at' => now(),
            'error_message' => 'Shopify inventory webhooks are not imported. Inventory is managed inside CRM.',
        ]);
    }
}
