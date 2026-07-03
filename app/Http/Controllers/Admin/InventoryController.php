<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncShopifyProductsPageJob;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Vendor;
use App\Models\VendorProductAssignment;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\EcommerceChannelService;
use App\Services\InventoryService;
use App\Services\InventoryStockService;
use App\Services\ShopifyAdminProductSyncService;
use App\Services\ShopifyAdminTokenService;
use App\Services\ShopifyWarehouseSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
        abort_unless(user_can([
            'inventory.current_stock',
            'inventory.stock_ledger',
            'orders.view',
            'inventory.po.generate',
            'inventory.po.pending',
            'inventory.po.generated',
            'inventory.po.purchases',
            'inventory.po.mrn',
            'inventory.po.partial',
            'inventory.po.complete',
            'inventory.po.mrn_product_wise',
            'masters.vendor',
        ]), 403);

        $segment = in_array($segment, [
            'dashboard',
            'current-stock',
            'warehouses',
            'stock-activity',
            'defective-stock',
            'transfer-stocks',
            'challans',
            'vendors',
            'generate-po',
            'pending-approval',
            'generating-po',
            'purchases',
            'mrn',
            'partial-approved',
            'full-approved',
            'mrn-product-wise',
        ], true) ? $segment : 'dashboard';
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

    public function storeWarehouse(Request $request): RedirectResponse
    {
        abort_unless(user_can(['inventory.warehouses', 'inventory.current_stock']), 403);

        $data = $request->validate([
            'channel_id' => ['nullable', 'integer', 'exists:ecommerce_channels,id'],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:100'],
            'pickup_location' => ['nullable', 'string', 'max:255'],
            'pincode' => ['nullable', 'digits:6'],
        ]);

        $name = trim($data['name']);

        Warehouse::create([
            'channel_id' => $data['channel_id'] ?? null,
            'name' => $name,
            'code' => filled($data['code'] ?? null) ? trim($data['code']) : Str::upper(Str::slug($name, '-')),
            'pickup_location' => $data['pickup_location'] ?? null,
            'pincode' => $data['pincode'] ?? null,
            'source' => 'crm_manual',
            'is_active' => true,
            'raw_payload' => ['created_from' => 'crm_manual'],
        ]);

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'warehouses', 'channel_id' => $data['channel_id'] ?? null])
            ->with('success', 'Manual warehouse was created in CRM inventory.');
    }

    public function storeStockAdjustment(Request $request, InventoryStockService $stockService): RedirectResponse
    {
        abort_unless(user_can(['inventory.current_stock', 'inventory.stock_ledger']), 403);

        $data = $request->validate([
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'mode' => ['required', 'string', 'in:set,increase,decrease'],
            'quantity' => ['required', 'integer', 'min:0'],
            'reference_id' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $variant = ProductVariant::query()->with(['product', 'channel'])->findOrFail((int) $data['product_variant_id']);
        $warehouse = filled($data['warehouse_id'] ?? null) ? Warehouse::find((int) $data['warehouse_id']) : null;
        $quantity = (int) $data['quantity'];
        $mode = $data['mode'];
        $note = $data['note'] ?? 'Manual CRM stock adjustment.';
        $referenceId = $data['reference_id'] ?? null;

        if ($warehouse instanceof Warehouse && $warehouse->channel_id && $variant->channel_id && (int) $warehouse->channel_id !== (int) $variant->channel_id) {
            return back()->withInput()->with('error', 'Selected warehouse belongs to another channel.');
        }

        if ($mode !== 'set' && $quantity < 1) {
            return back()->withInput()->with('error', 'Increase or decrease quantity must be at least 1.');
        }

        if ($warehouse instanceof Warehouse) {
            $currentWarehouseStock = (int) WarehouseStock::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('product_variant_id', $variant->id)
                ->value('quantity');

            $updatedStock = match ($mode) {
                'increase' => $currentWarehouseStock + $quantity,
                'decrease' => max(0, $currentWarehouseStock - $quantity),
                default => $quantity,
            };

            $stockService->setWarehouseStock(
                $variant,
                $warehouse,
                $updatedStock,
                'Manual CRM',
                $note,
                ['adjustment_mode' => $mode],
                'user',
                $referenceId
            );
        } else {
            $delta = match ($mode) {
                'increase' => $quantity,
                'decrease' => -$quantity,
                default => null,
            };

            if ($delta === null) {
                $stockService->setVariantStock(
                    $variant,
                    $quantity,
                    'Manual CRM',
                    null,
                    $note,
                    ['adjustment_mode' => $mode],
                    'user',
                    $referenceId
                );
            } else {
                $stockService->adjustVariant(
                    $variant,
                    $delta,
                    'Manual CRM',
                    null,
                    $note,
                    ['adjustment_mode' => $mode],
                    'user',
                    $referenceId
                );
            }
        }

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'stock-activity', 'channel_id' => $variant->channel_id])
            ->with('success', 'Manual stock adjustment was recorded.');
    }

    public function storeDefectiveStock(Request $request, InventoryStockService $stockService): RedirectResponse
    {
        abort_unless(user_can(['inventory.current_stock', 'inventory.stock_ledger']), 403);

        $data = $request->validate([
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
            'reference_id' => ['nullable', 'string', 'max:100'],
        ]);

        $variant = ProductVariant::query()->with(['product', 'channel'])->findOrFail((int) $data['product_variant_id']);
        $warehouse = Warehouse::findOrFail((int) $data['warehouse_id']);

        if ($warehouse->channel_id && $variant->channel_id && (int) $warehouse->channel_id !== (int) $variant->channel_id) {
            return back()->withInput()->with('error', 'Selected warehouse belongs to another channel.');
        }

        $currentStock = (int) WarehouseStock::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('product_variant_id', $variant->id)
            ->value('quantity');
        $quantity = (int) $data['quantity'];

        if ($quantity > $currentStock) {
            return back()->withInput()->with('error', 'Defective/scrap quantity cannot be greater than warehouse stock.');
        }

        $stockService->setWarehouseStock(
            $variant,
            $warehouse,
            $currentStock - $quantity,
            'Defective / Scrap Stock',
            $data['reason'],
            ['movement' => 'defective_stock', 'reason' => $data['reason']],
            'user',
            $data['reference_id'] ?? null
        );

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'defective-stock', 'channel_id' => $variant->channel_id])
            ->with('success', 'Defective/scrap stock was recorded and warehouse stock was reduced.');
    }

    public function storeTransfer(Request $request, InventoryStockService $stockService): RedirectResponse
    {
        abort_unless(user_can(['inventory.current_stock', 'inventory.warehouses']), 403);

        $data = $request->validate([
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'from_warehouse_id' => ['required', 'integer', 'exists:warehouses,id', 'different:to_warehouse_id'],
            'to_warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $variant = ProductVariant::query()->with(['product', 'channel'])->findOrFail((int) $data['product_variant_id']);
        $fromWarehouse = Warehouse::findOrFail((int) $data['from_warehouse_id']);
        $toWarehouse = Warehouse::findOrFail((int) $data['to_warehouse_id']);

        foreach ([$fromWarehouse, $toWarehouse] as $warehouse) {
            if ($warehouse->channel_id && $variant->channel_id && (int) $warehouse->channel_id !== (int) $variant->channel_id) {
                return back()->withInput()->with('error', 'Selected warehouse belongs to another channel.');
            }
        }

        $fromStock = (int) WarehouseStock::query()
            ->where('warehouse_id', $fromWarehouse->id)
            ->where('product_variant_id', $variant->id)
            ->value('quantity');
        $toStock = (int) WarehouseStock::query()
            ->where('warehouse_id', $toWarehouse->id)
            ->where('product_variant_id', $variant->id)
            ->value('quantity');
        $quantity = (int) $data['quantity'];

        if ($quantity > $fromStock) {
            return back()->withInput()->with('error', 'Transfer quantity cannot be greater than source warehouse stock.');
        }

        $referenceId = 'CHL-'.now()->format('YmdHis').'-'.$variant->id;
        $note = $data['note'] ?: "Transfer from {$fromWarehouse->name} to {$toWarehouse->name}.";
        $meta = [
            'movement' => 'warehouse_transfer',
            'from_warehouse_id' => $fromWarehouse->id,
            'from_warehouse_name' => $fromWarehouse->name,
            'to_warehouse_id' => $toWarehouse->id,
            'to_warehouse_name' => $toWarehouse->name,
        ];

        $stockService->setWarehouseStock(
            $variant,
            $fromWarehouse,
            $fromStock - $quantity,
            'Warehouse Transfer',
            $note,
            $meta + ['leg' => 'out'],
            'user',
            $referenceId
        );

        $stockService->setWarehouseStock(
            $variant,
            $toWarehouse,
            $toStock + $quantity,
            'Warehouse Transfer',
            $note,
            $meta + ['leg' => 'in'],
            'user',
            $referenceId
        );

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'challans', 'channel_id' => $variant->channel_id])
            ->with('success', 'Stock transfer was completed and challan was recorded.');
    }

    public function storeVendor(Request $request): RedirectResponse
    {
        abort_unless(user_can(['masters.vendor', 'inventory.po.generate']), 403);

        $data = $request->validate([
            'company' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'gst_number' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);

        Vendor::create($data + ['is_active' => true]);

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'vendors'])
            ->with('success', 'Vendor was created.');
    }

    public function assignVendorProducts(Request $request, Vendor $vendor): RedirectResponse
    {
        abort_unless(user_can(['masters.vendor', 'inventory.po.generate']), 403);

        $data = $request->validate([
            'product_variant_ids' => ['nullable', 'array'],
            'product_variant_ids.*' => ['integer', 'exists:product_variants,id'],
            'purchase_prices' => ['nullable', 'array'],
            'purchase_prices.*' => ['nullable', 'numeric', 'min:0'],
            'gst_rates' => ['nullable', 'array'],
            'gst_rates.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $variantIds = collect($data['product_variant_ids'] ?? [])
            ->map(fn ($id): int => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $variants = ProductVariant::query()
            ->with('product')
            ->whereIn('id', $variantIds)
            ->get()
            ->keyBy('id');

        DB::transaction(function () use ($vendor, $variantIds, $variants, $data): void {
            VendorProductAssignment::query()
                ->where('vendor_id', $vendor->id)
                ->whereNotIn('product_variant_id', $variantIds)
                ->delete();

            foreach ($variantIds as $variantId) {
                $variant = $variants->get($variantId);

                if (! $variant instanceof ProductVariant) {
                    continue;
                }

                VendorProductAssignment::query()->updateOrCreate(
                    [
                        'vendor_id' => $vendor->id,
                        'product_variant_id' => $variant->id,
                    ],
                    [
                        'product_id' => $variant->product_id,
                        'purchase_price' => (float) data_get($data, "purchase_prices.{$variant->id}", $variant->price ?? 0),
                        'gst_rate' => (float) data_get($data, "gst_rates.{$variant->id}", 0),
                    ]
                );
            }
        });

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'vendors'])
            ->with('success', 'Vendor product assignments were updated.');
    }

    public function vendorProducts(Vendor $vendor): JsonResponse
    {
        abort_unless(user_can(['inventory.po.generate', 'inventory.po.pending', 'masters.vendor']), 403);

        $products = $vendor->productAssignments()
            ->with(['product', 'variant'])
            ->whereHas('variant')
            ->get()
            ->map(fn (VendorProductAssignment $assignment): array => [
                'id' => $assignment->product_variant_id,
                'product_id' => $assignment->product_id,
                'variant_id' => $assignment->product_variant_id,
                'name' => trim(($assignment->product?->name ?? 'Product').' / '.($assignment->variant?->name ?: 'Default variant')),
                'sku' => $assignment->variant?->sku ?: $assignment->product?->sku,
                'purchase_price' => (float) $assignment->purchase_price,
                'gst_rate' => (float) $assignment->gst_rate,
            ])
            ->values();

        return response()->json($products);
    }

    public function storePurchaseOrder(Request $request): RedirectResponse
    {
        abort_unless(user_can(['inventory.po.generate', 'inventory.po.pending']), 403);

        $data = $request->validate([
            'vendor_id' => ['required', 'integer', 'exists:vendors,id'],
            'name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'prod_list' => ['required', 'json'],
        ]);

        $lines = collect(json_decode($data['prod_list'], true))
            ->filter(fn ($line): bool => is_array($line))
            ->values();

        if ($lines->isEmpty()) {
            return back()->withInput()->with('error', 'Select at least one product variant.');
        }

        $variantIds = $lines->pluck('variant_id')->map(fn ($id): int => (int) $id)->filter()->unique()->values();
        $assignedVariantIds = VendorProductAssignment::query()
            ->where('vendor_id', $data['vendor_id'])
            ->whereIn('product_variant_id', $variantIds)
            ->pluck('product_variant_id')
            ->map(fn ($id): int => (int) $id);

        if ($variantIds->count() !== $assignedVariantIds->count()) {
            return back()->withInput()->with('error', 'One or more selected products are not assigned to this vendor.');
        }

        $variants = ProductVariant::query()->with('product')->whereIn('id', $variantIds)->get()->keyBy('id');

        try {
            $purchaseOrder = DB::transaction(function () use ($data, $lines, $variants): PurchaseOrder {
                $subtotal = 0.0;
                $taxTotal = 0.0;

                $purchaseOrder = PurchaseOrder::create([
                    'vendor_id' => (int) $data['vendor_id'],
                    'created_by' => auth()->id(),
                    'po_number' => $this->generatePurchaseOrderNumber(),
                    'name' => $data['name'] ?? null,
                    'description' => $data['description'] ?? null,
                    'status' => 'pending',
                ]);

                foreach ($lines as $line) {
                    $variant = $variants->get((int) $line['variant_id']);
                    $quantity = (int) ($line['qty'] ?? 0);
                    $price = (float) ($line['price'] ?? 0);
                    $gst = (float) ($line['gst'] ?? 0);

                    if (! $variant instanceof ProductVariant || $quantity < 1 || $price <= 0) {
                        throw new \RuntimeException('Invalid product row found while saving the purchase order.');
                    }

                    $lineSubtotal = $quantity * $price;
                    $lineTax = ($lineSubtotal * $gst) / 100;

                    PurchaseOrderItem::create([
                        'purchase_order_id' => $purchaseOrder->id,
                        'product_id' => $variant->product_id,
                        'product_variant_id' => $variant->id,
                        'product_name' => $variant->product?->name ?: $variant->name ?: 'Product',
                        'variant_name' => $variant->name ?: 'Default variant',
                        'sku' => $variant->sku ?: $variant->product?->sku,
                        'quantity' => $quantity,
                        'unit_price' => $price,
                        'gst_rate' => $gst,
                        'tax_total' => $lineTax,
                        'line_total' => $lineSubtotal + $lineTax,
                    ]);

                    $subtotal += $lineSubtotal;
                    $taxTotal += $lineTax;
                }

                $purchaseOrder->update([
                    'subtotal' => $subtotal,
                    'tax_total' => $taxTotal,
                    'grand_total' => $subtotal + $taxTotal,
                ]);

                return $purchaseOrder;
            });
        } catch (Throwable $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'pending-approval'])
            ->with('success', "Purchase order {$purchaseOrder->po_number} was saved for approval.");
    }

    public function generatePurchaseOrder(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        abort_unless(user_can(['inventory.po.generate', 'inventory.po.pending']), 403);

        if ($purchaseOrder->status !== 'pending') {
            return back()->with('error', 'Only pending purchase orders can be generated.');
        }

        $purchaseOrder->update([
            'status' => 'generated',
            'generated_at' => now(),
        ]);

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'generating-po'])
            ->with('success', "Purchase order {$purchaseOrder->po_number} was generated.");
    }

    public function receivePurchaseOrder(Request $request, PurchaseOrder $purchaseOrder, InventoryStockService $stockService): RedirectResponse
    {
        abort_unless(user_can(['inventory.po.purchases', 'inventory.po.mrn']), 403);

        if (! in_array($purchaseOrder->status, ['generated', 'partial'], true)) {
            return back()->with('error', 'Only generated or partial purchase orders can receive stock.');
        }

        $data = $request->validate([
            'received_quantities' => ['required', 'array'],
            'received_quantities.*' => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            DB::transaction(function () use ($purchaseOrder, $data, $stockService): void {
                $purchaseOrder->loadMissing('items.variant.product');
                $receivedAny = false;

                foreach ($purchaseOrder->items as $item) {
                    $receiveQty = (int) data_get($data, "received_quantities.{$item->id}", 0);
                    $remaining = max(0, (int) $item->quantity - (int) $item->received_quantity);

                    if ($receiveQty === 0) {
                        continue;
                    }

                    if ($receiveQty > $remaining) {
                        throw new \RuntimeException("Received quantity for {$item->product_name} cannot exceed pending quantity.");
                    }

                    $item->increment('received_quantity', $receiveQty);
                    $receivedAny = true;

                    if ($item->variant instanceof ProductVariant) {
                        $stockService->adjustVariant(
                            $item->variant,
                            $receiveQty,
                            'Purchase MRN',
                            null,
                            "Stock received against purchase order {$purchaseOrder->po_number}.",
                            ['purchase_order_id' => $purchaseOrder->id, 'purchase_order_item_id' => $item->id],
                            'user',
                            $purchaseOrder->po_number
                        );
                    }
                }

                if (! $receivedAny) {
                    throw new \RuntimeException('Enter received quantity for at least one product.');
                }

                $purchaseOrder->refresh()->load('items');
                $isComplete = $purchaseOrder->items->every(fn (PurchaseOrderItem $item): bool => (int) $item->received_quantity >= (int) $item->quantity);

                $purchaseOrder->update([
                    'status' => $isComplete ? 'complete' : 'partial',
                    'completed_at' => $isComplete ? now() : null,
                ]);
            });
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('erp.inventory.index', ['segment' => 'mrn'])
            ->with('success', "MRN stock was recorded for {$purchaseOrder->po_number}.");
    }

    private function generatePurchaseOrderNumber(): string
    {
        $year = now()->month >= 4 ? now()->format('y').'-'.now()->copy()->addYear()->format('y') : now()->copy()->subYear()->format('y').'-'.now()->format('y');
        $prefix = "HIT/PUR/{$year}/";
        $last = PurchaseOrder::query()
            ->where('po_number', 'like', $prefix.'%')
            ->latest('id')
            ->value('po_number');
        $next = ((int) Str::afterLast((string) $last, '/')) + 1;

        return $prefix.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }
}
