<?php

namespace App\Services;

use App\Models\Mrn;
use App\Models\MrnItem;
use App\Models\PurchaseReturn;
use App\Models\Vendor;
use App\Models\WarehouseStock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PurchaseReturnService
{
    public function __construct(
        private readonly InventoryStockService $stockService,
    ) {}

    /**
     * @return Collection<int, Mrn>
     */
    public function returnableMrnsForVendor(Vendor $vendor): Collection
    {
        return Mrn::query()
            ->where('vendor_id', $vendor->id)
            ->whereHas('items', fn (Builder $query) => $query->whereColumn('return_qty', '<', 'qty'))
            ->orderByDesc('received_date')
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function returnableItems(Mrn $mrn): array
    {
        return $mrn->items()
            ->whereColumn('return_qty', '<', 'qty')
            ->with(['product', 'variant'])
            ->get()
            ->map(function (MrnItem $item) use ($mrn): array {
                $warehouseStock = (int) WarehouseStock::query()
                    ->where('warehouse_id', $mrn->warehouse_id)
                    ->where('product_variant_id', $item->product_variant_id)
                    ->value('quantity');

                return [
                    'id' => $item->id,
                    'product_name' => $item->product?->name,
                    'variant_name' => $item->variant?->name,
                    'sku' => $item->variant?->sku,
                    'returnable_qty' => min($item->returnableQty(), max(0, $warehouseStock)),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): PurchaseReturn
    {
        return DB::transaction(function () use ($data): PurchaseReturn {
            $mrn = Mrn::with('warehouse')->findOrFail($data['mrn_id']);

            $purchaseReturn = PurchaseReturn::create([
                'return_number' => $this->generateReturnNumber(),
                'vendor_id' => $data['vendor_id'],
                'mrn_id' => $mrn->id,
                'return_date' => $data['return_date'],
                'remarks' => $data['remarks'] ?? null,
                'created_by' => auth()->id(),
            ]);

            foreach ($data['items'] as $item) {
                $mrnItem = MrnItem::query()->where('mrn_id', $mrn->id)->lockForUpdate()->findOrFail($item['mrn_item_id']);
                $qty = (int) $item['qty'];

                $warehouseStock = (int) WarehouseStock::query()
                    ->where('warehouse_id', $mrn->warehouse_id)
                    ->where('product_variant_id', $mrnItem->product_variant_id)
                    ->value('quantity');

                $maxReturnable = min($mrnItem->returnableQty(), max(0, $warehouseStock));

                if ($qty > $maxReturnable) {
                    throw new RuntimeException("Cannot return {$qty} unit(s) of {$mrnItem->product?->name}; only {$maxReturnable} available to return.");
                }

                $purchaseReturn->items()->create([
                    'mrn_item_id' => $mrnItem->id,
                    'product_id' => $mrnItem->product_id,
                    'product_variant_id' => $mrnItem->product_variant_id,
                    'qty' => $qty,
                ]);

                $mrnItem->increment('return_qty', $qty);

                $this->stockService->adjustWarehouseStock(
                    $mrnItem->variant,
                    $mrn->warehouse,
                    -$qty,
                    'Purchase Return',
                    "Returned {$qty} unit(s) via {$purchaseReturn->return_number} against MRN {$mrn->mrn_number}.",
                    ['purchase_return_id' => $purchaseReturn->id, 'mrn_item_id' => $mrnItem->id],
                    'user',
                    $purchaseReturn->return_number
                );
            }

            return $purchaseReturn;
        });
    }

    private function generateReturnNumber(): string
    {
        $now = now();
        $financialYear = $now->month >= 4
            ? $now->format('y').'-'.$now->copy()->addYear()->format('y')
            : $now->copy()->subYear()->format('y').'-'.$now->format('y');

        $sequence = PurchaseReturn::withTrashed()->count() + 1;

        return sprintf('PR/%s/%04d', $financialYear, $sequence);
    }
}
