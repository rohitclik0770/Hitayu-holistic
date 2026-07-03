<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncShopifyProductsPageJob;
use App\Services\ProductMasterService;
use App\Services\ShopifyAdminProductSyncService;
use App\Services\ShopifyAdminTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class ProductMasterController extends Controller
{
    public function __invoke(Request $request, ProductMasterService $productMasterService): View
    {
        abort_unless(user_can(['products.view', 'orders.view', 'settings.integrations']), 403);

        return view('admin.products.index', $productMasterService->data($request));
    }

    public function syncShopify(ShopifyAdminTokenService $tokenService, ShopifyAdminProductSyncService $syncService): RedirectResponse
    {
        abort_unless(user_can('settings.integrations'), 403);

        try {
            $tokenService->accessToken();
        } catch (Throwable $exception) {
            return back()->with('error', 'Shopify product sync was not queued: '.$exception->getMessage());
        }

        try {
            SyncShopifyProductsPageJob::dispatch()->onQueue('shopify-sync');

            return back()->with('success', 'Shopify product sync queued successfully.');
        } catch (Throwable $exception) {
            try {
                $result = $syncService->syncAll();
            } catch (Throwable $syncException) {
                return back()->with('error', 'Shopify product sync failed: '.$syncException->getMessage());
            }

            return back()->with('success', "Queue unavailable, so Shopify products were synced directly. Imported {$result['imported']} product(s) across {$result['pages']} page(s).");
        }
    }
}
