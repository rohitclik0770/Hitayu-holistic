<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\Vendor;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseOrderService
{
    /**
     * @var array<string, string>
     */
    private const SEGMENT_STATUS_MAP = [
        'generate' => 'pending',
        'pending' => 'pending',
        'generated' => 'generated',
        'partial' => 'partial',
        'complete' => 'complete',
    ];

    /**
     * @return array<string, mixed>
     */
    public function data(Request $request, string $segment): array
    {
        $query = PurchaseOrder::query()->with(['vendor', 'items', 'creator']);

        if (isset(self::SEGMENT_STATUS_MAP[$segment])) {
            $query->where('status', self::SEGMENT_STATUS_MAP[$segment]);
        } else {
            $query->where('status', '!=', 'cancelled');
        }

        $purchaseOrders = $query->latest('created_at')->get()->map(fn (PurchaseOrder $po): array => [
            'po' => $po,
            'item_count' => $po->items->count(),
            'total_qty' => $po->items->sum('qty'),
            'received_qty' => $po->items->sum('received_qty'),
            'pending_qty' => $po->items->sum(fn ($item): int => $item->pendingQty()),
        ]);

        return [
            'segment' => $segment,
            'purchaseOrders' => $purchaseOrders,
            'vendors' => Vendor::query()->where('is_active', true)->orderBy('name')->get(),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($data): PurchaseOrder {
            $purchaseOrder = PurchaseOrder::create([
                'po_number' => $this->generatePoNumber(),
                'vendor_id' => $data['vendor_id'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'status' => 'pending',
                'remarks' => $data['remarks'] ?? null,
                'freight_charges' => $data['freight_charges'] ?? 0,
                'loading_charges' => $data['loading_charges'] ?? 0,
                'created_by' => auth()->id(),
            ]);

            foreach ($data['items'] as $item) {
                $purchaseOrder->items()->create([
                    'product_id' => $item['product_id'],
                    'product_variant_id' => $item['product_variant_id'],
                    'qty' => $item['qty'],
                    'price' => $item['price'],
                    'gst_rate' => $item['gst_rate'] ?? 0,
                ]);
            }

            return $purchaseOrder;
        });
    }

    public function approve(PurchaseOrder $purchaseOrder): void
    {
        abort_unless($purchaseOrder->status === 'pending', 422, 'Only pending purchase orders can be approved.');

        $purchaseOrder->update([
            'status' => 'generated',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);
    }

    public function cancel(PurchaseOrder $purchaseOrder): void
    {
        abort_unless($purchaseOrder->status === 'pending', 422, 'Only pending purchase orders can be cancelled.');

        $purchaseOrder->update(['status' => 'cancelled']);
    }

    public function syncStatusAfterReceipt(PurchaseOrder $purchaseOrder): void
    {
        $purchaseOrder->load('items');

        $totalQty = $purchaseOrder->items->sum('qty');
        $receivedQty = $purchaseOrder->items->sum('received_qty');

        if ($receivedQty <= 0) {
            return;
        }

        $purchaseOrder->update([
            'status' => $receivedQty >= $totalQty ? 'complete' : 'partial',
        ]);
    }

    private function generatePoNumber(): string
    {
        $now = now();
        $financialYear = $now->month >= 4
            ? $now->format('y').'-'.$now->copy()->addYear()->format('y')
            : $now->copy()->subYear()->format('y').'-'.$now->format('y');

        $sequence = PurchaseOrder::withTrashed()->count() + 1;

        return sprintf('PO/%s/%04d', $financialYear, $sequence);
    }
}
