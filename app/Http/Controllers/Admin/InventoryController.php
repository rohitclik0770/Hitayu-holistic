<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\BootstrapCrmStockRequest;
use App\Models\ProductVariant;
use App\Models\StockAudit;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\EcommerceChannelService;
use App\Services\InventoryService;
use App\Services\InventoryStockService;
use App\Services\ShopifyAdminTokenService;
use App\Services\ShopifyWarehouseSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class InventoryController extends Controller
{
    public function index(
        Request $request,
        InventoryService $inventoryService,
        string $segment = 'dashboard'
    ): View|RedirectResponse {
        if ($segment === 'bootstrap-crm-stock') {
            return redirect(route('erp.inventory.index', ['segment' => 'current-stock']).'#crmStockLaunch');
        }

        $segment = in_array($segment, ['dashboard', 'current-stock', 'warehouses', 'stock-activity', 'stock-audit'], true) ? $segment : 'dashboard';
        abort_unless(
            $segment === 'dashboard'
                ? user_can('dashboard.inventory')
                : user_can(['inventory.current_stock', 'inventory.stock_ledger', 'inventory.stock_audit', 'orders.view']),
            403
        );

        return view('admin.inventory.index', $inventoryService->data($request, $segment));
    }

    public function bootstrapCrmStock(BootstrapCrmStockRequest $request, InventoryStockService $stockService): RedirectResponse
    {
        abort_unless(user_can(['inventory.manage', 'inventory.current_stock', 'inventory.stock_ledger']), 403);

        $quantity = (int) $request->validated('quantity');
        $mode = (string) ($request->validated('mode') ?: 'set');
        $referenceId = ($mode === 'increment' ? 'CRM-STOCK-ADD-' : 'CRM-STOCK-SET-').$quantity.'-'.now()->format('YmdHis');
        $updated = 0;
        $skipped = 0;

        ProductVariant::query()
            ->with(['product', 'channel'])
            ->whereHas('product', fn ($query) => $query->where('status', 'active'))
            ->orderBy('id')
            ->chunkById(100, function ($variants) use ($stockService, $quantity, $mode, $referenceId, &$updated, &$skipped): void {
                foreach ($variants as $variant) {
                    $current = (int) $variant->total_stock;

                    if ($mode === 'increment') {
                        $stockService->adjustVariant(
                            $variant,
                            $quantity,
                            'CRM Bulk Stock',
                            null,
                            "Added {$quantity} unit(s) through the CRM bulk stock action.",
                            ['source' => 'crm_bulk_stock_increment', 'previous_quantity' => $current],
                            'user',
                            $referenceId
                        );

                        $updated++;
                    } else {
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
                }
            });

        if ($mode === 'increment') {
            return redirect()
                ->route('erp.inventory.index', ['segment' => 'stock-activity'])
                ->with('success', "Added {$quantity} stock to {$updated} active variant(s).");
        }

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

    public function storeStockAudit(Request $request): RedirectResponse
    {
        abort_unless(user_can(['inventory.stock_audit', 'inventory.manage']), 403);

        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $audit = DB::transaction(function () use ($data): StockAudit {
            $warehouse = Warehouse::query()->findOrFail((int) $data['warehouse_id']);
            $audit = StockAudit::create([
                'audit_number' => 'SA-'.now()->format('YmdHis').'-'.random_int(100, 999),
                'warehouse_id' => $warehouse->id,
                'status' => 'draft',
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            ProductVariant::query()
                ->with('product')
                ->whereHas('product', fn (Builder $query) => $query->where('status', 'active'))
                ->orderBy('id')
                ->chunkById(100, function ($variants) use ($audit, $warehouse): void {
                    $warehouseQuantities = WarehouseStock::query()
                        ->where('warehouse_id', $warehouse->id)
                        ->whereIn('product_variant_id', $variants->pluck('id'))
                        ->pluck('quantity', 'product_variant_id');

                    foreach ($variants as $variant) {
                        $audit->items()->create([
                            'product_id' => $variant->product_id,
                            'product_variant_id' => $variant->id,
                            'product_name' => $variant->product?->name ?: $variant->name ?: 'Product',
                            'variant_name' => $variant->name,
                            'sku' => $variant->sku ?: $variant->product?->sku,
                            'system_quantity' => (int) ($warehouseQuantities[$variant->id] ?? 0),
                        ]);
                    }
                });

            $this->refreshStockAuditTotals($audit);

            return $audit;
        });

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'stock-audit', 'audit_id' => $audit->id])
            ->with('success', "Stock audit {$audit->audit_number} created.");
    }

    public function updateStockAudit(Request $request, StockAudit $stockAudit): RedirectResponse
    {
        abort_unless(user_can(['inventory.stock_audit', 'inventory.manage']), 403);
        abort_if($stockAudit->status === 'completed', 422, 'Completed audits cannot be changed.');

        $data = $request->validate([
            'items' => ['array'],
            'items.*.counted_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'items.*.remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        foreach (($data['items'] ?? []) as $itemId => $itemData) {
            $item = $stockAudit->items()->whereKey((int) $itemId)->first();

            if (! $item) {
                continue;
            }

            $countedQuantity = $itemData['counted_quantity'] ?? null;

            $item->forceFill([
                'counted_quantity' => $countedQuantity,
                'variance_quantity' => $countedQuantity === null ? 0 : (int) $countedQuantity - (int) $item->system_quantity,
                'remarks' => $itemData['remarks'] ?? null,
                'counted_at' => $countedQuantity === null ? null : now(),
            ])->save();
        }

        $this->refreshStockAuditTotals($stockAudit);

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'stock-audit', 'audit_id' => $stockAudit->id])
            ->with('success', "Stock audit {$stockAudit->audit_number} saved.");
    }

    public function completeStockAudit(Request $request, StockAudit $stockAudit, InventoryStockService $stockService): RedirectResponse
    {
        abort_unless(user_can(['inventory.stock_audit', 'inventory.manage']), 403);
        abort_if($stockAudit->status === 'completed', 422, 'This audit is already completed.');

        $stockAudit->load(['warehouse', 'items.variant.product']);
        abort_if($stockAudit->items->contains(fn ($item): bool => $item->counted_quantity === null), 422, 'Every audit item needs a counted quantity before completion.');

        foreach ($stockAudit->items as $item) {
            if (! $item->variant || (int) $item->counted_quantity === (int) $item->system_quantity) {
                continue;
            }

            $stockService->setWarehouseStock(
                $item->variant,
                $stockAudit->warehouse,
                (int) $item->counted_quantity,
                'Stock Audit',
                "Stock audit {$stockAudit->audit_number} adjusted {$item->sku}.",
                [
                    'stock_audit_id' => $stockAudit->id,
                    'stock_audit_item_id' => $item->id,
                    'system_quantity' => (int) $item->system_quantity,
                    'counted_quantity' => (int) $item->counted_quantity,
                    'variance_quantity' => (int) $item->variance_quantity,
                ],
                'user',
                $stockAudit->audit_number
            );
        }

        $this->refreshStockAuditTotals($stockAudit);
        $stockAudit->forceFill([
            'status' => 'completed',
            'completed_by' => auth()->id(),
            'completed_at' => now(),
        ])->save();

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'stock-audit', 'audit_id' => $stockAudit->id])
            ->with('success', "Stock audit {$stockAudit->audit_number} completed and variances posted.");
    }

    private function refreshStockAuditTotals(StockAudit $stockAudit): void
    {
        $items = $stockAudit->items()->get(['system_quantity', 'counted_quantity', 'variance_quantity']);

        $stockAudit->forceFill([
            'items_count' => $items->count(),
            'system_quantity' => (int) $items->sum('system_quantity'),
            'counted_quantity' => (int) $items->sum(fn ($item): int => $item->counted_quantity === null ? 0 : (int) $item->counted_quantity),
            'variance_quantity' => (int) $items->sum('variance_quantity'),
        ])->save();
    }
}
