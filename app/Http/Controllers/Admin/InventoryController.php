<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\BootstrapCrmStockRequest;
use App\Models\ProductVariant;
use App\Services\EcommerceChannelService;
use App\Services\InventoryService;
use App\Services\InventoryStockService;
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
    ): View|RedirectResponse {
        if ($segment === 'bootstrap-crm-stock') {
            return redirect(route('erp.inventory.index', ['segment' => 'current-stock']).'#crmStockLaunch');
        }

        $segment = in_array($segment, ['dashboard', 'current-stock', 'warehouses', 'stock-activity'], true) ? $segment : 'dashboard';
        abort_unless(
            $segment === 'dashboard'
                ? user_can('dashboard.inventory')
                : user_can(['inventory.current_stock', 'inventory.stock_ledger', 'orders.view']),
            403
        );
        $channelId = $channelService->selectedId($request);

        return view('admin.inventory.index', $inventoryService->data($request, $segment, $channelId) + [
            'channelOptions' => $channelService->activeOptions(),
            'selectedChannelId' => $channelId,
        ]);
    }

    public function bootstrapCrmStock(BootstrapCrmStockRequest $request, InventoryStockService $stockService): RedirectResponse
    {
        abort_unless(user_can(['inventory.manage', 'inventory.current_stock', 'inventory.stock_ledger']), 403);

        $quantity = (int) $request->validated('quantity');
        $referenceId = 'CRM-STOCK-'.$quantity.'-'.now()->format('YmdHis');
        $updated = 0;
        $skipped = 0;

        ProductVariant::query()
            ->with(['product', 'channel'])
            ->whereHas('product', fn ($query) => $query->where('status', 'active'))
            ->orderBy('id')
            ->chunkById(100, function ($variants) use ($stockService, $quantity, $referenceId, &$updated, &$skipped): void {
                foreach ($variants as $variant) {
                    $current = (int) data_get($variant->meta, 'quantity_available', 0);

                    if ($current === $quantity) {
                        $skipped++;

                        continue;
                    }

                    $stockService->setVariantStock(
                        $variant,
                        $quantity,
                        'CRM Launch Stock',
                        null,
                        "CRM launch availability set to {$quantity} for IVR order launch.",
                        ['source' => 'crm_bulk_stock_bootstrap', 'previous_quantity' => $current],
                        'user',
                        $referenceId
                    );

                    $updated++;
                }
            });

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'stock-activity'])
            ->with('success', "CRM stock availability set to {$quantity}. Updated {$updated} variant(s), skipped {$skipped} already matching variant(s).");
    }

    public function syncWarehouses(Request $request, EcommerceChannelService $channelService, ShopifyAdminTokenService $tokenService, ShopifyWarehouseSyncService $syncService): RedirectResponse
    {
        abort_unless(user_can(['inventory.manage', 'inventory.warehouses', 'inventory.current_stock', 'settings.integrations']), 403);

        try {
            $tokenService->accessToken();
            $result = $syncService->sync($channelService->selectedId($request));
        } catch (Throwable $exception) {
            return back()->with('error', 'Warehouse sync failed: '.$exception->getMessage());
        }

        return back()->with('success', "Synced {$result['synced']} warehouse location(s) across {$result['channels']} channel(s).");
    }
}
