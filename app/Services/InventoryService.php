<?php

namespace App\Services;

use App\Models\ProductVariant;
use App\Models\StockLedger;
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
}
