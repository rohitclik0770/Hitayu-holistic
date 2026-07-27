<?php

use App\Enums\PaymentStatus;
use App\Jobs\SyncShopifyProductsPageJob;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\Shipment;
use App\Services\IntegrationSettingsService;
use App\Services\PaymentSettlementService;
use App\Services\PayUService;
use App\Services\ShiprocketApiClient;
use App\Services\ShiprocketSyncService;
use App\Services\ShopifyAbandonedCheckoutSyncService;
use App\Services\ShopifyAdminCustomerSyncService;
use App\Services\ShopifyAdminOrderSyncService;
use App\Services\ShopifyAdminTokenService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('shopify:sync-products {--page-info= : Continue product sync after a Shopify Admin REST page_info cursor}', function (ShopifyAdminTokenService $tokenService): int {
    if (! app(IntegrationSettingsService::class)->enabled('shopify', 'product_inventory_sync_enabled', true)) {
        $this->warn('Shopify product sync is disabled from Integration Settings.');

        return 0;
    }

    try {
        $tokenService->accessToken();
    } catch (Throwable $exception) {
        $this->error('Shopify product sync was not queued: '.$exception->getMessage());

        return 1;
    }

    $pageInfo = $this->option('page-info');
    $pageInfo = is_string($pageInfo) && $pageInfo !== '' ? $pageInfo : null;

    SyncShopifyProductsPageJob::dispatch($pageInfo)->onQueue('shopify-sync');

    $this->info('Shopify product sync queued.');

    return 0;
})->purpose('Queue a Shopify Admin REST product sync into the CRM ingestion pipeline');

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

    if (! app(IntegrationSettingsService::class)->enabled(
        'shopify',
        'order_sync_enabled',
        (bool) config('services.shopify.order_sync_enabled', false),
    )) {
        $this->warn('Shopify order sync is disabled from Integration Settings.');

        return 0;
    }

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

    if (! app(IntegrationSettingsService::class)->enabled('shopify', 'checkout_sync_enabled', false)) {
        $this->warn('Shopify abandoned checkout sync is disabled from Integration Settings.');

        return 0;
    }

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

    if (! app(IntegrationSettingsService::class)->enabled('shopify', 'customer_sync_enabled', false)) {
        $this->warn('Shopify customer sync is disabled from Integration Settings.');

        return 0;
    }

    $result = $service->sync(
        limit: max(1, $limit),
        forceTokenRefresh: (bool) $this->option('force-token'),
    );

    $this->info("Imported {$result['imported']} Shopify customer(s) across {$result['pages']} page(s).");

    return 0;
})->purpose('Pull Shopify Admin customers into the CRM');

Artisan::command('shiprocket:sync-tracking {--limit= : Maximum Shiprocket orders/shipments to process}', function (ShiprocketApiClient $client, ShiprocketSyncService $service): int {
    if (! app(IntegrationSettingsService::class)->enabled(
        'shiprocket',
        'sync_enabled',
        (bool) config('services.shiprocket.sync_enabled', false),
    )) {
        $this->warn('Shiprocket order and tracking sync is disabled from Integration Settings.');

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

Artisan::command('payu:mark-paid
    {--link-id= : Exact CRM PayU link_id / PayU txnid, for example payu-51-2Vkzjj1X}
    {--order= : Optional CRM order id; used only as a cross-check}
    {--mihpayid= : PayU payment id / mihpayid from PayU dashboard}
    {--bank-ref= : Optional UPI/bank reference number}
    {--amount= : Optional paid amount; must match the payment link amount}
    {--paid-at= : Optional paid timestamp, parseable by Laravel}
    {--commit : Actually update records; without this the command is a dry run}', function (PaymentSettlementService $settlementService): int {
    $linkId = $this->option('link-id');
    $mihpayid = $this->option('mihpayid');

    if (! is_string($linkId) || $linkId === '' || ! is_string($mihpayid) || $mihpayid === '') {
        $this->error('Both --link-id and --mihpayid are required.');

        return 1;
    }

    $paymentLink = PaymentLink::query()
        ->where('provider', 'payu')
        ->where('link_id', $linkId)
        ->first();

    if (! $paymentLink instanceof PaymentLink) {
        $this->error('No PayU payment link found for link_id '.$linkId.'.');

        return 1;
    }

    $order = $paymentLink->order;

    if (! $order instanceof Order) {
        $this->error('The matching payment link is not attached to an order.');

        return 1;
    }

    $orderOption = $this->option('order');

    if (is_numeric($orderOption) && (int) $orderOption !== (int) $order->id) {
        $this->error("Order cross-check failed. Link belongs to order {$order->id}.");

        return 1;
    }

    $amountOption = $this->option('amount');
    $amount = is_numeric($amountOption) ? round((float) $amountOption, 2) : round((float) $paymentLink->amount, 2);

    if (abs($amount - round((float) $paymentLink->amount, 2)) >= 0.01) {
        $this->error("Amount cross-check failed. Link amount is {$paymentLink->amount}.");

        return 1;
    }

    $paidAtOption = $this->option('paid-at');
    $paidAt = is_string($paidAtOption) && $paidAtOption !== ''
        ? Carbon::parse($paidAtOption)
        : now();
    $bankRefOption = $this->option('bank-ref');
    $bankRef = is_scalar($bankRefOption) ? (string) $bankRefOption : '';

    $this->line("Order: {$order->id} / {$order->order_number}");
    $this->line("Link: {$paymentLink->id} / {$paymentLink->link_id}");
    $this->line("Amount: {$amount}");
    $this->line("mihpayid: {$mihpayid}");
    $this->line('Mode: '.((bool) $this->option('commit') ? 'commit' : 'dry-run'));

    if (! (bool) $this->option('commit')) {
        $this->warn('Dry run only. Re-run with --commit after verifying the PayU dashboard proof.');

        return 0;
    }

    DB::transaction(function () use ($paymentLink, $order, $linkId, $mihpayid, $amount, $paidAt, $bankRef): void {
        $rawPayload = [
            'txnid' => $linkId,
            'mihpayid' => $mihpayid,
            'amount' => number_format($amount, 2, '.', ''),
            'status' => 'success',
            'bank_ref_num' => $bankRef,
            'manual_reconciled' => true,
        ];

        Payment::updateOrCreate(
            ['provider' => 'payu', 'provider_payment_id' => $mihpayid],
            [
                'order_id' => $order->id,
                'provider_order_id' => $linkId,
                'status' => PaymentStatus::Paid,
                'amount' => $amount,
                'currency' => 'INR',
                'raw_payload' => $rawPayload,
                'paid_at' => $paidAt,
            ],
        );

        $paymentLink->forceFill([
            'status' => 'paid',
            'paid_at' => $paidAt,
            'raw_response' => $rawPayload,
        ])->save();
    });

    $payment = Payment::query()
        ->where('provider', 'payu')
        ->where('provider_payment_id', $mihpayid)
        ->firstOrFail();

    $settlementService->settleSuccessfulPayment($order->refresh(), $payment);
    $this->info('Payment marked paid and settlement completed.');

    return 0;
})->purpose('Safely reconcile a PayU payment that was paid but missed by the CRM callback');

Artisan::command('payu:verify-links
    {--link-id= : Verify only one CRM PayU link_id / PayU txnid}
    {--limit= : Maximum payment links to verify, newest first}
    {--batch=20 : Number of txnids to send to PayU per request}
    {--commit : Update paid payments and run settlement / Shiprocket handoff}', function (PayUService $payUService, PaymentSettlementService $settlementService): int {
    $linkIdOption = $this->option('link-id');
    $limitOption = $this->option('limit');
    $batchOption = $this->option('batch');
    $commit = (bool) $this->option('commit');
    $batchSize = max(1, min(is_numeric($batchOption) ? (int) $batchOption : 20, 50));

    $query = PaymentLink::query()
        ->with(['order.shipment'])
        ->where('provider', 'payu')
        ->whereNotNull('link_id')
        ->where('link_id', '!=', '')
        ->latest('created_at')
        ->latest('id');

    if (is_string($linkIdOption) && $linkIdOption !== '') {
        $query->where('link_id', $linkIdOption);
    }

    if (is_numeric($limitOption)) {
        $query->limit(max(1, (int) $limitOption));
    }

    $paymentLinks = $query->get();

    if ($paymentLinks->isEmpty()) {
        $this->warn('No PayU payment links with link_id found.');

        return 0;
    }

    $summary = [
        'verified' => 0,
        'success' => 0,
        'paid' => 0,
        'already_settled' => 0,
        'failed_or_pending' => 0,
        'amount_mismatch' => 0,
        'missing_order' => 0,
        'errors' => 0,
    ];

    $this->info('Mode: '.($commit ? 'commit' : 'dry-run'));
    $this->info('Verifying '.$paymentLinks->count().' PayU link(s), newest first.');

    foreach ($paymentLinks->chunk($batchSize) as $chunk) {
        $txnids = $chunk->pluck('link_id')->filter()->map(fn ($value): string => (string) $value)->values()->all();

        try {
            $response = $payUService->verifyPayments($txnids);
        } catch (Throwable $exception) {
            $summary['errors'] += count($txnids);
            $this->error('PayU verify request failed for '.implode(', ', $txnids).': '.$exception->getMessage());

            continue;
        }

        $details = data_get($response, 'transaction_details', []);

        foreach ($chunk as $paymentLink) {
            $summary['verified']++;

            $txnid = (string) $paymentLink->link_id;
            $detail = is_array($details) ? ($details[$txnid] ?? null) : null;

            if (! is_array($detail)) {
                $summary['failed_or_pending']++;
                $this->line("{$txnid}: not found in PayU response");

                continue;
            }

            $status = strtolower((string) data_get($detail, 'status', ''));

            if (! in_array($status, ['success', 'paid', 'captured'], true)) {
                $summary['failed_or_pending']++;
                $this->line("{$txnid}: {$status}");

                continue;
            }

            $summary['success']++;

            $order = $paymentLink->order;

            if (! $order instanceof Order) {
                $summary['missing_order']++;
                $this->warn("{$txnid}: PayU success, but payment link has no order.");

                continue;
            }

            $paidAmount = round((float) (data_get($detail, 'amt') ?: data_get($detail, 'amount') ?: $paymentLink->amount), 2);

            if (abs($paidAmount - round((float) $paymentLink->amount, 2)) >= 0.01) {
                $summary['amount_mismatch']++;
                $this->warn("{$txnid}: PayU success amount {$paidAmount} does not match link amount {$paymentLink->amount}.");

                continue;
            }

            $providerPaymentId = (string) (data_get($detail, 'mihpayid') ?: data_get($detail, 'bank_ref_num') ?: $txnid);
            $shipment = $order->shipment;
            $hasShiprocketHandoff = $shipment instanceof Shipment
                && ($shipment->shiprocket_order_id || $shipment->shipment_id || $shipment->awb_code);
            $alreadySettled = (string) $paymentLink->status === 'paid'
                && $order->payment_status === PaymentStatus::Paid
                && $hasShiprocketHandoff;

            if ($alreadySettled) {
                $summary['already_settled']++;
                $this->line("{$txnid}: success, already settled with Shiprocket shipment.");

                continue;
            }

            $this->line("{$txnid}: success".($commit ? ' -> marking paid and settling' : ' -> would mark paid and settle'));

            if (! $commit) {
                continue;
            }

            DB::transaction(function () use ($paymentLink, $order, $txnid, $detail, $providerPaymentId, $paidAmount): void {
                Payment::updateOrCreate(
                    ['provider' => 'payu', 'provider_payment_id' => $providerPaymentId],
                    [
                        'order_id' => $order->id,
                        'provider_order_id' => $txnid,
                        'status' => PaymentStatus::Paid,
                        'amount' => $paidAmount,
                        'currency' => 'INR',
                        'raw_payload' => $detail + ['txnid' => $txnid, 'verified_by' => 'payu:verify-links'],
                        'paid_at' => now(),
                    ],
                );

                $paymentLink->forceFill([
                    'status' => 'paid',
                    'paid_at' => now(),
                    'raw_response' => $detail + ['txnid' => $txnid, 'verified_by' => 'payu:verify-links'],
                ])->save();
            });

            $payment = Payment::query()
                ->where('provider', 'payu')
                ->where('provider_payment_id', $providerPaymentId)
                ->firstOrFail();

            $settlementService->settleSuccessfulPayment($order->refresh(), $payment);
            $summary['paid']++;
        }
    }

    $this->info(
        "PayU verify complete: {$summary['verified']} verified, {$summary['success']} success, {$summary['paid']} paid, "
        ."{$summary['already_settled']} already settled, {$summary['failed_or_pending']} failed/pending/not found, "
        ."{$summary['amount_mismatch']} amount mismatch, {$summary['missing_order']} missing order, {$summary['errors']} errors."
    );

    if (! $commit) {
        $this->warn('Dry run only. Re-run with --commit to update payments and create missing Shiprocket handoffs.');
    }

    return $summary['errors'] > 0 ? 1 : 0;
})->purpose('Verify PayU payment links in bulk and settle successful payments');

Schedule::command('shopify:sync-products')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('shopify:admin-token')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('shopify:sync-orders')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('shopify:sync-abandoned-checkouts')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('shopify:sync-customers')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('shiprocket:sync-tracking')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('payu:verify-links --limit=200 --batch=20 --commit')->everyFiveMinutes()->withoutOverlapping();
