<?php

namespace App\Services;

use App\Models\Mrn;
use App\Models\MrnItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Vendor;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MrnService
{
    public function __construct(
        private readonly InventoryStockService $stockService,
        private readonly PurchaseOrderService $purchaseOrderService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function data(Request $request): array
    {
        $mrns = Mrn::query()
            ->with(['vendor', 'warehouse', 'purchaseOrder.items', 'items', 'creator'])
            ->when($request->filled('vendor_id'), fn (Builder $query) => $query->where('vendor_id', $request->integer('vendor_id')))
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $search = (string) $request->string('search');
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('mrn_number', 'like', "%{$search}%")
                        ->orWhere('invoice_no', 'like', "%{$search}%");
                });
            })
            ->latest('received_date')
            ->get()
            ->map(function (Mrn $mrn): Mrn {
                $poItems = $mrn->purchaseOrder?->items;

                $mrn->setAttribute('po_qty', $poItems?->sum('qty') ?? $mrn->items->sum('qty'));
                $mrn->setAttribute('po_received_qty', $poItems?->sum('received_qty') ?? $mrn->items->sum('qty'));
                $mrn->setAttribute('po_pending_qty', max(0, $mrn->getAttribute('po_qty') - $mrn->getAttribute('po_received_qty')));

                return $mrn;
            });

        return [
            'mrns' => $mrns,
            'vendors' => Vendor::query()->where('is_active', true)->orderBy('name')->get(),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'filters' => [
                'vendor_id' => $request->integer('vendor_id') ?: null,
                'search' => (string) $request->string('search'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function productWise(Request $request): array
    {
        $rows = MrnItem::query()
            ->join('mrns', 'mrns.id', '=', 'mrn_items.mrn_id')
            ->join('products', 'products.id', '=', 'mrn_items.product_id')
            ->join('product_variants', 'product_variants.id', '=', 'mrn_items.product_variant_id')
            ->join('vendors', 'vendors.id', '=', 'mrns.vendor_id')
            ->when($request->filled('vendor_id'), fn (Builder $query) => $query->where('mrns.vendor_id', $request->integer('vendor_id')))
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $search = (string) $request->string('search');
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('products.name', 'like', "%{$search}%")
                        ->orWhere('product_variants.sku', 'like', "%{$search}%");
                });
            })
            ->selectRaw('products.name as product_name, product_variants.name as variant_name, product_variants.sku as sku, vendors.name as vendor_name, SUM(mrn_items.qty) as total_qty, MAX(mrns.received_date) as last_received')
            ->groupBy('products.name', 'product_variants.name', 'product_variants.sku', 'vendors.name')
            ->orderByDesc('last_received')
            ->get();

        return [
            'rows' => $rows,
            'vendors' => Vendor::query()->where('is_active', true)->orderBy('name')->get(),
            'filters' => [
                'vendor_id' => $request->integer('vendor_id') ?: null,
                'search' => (string) $request->string('search'),
            ],
        ];
    }

    /**
     * @return Collection<int, PurchaseOrder>
     */
    public function openPurchaseOrders(Vendor $vendor): Collection
    {
        return PurchaseOrder::query()
            ->where('vendor_id', $vendor->id)
            ->whereIn('status', ['generated', 'partial'])
            ->whereHas('items', fn (Builder $query) => $query->whereColumn('received_qty', '<', 'qty'))
            ->with(['items' => function (HasMany $query): void {
                $query->whereColumn('received_qty', '<', 'qty')->with(['product', 'variant']);
            }])
            ->orderBy('created_at')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Mrn
    {
        return DB::transaction(function () use ($data): Mrn {
            $mrn = Mrn::create([
                'mrn_number' => $this->generateMrnNumber(),
                'vendor_id' => $data['vendor_id'],
                'purchase_order_id' => $data['purchase_order_id'] ?? null,
                'warehouse_id' => $data['warehouse_id'],
                'invoice_no' => $data['invoice_no'],
                'invoice_date' => $data['invoice_date'],
                'received_date' => $data['received_date'],
                'remarks' => $data['remarks'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $warehouse = Warehouse::findOrFail($data['warehouse_id']);
            $touchedPurchaseOrderIds = [];

            foreach ($data['items'] as $item) {
                $mrnItem = $mrn->items()->create([
                    'purchase_order_item_id' => $item['purchase_order_item_id'] ?? null,
                    'product_id' => $item['product_id'],
                    'product_variant_id' => $item['product_variant_id'],
                    'qty' => $item['qty'],
                    'price' => $item['price'],
                ]);

                if (! empty($item['purchase_order_item_id'])) {
                    $poItem = PurchaseOrderItem::find($item['purchase_order_item_id']);
                    $poItem?->increment('received_qty', $item['qty']);

                    if ($poItem) {
                        $touchedPurchaseOrderIds[$poItem->purchase_order_id] = true;
                    }
                }

                $this->stockService->adjustWarehouseStock(
                    $mrnItem->variant,
                    $warehouse,
                    (int) $item['qty'],
                    'Purchase Receipt (MRN)',
                    "Received {$item['qty']} unit(s) via MRN {$mrn->mrn_number}.",
                    ['mrn_id' => $mrn->id, 'mrn_item_id' => $mrnItem->id],
                    'user',
                    $mrn->mrn_number
                );
            }

            foreach (array_keys($touchedPurchaseOrderIds) as $purchaseOrderId) {
                $purchaseOrder = PurchaseOrder::find($purchaseOrderId);
                if ($purchaseOrder) {
                    $this->purchaseOrderService->syncStatusAfterReceipt($purchaseOrder);
                }
            }

            return $mrn;
        });
    }

    private function generateMrnNumber(): string
    {
        $now = now();
        $financialYear = $now->month >= 4
            ? $now->format('y').'-'.$now->copy()->addYear()->format('y')
            : $now->copy()->subYear()->format('y').'-'.$now->format('y');

        $sequence = Mrn::withTrashed()->count() + 1;

        return sprintf('MRN/%s/%04d', $financialYear, $sequence);
    }
}
