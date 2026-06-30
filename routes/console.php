<?php

use App\Jobs\SyncShopifyProductsPageJob;
use App\Services\ShiprocketApiClient;
use App\Services\ShiprocketSyncService;
use App\Services\PaymentReminderService;
use App\Services\ShopifyAbandonedCheckoutSyncService;
use App\Services\ShopifyAdminCustomerSyncService;
use App\Services\ShopifyAdminOrderSyncService;
use App\Services\ShopifyAdminTokenService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('shopify:sync-products {--cursor= : Continue product sync after a Shopify GraphQL cursor}', function (): int {
    $storeDomain = config('services.shopify.store_domain');
    $accessToken = config('services.shopify.storefront_access_token');

    if (! is_string($storeDomain) || trim($storeDomain) === '' || ! is_string($accessToken) || trim($accessToken) === '') {
        $this->error('Shopify product sync was not queued. Set SHOPIFY_STORE_DOMAIN and SHOPIFY_STOREFRONT_ACCESS_TOKEN first.');

        return 1;
    }

    $cursor = $this->option('cursor');
    $cursor = is_string($cursor) && $cursor !== '' ? $cursor : null;

    SyncShopifyProductsPageJob::dispatch($cursor)->onQueue('shopify-sync');

    $this->info('Shopify product sync queued.');

    return 0;
})->purpose('Queue a Shopify Storefront GraphQL product sync into the CRM ingestion pipeline');

Artisan::command('shopify:admin-token {--force : Force a token refresh even if the cached token is still fresh}', function (ShopifyAdminTokenService $service): int {
    $token = $service->accessToken((bool) $this->option('force'));
    $status = $service->status();

    $this->info('Shopify Admin token is available from '.$token['source'].'.');

    if (($status['cached'] ?? false) === true) {
        $this->line('Token file: '.$status['path']);
        $this->line('Generated at: '.($status['generated_at'] ?? '-'));
        $this->line('Refresh at: '.($status['refresh_at'] ?? '-'));
    }

    return 0;
})->purpose('Generate or refresh the cached Shopify Admin API access token');

Artisan::command('shopify:sync-orders
    {--limit= : Maximum number of Shopify orders to import}
    {--status=any : Shopify order status filter}
    {--created-at-min= : Optional ISO datetime for created_at_min}
    {--force-token : Refresh the Admin token before syncing}', function (ShopifyAdminOrderSyncService $service): int {
    $configuredLimit = (int) config('services.shopify.admin_order_sync_limit', 50);
    $limitOption = $this->option('limit');
    $limit = is_numeric($limitOption) ? (int) $limitOption : $configuredLimit;
    $statusOption = $this->option('status');
    $createdAtMinOption = $this->option('created-at-min');

    $result = $service->sync(
        limit: max(1, $limit),
        status: is_scalar($statusOption) && (string) $statusOption !== '' ? (string) $statusOption : 'any',
        createdAtMin: is_scalar($createdAtMinOption) && (string) $createdAtMinOption !== '' ? (string) $createdAtMinOption : null,
        forceTokenRefresh: (bool) $this->option('force-token'),
    );

    $this->info("Imported {$result['imported']} Shopify order(s) across {$result['pages']} page(s).");

    return 0;
})->purpose('Pull Shopify Admin orders and ingest customers/orders into the CRM');

Artisan::command('shopify:sync-abandoned-checkouts
    {--limit= : Maximum number of Shopify abandoned checkouts to import}
    {--created-at-min= : Optional ISO datetime for created_at_min}
    {--force-token : Refresh the Admin token before syncing}', function (ShopifyAbandonedCheckoutSyncService $service): int {
    $configuredLimit = (int) config('services.shopify.admin_abandoned_checkout_sync_limit', 50);
    $limitOption = $this->option('limit');
    $limit = is_numeric($limitOption) ? (int) $limitOption : $configuredLimit;
    $createdAtMinOption = $this->option('created-at-min');

    $result = $service->sync(
        limit: max(1, $limit),
        createdAtMin: is_scalar($createdAtMinOption) && (string) $createdAtMinOption !== '' ? (string) $createdAtMinOption : null,
        forceTokenRefresh: (bool) $this->option('force-token'),
    );

    $this->info("Imported {$result['imported']} Shopify abandoned checkout(s) across {$result['pages']} page(s).");

    return 0;
})->purpose('Pull Shopify Admin abandoned checkouts into the CRM recovery queue');

Artisan::command('shopify:sync-customers
    {--limit= : Maximum number of Shopify customers to import}
    {--force-token : Refresh the Admin token before syncing}', function (ShopifyAdminCustomerSyncService $service): int {
    $configuredLimit = (int) config('services.shopify.admin_customer_sync_limit', 100);
    $limitOption = $this->option('limit');
    $limit = is_numeric($limitOption) ? (int) $limitOption : $configuredLimit;

    $result = $service->sync(
        limit: max(1, $limit),
        forceTokenRefresh: (bool) $this->option('force-token'),
    );

    $this->info("Imported {$result['imported']} Shopify customer(s) across {$result['pages']} page(s).");

    return 0;
})->purpose('Pull Shopify Admin customers into the CRM');

Artisan::command('shiprocket:sync-tracking {--limit= : Maximum Shiprocket orders/shipments to process}', function (ShiprocketApiClient $client, ShiprocketSyncService $service): int {
    if (! (bool) config('services.shiprocket.sync_enabled', false)) {
        $this->warn('Shiprocket scheduled sync is disabled. Set SHIPROCKET_SYNC_ENABLED=true when credentials are ready.');

        return 0;
    }

    if (! $client->configured()) {
        $this->error('Set SHIPROCKET_EMAIL and SHIPROCKET_PASSWORD before enabling Shiprocket sync.');

        return 1;
    }

    $limitOption = $this->option('limit');
    $limit = is_numeric($limitOption) ? (int) $limitOption : (int) config('services.shiprocket.sync_limit', 100);
    $result = $service->syncAll($limit);

    $this->info("Shiprocket sync complete: {$result['discovered']} discovered, {$result['linked']} linked, {$result['tracked']} tracked, {$result['failed']} failed.");

    return $result['failed'] > 0 ? 1 : 0;
})->purpose('Discover Shiprocket orders and refresh AWB tracking in the CRM');

Artisan::command('payments:queue-reminders', function (PaymentReminderService $service): int {
    $stats = $service->queueDueReminders();

    $this->info("Payment reminders queued: {$stats['notifications_queued']} notification(s) across {$stats['links_matched']} payment link(s).");

    return 0;
})->purpose('Queue due and overdue payment reminders across WhatsApp, SMS and email');

Schedule::command('shopify:sync-products')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('shopify:admin-token')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('shopify:sync-orders')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('shopify:sync-abandoned-checkouts')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('shopify:sync-customers')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('shiprocket:sync-tracking')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('payments:queue-reminders')->dailyAt('09:00')->withoutOverlapping();
