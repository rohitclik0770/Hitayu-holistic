<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncShopifyProductsPageJob;
use App\Services\EcommerceChannelService;
use App\Services\InventoryService;
use App\Services\ShopifyAdminProductSyncService;
use App\Services\ShopifyAdminTokenService;
use App\Services\ShopifyWarehouseSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class InventoryController extends Controller
{
    public function index(
        Request $request,
        InventoryService $inventoryService,
        EcommerceChannelService $channelService,
        string $segment = 'dashboard'
    ): View {
        abort_unless(user_can(['inventory.current_stock', 'inventory.stock_ledger', 'orders.view']), 403);

        $segment = in_array($segment, ['dashboard', 'current-stock', 'warehouses', 'stock-activity'], true) ? $segment : 'dashboard';
        $channelId = $channelService->selectedId($request);

        return view('admin.inventory.index', $inventoryService->data($request, $segment, $channelId) + [
            'channelOptions' => $channelService->activeOptions(),
            'selectedChannelId' => $channelId,
        ]);
    }

    public function syncStock(ShopifyAdminTokenService $tokenService, ShopifyAdminProductSyncService $syncService): RedirectResponse
    {
        abort_unless(user_can(['inventory.current_stock', 'orders.view', 'settings.integrations']), 403);

        try {
            $tokenService->accessToken();
        } catch (Throwable $exception) {
            return back()->with('error', 'Stock sync was not queued: '.$exception->getMessage());
        }

        try {
            SyncShopifyProductsPageJob::dispatch()->onQueue('shopify-sync');

            return back()->with('success', 'Stock sync queued successfully. Shopify product quantities will refresh shortly.');
        } catch (Throwable $exception) {
            try {
                $result = $syncService->syncAll();
            } catch (Throwable $syncException) {
                return back()->with('error', 'Stock sync failed: '.$syncException->getMessage());
            }

            return back()->with('success', "Queue unavailable, so stock was synced directly. Imported {$result['imported']} product(s) across {$result['pages']} page(s).");
        }
    }

    public function syncWarehouses(Request $request, EcommerceChannelService $channelService, ShopifyAdminTokenService $tokenService, ShopifyWarehouseSyncService $syncService): RedirectResponse
    {
        abort_unless(user_can(['inventory.warehouses', 'inventory.current_stock', 'settings.integrations']), 403);

        try {
            $tokenService->accessToken();
            $result = $syncService->sync($channelService->selectedId($request));
        } catch (Throwable $exception) {
            return back()->with('error', 'Warehouse sync failed: '.$exception->getMessage());
        }

        return back()->with('success', "Synced {$result['synced']} warehouse location(s) across {$result['channels']} channel(s).");
    }
}
