<?php

namespace App\Services;

use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\StockLedger;
use App\Models\Vendor;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class InventoryService
{
    /**
     * @return array<string, mixed>
     */
    public function data(Request $request, string $segment, ?int $channelId = null): array
    {
        $filters = [
            'search' => trim($request->string('search')->toString()),
            'status' => $request->string('status')->toString(),
            'source_channel' => $request->string('source_channel')->toString(),
        ];

        $variants = ProductVariant::query()
            ->with(['channel', 'product.channel', 'warehouseStocks.warehouse'])
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $search = $filters['search'];

                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('sku', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhereHas('product', function (Builder $query) use ($search): void {
                            $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('sku', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('updated_at')
            ->get();

        $variantIds = $variants->pluck('id');
        $reservedQuantities = $this->reservedQuantities($variantIds);

        $stockRows = $variants
            ->map(function (ProductVariant $variant) use ($reservedQuantities): array {
                $channelStock = (int) data_get($variant->meta, 'quantity_available', 0);
                $reserved = (int) ($reservedQuantities[$variant->id] ?? 0);
                $onHand = $channelStock + $reserved;
                $available = $channelStock;

                return [
                    'variant' => $variant,
                    'product' => $variant->product,
                    'channel' => $variant->channel ?: $variant->product?->channel,
                    'sku' => $variant->sku ?: $variant->product?->sku,
                    'channel_stock' => $channelStock,
                    'on_hand' => $onHand,
                    'reserved' => $reserved,
                    'available_to_promise' => $available,
                    'stock_status' => $this->stockStatus($available),
                    'warehouses' => $variant->warehouseStocks,
                ];
            })
            ->filter(fn (array $row): bool => $filters['status'] === '' || $row['stock_status'] === $filters['status'])
            ->values();

        return [
            'segment' => $segment,
            'filters' => $filters,
            'selectedChannelId' => $channelId,
            'stats' => $this->stats($stockRows),
            'stockRows' => $stockRows,
            'stockLedgerRows' => $this->stockLedgerRows($filters, $channelId),
            'stockLedgerSources' => $this->stockLedgerSources(),
            'warehouseRows' => $this->warehouseRows($channelId),
            'defectiveRows' => $this->specialLedgerRows('Defective / Scrap Stock', $channelId),
            'transferRows' => $this->specialLedgerRows('Warehouse Transfer', $channelId),
            'challanRows' => $this->challanRows($channelId),
            'vendorRows' => $this->vendorRows(),
            'productVariantRows' => $this->productVariantRows($channelId),
            'purchaseOrderRows' => $this->purchaseOrderRows($segment),
            'purchaseOrderStats' => $this->purchaseOrderStats(),
        ];
    }

    /**
     * @param  Collection<int, int>  $variantIds
     * @return Collection<int, int>
     */
    private function reservedQuantities(Collection $variantIds): Collection
    {
        if ($variantIds->isEmpty()) {
            return collect();
        }

        return DB::table('stock_reservations')
            ->select('product_variant_id', DB::raw('SUM(quantity) as quantity'))
            ->whereIn('product_variant_id', $variantIds)
            ->where('status', 'reserved')
            ->groupBy('product_variant_id')
            ->pluck('quantity', 'product_variant_id')
            ->map(fn ($quantity): int => (int) $quantity);
    }

    private function stockStatus(int $available): string
    {
        if ($available <= 0) {
            return 'out';
        }

        if ($available <= 5) {
            return 'low';
        }

        return 'healthy';
    }

    /**
     * @param  Collection<int, mixed>  $stockRows
     * @return array<string, int>
     */
    private function stats(Collection $stockRows): array
    {
        return [
            'products' => $stockRows->pluck('product.id')->filter()->unique()->count(),
            'variants' => $stockRows->count(),
            'on_hand' => (int) $stockRows->sum('on_hand'),
            'reserved' => (int) $stockRows->sum('reserved'),
            'available' => (int) $stockRows->sum('available_to_promise'),
            'warehouses' => Warehouse::query()->count(),
            'low_stock' => $stockRows->where('stock_status', 'low')->count(),
            'out_of_stock' => $stockRows->where('stock_status', 'out')->count(),
        ];
    }

    /**
     * @param  array{search: string, status: string, source_channel: string}  $filters
     * @return Collection<int, StockLedger>
     */
    private function stockLedgerRows(array $filters, ?int $channelId): Collection
    {
        return StockLedger::query()
            ->with(['order', 'user', 'channel', 'warehouse'])
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->when($filters['source_channel'] !== '', fn (Builder $query): Builder => $query->where('source_channel', $filters['source_channel']))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $search = $filters['search'];

                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('product_name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('reference_id', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, string>
     */
    private function stockLedgerSources(): Collection
    {
        return StockLedger::query()
            ->select('source_channel')
            ->distinct()
            ->orderBy('source_channel')
            ->pluck('source_channel')
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int, StockLedger>
     */
    private function specialLedgerRows(string $sourceChannel, ?int $channelId): Collection
    {
        return StockLedger::query()
            ->with(['variant.product', 'warehouse', 'user'])
            ->where('source_channel', $sourceChannel)
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->latest()
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function challanRows(?int $channelId): Collection
    {
        return StockLedger::query()
            ->with(['variant.product', 'warehouse', 'user'])
            ->where('source_channel', 'Warehouse Transfer')
            ->whereNotNull('reference_id')
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->latest()
            ->limit(100)
            ->get()
            ->groupBy('reference_id')
            ->map(function (Collection $entries, string $referenceId): array {
                $debit = $entries->firstWhere('movement_type', 'debit');
                $credit = $entries->firstWhere('movement_type', 'credit');
                $first = $entries->first();

                return [
                    'reference_id' => $referenceId,
                    'product_name' => $first?->product_name,
                    'sku' => $first?->sku,
                    'quantity' => (int) $entries->max('quantity_changed'),
                    'from_warehouse' => $debit?->warehouse?->name ?: data_get($first?->meta, 'from_warehouse_name'),
                    'to_warehouse' => $credit?->warehouse?->name ?: data_get($first?->meta, 'to_warehouse_name'),
                    'created_by' => $first?->user?->name ?? str($first?->actor_type ?: 'system')->title()->toString(),
                    'created_at' => $first?->created_at,
                    'note' => $first?->note,
                ];
            })
            ->values();
    }

    /**
     * @return Collection<int, Warehouse>
     */
    private function warehouseRows(?int $channelId): Collection
    {
        return Warehouse::query()
            ->with(['channel', 'stocks.variant.product'])
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Vendor>
     */
    private function vendorRows(): Collection
    {
        return Vendor::query()
            ->with(['productAssignments.product', 'productAssignments.variant'])
            ->where('is_active', true)
            ->orderBy('company')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, ProductVariant>
     */
    private function productVariantRows(?int $channelId): Collection
    {
        return ProductVariant::query()
            ->with(['product', 'channel'])
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->orderBy('sku')
            ->orderBy('name')
            ->limit(500)
            ->get();
    }

    /**
     * @return Collection<int, PurchaseOrder>
     */
    private function purchaseOrderRows(string $segment): Collection
    {
        $statuses = match ($segment) {
            'pending-approval' => ['pending'],
            'generating-po', 'purchases', 'mrn' => ['generated', 'partial'],
            'partial-approved' => ['partial'],
            'full-approved', 'mrn-product-wise' => ['complete'],
            default => ['pending', 'generated', 'partial', 'complete'],
        };

        return PurchaseOrder::query()
            ->with(['vendor', 'creator', 'items.variant'])
            ->whereIn('status', $statuses)
            ->latest('updated_at')
            ->limit(100)
            ->get();
    }

    /**
     * @return array<string, int>
     */
    private function purchaseOrderStats(): array
    {
        return [
            'pending' => PurchaseOrder::query()->where('status', 'pending')->count(),
            'generated' => PurchaseOrder::query()->where('status', 'generated')->count(),
            'partial' => PurchaseOrder::query()->where('status', 'partial')->count(),
            'complete' => PurchaseOrder::query()->where('status', 'complete')->count(),
        ];
    }
}
