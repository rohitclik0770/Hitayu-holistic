<?php

namespace App\Jobs;

use App\Models\WebhookLog;
use App\Services\IntegrationSettingsService;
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
        if (! app(IntegrationSettingsService::class)->enabled(
            'shopify',
            'order_sync_enabled',
            (bool) config('services.shopify.order_sync_enabled', false),
        )) {
            WebhookLog::find($this->webhookLogId)?->update([
                'status' => 'skipped',
                'processed_at' => now(),
                'error_message' => 'Shopify order sync is disabled.',
            ]);

            return;
        }

        $service->import(WebhookLog::findOrFail($this->webhookLogId));
    }
}
