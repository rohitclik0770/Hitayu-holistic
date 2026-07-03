<?php

namespace App\Services;

use App\Jobs\ImportShopifyAbandonedCheckoutJob;
use App\Jobs\ImportShopifyCustomerJob;
use App\Jobs\ImportShopifyOrderJob;
use App\Jobs\ImportShopifyProductJob;
use App\Jobs\SyncShopifyInventoryLevelJob;
use App\Jobs\SyncShopifyLocationJob;
use App\Models\WebhookLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ShopifyWebhookService
{
    public function receive(Request $request, string $topic): WebhookLog
    {
        $payload = $this->requestPayload($request);
        $eventId = $this->eventId($request, $topic, $payload);
        $channel = app(EcommerceChannelService::class)->resolveForShopifyPayload($payload, $request->headers->all());

        $log = WebhookLog::firstOrCreate(
            ['provider' => 'shopify', 'topic' => $topic, 'event_id' => (string) $eventId],
            [
                'channel_id' => $channel?->id,
                'headers' => $request->headers->all(),
                'payload' => $payload,
                'status' => 'received',
            ]
        );

        if ($channel && ! $log->channel_id) {
            $log->forceFill(['channel_id' => $channel->id])->save();
        }

        if (! $this->isAuthentic($request)) {
            $log->update(['status' => 'rejected', 'error_message' => 'Invalid Shopify HMAC']);
            Log::warning('Rejected Shopify webhook with invalid HMAC.', ['topic' => $topic, 'event_id' => $eventId]);

            return $log;
        }

        if ($log->wasRecentlyCreated && str_starts_with($topic, 'orders/') && ! $this->orderSyncEnabled()) {
            $log->update([
                'status' => 'skipped',
                'processed_at' => now(),
                'error_message' => 'Shopify order sync is disabled.',
            ]);

            return $log;
        }

        if ($log->wasRecentlyCreated && str_starts_with($topic, 'customers/') && ! $this->customerSyncEnabled()) {
            $log->update([
                'status' => 'skipped',
                'processed_at' => now(),
                'error_message' => 'Shopify customer sync is disabled.',
            ]);

            return $log;
        }

        if ($log->wasRecentlyCreated && str_starts_with($topic, 'checkouts/') && ! $this->checkoutSyncEnabled()) {
            $log->update([
                'status' => 'skipped',
                'processed_at' => now(),
                'error_message' => 'Shopify abandoned checkout sync is disabled.',
            ]);

            return $log;
        }

        if ($log->wasRecentlyCreated && $this->isProductInventoryTopic($topic) && ! $this->productInventorySyncEnabled()) {
            $log->update([
                'status' => 'skipped',
                'processed_at' => now(),
                'error_message' => 'Shopify product and inventory sync is disabled.',
            ]);

            return $log;
        }

        if ($log->wasRecentlyCreated && str_starts_with($topic, 'orders/')) {
            $this->handleOrderWebhook($log);
        }

        if ($log->wasRecentlyCreated && str_starts_with($topic, 'products/')) {
            $this->handleProductWebhook($log, $payload);
        }

        if ($log->wasRecentlyCreated && str_starts_with($topic, 'customers/')) {
            $this->handleCustomerWebhook($log);
        }

        if ($log->wasRecentlyCreated && str_starts_with($topic, 'inventory_levels/')) {
            $this->handleInventoryWebhook($log, $payload);
        }

        if ($log->wasRecentlyCreated && str_starts_with($topic, 'locations/')) {
            $this->handleLocationWebhook($log, $payload);
        }

        if ($log->wasRecentlyCreated && str_starts_with($topic, 'checkouts/')) {
            $this->handleCheckoutWebhook($log);
        }

        return $log;
    }

    private function handleOrderWebhook(WebhookLog $log): void
    {
        if ($this->queueEnabled()) {
            ImportShopifyOrderJob::dispatch($log->id)->onQueue('shopify-webhooks');

            return;
        }

        app(ShopifyOrderImportService::class)->import($log);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handleProductWebhook(WebhookLog $log, array $payload): void
    {
        if ($this->queueEnabled()) {
            ImportShopifyProductJob::dispatch($log->id)->onQueue('shopify-webhooks');

            return;
        }

        app(ShopifyProductImportService::class)->importPayload($payload, $log);
    }

    private function handleCustomerWebhook(WebhookLog $log): void
    {
        if ($this->queueEnabled()) {
            ImportShopifyCustomerJob::dispatch($log->id)->onQueue('shopify-webhooks');

            return;
        }

        app(ShopifyAdminCustomerSyncService::class)->importWebhook($log);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handleInventoryWebhook(WebhookLog $log, array $payload): void
    {
        if ($this->queueEnabled()) {
            SyncShopifyInventoryLevelJob::dispatch($log->id)->onQueue('shopify-webhooks');

            return;
        }

        app(ShopifyProductImportService::class)->importInventoryPayload($payload, $log);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handleLocationWebhook(WebhookLog $log, array $payload): void
    {
        if ($this->queueEnabled()) {
            SyncShopifyLocationJob::dispatch($log->id)->onQueue('shopify-webhooks');

            return;
        }

        app(ShopifyLocationWebhookService::class)->sync($payload, $log);
    }

    private function handleCheckoutWebhook(WebhookLog $log): void
    {
        if ($this->queueEnabled()) {
            ImportShopifyAbandonedCheckoutJob::dispatch($log->id)->onQueue('shopify-webhooks');

            return;
        }

        app(ShopifyAbandonedCheckoutSyncService::class)->importWebhook($log);
    }

    private function queueEnabled(): bool
    {
        return (bool) config('services.shopify.webhook_queue_enabled', true);
    }

    private function orderSyncEnabled(): bool
    {
        return app(IntegrationSettingsService::class)->enabled(
            'shopify',
            'order_sync_enabled',
            (bool) config('services.shopify.order_sync_enabled', false),
        );
    }

    private function customerSyncEnabled(): bool
    {
        return app(IntegrationSettingsService::class)->enabled('shopify', 'customer_sync_enabled', false);
    }

    private function checkoutSyncEnabled(): bool
    {
        return app(IntegrationSettingsService::class)->enabled('shopify', 'checkout_sync_enabled', false);
    }

    private function productInventorySyncEnabled(): bool
    {
        return app(IntegrationSettingsService::class)->enabled('shopify', 'product_inventory_sync_enabled', true);
    }

    private function isProductInventoryTopic(string $topic): bool
    {
        return str_starts_with($topic, 'products/')
            || str_starts_with($topic, 'inventory_levels/')
            || str_starts_with($topic, 'locations/');
    }

    private function isAuthentic(Request $request): bool
    {
        $secret = config('services.shopify.webhook_secret');

        if (! is_string($secret) || $secret === '') {
            return true;
        }

        $hmac = $request->header('X-Shopify-Hmac-Sha256');

        if (! $hmac) {
            return false;
        }

        $calculated = base64_encode(hash_hmac('sha256', $request->getContent(), $secret, true));

        return hash_equals($calculated, $hmac);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function eventId(Request $request, string $topic, array $payload): string
    {
        $eventId = $request->header('X-Shopify-Webhook-Id') ?? data_get($payload, 'id');

        if (is_scalar($eventId)) {
            return (string) $eventId;
        }

        return hash('sha256', $topic.json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function requestPayload(Request $request): array
    {
        $payload = [];

        foreach ($request->all() as $key => $value) {
            $payload[(string) $key] = $value;
        }

        return $payload;
    }
}
